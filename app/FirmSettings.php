<?php

declare(strict_types=1);

namespace FirmFlow;

use DateTimeZone;
use PDO;

final class FirmSettings
{
    private const TYPES = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp'];
    private const LOGO = '~\Afirm_logos/[a-f0-9]{32}\.(png|jpg|webp)\z~';

    public function __construct(private readonly PDO $db, private readonly array $firm) {}

    public function resource(): array
    {
        return (new Auth($this->db))->firmResource($this->firm);
    }

    public function update(array $actor, array $input): array
    {
        if (!Auth::isSuperadmin($actor)) {
            throw new RequestProblem(403, ['error' => 'Only the Superadmin can change firm settings.']);
        }
        $data = [];
        foreach (['name','legal_name'] as $field) {
            if (array_key_exists($field, $input)) {
                $data[$field] = TaskInput::text($input, $field, 255, $field === 'name' ? 1 : 0);
            }
        }
        foreach (['fy_start_month'=>12,'long_due_days'=>365,'max_upload_mb'=>50] as $field => $max) {
            if (array_key_exists($field, $input)) {
                $data[$field] = TaskInput::integer($input, $field, 1, $max);
            }
        }
        foreach (['staff_can_create_task','staff_can_complete','allow_pickup'] as $field) {
            if (array_key_exists($field, $input)) {
                $data[$field] = (int) TaskInput::boolean($input, $field);
            }
        }
        foreach (['date_format'=>['DD-MM-YYYY','DD/MM/YYYY','YYYY-MM-DD'],
            'timezone'=>DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC)] as $field => $choices) {
            if (array_key_exists($field, $input)) {
                $value = TaskInput::text($input,$field,50,1);
                if (!in_array($value,$choices,true)) {
                    throw new InvalidFields([$field => 'Choose a valid '.$field.'.']);
                }
                $data[$field] = $value;
            }
        }

        $this->db->beginTransaction();
        try {
            $firm = $this->current(true);
            $auth = new Auth($this->db);
            $before = $auth->firmResource($firm);
            if (isset($data['fy_start_month']) && $data['fy_start_month'] !== $firm['fy_start_month'] && $before['has_tasks']) {
                throw new RequestProblem(400, ['fy_start_month' => 'Financial year start month cannot change after tasks exist.']);
            }
            if ($data) {
                $set = implode(', ', array_map(static fn ($field) => '`'.$field.'`=?', array_keys($data)));
                Database::query($this->db, "UPDATE accounts_firm SET {$set}, updated_at=UTC_TIMESTAMP(6) WHERE id=?",
                    [...array_values($data),$firm['id']]);
            }
            $after = $auth->firmResource($this->current());
            $this->audit($actor, 'firm.settings_update', $before, $after);
            $this->db->commit();

            return $after;
        } finally {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
        }
    }

    public function logo(array $actor, string $root, ?array $upload): array
    {
        if (!Auth::isSuperadmin($actor)) {
            throw new RequestProblem(403, ['detail' => 'You do not have permission to perform this action.']);
        }
        $relative = $details = $newPath = null;
        try {
            if ($upload !== null) {
                $tmp = $upload['tmp_name'] ?? '';
                if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_string($tmp) || !is_uploaded_file($tmp)) {
                    throw new RequestProblem(400, ['logo' => 'Choose an image file.']);
                }
                if (filesize($tmp) > 1024 * 1024) {
                    throw new RequestProblem(400, ['logo' => 'The logo must be 1 MB or smaller.']);
                }
                $image = @getimagesize($tmp);
                $type = self::TYPES[$image[2] ?? 0] ?? null;
                if (!$type) {
                    throw new RequestProblem(400, ['logo' => 'Use a PNG, JPEG or WEBP image.']);
                }
                if ($image[0] > 2000 || $image[1] > 2000) {
                    throw new RequestProblem(400, ['logo' => 'The logo must be at most 2000 x 2000 pixels.']);
                }
                if (function_exists('imagecreatefromstring') && !@imagecreatefromstring(file_get_contents($tmp))) {
                    throw new RequestProblem(400, ['logo' => 'Use a PNG, JPEG or WEBP image.']);
                }
                $relative = 'firm_logos/'.bin2hex(random_bytes(16)).'.'.$type;
                $parent = $root.'/firm_logos';
                if (!is_dir($parent) && !mkdir($parent, 0700, true) && !is_dir($parent)
                    || !move_uploaded_file($tmp,$root.'/'.$relative)) {
                    throw new RequestProblem(500, ['detail' => 'Could not save firm logo.']);
                }
                $newPath = $root.'/'.$relative;
                chmod($newPath,0600);
                $details = ['format' => $type, 'size' => filesize($newPath)];
            }
            $this->db->beginTransaction();
            $firm = $this->current(true);
            $old = $firm['logo'];
            if ($old !== $relative) {
                Database::query($this->db, 'UPDATE accounts_firm SET logo=?,updated_at=UTC_TIMESTAMP(6) WHERE id=?', [$relative,$firm['id']]);
                $this->audit($actor, $relative ? 'firm.logo_update' : 'firm.logo_remove', null, $details);
            }
            $this->db->commit();
            $newPath = null;
            if ($old && $old !== $relative && preg_match(self::LOGO,$old) && is_file($root.'/'.$old)) {
                unlink($root.'/'.$old);
            }

            return (new Auth($this->db))->firmResource($this->current());
        } finally {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            if ($newPath && is_file($newPath)) {
                unlink($newPath);
            }
        }
    }

    public static function serveLogo(string $root, string $path): never
    {
        $relative = substr($path, strlen('/media/'));
        $file = $root.'/'.$relative;
        if (!preg_match(self::LOGO, $relative, $match) || !is_file($file) || !is_readable($file)) {
            Http::fail(404, 'Not found.');
        }
        header('Content-Type: '.match ($match[1]) {
            'png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp',
        });
        header('Cache-Control: public, max-age=86400');
        header('X-Content-Type-Options: nosniff');
        readfile($file);
        exit;
    }

    private function current(bool $lock = false): array
    {
        return Database::query($this->db, 'SELECT * FROM accounts_firm WHERE id=?'.($lock ? ' FOR UPDATE' : ''), [$this->firm['id']])->fetch();
    }

    private function audit(array $actor, string $action, ?array $before, ?array $after): void
    {
        Database::insert($this->db, 'common_auditlog', [
            'id' => Database::uuid(), 'firm_id' => $this->firm['id'], 'actor_user_id' => $actor['id'],
            'entity_type' => 'Firm', 'entity_id' => $this->firm['id'], 'action' => $action,
            'old_value' => $before === null ? null : json_encode($before, JSON_THROW_ON_ERROR),
            'new_value' => $after === null ? null : json_encode($after, JSON_THROW_ON_ERROR),
            'ip' => $_SERVER['REMOTE_ADDR'] ?? null, 'user_agent' => mb_substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500),
            'created_at' => Database::timestamp(),
        ]);
    }
}
