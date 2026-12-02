<?php

declare(strict_types=1);

namespace FirmFlow;

use PDO;

/** Inward / outward register of physical documents exchanged with clients and authorities. */
final class DocumentRegister
{
    public const DIRECTIONS = ['inward' => 'Inward', 'outward' => 'Outward'];
    public const TYPES = ['original' => 'Original', 'copy' => 'Copy', 'soft_copy' => 'Soft copy'];
    public const MODES = ['hand' => 'By hand', 'courier' => 'Courier', 'post' => 'Post', 'email' => 'Email'];
    public const RETURNS = ['pending' => 'Pending return', 'overdue' => 'Overdue return', 'returned' => 'Returned'];
    public const PAGE_SIZE = 50;

    public const CSV_COLUMNS = ['doc_date' => 'Date', 'direction' => 'Direction', 'client_name' => 'Client', 'task_number' => 'Task',
        'description' => 'Description', 'doc_type' => 'Type', 'quantity' => 'Quantity', 'mode' => 'Mode', 'reference' => 'Reference',
        'staff_name' => 'Received / sent by', 'is_returnable' => 'Returnable', 'expected_return_date' => 'Expected return',
        'returned_on' => 'Returned on', 'returned_via' => 'Returned via', 'notes' => 'Notes'];

    private readonly string $firmId;

    public function __construct(private readonly PDO $db, private readonly array $firm)
    {
        $this->firmId = $firm['id'];
    }

    public function filters(array $input): array
    {
        $pick = static fn (string $key, array $allowed): string => is_string($input[$key] ?? null) && array_key_exists($input[$key], $allowed) ? $input[$key] : '';
        $date = static fn (string $key): string => is_string($input[$key] ?? null) && RegisterSupport::isDate($input[$key]) ? $input[$key] : '';

        return [
            'search' => is_string($input['search'] ?? null) ? mb_substr(trim($input['search']), 0, 100) : '',
            'client' => RegisterSupport::uuid($input['client'] ?? null) ?? '',
            'task' => RegisterSupport::uuid($input['task'] ?? null) ?? '',
            'direction' => $pick('direction', self::DIRECTIONS),
            'type' => $pick('type', self::TYPES),
            'return' => $pick('return', self::RETURNS),
            'from' => $date('from'),
            'to' => $date('to'),
        ];
    }

    /** @return array{0:string,1:array} */
    private function where(array $filters): array
    {
        $where = ['r.firm_id = ?'];
        $bind = [$this->firmId];
        if ($filters['search'] !== '') {
            $like = RegisterSupport::like($filters['search']);
            $where[] = "(LOWER(r.description) LIKE ? ESCAPE '!' OR LOWER(r.reference) LIKE ? ESCAPE '!' OR LOWER(c.name) LIKE ? ESCAPE '!' OR LOWER(t.task_number) LIKE ? ESCAPE '!')";
            array_push($bind, $like, $like, $like, $like);
        }
        foreach (['client' => 'r.client_id', 'task' => 'r.task_id', 'direction' => 'r.direction', 'type' => 'r.doc_type'] as $key => $column) {
            if ($filters[$key] !== '') {
                $where[] = "{$column} = ?";
                $bind[] = $filters[$key];
            }
        }
        if ($filters['from'] !== '') {
            $where[] = 'r.doc_date >= ?';
            $bind[] = $filters['from'];
        }
        if ($filters['to'] !== '') {
            $where[] = 'r.doc_date <= ?';
            $bind[] = $filters['to'];
        }
        switch ($filters['return']) {
            case 'pending': $where[] = 'r.is_returnable = 1 AND r.returned_on IS NULL'; break;
            case 'overdue':
                $where[] = 'r.is_returnable = 1 AND r.returned_on IS NULL AND r.expected_return_date < ?';
                $bind[] = RegisterSupport::today($this->firm)->format('Y-m-d');
                break;
            case 'returned': $where[] = 'r.returned_on IS NOT NULL'; break;
        }

        return [implode(' AND ', $where), $bind];
    }

    private const SELECT = 'SELECT r.*, c.name AS client_name, t.task_number, t.title AS task_title, u.full_name AS staff_name
        FROM registers_document r
        JOIN clients_client c ON c.id = r.client_id AND c.firm_id = r.firm_id
        LEFT JOIN tasks_task t ON t.id = r.task_id AND t.firm_id = r.firm_id
        LEFT JOIN accounts_user u ON u.id = r.staff_user_id AND u.firm_id = r.firm_id';

