<?php

declare(strict_types=1);

namespace FirmFlow;

use PDO;
use ZipArchive;

final class TaskFiles
{
    private const TYPES = [
        'pdf' => ['pdf', 'application/pdf'],
        'jpg' => ['jpeg', 'image/jpeg'], 'jpeg' => ['jpeg', 'image/jpeg'], 'png' => ['png', 'image/png'],
        'xlsx' => ['xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        'docx' => ['docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
        'zip' => ['zip', 'application/zip'],
        'xls' => ['ole', 'application/vnd.ms-excel'], 'doc' => ['ole', 'application/msword'],
        'csv' => ['text', 'text/csv'], 'txt' => ['text', 'text/plain'], 'json' => ['json', 'application/json'],
    ];

    public function __construct(private readonly PDO $db, private readonly TaskRead $tasks, private readonly string $directory) {}

    public function upload(array $actor, array $firm, string $id, array $upload, bool $confirm): array
    {
        $path = null;
        $this->db->beginTransaction();
        try {
            $task = $this->locked($actor, $firm, $id);
            $this->requireWork($task);
            if ($task['status'] === 'deleted') {
                throw new InvalidFields(['error' => 'Cannot attach files on a deleted task.']);
            }
            $tmp = $upload['tmp_name'] ?? '';
            if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_string($tmp) || !is_uploaded_file($tmp)) {
                throw new InvalidFields(['file' => 'Choose a file.']);
            }
            $original = $upload['name'] ?? '';
            $name = mb_substr(trim(str_replace(["\r", "\n", '"', '\\', '/', "\0"], '_', $original)), 0, 200) ?: 'file';
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            $type = self::TYPES[$ext] ?? null;
            $limit = (int) $firm['max_upload_mb'] ?: 25;
            $size = filesize($tmp);
            if (!$type || !$size || $size > $limit * 1024 * 1024) {
                throw new InvalidFields(['file' => match (true) {
                    !$type => 'File type .'.($ext ?: '?').' is not allowed. Allowed: '.implode(', ', array_keys(self::TYPES)).'.',
                    !$size => 'The file is empty.',
                    default => "File is larger than {$limit} MB.",
                }]);
            }
            $data = file_get_contents($tmp);
            if ($data === false || $this->kind($data, $tmp) !== $type[0]) {
                throw new InvalidFields(['file' => "The file content is not a real .{$ext} file."]);
            }
            $sha = hash('sha256', $data);
            $duplicate = Database::query($this->db, 'SELECT file_name FROM tasks_taskattachment
                WHERE task_id=? AND sha256=? AND deleted_at IS NULL ORDER BY created_at, id LIMIT 1', [$id, $sha])->fetchColumn();
            if ($duplicate !== false && !$confirm) {
                throw new RequestProblem(409, ['duplicate' => 'True', 'existing_file_name' => $duplicate,
                    'error' => "The same file is already attached as \"{$duplicate}\". Upload again to keep both."]);
            }
            unset($data);
            $key = bin2hex(random_bytes(16));
            $relative = 'task_attachments/'.gmdate('Y/m/').$key.'.'.$ext;
            $target = $this->folder().'/'.$relative;
            $parent = dirname($target);
            if (!is_dir($parent) && !mkdir($parent, 0700, true) && !is_dir($parent) || !move_uploaded_file($tmp, $target)) {
                throw new RequestProblem(500, ['detail' => 'Could not save attachment.']);
            }
            $path = $target;
            chmod($target, 0600);
            $events = new TaskEvents($this->db);
            $attachment = $events->insert('tasks_taskattachment', [
                'task_id' => $id, 'uploaded_by_id' => $actor['id'], 'file_name' => $name, 'mime' => $type[1],
                'file' => $relative, 'size_bytes' => $size, 'storage_key' => $key, 'sha256' => $sha,
            ]);
            $events->audit($task, $actor, 'file.upload', after: ['attachment_id' => $attachment, 'file_name' => $name, 'size' => $size]);
            $result = (new TaskItems($this->db))->rows('attachments', $id, $actor, $attachment)[0];
            $this->db->commit();
            $path = null;

            return $result;
        } finally {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            if ($path !== null && is_file($path)) {
                unlink($path);
            }
        }
    }

    public function delete(array $actor, array $firm, string $id, string $attachment): array
    {
        $this->db->beginTransaction();
        try {
            $task = $this->locked($actor, $firm, $id);
            $file = $this->find($id, $attachment);
            if (!$task['my_permissions']['is_admin'] && ($file['uploaded_by_id'] !== $actor['id'] || !$task['my_permissions']['can_work'])) {
                throw new RequestProblem(403, ['detail' => 'You do not have permission to perform this action.']);
            }
            if ($file['deleted_at']) {
                throw new InvalidFields(['attachment' => 'Already removed.']);
            }
            Database::query($this->db, 'UPDATE tasks_taskattachment SET deleted_at=UTC_TIMESTAMP(6), updated_at=UTC_TIMESTAMP(6) WHERE id=?', [$attachment]);
            (new TaskEvents($this->db))->audit($task, $actor, 'file.delete', ['attachment_id' => $attachment, 'file_name' => $file['file_name']]);
            $result = $this->tasks->detail($actor, $firm, $id);
            $this->db->commit();

            return $result;
        } finally {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
        }
    }

    public function download(array $actor, array $firm, string $id, string $attachment): never
    {
        $task = $this->tasks->detail($actor, $firm, $id);
        if (!$task) {
            throw new RequestProblem(404, ['detail' => 'Not found.']);
        }
        $this->requireWork($task);
        $file = $this->find($id, $attachment);
        if ($file['deleted_at'] || !preg_match('~\Atask_attachments/\d{4}/\d{2}/[a-f0-9]{32}\.[a-z0-9]+\z~', $file['file'])) {
            throw new RequestProblem(404, ['detail' => 'Not found.']);
        }
        $root = $this->folder();
        $path = realpath($root.'/'.$file['file']);
        if (!$path || !str_starts_with($path, $root.'/') || !is_file($path) || !is_readable($path)) {
            throw new RequestProblem(404, ['detail' => 'The file is missing in storage. Ask an admin to check the server.']);
        }
        header('Content-Type: '.$file['mime']);
        header('Content-Disposition: attachment; filename="download"; filename*=UTF-8\'\''.rawurlencode($file['file_name']));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        header('Content-Length: '.filesize($path));
        session_write_close();
        readfile($path);
        exit;
    }

    private function folder(): string
    {
        if (!is_dir($this->directory) && !mkdir($this->directory, 0700, true) && !is_dir($this->directory)) {
            throw new RequestProblem(500, ['detail' => 'Could not open private storage.']);
        }
        $root = realpath($this->directory);
        $public = realpath(dirname(__DIR__).'/public');
        $documentRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? dirname(__DIR__).'/public');
        if (!$root || !$public || $root === $public || str_starts_with($root, $public.'/')
            || $documentRoot && ($root === $documentRoot || str_starts_with($root, $documentRoot.'/'))) {
            throw new RequestProblem(500, ['detail' => 'Configure private storage outside the document root.']);
        }

        return $root;
    }

