<?php

declare(strict_types=1);

namespace FirmFlow;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOException;

final class ServiceCatalog
{
    public const RECURRENCES = ['none', 'monthly', 'quarterly', 'half_yearly', 'yearly', 'custom'];
    public const PERIODS = ['none', 'month', 'quarter', 'half', 'year'];
    public const ROLES = ['assigned', 'leader', 'manager', 'member'];

    public function __construct(private readonly PDO $db, private readonly array $firm) {}

    private function where(CatalogSection $section): string
    {
        $parent = $section->parent();
        if (!$parent) {
            return 'firm_id=?';
        }

        return $section->parentField().'_id IN (SELECT id FROM '.$parent->table().' WHERE '.$this->where($parent).')';
    }

    public function rows(CatalogSection $section, array $filters = [], ?string $parent = null, string $limit = ''): array
    {
        $sql = 'SELECT * FROM '.$section->table().' WHERE '.$this->where($section).$this->filter($section, $filters);
        $params = [$this->firm['id']];
        if ($parent !== null && $section->parentField() !== null) {
            $sql .= ' AND '.$section->parentField().'_id=?';
            $params[] = $parent;
        }

        return Database::query($this->db, $sql.' ORDER BY '.$section->order().$limit, $params)->fetchAll();
    }

    public function count(CatalogSection $section, array $filters): int
    {
        return (int) Database::query($this->db, 'SELECT COUNT(*) FROM '.$section->table().' WHERE '.$this->where($section)
            .$this->filter($section, $filters), [$this->firm['id']])->fetchColumn();
    }

    public function row(CatalogSection $section, string $id, array $filters = []): ?array
    {
        return Database::query($this->db, 'SELECT * FROM '.$section->table().' WHERE '.$this->where($section)
            .$this->filter($section, $filters).' AND id=?', [$this->firm['id'], $id])->fetch() ?: null;
    }

    private function filter(CatalogSection $section, array $filters): string
    {
        return match (true) {
            $section === CatalogSection::IssueLabels && ($filters['include_inactive'] ?? null) !== 'true',
            $section === CatalogSection::Calendar && ($filters['active'] ?? null) === 'true' => ' AND is_active=1',
            default => '',
        };
    }

    public function serialize(CatalogSection $section, array $row): array
    {
        foreach (['is_active','requires_fy','requires_period','is_billable_default','uses_assessment_year','allow_out_of_order_milestones',
            'is_mandatory','is_terminal','is_client_side','blocks_completion'] as $flag) {
            if (array_key_exists($flag, $row)) {
                $row[$flag] = (bool) $row[$flag];
            }
        }
        foreach (['default_due_rule','auto_resolve_issue_labels','can_be_completed_by','due_months'] as $json) {
            if (isset($row[$json])) {
                $row[$json] = json_decode($row[$json], $json !== 'default_due_rule', flags: JSON_THROW_ON_ERROR);
            }
        }
        if ($section === CatalogSection::Calendar) {
            return ComplianceDates::describe(array_diff_key($row, array_flip(['firm_id', 'created_at', 'updated_at'])),
                new DateTimeImmutable('today', new DateTimeZone($this->firm['timezone'])));
        }
        $id = $row['id'];
        $data = match ($section) {
            CatalogSection::Categories => ['services' => $this->children(CatalogSection::Services, $id)],
            CatalogSection::Services => [
                'category' => $row['category_id'], 'category_name' => $this->row(CatalogSection::Categories, $row['category_id'])['name'] ?? '',
                'task_types' => $this->children(CatalogSection::TaskTypes, $id),
            ],
            CatalogSection::TaskTypes => [
                'service' => $row['service_id'], ...$this->parentNames($row['service_id']),
                'milestones' => $this->children(CatalogSection::Milestones, $id),
                'todo_templates' => $this->children(CatalogSection::Checklists, $id),
            ],
            CatalogSection::Milestones, CatalogSection::Checklists => ['task_type' => $row['task_type_id']],
            default => [],
        };
        unset($row['firm_id'], $row['updated_at'], $row['category_id'], $row['service_id'], $row['task_type_id']);
        $row['created_at'] = Auth::iso($row['created_at']);

        return $row + $data;
    }

