<?php

declare(strict_types=1);

namespace FirmFlow;

use PDO;

final class TaskEvents
{
    public function __construct(private readonly PDO $db) {}

    public function insert(string $table, array $fields): string
    {
        $id = Database::uuid();
        $stamp = Database::timestamp();
        Database::insert($this->db, $table, ['id' => $id, 'created_at' => $stamp, 'updated_at' => $stamp] + $fields);

        return $id;
    }

    public function audit(array $task, array $actor, string $action, ?array $before = null, ?array $after = null): void
    {
        Database::insert($this->db, 'common_auditlog', [
            'id' => Database::uuid(), 'firm_id' => $actor['firm_id'], 'actor_user_id' => $actor['id'],
            'action' => $action, 'actor_type' => $actor['id'] === null ? 'system' : 'user', 'entity_type' => 'Task', 'entity_id' => $task['id'],
            'old_value' => $before === null ? null : json_encode($before, JSON_THROW_ON_ERROR),
            'new_value' => $after === null ? null : json_encode($after, JSON_THROW_ON_ERROR),
            'ip' => $_SERVER['REMOTE_ADDR'] ?? null, 'user_agent' => mb_substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500),
            'created_at' => Database::timestamp(),
        ]);
    }

    public function assignment(array $task, array $actor, string $field, ?string $from, ?string $to, string $reason = '', string $trigger = 'manual'): void
    {
        $this->insert('tasks_taskassignmentlog', [
            'task_id' => $task['id'], 'field' => $field, 'old_user_id' => $from, 'new_user_id' => $to,
            'changed_by_id' => $actor['id'], 'changed_at' => Database::timestamp(),
            'reason' => $reason, 'trigger' => $trigger,
        ]);
    }

    public function notify(array $task, array $actor, string $kind, array $recipients, string $title, ?string $body = null): void
    {
        foreach (array_unique(array_filter($recipients)) as $recipient) {
            if ($recipient === $actor['id']) {
                continue;
            }
            $preference = Database::query($this->db, 'SELECT p.in_app_enabled, p.email_enabled
                FROM accounts_user u LEFT JOIN notifications_notificationpreference p ON p.user_id = u.id
                WHERE u.firm_id = ? AND u.id = ? AND u.is_active = 1', [$actor['firm_id'], $recipient])->fetch();
            if ($preference === false || !($preference['in_app_enabled'] ?? true) && !($preference['email_enabled'] ?? true)) {
                continue;
            }
            $this->insert('notifications_notification', [
                'firm_id' => $actor['firm_id'], 'user_id' => $recipient, 'task_id' => $task['id'],
                'kind' => $kind, 'body' => $body ?? $task['title'], 'title' => mb_substr($title, 0, 255),
                'channels_sent' => json_encode(array_filter([
                    'in_app' => ($preference['in_app_enabled'] ?? true) ? true : null,
                    'email' => ($preference['email_enabled'] ?? true) ? 'pending' : null,
                ]), JSON_THROW_ON_ERROR),
                'link' => '/tasks?taskId='.$task['id'],
            ]);
        }
    }
}
