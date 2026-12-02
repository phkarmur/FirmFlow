<?php

declare(strict_types=1);

namespace FirmFlow;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOException;

final class Team
{
    public const LABELS = ['superadmin' => 'Superadmin', 'admin' => 'Admin / Partner', 'staff' => 'Staff'];

    public function __construct(private readonly PDO $db, private readonly array $firm) {}

    public static function manage(array $actor, ?array $target = null, ?string $role = null): bool
    {
        return Auth::isAdmin($actor) && $actor['firm_id'] !== null
            && (!$target || $actor['firm_id'] === $target['firm_id'])
            && (Auth::isSuperadmin($actor) || ((!$target || !Auth::isSuperadmin($target)) && $role !== 'superadmin'
                && ($actor['id'] !== ($target['id'] ?? null) || $role === null || $role === $actor['system_role'])));
    }

    public function find(string $id, bool $lock = false): array
    {
        return Database::query($this->db, 'SELECT * FROM accounts_user WHERE firm_id=? AND id=?'.($lock ? ' FOR UPDATE' : ''),
            [$this->firm['id'], $id])->fetch() ?: throw new RequestProblem(404, ['detail' => 'Not found.']);
    }

    public function directory(Http $http, string $path, bool $ui, array $filters = []): array
    {
        $sql = 'FROM accounts_user WHERE firm_id=?';
        $params = [$this->firm['id']];
        if ($ui) {
            $search = is_string($filters['search'] ?? null) ? mb_substr(trim($filters['search']),0,254) : '';
            if ($search !== '') {
                $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($search)).'%';
                $sql .= " AND (LOWER(full_name) LIKE ? ESCAPE '!' OR LOWER(email) LIKE ? ESCAPE '!' OR LOWER(designation) LIKE ? ESCAPE '!')";
                array_push($params, $like, $like, $like);
            }
            $role = $filters['role'] ?? null;
            if (is_string($role) && isset(self::LABELS[$role])) {
                $sql .= ' AND system_role=?';
                $params[] = $role;
            }
        }
        $count = (int) Database::query($this->db, 'SELECT COUNT(*) '.$sql, $params)->fetchColumn();
        $page = Page::for($count, $http, $path);
        $rows = Database::query($this->db, 'SELECT * '.$sql.($ui ? ' ORDER BY full_name, id' : ' ORDER BY id').$page->limit(), $params)->fetchAll();
        $auth = new Auth($this->db);