    public function flat(): array
    {
        $result = [];
        foreach ($this->rows(CatalogSection::TaskTypes) as $row) {
            if (!$row['is_active']) {
                continue;
            }
            ['category_name' => $category, 'service_name' => $service] = $this->parentNames($row['service_id']);
            $result[] = array_intersect_key($row, array_flip(['id','name','code','recurrence','period_kind'])) + [
                'uses_assessment_year' => (bool) $row['uses_assessment_year'],
                'full_name' => "{$category} → {$service} → {$row['name']}",
                'default_due_rule' => json_decode($row['default_due_rule'], flags: JSON_THROW_ON_ERROR),
            ];
        }

        return $result;
    }

    private function parentNames(string $id): array
    {
        return Database::query($this->db, 'SELECT s.name AS service_name, c.name AS category_name
            FROM services_service s JOIN services_servicecategory c ON c.id=s.category_id WHERE c.firm_id=? AND s.id=?',
            [$this->firm['id'], $id])->fetch() ?: ['service_name' => '', 'category_name' => ''];
    }

    private function children(CatalogSection $section, string $id): array
    {
        return array_map(fn (array $row) => $this->serialize($section, $row), $this->rows($section, parent: $id));
    }

    public function save(CatalogSection $section, string $method, array $input, array $filters, ?string $id): array
    {
        $this->db->beginTransaction();
        try {
            $this->lockFirm();
            $record = $id === null ? null : $this->row($section, $id, $filters);
            if ($id !== null && !$record) {
                throw new RequestProblem(404, ['detail' => 'Not found.']);
            }
            $values = $this->attributes($section, $method, $input, $record);
            if ($id === null) {
                $stamp = gmdate('Y-m-d H:i:s');
                $id = Database::uuid();
                Database::insert($this->db, $section->table(), ['id' => $id, 'created_at' => $stamp, 'updated_at' => $stamp] + $values);
            } elseif ($values) {
                $set = implode(', ', array_map(static fn ($field) => '`'.$field.'`=?', array_keys($values)));
                Database::query($this->db, 'UPDATE '.$section->table()." SET {$set}, updated_at=UTC_TIMESTAMP(6) WHERE id=?",
                    [...array_values($values), $id]);
            }
            $result = $this->serialize($section, $this->row($section, $id, ['include_inactive' => 'true']));
            $this->db->commit();

            return $result;
        } finally {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
        }
    }

    public function delete(CatalogSection $section, string $id, array $filters): void
    {
        $this->db->beginTransaction();
        try {
            $this->lockFirm();
            $row = $this->row($section, $id, $filters);
            if (!$row) {
                throw new RequestProblem(404, ['detail' => 'Not found.']);
            }
            try {
                Database::query($this->db, 'DELETE FROM '.$section->table().' WHERE id=?', [$id]);
            } catch (PDOException $error) {
                if ((int) ($error->errorInfo[1] ?? 0) !== 1451) {
                    throw $error;
                }
                $label = $row['name'] ?? $row['text'] ?? $row['title'];
                throw new RequestProblem(400, ['error' => "\"{$label}\" is used by existing tasks. Deactivate it instead of deleting."]);
            }
            $this->db->commit();
        } finally {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
        }
    }

