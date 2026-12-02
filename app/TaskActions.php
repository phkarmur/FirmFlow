<?php

declare(strict_types=1);

namespace FirmFlow;

use PDO;

final class TaskActions
{
    private readonly TaskEvents $events;
    private readonly TaskItems $items;

    public function __construct(private readonly PDO $db, private readonly TaskRead $tasks, private readonly TaskStatus $status)
    {
        $this->events = new TaskEvents($db);
        $this->items = new TaskItems($db);
    }

    public function run(string $action, array $actor, array $firm, string $id, array $data, ?string $transferFrom = null, bool $bulk = false): array
    {
        $this->db->beginTransaction();
        try {
            Database::query($this->db, 'SELECT id FROM tasks_task WHERE id = ? AND firm_id = ? FOR UPDATE', [$id, $firm['id']]);
            $task = $this->tasks->detail($actor, $firm, $id);
            if (!$task) {
                throw new RequestProblem(404, ['detail' => 'Not found.']);
            }
            if ($action === 'edit' && !$bulk || isset($data['version']) && in_array($action, ['reassign', 'tick_milestone'], true)) {
                $version = TaskInput::integer($data, 'version', 1);
                if ($version !== $task['version']) {
                    $message = $action === 'edit'
                        ? ['error' => 'Conflict: Someone else has updated this task. Please refresh before saving changes.']
                        : ['detail' => 'Conflict: someone else changed this task. Please refresh and try again.'];
                    throw new RequestProblem(409, $message);
                }
            }
            if ($transferFrom !== null && !in_array($task['status'], ['not_started','in_process','on_hold'], true)) {
                throw new InvalidFields(['status' => 'This task is no longer open.']);
            }
            $result = match ($action) {
                'edit' => $this->edit($task, $actor, $data),
                'pickup', 'reassign' => $this->assign($task, $actor, $firm, $data, $action === 'pickup', $transferFrom, $bulk),
                'toggle_todo' => $this->todo($task, $actor, $firm, $data),
                'tick_milestone' => $this->milestone($task, $actor, $firm, $data),
                'raise_issue', 'resolve_issue' => $this->issue($task, $actor, $firm, $data, $action === 'raise_issue'),
                'add_comment' => $this->comment($task, $actor, $firm, $data),
                'add_member', 'remove_member' => $this->member($task, $actor, $firm, $data, $action === 'add_member'),
                'move_member' => $this->moveMember($task, $actor, $firm, $data, $transferFrom),
                'log_time' => (new TimeLogs($this->db))->create($task, $actor, $firm, $data),
                default => throw new RequestProblem(404, ['detail' => 'Not found.']),
            };
            if ($action === 'log_time') {
                $this->autoStart($task, $actor, $firm, 'Time log added');
            }
            $result ??= [200, $this->tasks->detail($actor, $firm, $id) ?? ['message' => 'Saved. You no longer have access to this task.', 'id' => $id]];
            $this->db->commit();

            return $result;
        } finally {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
        }
    }

    private function edit(array $task, array $actor, array $data): null
    {
        $this->permission($task, 'can_edit', 'Only an Admin, or the leader or manager of this task, can edit it.');
        $this->live($task, 'edit');
        $unknown = array_diff(array_keys($data), ['version', 'title', 'description', 'priority', 'due_date', 'start_date']);
        if ($unknown) {
            throw new InvalidFields(['unknown_fields' => 'These fields cannot be changed here: '.implode(', ', $unknown).'. Use the status, re-assign or billing actions.']);
        }
        $changes = [];
        foreach (array_keys($data) as $field) {
            if ($field === 'version') {
                continue;
            }
            $value = match ($field) {
                'title' => TaskInput::text($data, $field, 255, 1),
                'description' => TaskInput::text($data, $field),
                'priority' => in_array($data[$field], ['normal', 'high'], true)
                    ? $data[$field] : throw new InvalidFields(['priority' => 'Choose Normal or High.']),
                default => TaskInput::date($data, $field, $field === 'due_date'),
            };
            if ($value !== $task[$field]) {
                $changes[$field] = $value;
            }
        }
        if ($changes) {
            $this->update($task['id'], $changes + (isset($changes['due_date']) ? ['due_date_source' => 'manual'] : []));
            $this->events->audit($task, $actor, 'task.edit', array_intersect_key($task, $changes), $changes);
        }

        return null;
    }