    public function count(array $filters): int
    {
        [$where, $bind] = $this->where($filters);

        return (int) Database::query($this->db, 'SELECT COUNT(*) FROM registers_document r
            JOIN clients_client c ON c.id = r.client_id AND c.firm_id = r.firm_id
            LEFT JOIN tasks_task t ON t.id = r.task_id AND t.firm_id = r.firm_id WHERE '.$where, $bind)->fetchColumn();
    }

    public function rows(array $filters, ?int $limit = null, int $offset = 0): array
    {
        [$where, $bind] = $this->where($filters);
        $page = $limit === null ? '' : " LIMIT {$limit} OFFSET {$offset}";

        return Database::query($this->db, self::SELECT." WHERE {$where} ORDER BY r.doc_date DESC, r.created_at DESC, r.id{$page}", $bind)->fetchAll();
    }

    public function find(string $id): ?array
    {
        return Database::query($this->db, self::SELECT.' WHERE r.firm_id = ? AND r.id = ?', [$this->firmId, $id])->fetch() ?: null;
    }

    public function summary(): array
    {
        $today = RegisterSupport::today($this->firm);
        $first = $today->modify('first day of this month')->format('Y-m-d');
        $last = $today->modify('last day of this month')->format('Y-m-d');
        $row = Database::query($this->db, "SELECT
            COALESCE(SUM(direction = 'inward' AND doc_date BETWEEN ? AND ?), 0) AS inward_month,
            COALESCE(SUM(direction = 'outward' AND doc_date BETWEEN ? AND ?), 0) AS outward_month,
            COALESCE(SUM(is_returnable = 1 AND returned_on IS NULL), 0) AS pending,
            COALESCE(SUM(is_returnable = 1 AND returned_on IS NULL AND expected_return_date < ?), 0) AS overdue
            FROM registers_document WHERE firm_id = ?", [$first, $last, $first, $last, $today->format('Y-m-d'), $this->firmId])->fetch();

        return array_map('intval', $row) + ['month_from' => $first, 'month_to' => $last];
    }

    public function pendingCount(): int
    {
        return (int) Database::query($this->db, 'SELECT COUNT(*) FROM registers_document WHERE firm_id = ? AND is_returnable = 1 AND returned_on IS NULL',
            [$this->firmId])->fetchColumn();
    }

    public function taskCount(string $taskId): int
    {
        return (int) Database::query($this->db, 'SELECT COUNT(*) FROM registers_document WHERE firm_id = ? AND task_id = ?',
            [$this->firmId, $taskId])->fetchColumn();
    }

    /** Open (non-deleted) tasks of one client, for the task picker. */
    public function tasksFor(string $clientId): array
    {
        return Database::query($this->db, "SELECT t.id, t.task_number, t.title, t.status FROM tasks_task t
            WHERE t.firm_id = ? AND t.client_id = ? AND t.status <> 'deleted' ORDER BY t.status = 'completed', t.due_date DESC LIMIT 200",
            [$this->firmId, $clientId])->fetchAll();
    }

    public function returnState(array $row): string
    {
        if (!$row['is_returnable']) {
            return '';
        }
        if ($row['returned_on']) {
            return 'returned';
        }

        return $row['expected_return_date'] && $row['expected_return_date'] < RegisterSupport::today($this->firm)->format('Y-m-d') ? 'overdue' : 'pending';
    }

    public function serialize(array $row): array
    {
        $out = array_intersect_key($row, array_flip(['id', 'client_id', 'client_name', 'task_id', 'task_number', 'direction', 'doc_date',
            'description', 'doc_type', 'mode', 'reference', 'staff_user_id', 'staff_name', 'expected_return_date', 'returned_on',
            'returned_via', 'return_note', 'notes']));

        return $out + [
            'quantity' => (int) $row['quantity'],
            'is_returnable' => (bool) $row['is_returnable'],
            'return_state' => $this->returnState($row) ?: null,
            'created_at' => Auth::iso($row['created_at']),
            'updated_at' => Auth::iso($row['updated_at']),
        ];
    }

    public function save(array $actor, array $input, ?string $id): array
    {
        $before = $id ? $this->find($id) : null;
        if ($id && !$before) {
            throw new RequestProblem(404, ['detail' => 'Not found.']);
        }
        $data = $before ? array_replace($before, $input) : $input;
        if ($before && !array_key_exists('client', $input) && !array_key_exists('client_id', $input)) {
            $data['client'] = $before['client_id'];
        }
        if ($before && !array_key_exists('task', $input) && !array_key_exists('task_id', $input)) {
            $data['task'] = $before['task_id'];
        }
        if ($before && !array_key_exists('staff_user', $input) && !array_key_exists('staff_user_id', $input)) {
            $data['staff_user'] = $before['staff_user_id'];
        }
        $errors = [];
        $clientRaw = $data['client'] ?? $data['client_id'] ?? null;
        $clientId = RegisterSupport::uuid($clientRaw);
        $client = $clientId ? Database::query($this->db, 'SELECT id FROM clients_client WHERE firm_id = ? AND id = ?', [$this->firmId, $clientId])->fetchColumn() : false;
        if (!$client) {
            $errors['client'] = $clientRaw === null || $clientRaw === '' ? 'Client is required.' : 'Choose a client of this practice.';
        }
        $taskRaw = $data['task'] ?? $data['task_id'] ?? null;
        $taskId = null;
        if ($taskRaw !== null && $taskRaw !== '') {
            $taskId = RegisterSupport::uuid($taskRaw);
            $task = $taskId ? Database::query($this->db, "SELECT client_id FROM tasks_task WHERE firm_id = ? AND id = ? AND status <> 'deleted'",
                [$this->firmId, $taskId])->fetchColumn() : false;
            if (!$task) {
                $errors['task'] = 'Choose a task of this practice.';
            } elseif ($client && $task !== $clientId) {
                $errors['task'] = 'The linked task belongs to a different client.';
            }
        }
        $staffRaw = $data['staff_user'] ?? $data['staff_user_id'] ?? null;
        $staffId = null;
        if ($staffRaw !== null && $staffRaw !== '') {
            $staffId = RegisterSupport::uuid($staffRaw);
            $known = $staffId && Database::query($this->db, 'SELECT 1 FROM accounts_user WHERE firm_id = ? AND id = ?', [$this->firmId, $staffId])->fetchColumn();
            if (!$known) {
                $errors['staff_user'] = 'Choose a staff member of this practice.';
            }
        }

        $quantity = $data['quantity'] ?? 1;
        $quantity = is_scalar($quantity) ? filter_var($quantity, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 10000]]) : false;
        if ($quantity === false) {
            $errors['quantity'] = 'Quantity must be a whole number from 1 to 10000.';
        }
        $values = [
            'client_id' => $clientId,
            'task_id' => $taskId,
            'direction' => RegisterSupport::choice($data, 'direction', self::DIRECTIONS, $errors, null, 'Direction'),
            'doc_date' => RegisterSupport::date($data, 'doc_date', $errors, true, 'Date'),
            'description' => RegisterSupport::text($data, 'description', 255, $errors, true, 'Description'),
            'doc_type' => RegisterSupport::choice($data, 'doc_type', self::TYPES, $errors, 'original', 'Document type'),
            'quantity' => $quantity ?: 1,
            'mode' => RegisterSupport::choice($data, 'mode', self::MODES, $errors, 'hand', 'Mode'),
            'reference' => RegisterSupport::text($data, 'reference', 100, $errors, false, 'Courier / reference number'),
            'staff_user_id' => $staffId,
            'is_returnable' => RegisterSupport::bool($data, 'is_returnable', false) ? 1 : 0,
            'expected_return_date' => RegisterSupport::date($data, 'expected_return_date', $errors, false, 'Expected return date'),
            'returned_on' => RegisterSupport::date($data, 'returned_on', $errors, false, 'Returned on'),
            'returned_via' => '',
            'notes' => RegisterSupport::text($data, 'notes', 5000, $errors, false, 'Notes'),
        ];
        if ($values['returned_on'] !== null || ($data['returned_via'] ?? '') !== '') {
            $values['returned_via'] = RegisterSupport::choice($data, 'returned_via', self::MODES, $errors, 'hand', 'Returned via');
        }
        if ($values['doc_type'] !== 'original' && !array_key_exists('is_returnable', $input)) {
            $values['is_returnable'] = 0;
        }
        if ($values['is_returnable'] && $values['doc_type'] !== 'original') {
            $errors['is_returnable'] = 'Only originals can be marked returnable.';
        }
        if (!$values['is_returnable']) {
            $values['expected_return_date'] = $values['returned_on'] = null;
            $values['returned_via'] = '';
        }
        foreach (['expected_return_date' => 'Expected return date', 'returned_on' => 'Returned on'] as $key => $label) {
            if ($values[$key] && $values['doc_date'] && $values[$key] < $values['doc_date']) {
                $errors[$key] = "{$label} cannot be before the document date.";
            }
        }
        if ($errors) {
            throw new InvalidFields($errors);
        }

        $now = Database::timestamp();
        $this->db->beginTransaction();
        try {
            if ($before) {
                $id = $before['id'];
                $sets = implode(', ', array_map(static fn (string $column): string => "`{$column}` = ?", array_keys($values)));
                Database::query($this->db, "UPDATE registers_document SET {$sets}, updated_at = ? WHERE firm_id = ? AND id = ?",
                    [...array_values($values), $now, $this->firmId, $id]);
            } else {
                $id = Database::uuid();
                Database::insert($this->db, 'registers_document', $values + ['id' => $id, 'firm_id' => $this->firmId,
                    'return_note' => '', 'created_by_id' => $actor['id'], 'created_at' => $now, 'updated_at' => $now]);
            }
            RegisterSupport::audit($this->db, $actor, $this->firmId, $before ? 'document.update' : 'document.create', 'RegisterDocument', $id,
                $before ? array_intersect_key($before, $values) : null, $values);
            $this->db->commit();
        } finally {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
        }

        return $this->find($id);
    }