    public function reorder(string $type, CatalogSection $section, array $input): array
    {
        $ids = $input['ids'] ?? null;
        if (!is_array($ids) || !array_is_list($ids)) {
            throw new InvalidFields(['ids' => 'Send an ordered list of items.']);
        }
        $ids = array_map(static fn ($id) => TaskInput::id(['ids' => $id], 'ids'), $ids);
        $this->db->beginTransaction();
        try {
            $this->lockFirm();
            $record = $this->row(CatalogSection::TaskTypes, $type);
            if (!$record) {
                throw new RequestProblem(404, ['detail' => 'Not found.']);
            }
            $existing = array_column($this->rows($section, parent: $type), 'id');
            if (count($ids) !== count($existing) || count(array_unique($ids)) !== count($ids) || array_diff($ids, $existing)) {
                $noun = $section === CatalogSection::Milestones ? 'milestone of this task type' : 'checklist item';
                throw new InvalidFields(['error' => "Send every {$noun} exactly once."]);
            }
            $table = $section->table();
            foreach ($ids as $position => $id) {
                Database::query($this->db, "UPDATE {$table} SET sort_order=?, updated_at=UTC_TIMESTAMP(6) WHERE task_type_id=? AND id=? AND sort_order<>?",
                    [$position + 1, $type, $id, $position + 1]);
            }
            $result = $this->serialize(CatalogSection::TaskTypes, $record);
            $this->db->commit();

            return $result;
        } finally {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
        }
    }

    private function attributes(CatalogSection $section, string $method, array $input, ?array $record): array
    {
        $partial = $method === 'PATCH';
        $required = match ($section) {
            CatalogSection::Checklists => ['text' => 255],
            CatalogSection::Calendar => ['code' => 30, 'title' => 150],
            CatalogSection::IssueLabels => ['name' => 100],
            default => ['name' => 150],
        };
        $values = [];
        foreach ($required as $key => $max) {
            if (!$partial || array_key_exists($key, $input)) {
                $values[$key] = TaskInput::text($input, $key, $max, 1);
            }
        }
        $parent = $section->parentField();
        if ($parent && (!$partial || array_key_exists($parent, $input))) {
            $id = TaskInput::id($input, $parent);
            if (!$this->row($section->parent(), $id)) {
                throw new InvalidFields([$parent => 'Not found in this firm.']);
            }
            $values[$parent.'_id'] = $id;
        } elseif (!$parent && !$record) {
            $values['firm_id'] = $this->firm['id'];
        }

        $flags = match ($section) {
            CatalogSection::TaskTypes => ['is_active', 'requires_fy', 'requires_period', 'is_billable_default', 'uses_assessment_year', 'allow_out_of_order_milestones'],
            CatalogSection::Milestones => ['is_terminal'],
            CatalogSection::Checklists => ['is_mandatory'],
            CatalogSection::IssueLabels => ['is_active', 'is_client_side', 'blocks_completion'],
            default => ['is_active'],
        };
        foreach ($flags as $flag) {
            if (array_key_exists($flag, $input)) {
                $values[$flag] = (int) TaskInput::boolean($input, $flag);
            }
        }
        if (array_key_exists('sort_order', $input) && !in_array($section, [CatalogSection::TaskTypes, CatalogSection::IssueLabels], true)) {
            $values['sort_order'] = TaskInput::integer($input, 'sort_order', 0, 4294967295);
        }
        if ($section === CatalogSection::TaskTypes) {
            if (array_key_exists('code', $input)) {
                $values['code'] = TaskInput::text($input, 'code', 50);
            }
            foreach (['recurrence' => self::RECURRENCES, 'period_kind' => self::PERIODS, 'default_priority' => ['normal', 'high']] as $key => $allowed) {
                if (array_key_exists($key, $input)) {
                    if (!in_array($input[$key], $allowed, true)) {
                        throw new InvalidFields([$key => 'The selected value is invalid.']);
                    }
                    $values[$key] = $input[$key];
                }
            }
            if (array_key_exists('default_due_rule', $input) || !$record) {
                $values['default_due_rule'] = json_encode(TaskDueDate::normalize($input['default_due_rule'] ?? null), JSON_THROW_ON_ERROR);
            }
            if (($values['period_kind'] ?? $record['period_kind'] ?? null) === 'none') {
                $values['requires_period'] = 0;
            }
            if (!empty($record['is_active']) && ($values['is_active'] ?? 1) === 0
                && Database::query($this->db, 'SELECT id FROM bulk_bulkbatch WHERE task_type_id=? AND is_active=1 LIMIT 1', [$record['id']])->fetchColumn()) {
                throw new InvalidFields(['is_active' => 'An active recurring batch uses this task type. Deactivate the batch first.']);
            }
        } elseif ($section === CatalogSection::Calendar) {
            if (isset($values['code'])) {
                $values['code'] = mb_strtoupper($values['code']);
            }
            foreach (['scope' => 150, 'description' => 255] as $key => $max) {
                if (array_key_exists($key, $input)) {
                    $values[$key] = TaskInput::text($input, $key, $max);
                }
            }
            if (!$partial || array_key_exists('due_day', $input)) {
                $values['due_day'] = TaskInput::integer($input, 'due_day', 1, 31);
            }
            if (array_key_exists('warn_days', $input)) {
                $values['warn_days'] = TaskInput::integer($input, 'warn_days', 0, 15);
            }
            if (array_key_exists('due_months', $input) || !$record) {
                $months = array_values(array_unique(array_map(static fn ($month) => TaskInput::integer(['due_months' => $month], 'due_months', 1, 12),
                    $this->list($input, 'due_months'))));
                sort($months);
                $values['due_months'] = json_encode(count($months) === 12 ? [] : $months, JSON_THROW_ON_ERROR);
            }
        } elseif ($section === CatalogSection::Milestones) {
            $labels = array_column($this->rows(CatalogSection::IssueLabels, ['include_inactive' => 'true']), 'name');
            foreach (['can_be_completed_by' => self::ROLES, 'auto_resolve_issue_labels' => $labels] as $key => $allowed) {
                if (array_key_exists($key, $input) || !$record) {
                    $list = $this->list($input, $key);
                    foreach ($list as $value) {
                        if (!in_array($value, $allowed, true)) {
                            throw new InvalidFields([$key => 'The selected value is invalid.']);
                        }
                    }
                    $values[$key] = json_encode($list, JSON_THROW_ON_ERROR);
                }
            }
        }
        if (!in_array($section, [CatalogSection::Checklists, CatalogSection::Milestones], true)) {
            $this->unique($section, $record, $values);
        }

        return $values;
    }

