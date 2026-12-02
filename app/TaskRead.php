<?php

declare(strict_types=1);

namespace FirmFlow;

use DateTimeImmutable;
use DateTimeZone;
use PDO;

final class TaskRead
{
    private const ACTIVE = "t.status IN ('not_started','in_process')";
    private const PENDING = "t.status IN ('not_started','in_process','on_hold')";
    private const MEMBER = 'EXISTS (SELECT 1 FROM tasks_taskmember m WHERE m.task_id = t.id AND m.user_id = ? AND m.removed_at IS NULL)';
    public const RELATED_USER = '(t.assigned_user_id = ? OR t.leader_user_id = ? OR t.manager_user_id = ? OR '.self::MEMBER.')';
    private const BASE = 'FROM tasks_task t JOIN clients_client c ON c.id = t.client_id AND c.firm_id = t.firm_id
        JOIN services_tasktype k ON k.id = t.task_type_id';
    private const RELATIONS = ' LEFT JOIN periods_financialyear y ON y.id = t.fy_id AND y.firm_id = t.firm_id
        LEFT JOIN periods_period p ON p.id = t.period_id AND p.fy_id = y.id
        LEFT JOIN accounts_user a ON a.id = t.assigned_user_id AND a.firm_id = t.firm_id
        LEFT JOIN accounts_user l ON l.id = t.leader_user_id AND l.firm_id = t.firm_id
        LEFT JOIN accounts_user m ON m.id = t.manager_user_id AND m.firm_id = t.firm_id';
    private const FIELDS = "SELECT t.*, c.name AS client_name, c.pan_masked AS client_pan, c.gstin AS client_gstin,
        COALESCE(y.label, '') AS fy_label, y.start_date AS fy_start, y.end_date AS fy_end, COALESCE(p.label, '') AS period_label,
        COALESCE(a.full_name, 'Unassigned') AS assigned_user_name, COALESCE(l.full_name, '') AS leader_user_name,
        COALESCE(m.full_name, '') AS manager_user_name, k.uses_assessment_year,
        EXISTS (SELECT 1 FROM tasks_taskissue i WHERE i.task_id = t.id AND i.status = 'open') AS is_blocked,
        EXISTS (SELECT 1 FROM tasks_taskissue i JOIN services_pendingissuelabel z ON z.id = i.label_id
                WHERE i.task_id = t.id AND i.status = 'open' AND z.is_client_side = 1) AS is_waiting_on_client ";

    public function __construct(private readonly PDO $db, private readonly string $panKey) {}

