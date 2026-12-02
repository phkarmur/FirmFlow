<?php

declare(strict_types=1);

namespace FirmFlow;

use DateTimeImmutable;
use DateTimeZone;
use PDO;

/** Input parsing and audit helpers shared by the DSC and document registers. */
final class RegisterSupport
{
    public const UUID = '/\A[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}\z/';

    public static function text(array $input, string $key, int $max, array &$errors, bool $required = false, string $label = 'This field'): string
    {
        $value = $input[$key] ?? '';
        if ($value === null) {
            $value = '';
        }
        if (!is_scalar($value)) {
            $errors[$key] = $label.' must be text.';
            return '';
        }
        $value = trim((string) $value);
        if ($required && $value === '') {
            $errors[$key] = $label.' is required.';
        } elseif (mb_strlen($value) > $max) {
            $errors[$key] = $label." must be at most {$max} characters.";
        }

        return $value;
    }

    public static function choice(array $input, string $key, array $allowed, array &$errors, ?string $default = null, string $label = 'This field'): string
    {
        $value = $input[$key] ?? $default;
        if (!is_string($value) || !array_key_exists($value, $allowed)) {
            $errors[$key] = $label.' must be one of: '.implode(', ', array_values($allowed)).'.';
            return (string) $default;
        }

        return $value;
    }

    public static function date(array $input, string $key, array &$errors, bool $required = false, string $label = 'Date'): ?string
    {
        $value = $input[$key] ?? null;
        if ($value === null || $value === '') {
            if ($required) {
                $errors[$key] = $label.' is required.';
            }
            return null;
        }
        if (!is_string($value) || !self::isDate($value)) {
            $errors[$key] = $label.' must be a valid date (YYYY-MM-DD).';
            return null;
        }

        return $value;
    }

    public static function isDate(string $value): bool
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $parsed !== false && $parsed->format('Y-m-d') === $value;
    }

    public static function bool(array $input, string $key, bool $default): bool
    {
        if (!array_key_exists($key, $input)) {
            return $default;
        }

        return filter_var($input[$key], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $default;
    }

    public static function uuid(mixed $value): ?string
    {
        return is_string($value) && preg_match(self::UUID, $value) ? $value : null;
    }

    /** Firm-local "Y-m-d\TH:i" (datetime-local) to a UTC timestamp; defaults to now. Rejects future times. */
    public static function moment(array $input, string $key, array $firm, array &$errors): string
    {
        $zone = new DateTimeZone($firm['timezone']);
        $now = new DateTimeImmutable('now', $zone);
        $value = $input[$key] ?? '';
        if ($value === '' || $value === null) {
            return $now->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');
        }
        $parsed = is_string($value)
            ? (DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value, $zone) ?: DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s', $value, $zone))
            : false;
        if ($parsed === false) {
            $errors[$key] = 'Enter a valid date and time.';
            return $now->format('Y-m-d H:i:s');
        }
        if ($parsed > $now->modify('+5 minutes')) {
            $errors[$key] = 'The date and time cannot be in the future.';
        }

        return $parsed->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');
    }

    /** Lower-cased LIKE pattern escaped with "!"; pair with LOWER(column) LIKE ? ESCAPE '!' (the collation is case-sensitive). */
    public static function like(string $value): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($value)).'%';
    }

    /** Active staff of the firm, for pickers. */
    public static function staff(PDO $db, string $firmId): array
    {
        return Database::query($db, 'SELECT id, full_name FROM accounts_user WHERE firm_id = ? AND is_active = 1 ORDER BY full_name',
            [$firmId])->fetchAll();
    }

    /** Clients of the firm for pickers: active ones plus any explicitly kept ids. */
    public static function clients(PDO $db, string $firmId, array $keep = []): array
    {
        $keep = array_values(array_filter($keep));
        $extra = $keep ? ' OR id IN ('.implode(',', array_fill(0, count($keep), '?')).')' : '';

        return Database::query($db, "SELECT id, name, is_active FROM clients_client WHERE firm_id = ? AND (is_active = 1{$extra}) ORDER BY name",
            [$firmId, ...$keep])->fetchAll();
    }

    public static function firmUser(PDO $db, string $firmId, ?string $id): ?array
    {
        if ($id === null) {
            return null;
        }

        return Database::query($db, 'SELECT id, full_name FROM accounts_user WHERE firm_id = ? AND id = ? AND is_active = 1',
            [$firmId, $id])->fetch() ?: null;
    }

    public static function audit(PDO $db, array $actor, string $firmId, string $action, string $type, string $id, ?array $before = null, ?array $after = null): void
    {
        Database::insert($db, 'common_auditlog', [
            'id' => Database::uuid(), 'firm_id' => $firmId, 'actor_user_id' => $actor['id'], 'actor_type' => 'user',
            'action' => $action, 'entity_type' => $type, 'entity_id' => $id,
            'old_value' => $before === null ? null : json_encode($before, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'new_value' => $after === null ? null : json_encode($after, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'ip' => $_SERVER['REMOTE_ADDR'] ?? null, 'user_agent' => mb_substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500),
            'created_at' => Database::timestamp(),
        ]);
    }

    public static function today(array $firm): DateTimeImmutable
    {
        return new DateTimeImmutable('today', new DateTimeZone($firm['timezone']));
    }
}