    private function locked(array $actor, array $firm, string $id): array
    {
        Database::query($this->db, 'SELECT id FROM tasks_task WHERE id=? AND firm_id=? FOR UPDATE', [$id, $firm['id']]);
        return $this->tasks->detail($actor, $firm, $id) ?? throw new RequestProblem(404, ['detail' => 'Not found.']);
    }

    private function find(string $task, string $attachment): array
    {
        return Database::query($this->db, 'SELECT * FROM tasks_taskattachment WHERE task_id=? AND id=?', [$task, $attachment])->fetch()
            ?: throw new RequestProblem(404, ['detail' => 'Not found.']);
    }

    private function requireWork(array $task): void
    {
        if (!$task['my_permissions']['can_work']) {
            throw new RequestProblem(403, ['detail' => 'You do not have permission to perform this action.']);
        }
    }

    private function kind(string $data, string $path): ?string
    {
        foreach (['%PDF-' => 'pdf', "\x89PNG\r\n\x1a\n" => 'png', "\xff\xd8\xff" => 'jpeg', "\xd0\xcf\x11\xe0\xa1\xb1\x1a\xe1" => 'ole'] as $signature => $kind) {
            if (str_starts_with($data, $signature)) {
                return $kind;
            }
        }
        if (str_starts_with($data, "PK\x03\x04") || str_starts_with($data, "PK\x05\x06")) {
            $archive = new ZipArchive;
            if ($archive->open($path, ZipArchive::RDONLY) !== true) {
                return null;
            }
            $kind = 'zip';
            if ($archive->locateName('[Content_Types].xml') !== false) {
                for ($i = 0; $i < $archive->numFiles; $i++) {
                    $name = $archive->getNameIndex($i);
                    if (str_starts_with($name, 'xl/')) {
                        $kind = 'xlsx';
                        break;
                    }
                    if (str_starts_with($name, 'word/')) {
                        $kind = 'docx';
                        break;
                    }
                }
            }
            $archive->close();

            return $kind;
        }
        if (str_contains(substr($data, 0, 8192), "\x00") || ! mb_check_encoding($data, 'UTF-8')) {
            return null;
        }

        return json_validate(str_starts_with($data, "\xEF\xBB\xBF") ? substr($data, 3) : $data) ? 'json' : 'text';
    }
}
