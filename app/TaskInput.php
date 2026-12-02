<?php

declare(strict_types=1);

namespace FirmFlow;

final class TaskInput
{
    public static function id(array $data, string $key, bool $required = true): ?string
    {
        $value = $data[$key] ?? null;
        if (!$required && ($value === null || $value === '')) {
            return null;
        }
        if (!is_string($value) || !preg_match('/\A[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}\z/i', $value)) {
            throw new InvalidFields([$key => 'Enter a valid selection.']);
        }

        return strtolower($value);
    }

    public static function text(array $data, string $key, int $max = 65535, int $min = 0): string
    {
        $value = $data[$key] ?? '';
        if (!is_string($value) || strlen($value) > 65535 || mb_strlen(trim($value)) > $max || mb_strlen(trim($value)) < $min) {
            throw new InvalidFields([$key => "Enter a valid {$key}."]);
        }

        return trim($value);
    }

    public static function date(array $data, string $key, bool $required = true): ?string
    {
        $value = $data[$key] ?? null;
        if (!$required && ($value === null || $value === '')) {
            return null;
        }
        if (!is_string($value) || !preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $value, $parts)
            || $value < '1000-01-01' || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            throw new InvalidFields([$key => 'Date must be in YYYY-MM-DD format.']);
        }

        return $value;
    }

    public static function integer(array $data, string $key, int $min, int $max = PHP_INT_MAX): int
    {
        $value = $data[$key] ?? null;
        $parsed = is_int($value) || is_string($value) ? filter_var($value, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => $min, 'max_range' => $max],
        ]) : false;
        if ($parsed === false) {
            throw new InvalidFields([$key => 'Enter a whole number in the allowed range.']);
        }

        return $parsed;
    }

    public static function boolean(array $data, string $key, bool $default = true): bool
    {
        if (!array_key_exists($key, $data)) {
            return $default;
        }
        if (!in_array($data[$key], [0, 1, '0', '1', false, true], true)) {
            throw new InvalidFields([$key => 'The field must be true or false.']);
        }

        return (bool) $data[$key];
    }
}
