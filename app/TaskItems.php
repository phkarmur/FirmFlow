<?php

declare(strict_types=1);

namespace FirmFlow;

use PDO;

final class TaskItems
{
    private const QUERIES = [
        'comments' => ["SELECT x.id, x.body, x.mentions, x.is_internal, x.task_id AS task, x.user_id AS user,
            COALESCE(u.full_name, '') AS user_name, x.created_at, x.edited_at FROM tasks_taskcomment x
            LEFT JOIN accounts_user u ON u.id = x.user_id", 'x.created_at DESC, x.id'],
        'issues' => ["SELECT x.id, x.detail, x.status, x.resolution_note, x.task_id AS task, x.label_id AS label,
            l.name AS label_name, l.is_client_side, l.blocks_completion, x.raised_by_id AS raised_by,
            COALESCE(r.full_name, '') AS raised_by_name, x.raised_at, x.due_date, x.resolved_by_id AS resolved_by,
            COALESCE(u.full_name, '') AS resolved_by_name, x.resolved_at FROM tasks_taskissue x
            JOIN services_pendingissuelabel l ON l.id = x.label_id LEFT JOIN accounts_user r ON r.id = x.raised_by_id
            LEFT JOIN accounts_user u ON u.id = x.resolved_by_id", "x.status = 'open' DESC, x.created_at DESC, x.id"],
        'attachments' => ["SELECT x.id, x.file_name, x.mime, x.size_bytes, x.sha256, x.is_client_visible, x.task_id AS task,
            x.uploaded_by_id AS uploaded_by, COALESCE(u.full_name, '') AS uploaded_by_name, x.created_at
            FROM tasks_taskattachment x LEFT JOIN accounts_user u ON u.id = x.uploaded_by_id", 'x.created_at DESC, x.id'],
        'time_logs' => ["SELECT x.id, x.minutes, x.is_billable, x.note, x.task_id AS task, x.user_id AS user,
            COALESCE(u.full_name, '') AS user_name, x.work_date, x.created_at FROM tasks_tasktimelog x
            LEFT JOIN accounts_user u ON u.id = x.user_id", 'x.work_date DESC, x.created_at DESC, x.id'],
    ];

    public function __construct(private readonly PDO $db) {}

    public function rows(string $type, string $task, array $actor, ?string $id = null): array
    {
        [$sql, $order] = self::QUERIES[$type];
        $bind = [$task];
        $sql .= ' WHERE x.task_id = ?';
        if ($id !== null) {
            $sql .= ' AND x.id = ?';
            $bind[] = $id;
        }
        if ($type === 'attachments') {
            $sql .= ' AND x.deleted_at IS NULL';
        }

        return array_map(fn (array $row) => self::serialize($type, $row, $actor),
            Database::query($this->db, $sql.' ORDER BY '.$order, $bind)->fetchAll());
    }

    public static function canEditTime(array $row, array $actor): bool
    {
        return Auth::isAdmin($actor) || ($row['user'] === $actor['id'] && strtotime($row['created_at']) > time() - 86400);
    }

    public static function serialize(string $type, array $row, array $actor): array
    {
        if ($type === 'time_logs') {
            $row['can_edit'] = self::canEditTime($row, $actor);
        } elseif ($type === 'attachments') {
            $row['download_url'] = "/api/v1/tasks/{$row['task']}/attachments/{$row['id']}/download/";
        } elseif ($type === 'comments') {
            $row['mentions'] = json_decode($row['mentions'], true, flags: JSON_THROW_ON_ERROR);
        }
        foreach (['created_at', 'edited_at', 'raised_at', 'resolved_at'] as $stamp) {
            if (isset($row[$stamp])) {
                $row[$stamp] = Auth::iso($row[$stamp]);
            }
        }
        foreach (['is_client_visible', 'is_internal', 'is_billable', 'is_client_side', 'blocks_completion'] as $flag) {
            if (isset($row[$flag])) {
                $row[$flag] = (bool) $row[$flag];
            }
        }

        return $row;
    }
}
