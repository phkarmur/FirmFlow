<?php

declare(strict_types=1);

namespace FirmFlow;

use PDO;

final class Auth
{
    public function __construct(private readonly PDO $db) {}

    public function actor(): ?array
    {
        $login = $_SESSION['login'] ?? null;
        if (!is_string($login)) {
            return null;
        }

        $actor = Database::query($this->db, 'SELECT u.* FROM account_sessions s
            JOIN accounts_user u ON u.id = s.user_id
            WHERE s.token_hash = ? AND s.expires_at > UTC_TIMESTAMP() AND u.is_active = 1', [hash('sha256', $login)])->fetch();
        if ($actor === false) {
            $this->logout();
            return null;
        }
        return $actor;
    }

    /** @return array{0: int, 1: array, 2: ?array} */
    public function login(array $input, string $ip): array
    {
        $email = is_string($input['email'] ?? null) ? mb_strtolower(trim($input['email'])) : '';
        $password = $input['password'] ?? null;
        $errors = [];
        if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = ['The email field must be a valid email address.'];
        }
        if (!is_string($password) || $password === '' || mb_strlen($password) > 4096) {
            $errors['password'] = ['Enter a valid password.'];
        }
        if ($errors !== []) {
            return [400, $errors, null];
        }

        $failures = Database::query($this->db, '
            SELECT SUM(`key` = ?) as email_count, SUM(ip = ? AND ip <> \'\') as ip_count
            FROM accounts_auththrottle
            WHERE kind = ? AND created_at >= UTC_TIMESTAMP() - INTERVAL 15 MINUTE', [$email, $ip, 'login_fail'])->fetch();
        if ($failures['email_count'] >= 10 || $failures['ip_count'] >= 50) {
            return [429, [
                'error' => 'Too many failed sign-in attempts. Wait 15 minutes and try again, or use "Forgot password".',
                'code' => 'locked',
            ], null];
        }

        $actor = Database::query($this->db, 'SELECT * FROM accounts_user WHERE email = ?', [$email])->fetch();
        if (!password_verify($password, $actor['password'] ?? Passwords::DUMMY_HASH) || $actor === false) {
            $this->db->exec('DELETE FROM accounts_auththrottle WHERE created_at < UTC_TIMESTAMP() - INTERVAL 1 DAY');
            Database::insert($this->db, 'accounts_auththrottle', [
                'kind' => 'login_fail', 'key' => $email, 'ip' => $ip, 'created_at' => gmdate('Y-m-d H:i:s'),
            ]);

            return [400, ['error' => 'Invalid email or password.'], null];
        }
        if (!$actor['is_active']) {
            return [403, ['error' => 'This account has been deactivated. Please contact your firm admin.'], null];
        }

        $this->db->beginTransaction();
        try {
            $locked = Database::query($this->db, 'SELECT * FROM accounts_user WHERE id = ? FOR UPDATE', [$actor['id']])->fetch();
            if (!$locked || !$locked['is_active'] || !hash_equals($locked['password'], $actor['password'])) {
                $this->db->rollBack();
                return [400, ['error' => 'Invalid email or password.'], null];
            }

            $this->removeSession();
            Database::query($this->db, 'UPDATE accounts_user SET last_login = UTC_TIMESTAMP() WHERE id = ?', [$locked['id']]);
            Database::query($this->db, 'DELETE FROM accounts_auththrottle WHERE kind = ? AND `key` = ?', ['login_fail', $email]);
            $this->db->exec('DELETE FROM account_sessions WHERE expires_at <= UTC_TIMESTAMP()');
            $token = bin2hex(random_bytes(32));
            Database::query($this->db, 'INSERT INTO account_sessions (token_hash, user_id, expires_at)
                VALUES (?, ?, UTC_TIMESTAMP() + INTERVAL 12 HOUR)', [hash('sha256', $token), $locked['id']]);
            $this->db->commit();
        } finally {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
        }

        session_regenerate_id(true);
        $_SESSION = ['csrf' => bin2hex(random_bytes(32)), 'login' => $token];
        return [200, [], $locked];
    }

    public function logout(): void
    {
        $this->removeSession();
        session_regenerate_id(true);
        $_SESSION = ['csrf' => bin2hex(random_bytes(32))];
    }

    private function removeSession(): void
    {
        if (is_string($_SESSION['login'] ?? null)) {
            Database::query($this->db, 'DELETE FROM account_sessions WHERE token_hash = ?', [hash('sha256', $_SESSION['login'])]);
        }
    }

    public function logoutOthers(array $actor): int
    {
        $this->db->beginTransaction();
        try {
            $ended = Database::query($this->db, 'DELETE FROM account_sessions
                WHERE user_id = ? AND token_hash <> ? AND expires_at > UTC_TIMESTAMP()',
                [$actor['id'], hash('sha256', $_SESSION['login'])])->rowCount();
            if ($actor['firm_id'] !== null) {
                $this->audit($actor, 'auth.logout_others', ['sessions' => $ended]);
            }
            $this->db->commit();
            return $ended;
        } finally {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
        }
    }

    public function firm(array $actor): ?array
    {
        return Database::query($this->db, 'SELECT * FROM accounts_firm WHERE id = ?', [$actor['firm_id']])->fetch() ?: null;
    }

    public function userResource(array $actor): array
    {
        $branches = Database::query($this->db, 'SELECT b.id, b.name, b.code, ub.is_default FROM accounts_userbranch ub
            JOIN accounts_branch b ON b.id = ub.branch_id AND b.firm_id = ? WHERE ub.user_id = ? ORDER BY b.name',
            [$actor['firm_id'], $actor['id']])->fetchAll();
        foreach ($branches as &$branch) {
            $branch['is_default'] = (bool) $branch['is_default'];
        }
        $fields = array_intersect_key($actor, array_flip([
            'id', 'email', 'full_name', 'phone', 'designation', 'system_role', 'hourly_cost', 'joined_on', 'left_on',
        ]));
        $canCreate = $actor['can_create_tasks'] === null ? null : (bool) $actor['can_create_tasks'];
        $firm = $this->firm($actor);

        return $fields + [
            'is_active' => (bool) $actor['is_active'],
            'created_at' => self::iso($actor['created_at']),
            'branches' => $branches,
            'can_create_tasks' => $canCreate,
            'effective_can_create_tasks' => self::mayCreateTasks($actor, $firm),
            'must_change_password' => (bool) $actor['must_change_password'],
        ];
    }

    public static function mayCreateTasks(array $actor, ?array $firm): bool
    {
        return $firm !== null && (self::isAdmin($actor) || (bool) ($actor['can_create_tasks'] ?? $firm['staff_can_create_task']));
    }

    public static function isSuperadmin(array $actor): bool
    {
        return !empty($actor['is_superuser']) || $actor['system_role'] === 'superadmin';
    }

    public static function isAdmin(array $actor): bool
    {
        return self::isSuperadmin($actor) || $actor['system_role'] === 'admin';
    }

    public static function mayPickUpTask(array $firm, array $task): bool
    {
        return !$task['assigned_user'] && $firm['allow_pickup'] && in_array($task['status'], ['not_started', 'in_process'], true);
    }

    public function firmResource(?array $firm): ?array
    {
        if (!$firm) {
            return null;
        }

        $fields = array_intersect_key($firm, array_flip([
            'id', 'name', 'legal_name', 'fy_start_month', 'timezone', 'date_format', 'long_due_days', 'max_upload_mb',
        ]));
        $logo = $firm['logo'] ? '/media/'.$firm['logo'] : null;
        return $fields + [
            'staff_can_create_task' => (bool) $firm['staff_can_create_task'],
            'staff_can_complete' => (bool) $firm['staff_can_complete'],
            'allow_pickup' => (bool) $firm['allow_pickup'],
            'logo' => $logo,
            'logo_url' => $logo,
            'has_tasks' => (bool) Database::query($this->db, 'SELECT EXISTS(SELECT 1 FROM tasks_task WHERE firm_id = ?)', [$firm['id']])->fetchColumn(),
            'created_at' => self::iso($firm['created_at']),
        ];
    }

    public function audit(array $actor, string $action, ?array $values = null): void
    {
        Database::insert($this->db, 'common_auditlog', [
            'id' => Database::uuid(), 'firm_id' => $actor['firm_id'], 'actor_user_id' => $actor['id'],
            'action' => $action, 'entity_type' => 'User', 'entity_id' => $actor['id'],
            'new_value' => $values === null ? null : json_encode($values, JSON_THROW_ON_ERROR),
            'ip' => $_SERVER['REMOTE_ADDR'] ?? null, 'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? '',
            'created_at' => Database::timestamp(),
        ]);
    }

    public static function iso(string $stamp): string
    {
        return (new \DateTimeImmutable($stamp))->format('Y-m-d\TH:i:s.u\Z');
    }
}
