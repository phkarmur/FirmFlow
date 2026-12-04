<?php

declare(strict_types=1);

namespace FirmFlow;

use DateTimeImmutable;
use PDO;

final class Install
{
    public static function run(PDO $db, string $firm, string $owner, string $email, #[\SensitiveParameter] string $password): string
    {
        $lock = 'firmflow-setup-'.substr(hash('sha256', (string) $db->query('SELECT DATABASE()')->fetchColumn()), 0, 40);
        if ((int) Database::query($db, 'SELECT GET_LOCK(?, 5)', [$lock])->fetchColumn() !== 1) {
            throw new \RuntimeException('Setup is already running.');
        }

        $started = false;
        try {
            if ($db->query('SHOW FULL TABLES')->fetch() !== false) {
                throw new \DomainException('Choose a fresh, empty MySQL database. Setup did not change it.');
            }
            $started = true;

            $catalogPath = dirname(__DIR__).'/data/starter-service-catalog.json';
            $catalog = json_decode(file_get_contents($catalogPath), true, flags: JSON_THROW_ON_ERROR);
            $schema = file_get_contents(dirname(__DIR__).'/database/schema.sql');
            $passwordHash = password_hash($password, PASSWORD_ARGON2ID);
            foreach (preg_split('/;\R/', $schema) as $statement) {
                if (trim($statement) !== '') {
                    $db->exec(Database::ddl($db, $statement));
                }
            }
            Migrations::run($db);

            $db->beginTransaction();
            $stamp = gmdate('Y-m-d H:i:s');
            $firmId = self::insert($db, $stamp, 'accounts_firm', ['name' => $firm]);
            $branch = self::insert($db, $stamp, 'accounts_branch', [
                'firm_id' => $firmId, 'name' => 'Main Branch', 'code' => 'MAIN', 'is_default' => 1,
            ]);
            $user = self::insert($db, $stamp, 'accounts_user', [
                'firm_id' => $firmId, 'full_name' => $owner, 'email' => $email, 'password' => $passwordHash,
                'system_role' => 'superadmin', 'is_staff' => 1, 'is_superuser' => 1,
            ]);
            self::insert($db, $stamp, 'accounts_userbranch', ['user_id' => $user, 'branch_id' => $branch, 'is_default' => 1]);
            (new FinancialCalendar($db))->ensure($firmId, new DateTimeImmutable());
            self::seedCatalog($db, $stamp, $firmId, $catalog);
            $db->commit();

            return $user;
        } catch (\Throwable $error) {
            // The database was empty when setup began, so every table in it now is ours.
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            if ($started) {
                $db->exec('SET FOREIGN_KEY_CHECKS = 0');
                foreach ($db->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM) as [$table]) {
                    $db->exec('DROP TABLE IF EXISTS `'.str_replace('`', '``', $table).'`');
                }
            }
            throw $error;
        } finally {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            $db->exec('SET FOREIGN_KEY_CHECKS = 1');
            Database::query($db, 'SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }

    private static function insert(PDO $db, string $stamp, string $table, array $record): string
    {
        $id = Database::uuid();
        Database::insert($db, $table, ['id' => $id, 'created_at' => $stamp, 'updated_at' => $stamp] + $record);

        return $id;
    }

    private static function seedCatalog(PDO $db, string $stamp, string $firmId, array $catalog): void
    {
        foreach ($catalog['compliance_events'] as $order => [$code, $title, $day, $months, $scope, $description]) {
            self::insert($db, $stamp, 'services_complianceevent', [
                'firm_id' => $firmId, 'code' => $code, 'title' => $title, 'due_day' => $day,
                'due_months' => json_encode($months, JSON_THROW_ON_ERROR), 'scope' => $scope,
                'description' => $description, 'sort_order' => $order,
            ]);
        }
        foreach ($catalog['categories'] as $entry) {
            $category = self::insert($db, $stamp, 'services_servicecategory', [
                'firm_id' => $firmId, 'name' => $entry['category'],
            ]);
            foreach ($entry['services'] as $item) {
                $service = self::insert($db, $stamp, 'services_service', [
                    'category_id' => $category, 'name' => $item['name'],
                ]);
                foreach ($item['task_types'] as $type) {
                    $milestones = $type['milestones'] ?? [];
                    $todos = $type['todos'] ?? [];
                    unset($type['milestones'], $type['todos']);
                    $type['default_due_rule'] = json_encode($type['default_due_rule'] ?? new \stdClass(), JSON_THROW_ON_ERROR);
                    foreach ($type as &$value) {
                        if (is_bool($value)) {
                            $value = (int) $value;
                        }
                    }
                    unset($value);
                    $taskType = self::insert($db, $stamp, 'services_tasktype', ['service_id' => $service] + $type);
                    foreach ($milestones as $order => [$name, $terminal, $labels]) {
                        self::insert($db, $stamp, 'services_milestone', [
                            'task_type_id' => $taskType, 'name' => $name, 'sort_order' => $order + 1, 'is_terminal' => (int) $terminal,
                            'auto_resolve_issue_labels' => json_encode($labels, JSON_THROW_ON_ERROR),
                            'can_be_completed_by' => '["assigned","leader","manager"]',
                        ]);
                    }
                    foreach ($todos as $order => [$text, $mandatory]) {
                        self::insert($db, $stamp, 'services_tasktypetodotemplate', [
                            'task_type_id' => $taskType, 'text' => $text, 'sort_order' => $order + 1,
                            'is_mandatory' => (int) $mandatory,
                        ]);
                    }
                }
            }
        }
        foreach ($catalog['issue_labels'] as [$name, $clientSide, $blocks]) {
            self::insert($db, $stamp, 'services_pendingissuelabel', [
                'firm_id' => $firmId, 'name' => $name, 'is_client_side' => (int) $clientSide, 'blocks_completion' => (int) $blocks,
            ]);
        }
    }
}