        return $page->result(array_map(fn (array $row) => ($ui ? ['is_superuser' => (bool) $row['is_superuser'], 'firm_id' => $row['firm_id']] : []) + $auth->userResource($row), $rows));
    }

    public function save(array $actor, ?string $id, array $input): array
    {
        $this->db->beginTransaction();
        try {
            Database::query($this->db, 'SELECT id FROM accounts_firm WHERE id=? FOR UPDATE', [$this->firm['id']]);
            $target = $id ? $this->find($id, true) : null;
            $values = $this->attributes($input, $target);
            if (!self::manage($actor, $target, $values['system_role'] ?? null)) {
                throw new RequestProblem(403, ['detail' => 'Only a Superadmin can create, edit or promote a Superadmin.']);
            }
            $creating = !$target;
            $stamp = gmdate('Y-m-d H:i:s');
            if ($creating) {
                $branches = $this->branches($input);
                $password = $input['password'] ?? '';
                if (!is_string($password)) {
                    throw new InvalidFields(['password' => 'Enter a valid password.']);
                }
                if ($password !== '' && ($errors = Passwords::errors($password, $values['email']))) {
                    throw new InvalidFields(['password' => $errors]);
                }
                $id = Database::uuid();
                $this->write('INSERT', $id, $stamp, $values + ['firm_id' => $this->firm['id'],
                    'password' => $password ? password_hash($password, PASSWORD_ARGON2ID) : '!'.bin2hex(random_bytes(20))]);
                foreach ($branches as [$branch, $default]) {
                    Database::insert($this->db, 'accounts_userbranch', ['id' => Database::uuid(), 'user_id' => $id,
                        'branch_id' => $branch, 'is_default' => (int) $default, 'created_at' => $stamp, 'updated_at' => $stamp]);
                }
            } else {
                $active = $values['is_active'] ?? $target['is_active'];
                $role = $values['system_role'] ?? $target['system_role'];
                if ($target['system_role'] === 'superadmin' && (!$active || $role !== 'superadmin')
                    && !Database::query($this->db, "SELECT id FROM accounts_user WHERE firm_id=? AND id<>? AND system_role='superadmin' AND is_active=1 LIMIT 1",
                        [$this->firm['id'], $id])->fetchColumn()) {
                    throw new InvalidFields(['error' => 'Cannot deactivate or demote the last active Superadmin.']);
                }
                if (!$active && $actor['id'] === $id) {
                    throw new InvalidFields(['error' => 'You cannot deactivate your own account.']);
                }
                if ($target['is_active'] && !$active) {
                    $count = Database::query($this->db, "SELECT COUNT(*) FROM tasks_task WHERE firm_id=? AND assigned_user_id=?
                        AND status IN ('not_started','in_process','on_hold')", [$this->firm['id'], $id])->fetchColumn();
                    if ($count) {
                        throw new InvalidFields(['error' => "User has {$count} open assigned tasks. Please re-assign them before deactivating.", 'open_assigned_tasks' => (string) $count]);
                    }
                    $values['left_on'] = (new DateTimeImmutable('today', new DateTimeZone($this->firm['timezone'])))->format('Y-m-d');
                    $this->revoke($target);
                }
                if ($values) {
                    $this->write('UPDATE', $id, $stamp, $values);
                }
            }

            $saved = $this->find($id);
            $after = $creating ? ['email' => $saved['email'], 'full_name' => $saved['full_name'], 'role' => $saved['system_role']]
                : ['email' => $saved['email']] + $this->snapshot($saved);
            $this->audit($actor, $id, $creating ? 'user.create' : 'user.update', $target ? $this->snapshot($target) : null, $after);
            $resource = (new Auth($this->db))->userResource($saved);
            $this->db->commit();

            return $creating ? array_intersect_key($resource, array_flip(['id','email','full_name','phone','designation','system_role','hourly_cost','can_create_tasks','joined_on'])) : $resource;
        } finally {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
        }
    }

    private function write(string $method, string $id, string $stamp, array $values): void
    {
        try {
            if ($method === 'INSERT') {
                Database::insert($this->db, 'accounts_user', ['id' => $id, 'created_at' => $stamp, 'updated_at' => $stamp] + $values);
            } else {
                $set = implode(', ', array_map(static fn (string $field) => '`'.$field.'`=?', array_keys($values)));
                Database::query($this->db, "UPDATE accounts_user SET {$set},updated_at=? WHERE id=? AND firm_id=?",
                    [...array_values($values), $stamp, $id, $this->firm['id']]);
            }
        } catch (PDOException $error) {
            if ((int) ($error->errorInfo[1] ?? 0) === 1062 && str_contains($error->getMessage(), 'email')) {
                throw new InvalidFields(['email' => 'A user with this email already exists.']);
            }
            throw $error;
        }
    }

    private function branches(array $input): array
    {
        $incoming = $input['branch_ids'] ?? [];
        if (!is_array($incoming)) {
            throw new InvalidFields(['branch_ids' => 'Choose branches belonging to this firm.']);
        }
        $ids = array_unique(array_map(static fn ($id) => TaskInput::id(['branch_ids' => $id], 'branch_ids'), $incoming));
        $available = Database::query($this->db, 'SELECT id FROM accounts_branch WHERE firm_id=? ORDER BY is_default DESC,id', [$this->firm['id']])->fetchAll(PDO::FETCH_COLUMN);
        if (array_diff($ids, $available)) {
            throw new InvalidFields(['branch_ids' => 'One or more branches do not belong to this firm.']);
        }

        return $ids ? array_map(static fn ($id) => [$id, false], $ids) : ($available ? [[$available[0], true]] : []);
    }

    private function attributes(array $input, ?array $target): array
    {
        $values = [];
        if (!$target || array_key_exists('full_name', $input)) {
            $values['full_name'] = TaskInput::text($input, 'full_name', 150, 1);
        }
        if (!$target || array_key_exists('email', $input)) {
            $email = mb_strtolower(TaskInput::text($input, 'email', 254, 1));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new InvalidFields(['email' => 'Enter a valid email address.']);
            }
            if (Database::query($this->db, 'SELECT id FROM accounts_user WHERE LOWER(email)=? AND id<>? LIMIT 1', [$email, $target['id'] ?? ''])->fetchColumn()) {
                throw new InvalidFields(['email' => $target ? 'A user with this email already exists.' : 'user with this email already exists.']);
            }
            $values['email'] = $email;
        }
        foreach (['phone' => 20, 'designation' => 100] as $field => $max) {
            if (array_key_exists($field, $input)) {
                $values[$field] = TaskInput::text($input, $field, $max);
            }
        }
        if (array_key_exists('system_role', $input)) {
            $role = $input['system_role'];
            if (!is_string($role) || !isset(self::LABELS[$role])) {
                throw new InvalidFields(['system_role' => 'Choose a system role.']);
            }
            $values['system_role'] = $role;
        }
        if (array_key_exists('hourly_cost', $input)) {
            $cost = $input['hourly_cost'];
            if ($cost === null || $cost === '') {
                $values['hourly_cost'] = null;
            } elseif ((is_numeric($cost) && preg_match('/\A-?\d{1,8}(?:\.\d{1,2})?\z/', (string) $cost))) {
                $values['hourly_cost'] = (string) $cost;
            } else {
                throw new InvalidFields(['hourly_cost' => 'Enter a decimal with up to two places.']);
            }
        }
        foreach ($target ? ['joined_on','left_on'] : ['joined_on'] as $field) {
            if (array_key_exists($field, $input)) {
                $values[$field] = TaskInput::date($input, $field, false);
            }
        }
        if ($target && array_key_exists('is_active', $input)) {
            $values['is_active'] = (int) TaskInput::boolean($input, 'is_active');
        }
        if (array_key_exists('can_create_tasks', $input)) {
            $values['can_create_tasks'] = $input['can_create_tasks'] === null ? null : (int) TaskInput::boolean($input, 'can_create_tasks');
        }

        return $values;
    }

    public function temporary(array $actor, string $id): array
    {
        $this->db->beginTransaction();
        try {
            $target = $this->find($id, true);
            if (!self::manage($actor, $target)) {
                throw new RequestProblem(403, ['detail' => 'You do not have permission to perform this action.']);
            }
            if ($actor['id'] === $id || !$target['is_active']) {
                throw new RequestProblem(400, ['error' => $actor['id'] === $id
                    ? 'Use Profile > Change password for your own account.' : 'This user is deactivated.']);
            }

            $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
            $password = implode('-', array_map(fn () => implode('', array_map(
                fn () => $alphabet[random_int(0, strlen($alphabet) - 1)], range(1, 4),
            )), range(1, 3)));
            $this->write('UPDATE', $id, gmdate('Y-m-d H:i:s'), ['password' => password_hash($password, PASSWORD_ARGON2ID), 'must_change_password' => 1]);
            $this->revoke($target);
            Database::query($this->db, "DELETE FROM accounts_auththrottle WHERE kind='login_fail' AND `key`=?", [$target['email']]);
            $this->audit($actor, $id, 'user.temporary_password');
            $this->db->commit();

            return ['temporary_password' => $password, 'message' => "Give this password to {$target['full_name']}. They must change it when they sign in."];
        } finally {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
        }
    }

    private function revoke(array $target): void
    {
        Database::query($this->db, 'DELETE FROM account_sessions WHERE user_id=?', [$target['id']]);
        Database::query($this->db, 'DELETE FROM password_reset_tokens WHERE email=?', [$target['email']]);
    }

    private function snapshot(array $user): array
    {
        return ['role' => $user['system_role'], 'is_active' => (bool) $user['is_active'],
            'can_create_tasks' => $user['can_create_tasks'] === null ? null : (bool) $user['can_create_tasks']];
    }

    public function audit(array $actor, string $target, string $action, ?array $before = null, ?array $after = null): void
    {
        Database::insert($this->db, 'common_auditlog', [
            'id' => Database::uuid(), 'firm_id' => $this->firm['id'], 'actor_user_id' => $actor['id'],
            'entity_type' => 'User', 'entity_id' => $target, 'action' => $action,
            'old_value' => $before === null ? null : json_encode($before, JSON_THROW_ON_ERROR),
            'new_value' => $after === null ? null : json_encode($after, JSON_THROW_ON_ERROR),
            'ip' => $_SERVER['REMOTE_ADDR'] ?? null, 'user_agent' => mb_substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500),
            'created_at' => Database::timestamp(),
        ]);
    }
}