    private function list(array $input, string $field): array
    {
        $list = $input[$field] ?? [];
        if (!is_array($list) || !array_is_list($list)) {
            throw new InvalidFields([$field => 'Enter a list of values.']);
        }

        return $list;
    }

    private function unique(CatalogSection $section, ?array $record, array $values): void
    {
        $default = $section === CatalogSection::Calendar ? 'code' : 'name';
        $expression = $default === 'code' ? 'LOWER(code)' : 'name';
        $name = $values[$default] ?? $record[$default];
        $sql = 'SELECT id FROM '.$section->table().' WHERE '.$this->where($section)." AND {$expression}=? AND id<>?";
        $bind = [$this->firm['id'], $default === 'code' ? mb_strtolower($name) : $name, $record['id'] ?? ''];
        if ($parent = $section->parentField()) {
            $key = $parent.'_id';
            $sql .= ' AND '.$key.'=?';
            $bind[] = $values[$key] ?? $record[$key];
        }
        if (Database::query($this->db, $sql.' LIMIT 1', $bind)->fetchColumn()) {
            throw new InvalidFields([$default => $default === 'code' ? 'Another calendar item already uses this code.' : 'A record with this name already exists here.']);
        }
    }

    private function lockFirm(): void
    {
        Database::query($this->db, 'SELECT id FROM accounts_firm WHERE id=? FOR UPDATE', [$this->firm['id']]);
    }
}
