<?php

declare(strict_types=1);

namespace FirmFlow;

use PDO;

final class Profile
{
    public function __construct(private readonly PDO $db) {}

    public function read(array $actor): array
    {
        $fields = array_intersect_key($actor, array_flip(['id', 'email', 'full_name', 'phone', 'designation', 'system_role']));
        $preferences = Database::query($this->db, 'SELECT email_enabled, digest_enabled
            FROM notifications_notificationpreference WHERE user_id = ?', [$actor['id']])->fetch();

        return $fields + [
            'notifications' => array_map(static fn ($value) => (bool) $value, $preferences ?: [
                'email_enabled' => true, 'digest_enabled' => true,
            ]),
        ];
    }

    public function update(array $actor, array $input): array
    {
        $name = $input['full_name'] ?? null;
        if ($name !== null && (!is_scalar($name) || trim((string) $name) === '')) {
            throw new \InvalidArgumentException('Name is required.');
        }
        $phone = $input['phone'] ?? null;
        $this->db->beginTransaction();
        try {
            Database::query($this->db, 'UPDATE accounts_user SET full_name = COALESCE(?, full_name),
                phone = COALESCE(?, phone), updated_at = UTC_TIMESTAMP() WHERE id = ?', [
                $name === null ? null : mb_substr(trim((string) $name), 0, 150),
                !array_key_exists('phone', $input) ? null : (is_scalar($phone) ? mb_substr(trim((string) $phone), 0, 20) : ''),
                $actor['id'],
            ]);

            $preferences = $input['notifications'] ?? null;
            if (is_array($preferences)) {
                $email = isset($preferences['email_enabled']) ? (int) (bool) $preferences['email_enabled'] : null;
                $digest = isset($preferences['digest_enabled']) ? (int) (bool) $preferences['digest_enabled'] : null;
                Database::query($this->db, 'INSERT INTO notifications_notificationpreference
                    (id, user_id, email_enabled, digest_enabled, created_at, updated_at)
                    VALUES (?, ?, COALESCE(?, 1), COALESCE(?, 1), UTC_TIMESTAMP(), UTC_TIMESTAMP())
                    ON DUPLICATE KEY UPDATE email_enabled = COALESCE(?, email_enabled),
                    digest_enabled = COALESCE(?, digest_enabled), updated_at = UTC_TIMESTAMP()',
                    [Database::uuid(), $actor['id'], $email, $digest, $email, $digest]);
            }

            $current = Database::query($this->db, 'SELECT * FROM accounts_user WHERE id = ?', [$actor['id']])->fetch();
            $profile = $this->read($current);
            $this->db->commit();

            return $profile;
        } finally {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
        }
    }
}