    private function assign(array $task, array $actor, array $firm, array $data, bool $pickup, ?string $transferFrom, bool $bulk): null
    {
        if ($pickup) {
            if (!$firm['allow_pickup'] || !in_array($task['status'], ['not_started', 'in_process'], true)
                || ($task['assigned_user'] && $task['assigned_user'] !== $actor['id'])) {
                throw new InvalidFields(['error' => match (true) {
                    !$firm['allow_pickup'] => 'Task pickup is not enabled for this firm.',
                    (bool) $task['assigned_user'] => 'Task is already assigned.',
                    default => 'Only open tasks can be picked up.',
                }]);
            }
            $role = 'assigned';
            $next = $actor;
            $reason = 'Picked up from unassigned pool';
        } else {
            $this->permission($task, 'can_reassign', 'Only an Admin, or the leader or manager of this task, can re-assign it.');
            $this->live($task, 'reassign');
            $role = $data['field'] ?? 'assigned';
            $reason = TaskInput::text($data, 'reason', min: 3);
            if (!in_array($role, ['assigned', 'leader', 'manager'], true)) {
                throw new InvalidFields(['field' => 'Choose the role to reassign.']);
            }
            $id = TaskInput::id($data, 'new_user_id', false);
            $next = $id ? $this->person($firm['id'], $id, 'new_user_id') : null;
            if ($task[$role.'_user'] === $id) {
                throw new InvalidFields(['new_user_id' => 'This user already holds this role on the task.']);
            }
        }
        $key = $role.'_user';
        $previous = $task[$key];
        if ($transferFrom !== null && $previous !== $transferFrom) {
            throw new InvalidFields(['error' => 'The source user no longer holds this role.']);
        }
        $this->update($task['id'], [$key.'_id' => $next['id'] ?? null]);
        $this->events->assignment($task, $actor, $role, $previous, $next['id'] ?? null, $reason,
            $pickup ? 'pickup' : ($bulk || $transferFrom !== null ? 'bulk' : 'manual'));
        if ($pickup) {
            $this->events->audit($task, $actor, 'task.pickup', after: ['assigned_user' => $actor['full_name']]);
            $this->events->notify($task, $actor, 'task_reassigned', [$task['leader_user'], $task['manager_user']],
                "{$actor['full_name']} picked up {$task['task_number']}");
        } else {
            $this->events->audit($task, $actor, 'task.reassign_'.$role,
                ['user' => $previous ? $task[$key.'_name'] : null], ['user' => $next['full_name'] ?? null, 'reason' => $reason]);
            $this->events->notify($task, $actor, $role === 'assigned' ? 'task_reassigned' : 'role_granted',
                [$previous, $next['id'] ?? null, $role === 'leader' ? ($next['id'] ?? null) : $task['leader_user']],
                "Assignment changed for {$task['task_number']}", "{$task['title']}\nReason: {$reason}");
        }

        return null;
    }

    private function todo(array $task, array $actor, array $firm, array $data): null
    {
        $this->permission($task, 'can_work');
        if (in_array($task['status'], ['completed', 'deleted'], true)) {
            throw new InvalidFields(['todo' => "Cannot change to-dos on a {$task['status']} task. Reopen it first."]);
        }
        $id = TaskInput::id($data, 'todo_id');
        $todo = Database::query($this->db, 'SELECT is_done FROM tasks_tasktodo WHERE task_id = ? AND id = ?', [$task['id'], $id])->fetch();
        if (!$todo) {
            throw new RequestProblem(404, ['detail' => 'To-do not found on this task.']);
        }
        $done = !$todo['is_done'];
        $stamp = gmdate('Y-m-d H:i:s');
        Database::query($this->db, 'UPDATE tasks_tasktodo SET is_done = ?, done_at = ?, done_by_id = ?, updated_at = ? WHERE id = ?',
            [(int) $done, $done ? $stamp : null, $done ? $actor['id'] : null, $stamp, $id]);
        $this->update($task['id'], []);
        if ($done) {
            $this->autoStart($task, $actor, $firm, 'First to-do completed');
        }

        return null;
    }

