<?php

declare(strict_types=1);

namespace FirmFlow;

use PDO;

final class TaskStatus
{
    public const TRANSITIONS = [
        'not_started' => ['in_process', 'on_hold', 'completed', 'deleted'],
        'in_process' => ['on_hold', 'completed', 'deleted'],
        'on_hold' => ['in_process', 'deleted'],
        'completed' => ['in_process', 'deleted'],
        'deleted' => [],
    ];

    /** Preset reasons offered in the hold dialog (board and task detail), as in the original app. */
    public const HOLD_PRESETS = [
        'Awaiting Client Bank Statement',
        'Awaiting OTP / DSC from Client',
        'Portal Downtime (ITD / GSTN / MCA)',
        'Awaiting Signed Balance Sheet / Audit Report',
        'Awaiting Tax Challan Payment Confirmation',
        'Under Partner / Peer Review',
    ];

    /** Preset notes offered when resolving an issue. */
    public const RESOLVE_PRESETS = [
        'Received required documents from client on email',
        'Reconciled and matched with portal records',
        'Challan payment verified on portal',
        'Client shared OTP / DSC token',
    ];

    public function __construct(private readonly PDO $db, private readonly TaskRead $tasks) {}

    public function change(array $actor, array $firm, string $id, array $input, bool $delete, bool $automatic = false): array
    {
        $status = $delete ? 'deleted' : ($input['status'] ?? null);
        $reason = $input['reason'] ?? '';
        $hold = $input['on_hold_reason'] ?? '';
        if (!is_string($status) || !array_key_exists($status, self::TRANSITIONS)) {
            throw new InvalidFields(['status' => 'Choose a valid task status.']);
        }
        foreach (['reason' => $reason, 'on_hold_reason' => $hold] as $field => $value) {
            if (!is_string($value) || strlen($value) > 65535) {
                throw new InvalidFields([$field => 'Enter a valid reason.']);
            }
        }
        $reason = trim($reason);
        $hold = trim($hold);
        $version = $input['version'] ?? null;
        if ($version !== null && (!is_scalar($version) || !filter_var($version, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]))) {
            throw new InvalidFields(['version' => 'Enter a valid task version.']);
        }

