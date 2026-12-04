<?php

declare(strict_types=1);

namespace FirmFlow;

use PDO;

/**
 * Applies database/migrations/*.sql in filename order, once each.
 *
 * schema.sql is the baseline for fresh installs; anything added after it ships as a
 * numbered migration file (e.g. 0001_dsc_register.sql). Each file holds plain
 * statements separated by ";" at line end, like schema.sql.
 */
final class Migrations
{
    private const TABLE = 'ff_schema_migrations';

    public static function directory(): string
    {
        return dirname(__DIR__).'/database/migrations';
    }

    /** @return list<string> names of migrations applied by this call */
    public static function run(PDO $db): array
    {
        $db->exec(Database::ddl($db, 'CREATE TABLE IF NOT EXISTS `'.self::TABLE.'` (
            `name` varchar(191) NOT NULL,
            `applied_at` datetime(6) NOT NULL,
            PRIMARY KEY (`name`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_as_cs'));

        $done = array_flip($db->query('SELECT name FROM `'.self::TABLE.'`')->fetchAll(PDO::FETCH_COLUMN));
        $files = glob(self::directory().'/*.sql') ?: [];
        sort($files, SORT_STRING);
        $applied = [];
        foreach ($files as $file) {
            $name = basename($file);
            if (isset($done[$name])) {
                continue;
            }
            foreach (preg_split('/;\R/', (string) file_get_contents($file)) as $statement) {
                if (trim(preg_replace('/^\s*--.*$/m', '', $statement)) !== '') {
                    $db->exec(Database::ddl($db, $statement));
                }
            }
            Database::query($db, 'INSERT INTO `'.self::TABLE.'` (name, applied_at) VALUES (?, UTC_TIMESTAMP(6))', [$name]);
            $applied[] = $name;
        }

        return $applied;
    }
}
