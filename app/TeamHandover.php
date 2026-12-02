<?php

declare(strict_types=1);

namespace FirmFlow;

use PDO;

final class TeamHandover
{
    public function __construct(private readonly PDO $db, private readonly string $panKey) {}

    public function run(Team $team, array $actor, array $firm, string $id, array $input): array
    {
        $team->find($id);
        $available = ['assigned', 'leader', 'manager', 'member'];
        $roles = ($input['roles'] ?? null) ?: $available;
        if (!is_array($roles) || !array_is_list($roles) || array_filter($roles, fn ($role) => !in_array($role, $available, true))) {
            throw new RequestProblem(400, ['roles' => 'Roles must be a list of: assigned, leader, manager, member.']);
        }
        $roles = array_values(array_unique($roles));
        $byRole = [];
        foreach ($roles as $role) {
            $condition = $role === 'member' ? 'EXISTS (SELECT 1 FROM tasks_taskmember m WHERE m.task_id=t.id AND m.user_id=? AND m.removed_at IS NULL)'
                : "t.{$role}_user_id=?";
            $byRole[$role] = Database::query($this->db, "SELECT t.id, t.task_number, t.title, t.status, t.due_date
                FROM tasks_task t WHERE t.firm_id=? AND t.status IN ('not_started','in_process','on_hold') AND {$condition}
                ORDER BY t.due_date,t.id", [$firm['id'],$id])->fetchAll();
        }

        if (filter_var($input['preview'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $tasks = [];
            foreach ($byRole as $rows) {
                foreach (array_slice($rows, 0, 50) as $row) {
                    $tasks[$row['id']] = $row;
                }
            }
            usort($tasks, static fn ($row, $other) => [$row['due_date'],$row['id']] <=> [$other['due_date'],$other['id']]);

            return ['counts' => array_map('count', $byRole), 'tasks' => array_slice($tasks, 0, 50)];
        }
        try {
            $target = $team->find(TaskInput::id($input, 'to_user_id'));
        } catch (InvalidFields|RequestProblem) {
            $target = null;
        }
        if (!$target || !$target['is_active'] || $target['id'] === $id) {
            throw new RequestProblem(400, ['to_user_id' => 'Choose another active user to receive the tasks.']);
        }
        try {
            $reason = TaskInput::text($input, 'reason', min: 3);
        } catch (InvalidFields) {
            throw new RequestProblem(400, ['reason' => 'A reason (minimum 3 characters) is required.']);
        }
        $reader = new TaskRead($this->db, $this->panKey);
        $tasks = new TaskActions($this->db, $reader, new TaskStatus($this->db, $reader));
        $moved = array_fill_keys($roles, 0);
        $errors = [];
        foreach ($byRole as $role => $rows) {
            foreach ($rows as $row) {
                try {
                    $tasks->run($role === 'member' ? 'move_member' : 'reassign', $actor, $firm, $row['id'],
                        ['field' => $role, 'new_user_id' => $target['id'], 'to_user_id' => $target['id'], 'reason' => $reason], transferFrom: $id);
                    $moved[$role]++;
                } catch (InvalidFields|RequestProblem $error) {
                    $message = $error instanceof InvalidFields ? ((array) array_values($error->errors)[0])[0] : $error->getMessage();
                    $errors[] = ['task_number' => $row['task_number'], 'role' => $role, 'error' => mb_substr($message, 0, 300)];
                }
            }
        }
        $team->audit($actor, $id, 'user.move_tasks', after: ['to' => $target['full_name'], 'moved' => $moved, 'errors' => count($errors), 'reason' => $reason]);

        return compact('moved','errors');
    }
}