    public function index(array $actor, array $firm, array $filters, Http $http, string $path, int $defaultSize = 25, bool $export = false): array
    {
        $admin = Auth::isAdmin($actor);
        [$where, $values] = $this->scope($actor, $firm, $admin && filter_var($filters['show_deleted'] ?? false, FILTER_VALIDATE_BOOLEAN));
        $today = new DateTimeImmutable('today', new DateTimeZone($firm['timezone']));
        $tile = is_string($filters['tile'] ?? null) ? $filters['tile'] : '';
        $legacy = $filters['date_filter'] ?? null;
        if (filter_var($filters['unassigned'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $tile = 'unassigned';
        } elseif ($tile === '' && in_array($legacy, ['overdue', 'due_today', 'due_in_7_days', 'with_issues'], true)) {
            $tile = $legacy;
        }
        if ($tile !== '') {
            [$condition, $params] = self::condition($tile, $firm, $today);
            $where .= ' AND '.$condition;
            array_push($values, ...$params);
        }
        foreach (['priority' => 'priority', 'billing_state' => 'billing_state', 'client' => 'client_id', 'fy' => 'fy_id',
            'task_type' => 'task_type_id', 'period' => 'period_id'] as $key => $column) {
            if (is_string($filters[$key] ?? null) && $filters[$key] !== '') {
                $where .= ' AND t.'.$column.' = ?';
                $values[] = $filters[$key];
            }
        }
        if (($filters['assignee'] ?? null) === 'unassigned') {
            $where .= ' AND t.assigned_user_id IS NULL';
        } elseif ($assignee = TaskInput::id($filters, 'assignee', false)) {
            $where .= ' AND t.assigned_user_id = ?';
            $values[] = $assignee;
        }
        if ($assigner = TaskInput::id($filters, 'assigner', false)) {
            $where .= " AND t.assigned_user_id IS NOT NULL AND (
                SELECT CASE WHEN al.new_user_id = t.assigned_user_id THEN al.changed_by_id END
                FROM tasks_taskassignmentlog al
                WHERE al.task_id = t.id AND al.field = 'assigned'
                ORDER BY al.changed_at DESC, al.id DESC LIMIT 1
            ) = ?";
            $values[] = $assigner;
        }
        $role = is_string($filters['role'] ?? null) ? $filters['role'] : '';
        $target = $admin ? TaskInput::id($filters, 'user_id', false) : null;
        if ($role !== '' || $target !== null) {
            $roleSql = match ($role) {
                'assigned', 'leader', 'manager' => "t.{$role}_user_id = ?",
                'member' => self::MEMBER,
                '' => self::RELATED_USER,
                default => throw new InvalidFields(['role' => 'Role must be one of assigned, leader, manager, member.']),
            };
            $where .= ' AND '.$roleSql;
            array_push($values, ...array_fill(0, $role === '' ? 4 : 1, $target ?? $actor['id']));
        }
        if ($service = TaskInput::id($filters, 'service', false)) {
            $where .= ' AND k.service_id = ?';
            $values[] = $service;
        }
        foreach (['due_from' => '>=', 'due_to' => '<='] as $field => $operator) {
            if ($date = TaskInput::date($filters, $field, false)) {
                $where .= ' AND t.due_date '.$operator.' ?';
                $values[] = $date;
            }
        }
        if (is_string($filters['status'] ?? null) && $filters['status'] !== '') {
            $statuses = array_values(array_filter(array_map('trim', explode(',', $filters['status']))));
            $allowed = ['not_started', 'in_process', 'on_hold', 'completed', ...($admin ? ['deleted'] : [])];
            if (array_diff($statuses, $allowed)) {
                throw new InvalidFields(['status' => 'The requested status is invalid or unavailable.']);
            }
            if ($statuses) {
                $where .= ' AND t.status IN ('.implode(', ', array_fill(0, count($statuses), '?')).')';
                array_push($values, ...$statuses);
            }
        }
        $term = is_string($filters['search'] ?? null) ? trim($filters['search']) : '';
        if ($term !== '') {
            $like = '%'.str_replace(['!', '_', '%'], ['!!', '!_', '!%'], mb_strtolower($term)).'%';
            $matches = array_map(static fn (string $column) => "LOWER({$column}) LIKE ? ESCAPE '!'", ['t.task_number', 't.title', 'c.name', 'c.gstin']);
            array_push($values, ...array_fill(0, count($matches), $like));
            if ((new ClientIdentifiers())->isPan($term)) {
                $matches[] = 'c.pan_hash = ?';
                $values[] = (new PanEncryption($this->panKey))->blindIndex($term);
            }
            $where .= ' AND ('.implode(' OR ', $matches).')';
        }
        $page = $export ? null : Page::for(
            (int) Database::query($this->db, 'SELECT COUNT(*) '.self::BASE.' WHERE '.$where, $values)->fetchColumn(),
            $http, $path, $defaultSize
        );
        $order = [];
        foreach (explode(',', is_string($filters['ordering'] ?? null) ? $filters['ordering'] : '') as $sort) {
            $column = ltrim($sort, '-');
            if (in_array($column, ['due_date', 'created_at', 'priority', 'status', 'task_number'], true)) {
                $order[] = 't.'.$column.(str_starts_with($sort, '-') ? ' DESC' : ' ASC');
            }
        }
        $order = implode(', ', [...($order ?: ['t.due_date', 't.created_at DESC']), 't.id']);
        $rows = Database::query($this->db, self::FIELDS.self::BASE.self::RELATIONS." WHERE {$where} ORDER BY {$order}".($page?->limit() ?? ' LIMIT 10000'), $values)->fetchAll();
        $results = array_map(fn (array $row) => $this->base($row, $today->format('Y-m-d')), $rows);

        return $page?->result($results) ?? $results;
    }

    public function detail(array $actor, array $firm, string $id, bool $justCreated = false, bool $view = false): ?array
    {
        [$where, $bind] = $justCreated ? ['t.firm_id = ? AND t.created_by_id = ?', [$firm['id'], $actor['id']]]
            : $this->scope($actor, $firm, Auth::isAdmin($actor));
        $row = Database::query($this->db, self::FIELDS.self::BASE.self::RELATIONS." WHERE {$where} AND t.id = ?", [...$bind, $id])->fetch();
        if (!$row) {
            return null;
        }
        $todos = Database::query($this->db, "SELECT x.id, x.text, x.is_done, x.sort_order, x.is_mandatory, x.source,
            x.task_id AS task, x.done_by_id AS done_by, COALESCE(u.full_name, '') AS done_by_name, x.done_at
            FROM tasks_tasktodo x LEFT JOIN accounts_user u ON u.id = x.done_by_id WHERE task_id = ? ORDER BY x.sort_order, x.id", [$id])->fetchAll();
        foreach ($todos as &$todo) {
            $todo['is_done'] = (bool) $todo['is_done'];
            $todo['is_mandatory'] = (bool) $todo['is_mandatory'];
            $todo['done_at'] = $todo['done_at'] ? Auth::iso($todo['done_at']) : null;
        }
        $milestones = Database::query($this->db, "SELECT x.id, x.status, x.note, x.milestone_id AS milestone, z.name AS milestone_name,
            z.sort_order AS milestone_sort_order, z.is_terminal, z.can_be_completed_by, x.done_by_id AS done_by, COALESCE(u.full_name, '') AS done_by_name, x.done_at
            FROM tasks_taskmilestoneprogress x JOIN services_milestone z ON z.id = x.milestone_id
            LEFT JOIN accounts_user u ON u.id = x.done_by_id WHERE x.task_id = ? ORDER BY z.sort_order, x.id", [$id])->fetchAll();
        foreach ($milestones as &$milestone) {
            if ($view) {
                $milestone['can_be_completed_by'] = json_decode($milestone['can_be_completed_by'], true, flags: JSON_THROW_ON_ERROR);
            } else {
                unset($milestone['can_be_completed_by']);
            }
            $milestone['is_terminal'] = (bool) $milestone['is_terminal'];
            $milestone['done_at'] = $milestone['done_at'] ? Auth::iso($milestone['done_at']) : null;
        }
        $assignment = Database::query($this->db, "SELECT x.id, x.field, x.reason, x.trigger,
            COALESCE(ou.full_name, 'Unassigned') AS old_user_name, COALESCE(nu.full_name, 'Unassigned') AS new_user_name,
            COALESCE(cu.full_name, 'System') AS changed_by_name, x.changed_at
            FROM tasks_taskassignmentlog x LEFT JOIN accounts_user ou ON ou.id = x.old_user_id
            LEFT JOIN accounts_user nu ON nu.id = x.new_user_id LEFT JOIN accounts_user cu ON cu.id = x.changed_by_id
            WHERE x.task_id = ? ORDER BY x.changed_at DESC, x.id", [$id])->fetchAll();
        foreach ($assignment as &$item) {
            $item['changed_at'] = Auth::iso($item['changed_at']);
        }
        $members = Database::query($this->db, 'SELECT x.user_id AS user, u.full_name AS name, x.created_at AS added_at FROM tasks_taskmember x
            JOIN accounts_user u ON u.id = x.user_id AND u.firm_id = ? WHERE x.task_id = ? AND x.removed_at IS NULL ORDER BY x.created_at',
            [$firm['id'], $id])->fetchAll();
        foreach ($members as &$member) {
            $member['added_at'] = Auth::iso($member['added_at']);
        }
        $statusLogs = Database::query($this->db, "SELECT x.id, x.old_status, x.new_status, x.reason,
            COALESCE(u.full_name, 'System') AS changed_by_name, x.changed_at FROM tasks_taskstatuslog x
            LEFT JOIN accounts_user u ON u.id = x.changed_by_id WHERE x.task_id = ? ORDER BY x.changed_at DESC, x.created_at DESC",
            [$id])->fetchAll();
        foreach ($statusLogs as &$statusLog) {
            $statusLog['changed_at'] = Auth::iso($statusLog['changed_at']);
        }
        $ay = '';
        if ($row['uses_assessment_year'] && $row['fy_start']) {
            $ay = sprintf('AY %d-%02d', (int) substr($row['fy_start'], 0, 4) + 1, ((int) substr($row['fy_end'], 0, 4) + 1) % 100);
        }

        $items = new TaskItems($this->db);

        return $this->base($row) + array_intersect_key($row, array_flip(['description', 'due_date_source', 'on_hold_reason', 'client_gstin', 'start_date'])) + [
            'completed_at' => $row['completed_at'] ? Auth::iso($row['completed_at']) : null, 'completed_by' => $row['completed_by_id'],
            'updated_at' => Auth::iso($row['updated_at']), 'milestones' => $milestones, 'todos' => $todos,
            'issues' => $items->rows('issues', $id, $actor), 'comments' => $items->rows('comments', $id, $actor),
            'attachments' => $items->rows('attachments', $id, $actor), 'members' => $members,
            'time_logs' => $items->rows('time_logs', $id, $actor),
            'assignment_logs' => $assignment, 'status_logs' => $statusLogs,
            'my_permissions' => $this->permissions($actor, $firm, $row, $members),
            'uses_assessment_year' => (bool) $row['uses_assessment_year'], 'ay_label' => $ay,
        ];
    }

    private function scope(array $actor, array $firm, bool $showDeleted): array
    {
        $where = 't.firm_id = ?'.($showDeleted ? '' : " AND t.status <> 'deleted'");
        $values = [$firm['id']];
        if (!Auth::isAdmin($actor)) {
            $pool = $firm['allow_pickup'] ? ' OR (t.assigned_user_id IS NULL AND '.self::ACTIVE.')' : '';
            $where .= ' AND ('.self::RELATED_USER.$pool.')';
            array_push($values, ...array_fill(0, 4, $actor['id']));
        }

        return [$where, $values];
    }

    public static function condition(string $tile, array $firm, DateTimeImmutable $today): array
    {
        $day = $today->format('Y-m-d');
        $active = self::ACTIVE;
        $pending = self::PENDING;
        $completed = "t.status = 'completed'";
        $utc = new DateTimeZone('UTC');

        return match ($tile) {
            'pending' => [$pending, []],
            'not_started', 'in_process', 'on_hold', 'completed' => ['t.status = ?', [$tile]],
            'priority_high' => [$pending." AND t.priority = 'high'", []],
            'unassigned' => [$active.' AND t.assigned_user_id IS NULL', []],
            'due_today' => [$pending.' AND t.due_date = ?', [$day]],
            'due_in_7_days' => [$pending.' AND t.due_date > ? AND t.due_date <= ?', [$day, $today->modify('+7 days')->format('Y-m-d')]],
            'overdue' => [$active.' AND t.due_date < ?', [$day]],
            'long_due' => [$pending.' AND t.created_at < ?', [
                $today->modify('-'.($firm['long_due_days'] ?: 30).' days')->setTimezone($utc)->format('Y-m-d H:i:s'),
            ]],
            'with_issues' => [$pending." AND EXISTS (SELECT 1 FROM tasks_taskissue i WHERE i.task_id = t.id AND i.status = 'open')", []],
            'waiting_on_client' => [$pending." AND EXISTS (SELECT 1 FROM tasks_taskissue i JOIN services_pendingissuelabel z ON z.id = i.label_id
                WHERE i.task_id = t.id AND i.status = 'open' AND z.is_client_side = 1)", []],
            'unbilled' => [$completed." AND t.billing_state = 'unbilled'", []],
            'completed_this_month' => [$completed.' AND t.completed_at >= ?', [
                $today->modify('first day of this month')->setTimezone($utc)->format('Y-m-d H:i:s'),
            ]],
            'completed_fy' => [$completed.' AND EXISTS (SELECT 1 FROM periods_financialyear fy WHERE fy.firm_id = t.firm_id
                AND fy.start_date <= ? AND fy.end_date >= ? AND t.completed_at >= fy.start_date
                AND t.completed_at < DATE_ADD(fy.end_date, INTERVAL 1 DAY))', [$day, $day]],
            default => throw new InvalidFields(['tile' => 'Unknown tile "'.$tile.'".']),
        };
    }

    private function base(array $row, ?string $today = null): array
    {
        $keep = ['id', 'task_number', 'title', 'status', 'priority', 'billing_state', 'version', 'client_name',
            'client_pan', 'fy_label', 'period_label', 'assigned_user_name', 'leader_user_name', 'manager_user_name', 'due_date'];
        $data = array_intersect_key($row, array_flip($keep)) + [
            'client' => $row['client_id'], 'task_type' => $row['task_type_id'], 'task_type_name' => $row['task_type_name_snapshot'],
            'fy' => $row['fy_id'], 'period' => $row['period_id'], 'assigned_user' => $row['assigned_user_id'],
            'leader_user' => $row['leader_user_id'], 'manager_user' => $row['manager_user_id'], 'created_at' => Auth::iso($row['created_at']),
        ];
        if ($today === null) {
            return $data;
        }
        $active = in_array($row['status'], ['not_started', 'in_process'], true);

        return $data + [
            'is_overdue' => $active && $row['due_date'] < $today,
            'is_due_today' => ($active || $row['status'] === 'on_hold') && $row['due_date'] === $today,
            'is_blocked' => (bool) $row['is_blocked'], 'is_waiting_on_client' => (bool) $row['is_waiting_on_client'],
        ];
    }

    private function permissions(array $actor, array $firm, array $task, array $members): array
    {
        $direct = [];
        foreach (['assigned', 'leader', 'manager'] as $role) {
            if ($task[$role.'_user_id'] === $actor['id']) {
                $direct[] = $role;
            }
        }
        $roles = $direct;
        if (in_array($actor['id'], array_column($members, 'user'), true)) {
            $roles[] = 'member';
        }
        sort($roles);
        $admin = Auth::isAdmin($actor);
        $edit = $admin || array_intersect($direct, ['leader', 'manager']) !== [];

        return ['roles' => $roles, 'is_admin' => $admin, 'can_work' => $admin || $roles !== [],
            'can_reassign' => $edit, 'can_edit' => $edit, 'can_change_status' => $admin || $direct !== [],
            'can_complete' => $admin || ($firm['staff_can_complete'] && array_intersect($direct, ['assigned', 'leader']) !== []),
            'can_delete' => $admin, 'can_reopen' => $admin,
            'can_pickup' => Auth::mayPickUpTask($firm, ['assigned_user' => $task['assigned_user_id'], 'status' => $task['status']]),
        ];
    }
}