    public function markReturned(array $actor, string $id, array $input): array
    {
        $doc = $this->find($id);
        if (!$doc) {
            throw new RequestProblem(404, ['detail' => 'Not found.']);
        }
        $errors = [];
        $date = RegisterSupport::date($input, 'returned_on', $errors, true, 'Returned on');
        $via = RegisterSupport::choice($input, 'returned_via', self::MODES, $errors, null, 'Returned via');
        $note = RegisterSupport::text($input, 'return_note', 255, $errors, false, 'Note');
        if (!$doc['is_returnable']) {
            $errors['returned_on'] = 'This document is not marked returnable.';
        } elseif ($doc['returned_on']) {
            $errors['returned_on'] = 'This document was already returned on '.$doc['returned_on'].'.';
        }
        if ($date && $date < $doc['doc_date']) {
            $errors['returned_on'] = 'Returned on cannot be before the document date.';
        }
        if ($date && $date > RegisterSupport::today($this->firm)->format('Y-m-d')) {
            $errors['returned_on'] = 'Returned on cannot be in the future.';
        }
        if ($errors) {
            throw new InvalidFields($errors);
        }
        $this->db->beginTransaction();
        try {
            Database::query($this->db, 'UPDATE registers_document SET returned_on = ?, returned_via = ?, return_note = ?, updated_at = ?
                WHERE firm_id = ? AND id = ? AND returned_on IS NULL', [$date, $via, $note, Database::timestamp(), $this->firmId, $id]);
            RegisterSupport::audit($this->db, $actor, $this->firmId, 'document.returned', 'RegisterDocument', $id, null,
                ['returned_on' => $date, 'returned_via' => $via, 'return_note' => $note]);
            $this->db->commit();
        } finally {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
        }

        return $this->find($id);
    }

    public function delete(array $actor, string $id): void
    {
        $doc = $this->find($id);
        if (!$doc) {
            throw new RequestProblem(404, ['detail' => 'Not found.']);
        }
        $this->db->beginTransaction();
        try {
            Database::query($this->db, 'DELETE FROM registers_document WHERE firm_id = ? AND id = ?', [$this->firmId, $id]);
            RegisterSupport::audit($this->db, $actor, $this->firmId, 'document.delete', 'RegisterDocument', $id,
                array_intersect_key($doc, array_flip(['client_id', 'client_name', 'direction', 'doc_date', 'description', 'doc_type', 'is_returnable', 'returned_on'])));
            $this->db->commit();
        } finally {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
        }
    }

    /** CSV headers and rows with human labels. */
    public function csv(array $filters): array
    {
        $rows = [];
        foreach ($this->rows($filters) as $row) {
            $line = [];
            foreach (array_keys(self::CSV_COLUMNS) as $key) {
                $line[] = match ($key) {
                    'direction' => self::DIRECTIONS[$row['direction']] ?? $row['direction'],
                    'doc_type' => self::TYPES[$row['doc_type']] ?? $row['doc_type'],
                    'mode', 'returned_via' => self::MODES[$row[$key]] ?? $row[$key],
                    'is_returnable' => $row['is_returnable'] ? 'Yes' : 'No',
                    default => (string) ($row[$key] ?? ''),
                };
            }
            $rows[] = $line;
        }

        return [array_values(self::CSV_COLUMNS), $rows];
    }
}
