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

    public static function isMariaDb(PDO $db): bool
    {
        return stripos((string) $db->getAttribute(PDO::ATTR_SERVER_VERSION), 'mariadb') !== false;
    }

    /**
     * The schema files are written for MySQL 8. MariaDB has no utf8mb4_0900_as_cs, so the
     * same case- and accent-sensitive Unicode ordering is taken from its own collation
     * (10.10 and later), or from utf8mb4_bin on older servers.
     */
    public static function ddl(PDO $db, string $statement): string
    {
        static $collations = [];
        if (!self::isMariaDb($db)) {
            return $statement;
        }
        $collations[spl_object_id($db)] ??= $db->query("SHOW COLLATION LIKE 'utf8mb4_uca1400_as_cs'")->fetch() !== false
            ? 'utf8mb4_uca1400_as_cs' : 'utf8mb4_bin';

        // MariaDB refuses an indexed generated column that returns a CHAR column as it is,
        // because trailing-space padding depends on sql_mode. RTRIM gives the same UUID.
        $statement = preg_replace('/\bthen (`\w+`) else NULL end\)\) VIRTUAL/', 'then rtrim($1) else NULL end)) VIRTUAL', $statement);

        return str_replace('utf8mb4_0900_as_cs', $collations[spl_object_id($db)], $statement);
    }

    /** Lock only the rows of one joined table where the server can; MariaDB locks every joined row. */
    public static function lockRows(PDO $db, string $alias): string
    {
        return self::isMariaDb($db) ? ' FOR UPDATE' : ' FOR UPDATE OF '.$alias;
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
