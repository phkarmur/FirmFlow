<?php

declare(strict_types=1);

namespace FirmFlow;

use DateTimeImmutable;
use DateTimeZone;
use PDO;

final class Periods
{
    private const YEAR_FIELDS = 'id, label, start_date, end_date';
    private const PERIOD_FIELDS = 'p.id, p.kind, p.label, p.sequence, p.fy_id AS fy, p.start_date, p.end_date';

    public function __construct(private readonly PDO $db) {}

    public function dispatch(string $path, array $actor, ?array $firm, Http $http): never
    {
        if (!$firm && !$actor['is_superuser']) {
            Http::json(['detail' => 'You do not have permission to perform this action.'], 403);
        }
        $prefix = '/api/v1/periods';
        $suffix = substr($path, strlen($prefix));
        if ($suffix === '') {
            $root = rtrim($http->config['app_url'], '/').$http->url($prefix);
            Http::json(['financial-years' => $root.'/financial-years/', 'periods' => $root.'/periods/']);
        }
        if ($suffix === '/periods/suggest') {
            $this->suggest($firm);
        }
        if (!preg_match('~\A/(financial-years|periods)(?:/([a-f0-9-]{36}))?\z~', $suffix, $route)) {
            Http::json(['detail' => 'Not found.'], 404);
        }
        $id = $route[2] ?? null;
        $year = $route[1] === 'financial-years';
        $parameters = [$firm['id'] ?? null];
        if ($year) {
            $fields = self::YEAR_FIELDS;
            $source = 'FROM periods_financialyear WHERE firm_id = ?';
            $identity = 'id';
            $order = 'ORDER BY start_date DESC';
        } else {
            $fields = self::PERIOD_FIELDS;
            $source = 'FROM periods_period p JOIN periods_financialyear y ON y.id = p.fy_id WHERE y.firm_id = ?';
            $identity = 'p.id';
            $direction = ($_GET['order'] ?? null) === 'asc' ? 'ASC' : 'DESC';
            $order = 'ORDER BY p.start_date '.$direction.', p.sequence, p.id';
            foreach (['fy_id', 'kind'] as $field) {
                $filter = $_GET[$field] ?? null;
                if (is_string($filter) && $filter !== '') {
                    $source .= ' AND p.'.$field.' = ?';
                    $parameters[] = $filter;
                }
            }
        }

        if ($id !== null) {
            $record = Database::query($this->db, "SELECT {$fields} {$source} AND {$identity} = ?",
                [...$parameters, $id])->fetch();
            if (!$record) {
                Http::json(['detail' => 'Not found.'], 404);
            }
            Http::json($year ? $this->year($record) : $record);
        }

        $count = (int) Database::query($this->db, 'SELECT COUNT(*) '.$source, $parameters)->fetchColumn();
        $page = Page::for($count, $http, $path);
        $rows = Database::query($this->db, "SELECT {$fields} {$source} {$order}".$page->limit(), $parameters)->fetchAll();
        Http::json($page->result($year ? array_map($this->year(...), $rows) : $rows));
    }

    private function year(array $year): array
    {
        $fields = self::PERIOD_FIELDS;
        $start = (int) substr($year['start_date'], 0, 4);
        $end = (int) substr($year['end_date'], 0, 4);
        $year['assessment_year_label'] = sprintf('%d-%02d', $start + 1, ($end + 1) % 100);
        $year['periods'] = Database::query($this->db, "SELECT {$fields} FROM periods_period p
            WHERE p.fy_id = ? ORDER BY p.start_date, p.sequence, p.id", [$year['id']])->fetchAll();

        return $year;
    }

    private function suggest(?array $firm): never
    {
        $id = $_GET['task_type'] ?? null;
        $kind = $firm && is_string($id) ? Database::query($this->db, '
            SELECT t.period_kind FROM services_tasktype t
            JOIN services_service s ON s.id = t.service_id
            JOIN services_servicecategory c ON c.id = s.category_id
            WHERE t.id = ? AND c.firm_id = ?', [$id, $firm['id']])->fetchColumn() : false;
        if ($kind === false) {
            Http::json(['task_type' => 'Task type not found.'], 400);
        }
        $offset = filter_var($_GET['offset'] ?? -1, FILTER_VALIDATE_INT);
        if ($offset === false) {
            Http::json(['offset' => 'Offset must be a number.'], 400);
        }
        $day = (new DateTimeImmutable('today', new DateTimeZone($firm['timezone'])))->format('Y-m-d');
        $period = $kind !== 'none' ? $this->findPeriod($firm['id'], $kind, $day, $offset) : null;
        $year = $period
            ? Database::query($this->db, 'SELECT id, label FROM periods_financialyear WHERE id = ? AND firm_id = ?',
                [$period['fy'], $firm['id']])->fetch()
            : Database::query($this->db, 'SELECT id, label FROM periods_financialyear
                WHERE firm_id = ? AND start_date <= ? AND end_date >= ? ORDER BY start_date DESC LIMIT 1',
                [$firm['id'], $day, $day])->fetch();
        Http::json(['period' => $period, 'fy' => $year ?: null, 'period_kind' => $kind, 'offset' => $offset]);
    }

    public function findPeriod(string $firmId, string $kind, string $day, int $offset): ?array
    {
        $fields = self::PERIOD_FIELDS;
        $source = "SELECT {$fields} FROM periods_period p JOIN periods_financialyear y ON y.id = p.fy_id
            WHERE y.firm_id = ? AND p.kind = ?";
        $current = Database::query($this->db, $source.' AND p.start_date <= ? AND p.end_date >= ?
            ORDER BY p.start_date, p.sequence LIMIT 1', [$firmId, $kind, $day, $day])->fetch();
        if (!$current || $offset === PHP_INT_MIN) {
            return null;
        }
        if ($offset === 0) {
            return $current;
        }

        $condition = $offset < 0 ? 'p.end_date < ? ORDER BY p.start_date DESC' : 'p.start_date > ? ORDER BY p.start_date ASC';
        $anchor = $offset < 0 ? $current['start_date'] : $current['end_date'];

        return Database::query($this->db, $source.' AND '.$condition.' LIMIT 1 OFFSET '.(abs($offset) - 1),
            [$firmId, $kind, $anchor])->fetch() ?: null;
    }
}
