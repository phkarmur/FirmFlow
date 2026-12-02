<?php

declare(strict_types=1);

namespace FirmFlow;

use PDO;

final class TaskBulk
{
    public function __construct(private readonly PDO $db, private readonly TaskActions $actions, private readonly TaskStatus $status) {}

    public function apply(array $actor, array $firm, array $input): array
    {
        $ids = $input['ids'] ?? null;
        if (!is_array($ids) || !array_is_list($ids) || count($ids) < 1 || count($ids) > 500) {
            throw new InvalidFields(['ids' => 'Select between 1 and 500 tasks.']);
        }
        $ids = array_unique(array_map(static fn ($id) => TaskInput::id(['ids' => $id], 'ids'), $ids));
        $action = $input['action'] ?? null;
        if (!in_array($action, ['assign', 'priority', 'due_date', 'delete'], true)) {
            throw new InvalidFields(['action' => 'Choose an available bulk action.']);
        }
        $reason = TaskInput::text($input, 'reason', min: $action === 'priority' ? 0 : 3);
        $value = match ($action) {
            'assign' => TaskInput::id($input, 'value', false),
            'due_date' => TaskInput::date($input, 'value'),
            'priority' => in_array($input['value'] ?? null, ['normal', 'high'], true)
                ? $input['value'] : throw new InvalidFields(['value' => 'Choose Normal or High.']),
            'delete' => null,
        };
        if ($action === 'assign' && $value && !Database::query($this->db,
            'SELECT 1 FROM accounts_user WHERE firm_id=? AND id=? AND is_active=1', [$firm['id'], $value])->fetchColumn()) {
            throw new InvalidFields(['value' => 'Choose an active user in this firm.']);
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $tasks = Database::query($this->db, "SELECT id, task_number FROM tasks_task WHERE firm_id=? AND id IN ({$placeholders})",
            [$firm['id'], ...$ids])->fetchAll();
        $done = 0;
        $errors = [];
        foreach ($tasks as $task) {
            $id = $task['id'];
            try {
                match ($action) {
                    'assign' => $this->actions->run('reassign', $actor, $firm, $id, ['new_user_id' => $value, 'reason' => $reason], bulk: true),
                    'delete' => $this->status->change($actor, $firm, $id, ['reason' => $reason], true),
                    default => $this->actions->run('edit', $actor, $firm, $id, [$action => $value], bulk: true),
                };
                $done++;
            } catch (InvalidFields | RequestProblem $error) {
                $message = $error instanceof InvalidFields ? array_values($error->errors)[0]
                    : ($error->body['detail'] ?? $error->body['error'] ?? $error->getMessage());
                $errors[] = ['task_number' => $task['task_number'], 'error' => mb_substr($message, 0, 300)];
            }
        }

        return ['done' => $done, 'errors' => $errors];
    }

    public function shift(array $actor, array $firm, array $input): array
    {
        $type = TaskInput::id($input, 'task_type_id');
        $period = TaskInput::id($input, 'period_id', false);
        $date = TaskInput::date($input, 'new_due_date');
        $reason = TaskInput::text($input + ['reason' => 'Statutory extension'], 'reason');
        if (!Database::query($this->db, 'SELECT 1 FROM services_tasktype t JOIN services_service s ON s.id=t.service_id
            JOIN services_servicecategory c ON c.id=s.category_id WHERE c.firm_id=? AND t.id=?', [$firm['id'], $type])->fetchColumn()) {
            throw new InvalidFields(['task_type_id' => 'Task type not found in this firm.']);
        }
        $events = new TaskEvents($this->db);
        $this->db->beginTransaction();
        try {
            $where = $period === null ? '' : ' AND period_id=?';
            $bind = $period === null ? [$firm['id'], $type] : [$firm['id'], $type, $period];
            $tasks = Database::query($this->db, "SELECT id, due_date FROM tasks_task WHERE firm_id=? AND task_type_id=?
                AND status IN ('not_started', 'in_process', 'on_hold'){$where} ORDER BY id FOR UPDATE", $bind)->fetchAll();
            foreach ($tasks as $task) {
                Database::query($this->db, "UPDATE tasks_task SET due_date=?, due_date_source='manual',
                    version=version+1, updated_at=UTC_TIMESTAMP(6) WHERE id=?", [$date, $task['id']]);
                $events->audit($task, $actor, 'task.bulk_shift_due_date', ['due_date' => $task['due_date']], ['due_date' => $date, 'reason' => $reason]);
            }
            $this->db->commit();
        } finally {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
        }
        $count = count($tasks);

        return ['message' => "Shifted due date for {$count} tasks to {$date}.", 'count' => $count];
    }
}
