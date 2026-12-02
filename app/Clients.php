<?php

declare(strict_types=1);

namespace FirmFlow;

use PDO;

final class Clients
{
    public const TYPES = [
        'individual' => 'Individual', 'huf' => 'HUF', 'partnership' => 'Partnership Firm', 'llp' => 'LLP',
        'company' => 'Company (Pvt/Public)', 'trust' => 'Trust', 'aop' => 'AOP / BOI', 'other' => 'Other',
    ];

    private const SOURCE = 'FROM clients_client c LEFT JOIN clients_clientgroup g ON g.id = c.client_group_id AND g.firm_id = c.firm_id';
    private const SELECT = 'SELECT c.*, COALESCE(g.name, \'\') AS group_name ';
    private const PENDING = "status IN ('not_started','in_process','on_hold')";
    private const RELATED = '(t.assigned_user_id = ? OR t.leader_user_id = ? OR t.manager_user_id = ?
        OR EXISTS (SELECT 1 FROM tasks_taskmember m WHERE m.task_id = t.id AND m.user_id = ? AND m.removed_at IS NULL))';

    private readonly PanEncryption $pan;
    private readonly ClientIdentifiers $identifiers;

    public function __construct(private readonly PDO $db, string $panKey)
    {
        $this->pan = new PanEncryption($panKey);
        $this->identifiers = new ClientIdentifiers();
    }

    public static function mayManage(array $actor): bool
    {
        return $actor['firm_id'] !== null && Auth::isAdmin($actor);
    }

    /** @return array{0:string,1:array} */
    public function scope(array $actor, ?array $firm, bool $picker): array
    {
        $where = 'c.firm_id = ?';
        $bind = [$actor['firm_id']];
        if (Auth::isAdmin($actor)) {
            return [$where, $bind];
        }
        if ($picker && Auth::mayCreateTasks($actor, $firm)) {
            return [$where.' AND c.is_active = 1', $bind];
        }
        $where .= " AND EXISTS (SELECT 1 FROM tasks_task t WHERE t.client_id = c.id AND t.firm_id = c.firm_id
            AND t.status <> 'deleted' AND ".self::RELATED.')';

        return [$where, [...$bind, ...array_fill(0, 4, $actor['id'])]];
    }

    public function list(array $actor, ?array $firm, array $filters, bool $picker): array
    {
        [$where, $bind] = $this->scope($actor, $firm, $picker);
        foreach (['client_type' => 'client_type', 'client_group' => 'client_group_id',
            'is_active' => 'is_active', 'is_blocked_for_new_tasks' => 'is_blocked_for_new_tasks'] as $parameter => $field) {
            $value = $filters[$parameter] ?? null;
            if (!is_string($value) || $value === '') {
                continue;
            }
            if (str_starts_with($parameter, 'is_')) {
                $value = strtolower($value);
                if (!in_array($value, ['true', 'false'], true)) {
                    continue;
                }
                $value = (int) ($value === 'true');
            }
            $where .= ' AND c.'.$field.' = ?';
            $bind[] = $value;
        }

        $term = is_string($filters['search'] ?? null) ? trim($filters['search']) : '';
        if ($term !== '') {
            $escaped = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($term)).'%';
            $like = array_map(static fn ($field) => "LOWER(c.{$field}) LIKE ? ESCAPE '!'", ['name', 'gstin', 'email', 'phone']);
            array_push($bind, ...array_fill(0, 4, $escaped));
            if ($this->identifiers->isPan($term)) {
                $like[] = 'c.pan_hash = ?';
                $bind[] = $this->pan->blindIndex($term);
            }
            $where .= ' AND ('.implode(' OR ', $like).')';
        }
        $order = [];
        $sort = is_string($filters['ordering'] ?? null) ? $filters['ordering'] : '';
        foreach (explode(',', $sort) as $sortTerm) {
            $field = ltrim($sortTerm, '-');
            if (in_array($field, ['name', 'created_at'], true)) {
                $order[] = 'c.'.$field.(str_starts_with($sortTerm, '-') ? ' DESC' : ' ASC');
            }
        }
        $order = $order ?: ['c.name'];
        $order[] = 'c.id';

        return ['source' => self::SOURCE." WHERE {$where}", 'bind' => $bind, 'order' => ' ORDER BY '.implode(', ', $order)];
    }

    public function count(array $list): int
    {
        return (int) Database::query($this->db, 'SELECT COUNT(*) '.$list['source'], $list['bind'])->fetchColumn();
    }

    public function rows(array $list, string $limit): array
    {
        return Database::query($this->db, self::SELECT.$list['source'].$list['order'].$limit, $list['bind'])->fetchAll();
    }

    public function find(array $actor, ?array $firm, string $id): ?array
    {
        [$where, $bind] = $this->scope($actor, $firm, false);

        return Database::query($this->db, self::SELECT.self::SOURCE." WHERE {$where} AND c.id = ?", [...$bind, $id])->fetch() ?: null;
    }

    public function serialize(array $client, string $format = 'detail'): array
    {
        $basic = array_intersect_key($client, array_flip(['id', 'name', 'client_type', 'pan_masked']))
            + ['is_active' => (bool) $client['is_active']];
        if ($format === 'picker') {
            return $basic;
        }
        $summary = $basic + array_intersect_key($client, array_flip(['gstin', 'email', 'phone', 'state_code', 'group_name'])) + [
            'is_blocked_for_new_tasks' => (bool) $client['is_blocked_for_new_tasks'], 'client_group' => $client['client_group_id'],
            'created_at' => Auth::iso($client['created_at']),
        ];
        if ($format === 'list') {
            return $summary;
        }
        $contacts = Database::query($this->db, 'SELECT * FROM clients_clientcontact WHERE client_id = ? ORDER BY is_primary DESC, name',
            [$client['id']])->fetchAll();

        return $summary + array_intersect_key($client, array_flip(['tan', 'cin', 'address', 'notes'])) + [
            'pan_warning' => $this->identifiers->warning($this->pan->decrypt($client['pan_encrypted']), $client['client_type']),
            'contacts' => array_map(ClientRelations::contact(...), $contacts),
            'updated_at' => Auth::iso($client['updated_at']),
        ];
    }

    public function summary(array $actor, ?array $firm, string $client): array
    {
        $source = " FROM tasks_task t WHERE t.client_id = ? AND t.firm_id = ? AND t.status <> 'deleted'";
        $values = [$client, $actor['firm_id']];
        if (!Auth::isAdmin($actor)) {
            $pool = !empty($firm['allow_pickup']) ? " OR (t.assigned_user_id IS NULL AND t.status IN ('not_started','in_process'))" : '';
            $source .= ' AND ('.self::RELATED.$pool.')';
            array_push($values, ...array_fill(0, 4, $actor['id']));
        }
        $today = (new \DateTimeImmutable('today', new \DateTimeZone($firm['timezone'] ?? 'Asia/Kolkata')))->format('Y-m-d');
        $counts = Database::query($this->db, "SELECT COUNT(CASE WHEN t.status IN ('not_started','in_process','on_hold') THEN 1 END) AS open_tasks,
            COUNT(CASE WHEN t.status IN ('not_started','in_process') AND t.due_date < ? THEN 1 END) AS overdue".$source,
            [$today, ...$values])->fetch();
        $grouped = Database::query($this->db, "SELECT y.label AS fy__label, COUNT(*) AS total,
            COUNT(CASE WHEN t.status IN ('not_started','in_process','on_hold') THEN 1 END) AS pending,
            COUNT(CASE WHEN t.status = 'completed' THEN 1 END) AS completed,
            COUNT(CASE WHEN t.status = 'completed' AND t.billing_state = 'unbilled' THEN 1 END) AS unbilled"
            .str_replace('FROM tasks_task t WHERE', 'FROM tasks_task t JOIN periods_financialyear y ON y.id = t.fy_id AND y.firm_id = t.firm_id WHERE', $source)
            .' GROUP BY y.label ORDER BY y.label DESC', $values)->fetchAll();

        return ['by_fy' => $grouped, 'open_tasks' => (int) $counts['open_tasks'], 'overdue' => (int) $counts['overdue']];
    }

    public function save(array $actor, array $input, ?string $id, string $method): array
    {
        $attributes = $this->attributes($input, $method !== 'PATCH');
        $this->db->beginTransaction();
        try {
            Database::query($this->db, 'SELECT id FROM accounts_firm WHERE id = ? FOR UPDATE', [$actor['firm_id']]);
            $before = $id === null ? null : Database::query($this->db, 'SELECT * FROM clients_client
                WHERE id = ? AND firm_id = ? FOR UPDATE', [$id, $actor['firm_id']])->fetch();
            if ($before === false) {
                return [404, ['detail' => 'Not found.']];
            }
            if ($before && $before['is_active'] && ($attributes['is_active'] ?? 1) === 0
                && !filter_var($input['confirm_deactivate'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                $taskScope = 'FROM tasks_task WHERE firm_id = ? AND client_id = ? AND '.self::PENDING;
                $tasks = [$actor['firm_id'], $id];
                $count = (int) Database::query($this->db, 'SELECT COUNT(*) '.$taskScope, $tasks)->fetchColumn();
                if ($count) {
                    return [409, [
                        'error' => "{$before['name']} has {$count} open task(s). Confirm to deactivate anyway.",
                        'open_tasks' => Database::query($this->db, 'SELECT id, task_number, title '.$taskScope.' LIMIT 50', $tasks)->fetchAll(),
                        'requires_confirmation' => true,
                    ]];
                }
            }
            if (!empty($attributes['client_group_id']) && !Database::query($this->db,
                'SELECT id FROM clients_clientgroup WHERE firm_id = ? AND id = ? FOR SHARE',
                [$actor['firm_id'], $attributes['client_group_id']])->fetchColumn()) {
                throw new InvalidFields(['client_group' => 'The selected client group is invalid.']);
            }

            $pan = $this->identifiers->pan($attributes['pan'] ?? '');
            $remove = (bool) ($attributes['remove_pan'] ?? false);
            unset($attributes['pan'], $attributes['remove_pan']);
            if ($pan !== '') {
                $hash = $this->pan->blindIndex($pan);
                $duplicate = Database::query($this->db, 'SELECT name FROM clients_client WHERE firm_id = ?
                    AND pan_hash = ? AND id <> ? ORDER BY name LIMIT 1', [$actor['firm_id'], $hash, $id ?? ''])->fetchColumn();
                if ($duplicate !== false) {
                    throw new InvalidFields(['pan' => "A client with this PAN already exists: {$duplicate}."]);
                }
                $attributes['pan_encrypted'] = $this->pan->encrypt($pan);
                $attributes['pan_masked'] = $this->pan->mask($pan);
                $attributes['pan_hash'] = $hash;
            } elseif ($remove) {
                $attributes += ['pan_encrypted' => '', 'pan_masked' => '', 'pan_hash' => ''];
            }

            $previousGstin = $before['gstin'] ?? '';
            $gstin = $attributes['gstin'] ?? $previousGstin;
            if ($gstin !== $previousGstin || ($pan !== '' && $gstin !== '')) {
                $attributes['gstin'] = $this->identifiers->gstin($gstin, $pan !== '' || $remove
                    ? $pan : $this->pan->decrypt($before['pan_encrypted'] ?? ''));
                if ($attributes['gstin'] !== '' && empty($attributes['state_code'])) {
                    $attributes['state_code'] = substr($attributes['gstin'], 0, 2);
                }
            }
            $stamp = gmdate('Y-m-d H:i:s');
            if ($id === null) {
                $id = Database::uuid();
                Database::insert($this->db, 'clients_client', [
                    'id' => $id, 'firm_id' => $actor['firm_id'], 'created_at' => $stamp, 'updated_at' => $stamp,
                ] + $attributes + ['address' => '', 'notes' => '', 'pan_encrypted' => '']);
            } elseif ($attributes) {
                $assign = implode(', ', array_map(static fn ($column) => '`'.$column.'` = ?', array_keys($attributes)));
                Database::query($this->db, "UPDATE clients_client SET {$assign}, updated_at = ? WHERE id = ? AND firm_id = ?",
                    [...array_values($attributes), $stamp, $id, $actor['firm_id']]);
            }

            $client = $this->find($actor, null, $id);
            $values = $before ? $this->snapshot($client) : ['name' => $client['name'], 'pan' => $client['pan_masked']];
            $this->audit($actor, $id, $before ? 'client.update' : 'client.create', $values, $before ? $this->snapshot($before) : null);
            $result = $this->serialize($client);
            if (!$before && $client['phone'] !== '') {
                $duplicate = Database::query($this->db, 'SELECT name FROM clients_client WHERE firm_id = ? AND id <> ?
                    AND LOWER(name) = ? AND phone = ? ORDER BY name LIMIT 1',
                    [$actor['firm_id'], $id, mb_strtolower($client['name']), $client['phone']])->fetchColumn();
                if ($duplicate !== false) {
                    $result['warnings'] = ["Possible duplicate of existing client \"{$duplicate}\" (same name and phone)."];
                }
            }
            $this->db->commit();

            return [$before ? 200 : 201, $result];
        } finally {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
        }
    }

    public function delete(array $actor, string $id): array
    {
        $this->db->beginTransaction();
        try {
            $row = Database::query($this->db, 'SELECT id FROM clients_client WHERE firm_id = ? AND id = ? FOR UPDATE',
                [$actor['firm_id'], $id])->fetch();
            if (!$row) {
                return [404, ['detail' => 'Not found.']];
            }
            $count = (int) Database::query($this->db, 'SELECT COUNT(*) FROM tasks_task WHERE client_id = ?', [$id])->fetchColumn();
            if ($count) {
                return [400, ['error' => "Client has {$count} associated tasks and cannot be deleted. Deactivate instead."]];
            }
            // Document register entries are a record of physical papers handled for the client; never drop them silently.
            try {
                $documents = (int) Database::query($this->db, 'SELECT COUNT(*) FROM registers_document WHERE firm_id = ? AND client_id = ?',
                    [$actor['firm_id'], $id])->fetchColumn();
            } catch (\PDOException) {
                $documents = 0; // registers migration not applied yet
            }
            if ($documents) {
                return [400, ['error' => "Client has {$documents} document register entries and cannot be deleted. Deactivate instead."]];
            }
            // Invoices and receipts are accounting records (FK RESTRICT); report it instead of failing with a 500.
            try {
                $billing = (int) Database::query($this->db, 'SELECT (SELECT COUNT(*) FROM billing_invoices WHERE firm_id = ? AND client_id = ?)
                    + (SELECT COUNT(*) FROM billing_receipts WHERE firm_id = ? AND client_id = ?)',
                    [$actor['firm_id'], $id, $actor['firm_id'], $id])->fetchColumn();
            } catch (\PDOException) {
                $billing = 0; // billing migration not applied yet
            }
            if ($billing) {
                return [400, ['error' => "Client has {$billing} invoices or receipts and cannot be deleted. Deactivate instead."]];
            }
            Database::query($this->db, 'DELETE FROM clients_client WHERE firm_id = ? AND id = ?', [$actor['firm_id'], $id]);
            $this->audit($actor, $id, 'client.delete');
            $this->db->commit();

            return [204, []];
        } finally {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
        }
    }

    public function reveal(array $actor, array $client, mixed $input): array
    {
        $reason = is_string($input) ? trim($input) : '';
        if (mb_strlen($reason) < 3 || mb_strlen($reason) > 2000) {
            return [400, ['error' => 'A valid reason (minimum 3 characters) is required to reveal full PAN.']];
        }
        $clear = $this->pan->decrypt($client['pan_encrypted']);
        if ($clear === '') {
            return [404, ['error' => 'No PAN on record for this client.']];
        }
        $this->audit($actor, $client['id'], 'client.pan_revealed', [
            'reason' => preg_replace('/[A-Z]{5}[0-9]{4}[A-Z]/i', '[redacted]', $reason),
        ]);

        return [200, ['pan' => $clear, 'name' => $client['name']]];
    }

    private function attributes(array $input, bool $requireName): array
    {
        $data = [];
        $errors = [];
        $lengths = ['name' => 255, 'pan' => 10, 'gstin' => 15, 'tan' => 10, 'cin' => 21, 'email' => 254,
            'phone' => 25, 'state_code' => 2, 'address' => 65535, 'notes' => 65535];
        foreach ($lengths as $field => $length) {
            if (!array_key_exists($field, $input) && !($field === 'name' && $requireName)) {
                continue;
            }
            $value = $input[$field] ?? '';
            if (!is_string($value) || mb_strlen($value) > $length
                || ($field === 'name' && trim($value) === '') || (in_array($field, ['address', 'notes'], true) && strlen($value) > $length)) {
                $errors[$field] = 'Enter a valid '.str_replace('_', ' ', $field).'.';
                continue;
            }
            $value = trim($value);
            if ($field === 'email' && $value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                $errors[$field] = 'Enter a valid email address.';
            } else {
                $data[$field] = in_array($field, ['tan', 'cin'], true) ? strtoupper($value) : $value;
            }
        }
        if (array_key_exists('client_type', $input)) {
            $type = $input['client_type'];
            if (!is_string($type) || !isset(self::TYPES[$type])) {
                $errors['client_type'] = 'The selected client type is invalid.';
            } else {
                $data['client_type'] = $type;
            }
        }
        if (array_key_exists('client_group', $input)) {
            $group = $input['client_group'];
            if ($group === '' || $group === null) {
                $data['client_group_id'] = null;
            } elseif (is_string($group) && preg_match('/\A[a-f0-9-]{36}\z/', $group)) {
                $data['client_group_id'] = $group;
            } else {
                $errors['client_group'] = 'The selected client group is invalid.';
            }
        }
        foreach (['is_active', 'is_blocked_for_new_tasks', 'remove_pan'] as $field) {
            if (!array_key_exists($field, $input)) {
                continue;
            }
            $value = $input[$field];
            if (!in_array($value, [0, 1, '0', '1', true, false], true)) {
                $errors[$field] = 'The field must be true or false.';
            } else {
                $data[$field] = (int) $value;
            }
        }
        if ($errors) {
            throw new InvalidFields($errors);
        }

        return $data;
    }

    private function snapshot(array $client): array
    {
        return ['name' => $client['name'], 'is_active' => (bool) $client['is_active'],
            'gstin_set' => $client['gstin'] !== '', 'pan' => $client['pan_masked']];
    }

    public function audit(array $actor, string $id, string $action, ?array $new = null, ?array $before = null): void
    {
        Database::insert($this->db, 'common_auditlog', [
            'id' => Database::uuid(), 'firm_id' => $actor['firm_id'], 'actor_user_id' => $actor['id'],
            'action' => $action, 'entity_type' => 'Client', 'entity_id' => $id,
            'new_value' => $new === null ? null : json_encode($new, JSON_THROW_ON_ERROR),
            'old_value' => $before === null ? null : json_encode($before, JSON_THROW_ON_ERROR),
            'ip' => $_SERVER['REMOTE_ADDR'] ?? null, 'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? '',
            'created_at' => Database::timestamp(),
        ]);
    }
}
