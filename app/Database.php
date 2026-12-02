<?php

declare(strict_types=1);

namespace FirmFlow;

use PDO;

final class Database
{
    public static function connect(array $config): PDO
    {
        $database = $config['database'];
        if (!preg_match('/\A[A-Za-z0-9_]+\z/', $database)) {
            throw new \InvalidArgumentException('Configure a MySQL schema name using letters, digits, and underscores.');
        }

        $address = $config['socket'] !== ''
            ? 'unix_socket='.$config['socket']
            : 'host='.$config['host'].';port='.$config['port'];

        return new PDO('mysql:'.$address.';dbname='.$database.';charset=utf8mb4', $config['user'], $config['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }

    public static function query(PDO $db, string $sql, array $values = []): \PDOStatement
    {
        $statement = $db->prepare($sql);
        $statement->execute($values);

        return $statement;
    }

    /** Table and column names come from application code. Only values are dynamic. */
    public static function insert(PDO $db, string $table, array $record): void
    {
        $columns = implode(', ', array_map(static fn (string $column): string => '`'.$column.'`', array_keys($record)));
        $placeholders = implode(', ', array_fill(0, count($record), '?'));
        self::query($db, "INSERT INTO `{$table}` ({$columns}) VALUES ({$placeholders})", array_values($record));
    }

    public static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    public static function timestamp(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s.u');
    }
}
