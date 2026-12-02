<?php

declare(strict_types=1);

namespace FirmFlow;

use PDO;

final class AccountPasswordChanges
{
    public const RESET_NOTICE = 'If this e-mail has an active account, a reset link has been sent. Check your inbox (and spam folder).';
    private const INVALID_LINK = 'This reset link is not valid or has expired. Ask for a new link.';

    public function __construct(private readonly PDO $db, private readonly Auth $auth) {}

    public function change(array $actor, array $input): array
    {
        $current = self::string($input, 'current_password');
        $new = self::string($input, 'new_password');
        $this->db->beginTransaction();
        try {
            $user = Database::query($this->db, 'SELECT * FROM accounts_user WHERE id = ? AND is_active = 1 FOR UPDATE', [$actor['id']])->fetch();
            if (!$user || strlen($current) > 16384 || !password_verify($current, $user['password'])) {
                return ['current_password' => 'The current password is not correct.'];
            }
            if ($mismatch = self::mismatch($input, $new)) {
                return $mismatch;
            }
            if ($errors = Passwords::errors($new, $user['email'])) {
                return ['new_password' => $errors];
            }
            if (hash_equals($current, $new)) {
                return ['new_password' => ['The new password must be different from the current password.']];
            }

            $this->save($user, $new, 'auth.password_change', hash('sha256', $_SESSION['login']));
            $this->db->commit();
            session_regenerate_id(true);

            return [];
        } finally {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
        }
    }

    public function requestReset(array $input, string $ip, Http $http): array
    {
        $email = mb_strtolower(trim(self::string($input, 'email')));
        if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['email' => 'Enter a valid e-mail address.'];
        }

        $count = Database::query($this->db, 'SELECT COUNT(*) FROM accounts_auththrottle
            WHERE kind = ? AND `key` = ? AND created_at >= UTC_TIMESTAMP() - INTERVAL 1 HOUR',
            ['reset_request', $email])->fetchColumn();
        if ($count >= 3) {
            return [];
        }
        $this->db->exec('DELETE FROM accounts_auththrottle WHERE created_at < UTC_TIMESTAMP() - INTERVAL 1 DAY');
        Database::insert($this->db, 'accounts_auththrottle', [
            'kind' => 'reset_request', 'key' => $email, 'ip' => $ip, 'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
        $token = bin2hex(random_bytes(32));
        $this->db->beginTransaction();
        try {
            $user = Database::query($this->db, 'SELECT * FROM accounts_user WHERE email = ? AND is_active = 1 FOR UPDATE', [$email])->fetch();
            if (!$user) {
                return [];
            }
            Database::query($this->db, 'DELETE FROM password_reset_tokens WHERE email = ?', [$email]);
            Database::insert($this->db, 'password_reset_tokens', [
                'email' => $email, 'token' => hash('sha256', $token), 'created_at' => gmdate('Y-m-d H:i:s'),
            ]);
            if ($user['firm_id'] !== null) {
                $this->auth->audit($user, 'auth.password_reset_request');
            }
            $this->db->commit();
        } finally {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
        }

        $from = $http->config['from_email'];
        if (filter_var($from, FILTER_VALIDATE_EMAIL)) {
            $query = http_build_query(['uid' => rtrim(base64_encode($user['id']), '='), 'token' => $token]);
            $link = rtrim($http->config['app_url'], '/').$http->url('/reset-password').'?'.$query;
            $message = "Hello {$user['full_name']},\n\nUse this one-time link within 60 minutes to reset your password:\n\n{$link}\n";
            if (!mail($user['email'], 'FirmFlow: reset your password', $message, ['From' => $from])) {
                error_log('FirmFlow password reset email could not be delivered by the host.');
            }
        }

        return [];
    }

    public function confirmReset(array $input): array
    {
        $uid = base64_decode(strtr(self::string($input, 'uid'), '-_', '+/'), true);
        $token = self::string($input, 'token');
        if (!is_string($uid) || !preg_match('/\A[a-f0-9-]{36}\z/', $uid) || !preg_match('/\A[a-f0-9]{64}\z/', $token)) {
            return ['error' => self::INVALID_LINK];
        }

        $this->db->beginTransaction();
        try {
            $user = Database::query($this->db, 'SELECT * FROM accounts_user WHERE id = ? AND is_active = 1 FOR UPDATE', [$uid])->fetch();
            $stored = $user ? Database::query($this->db, 'SELECT token FROM password_reset_tokens
                WHERE email = ? AND created_at >= UTC_TIMESTAMP() - INTERVAL 60 MINUTE FOR UPDATE', [$user['email']])->fetchColumn() : false;
            if ($stored === false || !hash_equals($stored, hash('sha256', $token))) {
                return ['error' => self::INVALID_LINK];
            }
            $new = self::string($input, 'new_password');
            if ($mismatch = self::mismatch($input, $new)) {
                return $mismatch;
            }
            if ($errors = Passwords::errors($new, $user['email'])) {
                return ['new_password' => $errors];
            }

            $this->save($user, $new, 'auth.password_reset');
            Database::query($this->db, 'DELETE FROM accounts_auththrottle WHERE kind = ? AND `key` = ?', ['login_fail', $user['email']]);
            $this->db->commit();

            return [];
        } finally {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
        }
    }

    private function save(array $user, #[\SensitiveParameter] string $password, string $action, string $keep = ''): void
    {
        Database::query($this->db, 'UPDATE accounts_user
            SET password = ?, must_change_password = 0, updated_at = UTC_TIMESTAMP() WHERE id = ?',
            [password_hash($password, PASSWORD_ARGON2ID), $user['id']]);
        Database::query($this->db, 'DELETE FROM password_reset_tokens WHERE email = ?', [$user['email']]);
        Database::query($this->db, 'DELETE FROM account_sessions WHERE user_id = ? AND token_hash <> ?', [$user['id'], $keep]);
        if ($user['firm_id'] !== null) {
            $this->auth->audit($user, $action);
        }
    }

    /** The HTML forms send a repeat field; API clients may omit it, so it is checked only when present. */
    private static function mismatch(array $input, #[\SensitiveParameter] string $new): array
    {
        if (!array_key_exists('password_confirmation', $input)) {
            return [];
        }

        return hash_equals($new, self::string($input, 'password_confirmation')) ? [] : ['new_password' => ['The new passwords do not match.']];
    }

    private static function string(array $data, string $field): string
    {
        return is_string($data[$field] ?? null) ? $data[$field] : '';
    }
}