    private function milestone(array $task, array $actor, array $firm, array $data): null
    {
        $id = TaskInput::id($data, 'milestone_id');
        $note = TaskInput::text($data, 'note');
        $item = Database::query($this->db, 'SELECT p.id, p.status, m.name, m.sort_order, m.can_be_completed_by, m.is_terminal,
            m.auto_resolve_issue_labels, t.allow_out_of_order_milestones FROM tasks_taskmilestoneprogress p
            JOIN services_milestone m ON m.id = p.milestone_id JOIN services_tasktype t ON t.id = m.task_type_id
            WHERE p.task_id = ? AND p.milestone_id = ?', [$task['id'], $id])->fetch();
        if (!$item) {
            throw new RequestProblem(404, ['detail' => 'Milestone not found on this task.']);
        }
        $roles = json_decode($item['can_be_completed_by'], true, flags: JSON_THROW_ON_ERROR) ?: ['assigned', 'leader', 'manager'];
        if (!$task['my_permissions']['is_admin'] && !array_intersect($roles, $task['my_permissions']['roles'])) {
            throw new RequestProblem(403, ['detail' => "Your role on this task cannot complete the milestone '{$item['name']}'."]);
        }
        if (in_array($task['status'], ['completed', 'deleted'], true) || $item['status'] === 'done') {
            throw new InvalidFields(['milestone' => $item['status'] === 'done' ? "Milestone '{$item['name']}' is already done."
                : "Cannot change milestones on a {$task['status']} task."]);
        }
        if (!$item['allow_out_of_order_milestones']) {
            $earlier = Database::query($this->db, "SELECT m.name FROM tasks_taskmilestoneprogress p JOIN services_milestone m
                ON m.id = p.milestone_id WHERE p.task_id = ? AND p.status = 'pending' AND m.sort_order < ? ORDER BY m.sort_order LIMIT 1",
                [$task['id'], $item['sort_order']])->fetchColumn();
            if ($earlier !== false) {
                throw new InvalidFields(['milestone' => "Cannot complete '{$item['name']}' while earlier milestone '{$earlier}' is still pending."]);
            }
        }
        Database::query($this->db, "UPDATE tasks_taskmilestoneprogress SET status='done', done_by_id=?, done_at=UTC_TIMESTAMP(6),
            note=?, updated_at=UTC_TIMESTAMP(6) WHERE id=?", [$actor['id'], $note, $item['id']]);
        $this->update($task['id'], []);
        $this->events->notify($task, $actor, 'milestone_done', [$task['assigned_user'], $task['leader_user']],
            "{$actor['full_name']} completed \"{$item['name']}\" on {$task['task_number']}");
        $this->autoStart($task, $actor, $firm, 'First milestone completed');
        $labels = json_decode($item['auto_resolve_issue_labels'], true, flags: JSON_THROW_ON_ERROR);
        if ($labels) {
            $in = implode(', ', array_fill(0, count($labels), '?'));
            Database::query($this->db, "UPDATE tasks_taskissue i JOIN services_pendingissuelabel l ON l.id=i.label_id
                SET i.status='resolved', i.resolved_by_id=?, i.resolved_at=UTC_TIMESTAMP(6), i.updated_at=UTC_TIMESTAMP(6), i.resolution_note=?
                WHERE i.task_id=? AND i.status='open' AND l.name IN ({$in})",
                [$actor['id'], 'Auto-resolved at milestone '.$item['name'], $task['id'], ...$labels]);
        }
        if ($item['is_terminal']) {
            try {
                $this->status->change($actor, $firm, $task['id'], [
                    'status' => 'completed', 'reason' => 'Terminal milestone '.$item['name'].' reached',
                ], false);
            } catch (InvalidFields $error) {
                if (!isset($error->errors['completion_blocked']) && !isset($error->errors['status'])) {
                    throw $error;
                }
            }
        }

        return null;
    }

    private function issue(array $task, array $actor, array $firm, array $data, bool $raise): array
    {
        $this->permission($task, 'can_work');
        if ($raise) {
            $this->live($task, 'raise an issue');
            $label = Database::query($this->db, 'SELECT id, name FROM services_pendingissuelabel WHERE id=? AND firm_id=? AND is_active=1',
                [TaskInput::id($data, 'label_id'), $firm['id']])->fetch();
            if (!$label) {
                throw new InvalidFields(['label_id' => 'Unknown or inactive issue label.']);
            }
            $detail = TaskInput::text($data, 'detail');
            $id = $this->events->insert('tasks_taskissue', ['task_id' => $task['id'], 'label_id' => $label['id'],
                'raised_by_id' => $actor['id'], 'raised_at' => gmdate('Y-m-d H:i:s'), 'detail' => $detail,
                'due_date' => TaskInput::date($data, 'due_date', false), 'resolution_note' => '']);
            $this->events->audit($task, $actor, 'issue.raise', after: ['label' => $label['name']]);
            $this->events->notify($task, $actor, 'issue_raised', [$task['assigned_user'], $task['leader_user'], $task['manager_user']],
                "Issue on {$task['task_number']}: {$label['name']}", $detail ?: $task['title']);
        } else {
            $id = TaskInput::id($data, 'issue_id');
            $issue = $this->items->rows('issues', $task['id'], $actor, $id)[0] ?? null;
            if (!$issue) {
                throw new RequestProblem(404, ['detail' => 'Issue not found on this task.']);
            }
            if ($issue['status'] !== 'open') {
                throw new InvalidFields(['issue_id' => "Issue is already {$issue['status']}."]);
            }
            $note = TaskInput::text($data, 'note');
            Database::query($this->db, "UPDATE tasks_taskissue SET status='resolved', resolved_by_id=?, resolved_at=UTC_TIMESTAMP(6),
                resolution_note=?, updated_at=UTC_TIMESTAMP(6) WHERE id=?", [$actor['id'], $note, $id]);
            $this->events->audit($task, $actor, 'issue.resolve', after: ['label' => $issue['label_name']]);
            $this->events->notify($task, $actor, 'issue_resolved', [$issue['raised_by'], $task['assigned_user']],
                "Issue resolved on {$task['task_number']}: {$issue['label_name']}", $note ?: $task['title']);
        }

        return [$raise ? 201 : 200, $this->items->rows('issues', $task['id'], $actor, $id)[0]];
    }

    private function comment(array $task, array $actor, array $firm, array $data): array
    {
        $this->permission($task, 'can_work');
        $this->live($task, 'comment');
        if (!isset($data['body']) || is_string($data['body']) && trim($data['body']) === '') {
            throw new RequestProblem(400, ['body' => 'Comment body cannot be empty.']);
        }
        $body = TaskInput::text($data, 'body', 10000, 1);
        $mentions = $data['mentions'] ?? [];
        if (!is_array($mentions) || !array_is_list($mentions)) {
            throw new InvalidFields(['mentions' => 'Enter a list of mentions.']);
        }
        preg_match_all('/@([a-zA-Z0-9_.+-]+@[a-zA-Z0-9-]+\.[a-zA-Z0-9-.]+|[a-zA-Z0-9_]+(?:\s+[a-zA-Z0-9_]+)?)/', $body, $matches);
        $people = [];
        $rows = Database::query($this->db, 'SELECT id, full_name, email FROM accounts_user WHERE firm_id=? AND is_active=1', [$firm['id']])->fetchAll();
        $names = array_map(static fn (string $value) => mb_strtolower(trim($value)), $matches[1]);
        foreach ($rows as $person) {
            if (in_array($person['id'], $mentions, true) || in_array(mb_strtolower($person['email']), $names, true)
                || in_array(mb_strtolower($person['full_name']), $names, true)) {
                $people[$person['id']] = $person;
            }
        }
        $id = $this->events->insert('tasks_taskcomment', ['task_id' => $task['id'], 'user_id' => $actor['id'],
            'body' => $body, 'mentions' => json_encode(array_keys($people), JSON_THROW_ON_ERROR), 'is_internal' => (int) TaskInput::boolean($data, 'is_internal')]);
        if ($task['assigned_user'] === $actor['id']) {
            $this->autoStart($task, $actor, $firm, 'Comment posted by assigned user');
        }
        $direct = [$task['assigned_user'], $task['leader_user'], $task['manager_user']];
        foreach ($people as $person) {
            if (!in_array($person['id'], $direct, true)) {
                $this->addMember($task, $actor, $person, true);
            }
            $this->events->notify($task, $actor, 'mentioned', [$person['id']],
                "{$actor['full_name']} mentioned you on {$task['task_number']}", mb_substr($body, 0, 500));
        }
        $this->events->notify($task, $actor, 'comment_posted', array_diff([...$direct, ...array_column($task['members'], 'user')], array_keys($people)),
            "{$actor['full_name']} commented on {$task['task_number']}", mb_substr($body, 0, 500));

        return [201, $this->items->rows('comments', $task['id'], $actor, $id)[0]];
    }

    private function member(array $task, array $actor, array $firm, array $data, bool $add): null
    {
        $this->permission($task, 'can_reassign');
        $id = TaskInput::id($data, 'user_id');
        $person = $this->person($firm['id'], $id, 'user_id', $add);
        if ($add) {
            $this->live($task, 'add a member');
            if (in_array($id, [$task['assigned_user'], $task['leader_user'], $task['manager_user']], true)) {
                throw new InvalidFields(['user_id' => 'This person already has a role on the task.']);
            }
            $this->addMember($task, $actor, $person, false);
        } else {
            $removed = Database::query($this->db, 'UPDATE tasks_taskmember SET removed_at=UTC_TIMESTAMP(6), updated_at=UTC_TIMESTAMP(6)
                WHERE task_id=? AND user_id=? AND removed_at IS NULL', [$task['id'], $id])->rowCount();
            if (!$removed) {
                throw new InvalidFields(['user_id' => 'This person is not a member of the task.']);
            }
            $this->events->assignment($task, $actor, 'member_removed', $id, null);
            $this->events->audit($task, $actor, 'task.member_remove', ['user' => $person['full_name']]);
        }

        return null;
    }

    private function moveMember(array $task, array $actor, array $firm, array $data, ?string $source): null
    {
        $this->permission($task, 'can_reassign');
        if ($source === null) {
            throw new \LogicException('Task handover needs a source member.');
        }
        $target = TaskInput::id($data, 'to_user_id');
        $this->person($firm['id'], $target, 'to_user_id');
        $this->member($task, $actor, $firm, ['user_id' => $source], false);
        if (!in_array($target, [$task['assigned_user'], $task['leader_user'], $task['manager_user'], ...array_column($task['members'], 'user')], true)) {
            $this->member($task, $actor, $firm, ['user_id' => $target], true);
        }

        return null;
    }

    private function addMember(array $task, array $actor, array $person, bool $mention): void
    {
        $id = $person['id'];
        $member = Database::query($this->db, 'SELECT id, removed_at FROM tasks_taskmember WHERE task_id=? AND user_id=?', [$task['id'], $id])->fetch();
        if ($member && !$member['removed_at']) {
            if (!$mention) {
                throw new InvalidFields(['user_id' => 'This person is already a member.']);
            }

            return;
        }
        if ($member) {
            Database::query($this->db, 'UPDATE tasks_taskmember SET removed_at=NULL, added_by_id=?, updated_at=UTC_TIMESTAMP(6) WHERE id=?',
                [$actor['id'], $member['id']]);
        } else {
            $this->events->insert('tasks_taskmember', ['task_id' => $task['id'], 'user_id' => $id, 'added_by_id' => $actor['id']]);
        }
        $this->events->assignment($task, $actor, 'member_added', null, $id, $mention ? 'Auto-added via @mention in comment' : '', $mention ? 'mention' : 'manual');
        $this->events->audit($task, $actor, 'task.member_add', after: ['user' => $person['full_name']]);
        if (!$mention) {
            $this->events->notify($task, $actor, 'role_granted', [$id], "You were added as a member on {$task['task_number']}");
        }
    }

    private function person(string $firm, string $id, string $field, bool $active = true): array
    {
        $row = Database::query($this->db, 'SELECT id, full_name, is_active FROM accounts_user WHERE firm_id=? AND id=?', [$firm, $id])->fetch();
        if (!$row || $active && !$row['is_active']) {
            throw new InvalidFields([$field => $row ? 'User is inactive and cannot be given a task role.' : 'User not found in this firm.']);
        }

        return $row;
    }

    private function permission(array $task, string $permission, string $detail = 'Only people with a role on this task can perform this action.'): void
    {
        if (!$task['my_permissions'][$permission]) {
            throw new RequestProblem(403, ['detail' => $detail]);
        }
    }

    private function live(array $task, string $activity): void
    {
        if ($task['status'] === 'deleted') {
            throw new InvalidFields(['error' => "Cannot {$activity} on a deleted task."]);
        }
    }

    private function update(string $id, array $values): void
    {
        $fields = array_map(static fn (string $field) => '`'.$field.'`=?', array_keys($values));
        $set = implode(', ', [...$fields, 'updated_at=UTC_TIMESTAMP(6)', 'version=version+1']);
        Database::query($this->db, "UPDATE tasks_task SET {$set} WHERE id=?", [...array_values($values), $id]);
    }

    private function autoStart(array $task, array $actor, array $firm, string $reason): void
    {
        if ($task['status'] === 'not_started') {
            $this->status->change($actor, $firm, $task['id'], ['status' => 'in_process', 'reason' => $reason], false, automatic: true);
        }
    }
}
