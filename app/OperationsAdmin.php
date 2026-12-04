<?php

declare(strict_types=1);

namespace FirmFlow;

use PDO;
use PDOException;

final class OperationsAdmin
{
    public const PERMISSIONS = ['view-schedules' => 'View schedules', 'edit-schedules' => 'Change schedules'];

    public function __construct(private readonly PDO $db, private readonly array $config) {}

    public function administrator(array $actor): bool
    {
        return $actor['is_active'] && $actor['is_superuser'] && $actor['is_staff']
            && in_array($actor['id'], $this->config['operations_administrators'], true);
    }

    public function allows(array $actor, string $permission): bool
    {
        if ($this->administrator($actor)) {
            return true;
        }
        if (!$actor['is_active'] || !in_array($actor['id'], $this->config['operations_delegates'], true)) {
            return false;
        }
        $alternative = $permission === 'view-schedules' ? 'edit-schedules' : $permission;

        return (bool) Database::query($this->db, 'SELECT 1 FROM operations_group_members m JOIN operations_groups g ON g.id=m.group_id
            WHERE m.user_id=? AND (JSON_CONTAINS(g.permissions,JSON_QUOTE(?)) OR JSON_CONTAINS(g.permissions,JSON_QUOTE(?))) LIMIT 1',
            [$actor['id'], $permission, $alternative])->fetchColumn();
    }

