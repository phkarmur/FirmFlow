<?php

declare(strict_types=1);

namespace FirmFlow;

use DateTimeImmutable;
use DateTimeZone;
use PDO;

final class TimeLogs
{
    private const SELECT = "SELECT x.id, x.minutes, x.is_billable, x.note, x.task_id AS task, x.user_id AS user,
        COALESCE(u.full_name, '') AS user_name, x.work_date, x.created_at ";
    private const SOURCE = 'FROM tasks_tasktimelog x JOIN tasks_task t ON t.id=x.task_id
        LEFT JOIN accounts_user u ON u.id=x.user_id WHERE t.firm_id=?';

    public function __construct(private readonly PDO $db) {}

    public function create(array $task, array $actor, array $firm, array $data): array
    {
        if (!$task['my_permissions']['can_work']) {
            throw new RequestProblem(403, ['detail' => 'Only people with a role on this task can perform this action.']);
        }
        if ($task['status'] === 'deleted') {
            throw new InvalidFields(['error' => 'Cannot log time on a deleted task.']);
        }
        $date = TaskInput::date($data, 'work_date');
        $minutes = TaskInput::integer($data, 'minutes', 1, 1440);
        $billable = TaskInput::boolean($data, 'is_billable');
        $note = TaskInput::text($data, 'note');
        $this->checkDay($actor['id'], $firm, $date, $minutes);
        $id = (new TaskEvents($this->db))->insert('tasks_tasktimelog', [
            'task_id' => $task['id'], 'user_id' => $actor['id'], 'work_date' => $date,
            'minutes' => $minutes, 'is_billable' => (int) $billable, 'note' => $note,
        ]);

        return [201, (new TaskItems($this->db))->rows('time_logs', $task['id'], $actor, $id)[0]];
    }

    public function dispatch(string $path, string $method, array $actor, array $firm, array $input, Http $http): never
    {
        if (!preg_match('~\A/api/v1/tasks/time-logs(?:/([a-f0-9-]{36}))?\z~', $path, $match)) {
            throw new RequestProblem(404, ['detail' => 'Not found.']);
        }
        $id = $match[1] ?? null;
        $source = self::SOURCE;
        $bind = [$firm['id']];
        if (!Auth::isAdmin($actor)) {
            $source .= ' AND x.user_id=?';
            $bind[] = $actor['id'];
        }
        if ($id === null && $method === 'GET') {
            $count = (int) Database::query($this->db, 'SELECT COUNT(*) '.$source, $bind)->fetchColumn();
            $page = Page::for($count, $http, $path);
            $rows = Database::query($this->db, self::SELECT.$source.' ORDER BY x.work_date DESC, x.created_at DESC, x.id'.$page->limit(), $bind)->fetchAll();
            Http::json($page->result(array_map(fn (array $row) => TaskItems::serialize('time_logs', $row, $actor), $rows)));
        }
        if ($id === null || !in_array($method, ['GET', 'PATCH', 'DELETE'], true)) {
            throw new RequestProblem(405, ['detail' => 'Method not allowed.']);
        }
        $sql = self::SELECT.$source.' AND x.id=?';
        $bind[] = $id;
        if ($method === 'GET') {
            $row = Database::query($this->db, $sql, $bind)->fetch();
            if (!$row) {
                throw new RequestProblem(404, ['detail' => 'Not found.']);
            }
            Http::json(TaskItems::serialize('time_logs', $row, $actor));
        }

        $this->db->beginTransaction();
        try {
            $row = Database::query($this->db, $sql, $bind)->fetch();
            if (!$row) {
                throw new RequestProblem(404, ['detail' => 'Not found.']);
            }
            // The user row is the mutex for the daily total across all tasks.
            Database::query($this->db, 'SELECT id FROM accounts_user WHERE id=? FOR UPDATE', [$row['user']]);
            $row = Database::query($this->db, $sql.Database::lockRows($this->db, 'x'), $bind)->fetch();
            if (!$row) {
                throw new RequestProblem(404, ['detail' => 'Not found.']);
            }
            if (!TaskItems::canEditTime($row, $actor)) {
                $action = $method === 'DELETE' ? 'delete' : 'edit';
                throw new RequestProblem(403, ['error' => "Time log {$action} window has expired (1 day). Only an admin can {$action} past entries."]);
            }
            if ($method === 'DELETE') {
                Database::query($this->db, 'DELETE FROM tasks_tasktimelog WHERE id=?', [$id]);
                $this->db->commit();
                http_response_code(204);
                exit;
            }
            $date = array_key_exists('work_date', $input) ? TaskInput::date($input, 'work_date') : $row['work_date'];
            $minutes = array_key_exists('minutes', $input) ? TaskInput::integer($input, 'minutes', 1, 1440) : $row['minutes'];
            $billable = TaskInput::boolean($input, 'is_billable', (bool) $row['is_billable']);
            $note = array_key_exists('note', $input) ? TaskInput::text($input, 'note') : $row['note'];
            $this->checkDay($row['user'], $firm, $date, $minutes, $id, lock: false);
            Database::query($this->db, 'UPDATE tasks_tasktimelog SET work_date=?, minutes=?, is_billable=?, note=?, updated_at=UTC_TIMESTAMP(6) WHERE id=?',
                [$date, $minutes, (int) $billable, $note, $id]);
            $row = array_replace($row, ['work_date' => $date, 'minutes' => $minutes, 'is_billable' => $billable, 'note' => $note]);
            $this->db->commit();
            Http::json(TaskItems::serialize('time_logs', $row, $actor));
        } finally {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
        }
    }

    private function checkDay(string $user, array $firm, string $date, int $minutes, ?string $except = null, bool $lock = true): void
    {
        if ($date > (new DateTimeImmutable('today', new DateTimeZone($firm['timezone'])))->format('Y-m-d')) {
            throw new InvalidFields(['work_date' => 'Cannot log time for a future date.']);
        }
        if ($lock) {
            Database::query($this->db, 'SELECT id FROM accounts_user WHERE id=? FOR UPDATE', [$user]);
        }
        $sql = 'SELECT minutes FROM tasks_tasktimelog WHERE user_id=? AND work_date=?';
        $bind = [$user, $date];
        if ($except !== null) {
            $sql .= ' AND id<>?';
            $bind[] = $except;
        }
        $total = array_sum(Database::query($this->db, $sql.' FOR UPDATE', $bind)->fetchAll(PDO::FETCH_COLUMN));
        if ($total + $minutes > 1440) {
            throw new InvalidFields(['minutes' => 'You already logged '.intdiv($total, 60).'h '.($total % 60)."m on {$date}. A day cannot exceed 24 hours."]);
        }
    }
}