        $ownsTransaction = !$this->db->inTransaction();
        if ($ownsTransaction) {
            $this->db->beginTransaction();
        }
        try {
            Database::query($this->db, 'SELECT id FROM tasks_task WHERE id = ? AND firm_id = ? FOR UPDATE', [$id, $firm['id']]);
            $task = $this->tasks->detail($actor, $firm, $id);
            if (!$task) {
                return [404, ['detail' => 'Not found.']];
            }
            if ($delete && !$task['my_permissions']['is_admin']) {
                return [403, ['error' => 'Only Admin or Superadmin can delete tasks.']];
            }
            if ($delete && $reason === '') {
                return [400, ['error' => 'A delete reason is required.']];
            }
            if ($version !== null && $task['version'] !== (int) $version) {
                return [409, ['error' => 'Conflict: Someone else has updated this task. Please refresh before saving changes.']];
            }
            $old = $task['status'];
            if ($old === $status) {
                return [200, $delete ? ['message' => 'Task deleted successfully.'] : $task];
            }
            if (!in_array($status, self::TRANSITIONS[$old], true)) {
                throw new InvalidFields(['status' => "Cannot move a task from \"{$old}\" to \"{$status}\"."]);
            }
            $permission = match (true) {
                $status === 'deleted' => 'can_delete',
                $old === 'completed' => 'can_reopen',
                $status === 'completed' => 'can_complete',
                default => 'can_change_status',
            };
            if (!$automatic && !$task['my_permissions'][$permission]) {
                return [403, ['detail' => 'You do not have permission to change the task status.']];
            }
            if ($status === 'on_hold' && $hold === '') {
                throw new InvalidFields(['on_hold_reason' => 'Reason is required when placing a task on hold.']);
            }
            if ($status === 'deleted' && $reason === '') {
                throw new InvalidFields(['reason' => 'A reason is required to delete a task.']);
            }
            if ($old === 'completed' && $status !== 'deleted' && !$automatic && mb_strlen($reason) < 3) {
                throw new InvalidFields(['reason' => 'Enter a reason of at least 3 characters to reopen this task.']);
            }
            if ($status === 'completed') {
                $this->requireCompletable($id, $task);
            }

            $stamp = Database::timestamp();
            $update = [
                'status' => $status, 'version' => $task['version'] + 1, 'updated_at' => $stamp,
                'on_hold_reason' => $status === 'on_hold' ? $hold : '',
            ];
            if ($status === 'completed') {
                $update += ['completed_at' => $stamp, 'completed_by_id' => $actor['id']];
            } elseif ($old === 'completed' && $status === 'in_process') {
                $update += ['completed_at' => null, 'completed_by_id' => null];
            }
            if ($status === 'deleted') {
                $update += ['deleted_at' => $stamp, 'deleted_by_id' => $actor['id'], 'delete_reason' => $reason];
            }
            $set = implode(', ', array_map(static fn (string $field) => '`'.$field.'` = ?', array_keys($update)));
            Database::query($this->db, 'UPDATE tasks_task SET '.$set.' WHERE id = ? AND firm_id = ?',
                [...array_values($update), $id, $firm['id']]);
            $cause = $reason !== '' ? $reason : $hold;
            Database::insert($this->db, 'tasks_taskstatuslog', [
                'id' => Database::uuid(), 'created_at' => $stamp, 'updated_at' => $stamp, 'task_id' => $id,
                'old_status' => $old, 'new_status' => $status, 'changed_by_id' => $actor['id'], 'changed_at' => $stamp,
                'reason' => $cause,
            ]);
            $events = new TaskEvents($this->db);
            $events->audit($task, $actor, 'task.status_change', ['status' => $old], ['status' => $status, 'reason' => $cause]);
            if ($status === 'completed') {
                $creator = Database::query($this->db, 'SELECT created_by_id FROM tasks_task WHERE id = ?', [$id])->fetchColumn();
                $events->notify($task, $actor, 'task_completed', [$task['leader_user'], $task['manager_user'], $creator],
                    "{$actor['full_name']} completed {$task['task_number']}");
            } elseif ($status === 'deleted') {
                $events->notify($task, $actor, 'task_deleted', [$task['assigned_user'], $task['leader_user'], $task['manager_user'], ...array_column($task['members'], 'user')],
                    "{$task['task_number']} was deleted", "{$task['title']}\nReason: {$cause}");
            }

            if ($ownsTransaction) {
                $this->db->commit();
            }

            return [200, $delete ? ['message' => 'Task deleted successfully.'] : $this->tasks->detail($actor, $firm, $id)];
        } finally {
            if ($ownsTransaction && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
        }
    }

    private function requireCompletable(string $id, array $task): void
    {
        $blockers = [];
        foreach ($task['todos'] as $todo) {
            if ($todo['is_mandatory'] && !$todo['is_done']) {
                $blockers[] = "Mandatory to-do open: '{$todo['text']}'";
            }
        }
        $issues = Database::query($this->db, "SELECT l.name FROM tasks_taskissue i
            JOIN services_pendingissuelabel l ON l.id = i.label_id WHERE i.task_id = ? AND i.status = 'open' AND l.blocks_completion = 1", [$id])->fetchAll(PDO::FETCH_COLUMN);
        foreach ($issues as $issue) {
            $blockers[] = "Open blocking issue: '{$issue}'";
        }
        foreach ($task['milestones'] as $milestone) {
            if ($milestone['status'] === 'pending') {
                $blockers[] = "Milestone not done: '{$milestone['milestone_name']}'";
            }
        }
        if ($blockers) {
            throw new InvalidFields(['completion_blocked' => $blockers]);
        }
    }
}