    public function groups(): array
    {
        $groups = Database::query($this->db, 'SELECT g.*, (SELECT COUNT(*) FROM operations_group_members m WHERE m.group_id=g.id) AS members_count
            FROM operations_groups g ORDER BY name')->fetchAll();
        foreach ($groups as &$group) {
            $group['permissions'] = json_decode($group['permissions'], true, flags: JSON_THROW_ON_ERROR);
        }

        return $groups;
    }

    public function operators(): array
    {
        $delegates = $this->config['operations_delegates'];
        if (!$delegates) {
            return [];
        }
        $in = implode(',', array_fill(0, count($delegates), '?'));

        return Database::query($this->db, "SELECT id, full_name, email FROM accounts_user WHERE is_active=1 AND id IN ({$in})
            ORDER BY full_name", array_values($delegates))->fetchAll();
    }

    public function group(string $id, bool $lock = false): array
    {
        $row = Database::query($this->db, 'SELECT name, permissions FROM operations_groups WHERE id=?'.($lock ? ' FOR UPDATE' : ''), [$id])->fetch();
        if (!$row) {
            throw new RequestProblem(404, ['detail' => 'Not found.']);
        }
        $row['permissions'] = json_decode($row['permissions'], true, flags: JSON_THROW_ON_ERROR);
        $row['members'] = Database::query($this->db, 'SELECT user_id FROM operations_group_members WHERE group_id=? ORDER BY user_id',
            [$id])->fetchAll(PDO::FETCH_COLUMN);

        return $row;
    }

    public function storeGroup(array $actor, ?string $id, array $input): void
    {
        $name = TaskInput::text($input, 'name', 150, 1);
        $permissions = $this->selection($input, 'permissions', array_keys(self::PERMISSIONS));
        $members = $this->selection($input, 'members', $this->config['operations_delegates']);
        $members = array_values(array_intersect(array_column($this->operators(), 'id'), $members));
        $this->db->beginTransaction();
        try {
            $before = $id ? $this->group($id, true) : null;
            $id ??= Database::uuid();
            $encoded = json_encode($permissions, JSON_THROW_ON_ERROR);
            if ($before) {
                Database::query($this->db, 'UPDATE operations_groups SET name=?, permissions=?,updated_at=UTC_TIMESTAMP() WHERE id=?',
                    [$name, $encoded, $id]);
                Database::query($this->db, 'DELETE FROM operations_group_members WHERE group_id=?', [$id]);
            } else {
                $stamp = gmdate('Y-m-d H:i:s');
                Database::insert($this->db, 'operations_groups', [
                    'id' => $id, 'name' => $name, 'permissions' => $encoded, 'created_at' => $stamp, 'updated_at' => $stamp,
                ]);
            }
            foreach ($members as $member) {
                Database::insert($this->db, 'operations_group_members', ['group_id' => $id, 'user_id' => $member]);
            }
            $this->audit($actor, 'operations.group.save', 'OperationsGroup', $id, $before, compact('name', 'permissions', 'members'));
            $this->db->commit();
        } catch (PDOException $failure) {
            if (($failure->errorInfo[1] ?? null) === 1062) {
                throw new InvalidFields(['name' => 'A group with this name already exists.']);
            }
            throw $failure;
        } finally {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
        }
    }

    public function deleteGroup(array $actor, string $id, array $input): void
    {
        if (!TaskInput::boolean($input, 'confirm_delete', false)) {
            throw new InvalidFields(['confirm_delete' => 'Confirm that you want to delete this group.']);
        }
        $this->db->beginTransaction();
        try {
            $before = $this->group($id, true);
            Database::query($this->db, 'DELETE FROM operations_groups WHERE id=?', [$id]);
            $this->audit($actor, 'operations.group.delete', 'OperationsGroup', $id, $before);
            $this->db->commit();
        } finally {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
        }
    }

    public function saveSchedule(array $actor, string $job, array $input, OperationsSchedules $schedules): void
    {
        $rule = $schedules->input($input);
        $this->db->beginTransaction();
        try {
            Database::query($this->db, 'SELECT job FROM operations_job_schedules WHERE job=? FOR UPDATE', [$job]);
            $old = $schedules->policies()[$job];
            $essential = array_diff_key($rule, ['is_enabled' => true]);
            $last = $essential == array_intersect_key($old, $essential) ? $old['last_dispatched_at'] : null;
            Database::query($this->db, 'INSERT INTO operations_job_schedules (job, is_enabled, type, timezone, settings, last_dispatched_at, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())
                ON DUPLICATE KEY UPDATE is_enabled=VALUES(is_enabled), type=VALUES(type), timezone=VALUES(timezone),
                    created_at=COALESCE(operations_job_schedules.created_at,VALUES(created_at)),
                    settings=VALUES(settings), last_dispatched_at=VALUES(last_dispatched_at), updated_at=VALUES(updated_at)',
                [$job, (int) $rule['is_enabled'], $rule['type'], $rule['timezone'], json_encode($rule['settings'], JSON_THROW_ON_ERROR), $last]);
            $this->audit($actor, 'operations.schedule.update', 'OperationsSchedule', $job, array_intersect_key($old, $rule), $rule);
            $this->db->commit();
        } finally {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
        }
    }

    private function selection(array $input, string $name, array $allowed): array
    {
        $values = $input[$name] ?? [];
        if (!is_array($values) || !array_is_list($values)) {
            throw new InvalidFields([$name => 'Choose valid options.']);
        }
        foreach ($values as $value) {
            if (!in_array($value, $allowed, true)) {
                throw new InvalidFields([$name => 'Choose valid options.']);
            }
        }

        return array_values(array_unique($values));
    }

    private function audit(array $actor, string $action, string $type, string $id, ?array $before = null, ?array $after = null): void
    {
        if (!$actor['firm_id']) {
            return;
        }
        Database::insert($this->db, 'common_auditlog', [
            'id' => Database::uuid(), 'firm_id' => $actor['firm_id'], 'actor_user_id' => $actor['id'], 'actor_type' => 'user',
            'action' => $action, 'entity_type' => $type, 'entity_id' => $id,
            'old_value' => $before === null ? null : json_encode($before, JSON_THROW_ON_ERROR),
            'new_value' => $after === null ? null : json_encode($after, JSON_THROW_ON_ERROR),
            'ip' => $_SERVER['REMOTE_ADDR'] ?? null, 'user_agent' => mb_substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500),
            'created_at' => Database::timestamp(),
        ]);
    }
}
