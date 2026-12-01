<?php

namespace App\Services;

use App\Models\Task;
use App\Models\TaskAttachment;
use App\Models\User;
use App\Policies\TaskPolicy;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;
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

    public function __construct(private readonly TaskWorkflow $workflow, private readonly TaskPolicy $policy) {}

    public function upload(Task $task, User $actor, ?UploadedFile $upload, bool $confirmed, Request $request): TaskAttachment
    {
        $path = null;
        try {
            return DB::transaction(function () use ($task, $actor, $upload, $confirmed, $request, &$path): TaskAttachment {
                $task = $this->workflow->lock($task);
                abort_unless($this->policy->work($task, $actor), 403);
                $this->workflow->requireLive($task, 'attach files');
                if (! $upload || ! $upload->isValid()) {
                    throw ValidationException::withMessages(['file' => 'Choose a file.']);
                }
                $name = mb_substr(trim(preg_replace('/[\r\n"\\\\\/\x00]+/', '_', $upload->getClientOriginalName()) ?? ''), 0, 200) ?: 'file';
                $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                $type = self::TYPES[$ext] ?? null;
                $limit = $task->firm->max_upload_mb ?: 25;
                if (! $type || ! $upload->getSize() || $upload->getSize() > $limit * 1024 * 1024) {
                    throw ValidationException::withMessages(['file' => match (true) {
                        ! $type => 'File type .'.($ext ?: '?').' is not allowed. Allowed: '.implode(', ', array_keys(self::TYPES)).'.',
                        ! $upload->getSize() => 'The file is empty.',
                        default => "File is larger than {$limit} MB.",
                    }]);
                }

                $data = $upload->getContent();
                if ($this->kind($data, $upload->getPathname()) !== $type[0]) {
                    throw ValidationException::withMessages(['file' => "The file content is not a real .{$ext} file."]);
                }
                $sha = hash('sha256', $data);
                $duplicate = $task->attachments()->where('sha256', $sha)->whereNull('deleted_at')->first();
                if ($duplicate && ! $confirmed) {
                    throw new HttpResponseException(response()->json([
                        'duplicate' => 'True', 'existing_file_name' => $duplicate->file_name,
                        'error' => "The same file is already attached as \"{$duplicate->file_name}\". Upload again to keep both.",
                    ], 409));
                }
                $key = str_replace('-', '', (string) Str::uuid());
                $path = now()->format('task_attachments/Y/m/').$key.'.'.$ext;
                abort_unless(Storage::disk('local')->put($path, $data), 500, 'Could not save attachment.');
                $row = $task->attachments()->create([
                    'uploaded_by_id' => $actor->id, 'file_name' => $name, 'mime' => $type[1], 'size_bytes' => strlen($data),
                    'storage_key' => $key, 'file' => $path, 'sha256' => $sha,
                ])->refresh();
                $this->workflow->auditTask($task, 'file.upload', $actor, $request, new: ['attachment_id' => $row->id, 'file_name' => $name, 'size' => $row->size_bytes]);

                return $row;
            });
        } catch (Throwable $exception) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }

            throw $exception;
        }
    }

    public function delete(Task $task, User $actor, string $id, Request $request): Task
    {
        return DB::transaction(function () use ($task, $actor, $id, $request): Task {
            $task = $this->workflow->lock($task);
            $file = $task->attachments()->findOrFail($id);
            abort_unless($this->policy->admin($task, $actor) || ($file->uploaded_by_id === $actor->id && $this->policy->work($task, $actor)), 403);
            if ($file->deleted_at) {
                throw ValidationException::withMessages(['attachment' => 'Already removed.']);
            }
            $file->update(['deleted_at' => now()]);
            $this->workflow->auditTask($task, 'file.delete', $actor, $request, old: ['attachment_id' => $file->id, 'file_name' => $file->file_name]);

            return $task;
        });
    }

    public function download(Task $task, User $actor, string $id): StreamedResponse
    {
        abort_unless($this->policy->work($task, $actor), 403);
        $file = $task->attachments()->whereNull('deleted_at')->findOrFail($id);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($file->file), 404, 'The file is missing in storage. Ask an admin to check the server.');

        return $disk->download($file->file, $file->file_name, [
            'Content-Type' => $file->mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]);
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
