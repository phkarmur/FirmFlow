<?php

declare(strict_types=1);

namespace FirmFlow;

use PDO;

final class Notifications
{
    public function __construct(private readonly PDO $db) {}

    public function dispatch(string $method, string $suffix, array $actor, ?array $firm, Http $http, string $path): never
    {
        $parameters = [$actor['id'], $actor['firm_id']];
        $owned = 'n.user_id = ? AND n.firm_id = ?';
        if ($method === 'GET' && $suffix === 'unread_count') {
            $count = Database::query($this->db, "SELECT COUNT(*) FROM notifications_notification n WHERE {$owned} AND n.is_read = 0", $parameters)->fetchColumn();
            Http::json(['unread_count' => (int) $count]);
        }
        if ($method === 'POST' && $suffix === 'mark_all_read') {
            Database::query($this->db, "UPDATE notifications_notification n SET is_read = 1, read_at = UTC_TIMESTAMP() WHERE {$owned} AND n.is_read = 0", $parameters);
            Http::json(['message' => 'All notifications marked as read']);
        }
        if (preg_match('~\A([a-f0-9-]{36})/mark_read\z~', $suffix, $matches) && $method === 'POST') {
            $where = $owned.' AND n.id = ?';
            $parameters[] = $matches[1];
            if (!Database::query($this->db, "SELECT 1 FROM notifications_notification n WHERE {$where}", $parameters)->fetchColumn()) {
                Http::json(['detail' => 'Not found.'], 404);
            }
            Database::query($this->db, "UPDATE notifications_notification n SET is_read = 1, read_at = UTC_TIMESTAMP() WHERE {$where}", $parameters);
            Http::json(['message' => 'Marked as read']);
        }
        if ($method !== 'GET') {
            Http::json(['detail' => 'Not found.'], 404);
        }

        $select = 'SELECT n.*, t.task_number, t.status, t.assigned_user_id, t.leader_user_id, t.manager_user_id,
            EXISTS (SELECT 1 FROM tasks_taskmember m WHERE m.task_id = t.id AND m.user_id = n.user_id AND m.removed_at IS NULL) AS member
            FROM notifications_notification n LEFT JOIN tasks_task t ON t.id = n.task_id AND t.firm_id = n.firm_id';
        if ($suffix !== '') {
            $record = Database::query($this->db, "$select WHERE {$owned} AND n.id = ?", [...$parameters, $suffix])->fetch();
            if (!$record) {
                Http::json(['detail' => 'Not found.'], 404);
            }
            Http::json($this->serialize($record, $actor, $firm));
        }
        $count = (int) Database::query($this->db, "SELECT COUNT(*) FROM notifications_notification n WHERE {$owned}", $parameters)->fetchColumn();
        $page = Page::for($count, $http, $path);
        $records = Database::query($this->db, "$select WHERE {$owned} ORDER BY n.created_at DESC, n.id DESC".$page->limit(), $parameters)->fetchAll();
        Http::json($page->result(array_map(fn ($row) => $this->serialize($row, $actor, $firm), $records)));
    }

    private function serialize(array $row, array $actor, ?array $firm): array
    {
        $direct = in_array($actor['id'], [$row['assigned_user_id'], $row['leader_user_id'], $row['manager_user_id']], true) || $row['member'];
        $pool = ($firm['allow_pickup'] ?? false) && $row['assigned_user_id'] === null
            && in_array($row['status'], ['not_started', 'in_process'], true);
        $open = $row['status'] === null ? (bool) $row['link'] : Auth::isAdmin($actor) || ($row['status'] !== 'deleted' && ($direct || $pool));

        return array_intersect_key($row, array_flip(['id', 'kind', 'title', 'body', 'link'])) + [
            'is_read' => (bool) $row['is_read'], 'task' => $row['task_id'], 'task_number' => $row['task_number'] ?? '',
            'can_open' => $open, 'read_at' => $row['read_at'] === null ? null : Auth::iso($row['read_at']),
            'created_at' => Auth::iso($row['created_at']),
        ];
    }
}
