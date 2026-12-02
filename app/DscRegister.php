<?php

declare(strict_types=1);

namespace FirmFlow;

use DateTimeImmutable;
use PDO;

/** Digital Signature Certificate register: tokens the firm holds for clients, their expiry and custody. */
final class DscRegister
{
    public const CLASSES = ['class3' => 'Class 3', 'class2' => 'Class 2', 'dgft' => 'DGFT'];
    public const TYPES = ['signing' => 'Signing', 'encryption' => 'Encryption', 'both' => 'Signing + Encryption'];
    public const AUTHORITIES = ['emudhra' => 'eMudhra', 'capricorn' => 'Capricorn', 'sify' => 'Sify', 'ncode' => '(n)Code',
        'pantasign' => 'Pantasign', 'other' => 'Other'];
    public const CUSTODY = ['office' => 'In office', 'client' => 'With client', 'staff' => 'With staff'];
    public const STATUSES = ['expired' => 'Expired', 'expiring30' => 'Expiring ≤ 30 days', 'expiring90' => 'Expiring 31–90 days', 'valid' => 'Valid'];
    public const PAGE_SIZE = 50;

    private readonly string $firmId;

    public function __construct(private readonly PDO $db, private readonly array $firm, private readonly ?PanEncryption $pan = null)
    {
        $this->firmId = $firm['id'];
    }

    /** Status key for a validity end date relative to the firm's today. */
    public static function status(string $validTo, DateTimeImmutable $today): string
    {
        $day = $today->format('Y-m-d');
        return match (true) {
            $validTo < $day => 'expired',
            $validTo <= $today->modify('+30 days')->format('Y-m-d') => 'expiring30',
            $validTo <= $today->modify('+90 days')->format('Y-m-d') => 'expiring90',
            default => 'valid',
        };
    }

    public static function daysLeft(string $validTo, DateTimeImmutable $today): int
    {
        return (int) $today->diff(new DateTimeImmutable($validTo, $today->getTimezone()))->format('%r%a');
    }

    /** Normalised list filters; unknown values are dropped. */
    public function filters(array $input): array
    {
        $pick = static fn (string $key, array $allowed): string => is_string($input[$key] ?? null) && array_key_exists($input[$key], $allowed) ? $input[$key] : '';

        return [
            'search' => is_string($input['search'] ?? null) ? mb_substr(trim($input['search']), 0, 100) : '',
            'status' => $pick('status', self::STATUSES),
            'authority' => $pick('authority', self::AUTHORITIES),
            'custody' => $pick('custody', self::CUSTODY + ['out' => 'Out of office']),
            'active' => $pick('active', ['all' => 'All', 'inactive' => 'Inactive']),
            'client' => RegisterSupport::uuid($input['client'] ?? null) ?? '',
        ];
    }

    /** @return array{0:string,1:array} */
    private function where(array $filters): array
    {
        $where = ['d.firm_id = ?'];
        $bind = [$this->firmId];
        $today = RegisterSupport::today($this->firm);
        $day = $today->format('Y-m-d');
        $d30 = $today->modify('+30 days')->format('Y-m-d');
        $d90 = $today->modify('+90 days')->format('Y-m-d');
        match ($filters['active']) {
            'all' => null,
            'inactive' => $where[] = 'd.is_active = 0',
            default => $where[] = 'd.is_active = 1',
        };
        if ($filters['search'] !== '') {
            $like = RegisterSupport::like($filters['search']);
            $search = ["LOWER(d.holder_name) LIKE ? ESCAPE '!'", "LOWER(d.token_serial) LIKE ? ESCAPE '!'", "LOWER(d.storage_location) LIKE ? ESCAPE '!'",
                "EXISTS (SELECT 1 FROM registers_dscclient l JOIN clients_client c ON c.id = l.client_id AND c.firm_id = d.firm_id
                    WHERE l.dsc_id = d.id AND LOWER(c.name) LIKE ? ESCAPE '!')"];
            array_push($bind, $like, $like, $like, $like);
            $pan = strtoupper($filters['search']);
            if ($this->pan && (new ClientIdentifiers())->isPan($pan)) {
                $search[] = 'd.holder_pan_hash = ?';
                $bind[] = $this->pan->blindIndex($pan);
            }
            $where[] = '('.implode(' OR ', $search).')';
        }
        switch ($filters['status']) {
            case 'expired': $where[] = 'd.valid_to < ?'; $bind[] = $day; break;
            case 'expiring30': $where[] = 'd.valid_to >= ? AND d.valid_to <= ?'; array_push($bind, $day, $d30); break;
            case 'expiring90': $where[] = 'd.valid_to > ? AND d.valid_to <= ?'; array_push($bind, $d30, $d90); break;
            case 'valid': $where[] = 'd.valid_to > ?'; $bind[] = $d90; break;
        }
        if ($filters['authority'] !== '') {
            $where[] = 'd.authority = ?';
            $bind[] = $filters['authority'];
        }
        if ($filters['custody'] === 'out') {
            $where[] = "d.custody <> 'office'";
        } elseif ($filters['custody'] !== '') {
            $where[] = 'd.custody = ?';
            $bind[] = $filters['custody'];
        }
        if ($filters['client'] !== '') {
            $where[] = 'EXISTS (SELECT 1 FROM registers_dscclient l WHERE l.dsc_id = d.id AND l.client_id = ?)';
            $bind[] = $filters['client'];
        }

        return [implode(' AND ', $where), $bind];
    }

    public function count(array $filters): int
    {
        [$where, $bind] = $this->where($filters);

        return (int) Database::query($this->db, "SELECT COUNT(*) FROM registers_dsc d WHERE {$where}", $bind)->fetchColumn();
    }

    public function rows(array $filters, int $limit, int $offset): array
    {
        [$where, $bind] = $this->where($filters);
        $rows = Database::query($this->db, "SELECT d.*, u.full_name AS custody_user_name FROM registers_dsc d
            LEFT JOIN accounts_user u ON u.id = d.custody_user_id AND u.firm_id = d.firm_id
            WHERE {$where} ORDER BY d.valid_to, d.holder_name, d.id LIMIT {$limit} OFFSET {$offset}", $bind)->fetchAll();

        return $this->withClients($rows);
    }

    /** Counts for the expiry strip (active DSCs only). */
    public function summary(): array
    {
        $today = RegisterSupport::today($this->firm);
        $day = $today->format('Y-m-d');
        $d30 = $today->modify('+30 days')->format('Y-m-d');
        $d90 = $today->modify('+90 days')->format('Y-m-d');
        $row = Database::query($this->db, "SELECT COUNT(*) AS total,
            COALESCE(SUM(valid_to < ?), 0) AS expired,
            COALESCE(SUM(valid_to >= ? AND valid_to <= ?), 0) AS expiring30,
            COALESCE(SUM(valid_to > ? AND valid_to <= ?), 0) AS expiring90,
            COALESCE(SUM(valid_to > ?), 0) AS valid,
            COALESCE(SUM(custody <> 'office'), 0) AS `out`
            FROM registers_dsc WHERE firm_id = ? AND is_active = 1", [$day, $day, $d30, $d30, $d90, $d90, $this->firmId])->fetch();

        return array_map('intval', $row);
    }

    /** Active DSCs expiring between today and +$days (for the dashboard and digest). */
    public function expiring(int $days = 30): array
    {
        $today = RegisterSupport::today($this->firm);

        return Database::query($this->db, 'SELECT id, holder_name, valid_to FROM registers_dsc WHERE firm_id = ? AND is_active = 1
            AND valid_to >= ? AND valid_to <= ? ORDER BY valid_to, holder_name',
            [$this->firmId, $today->format('Y-m-d'), $today->modify("+{$days} days")->format('Y-m-d')])->fetchAll();
    }

    public function find(string $id): ?array
    {
        $row = Database::query($this->db, 'SELECT d.*, u.full_name AS custody_user_name FROM registers_dsc d
            LEFT JOIN accounts_user u ON u.id = d.custody_user_id AND u.firm_id = d.firm_id
            WHERE d.firm_id = ? AND d.id = ?', [$this->firmId, $id])->fetch();

        return $row ? $this->withClients([$row])[0] : null;
    }

    private function withClients(array $rows): array
    {
        if (!$rows) {
            return [];
        }
        $ids = array_column($rows, 'id');
        $links = Database::query($this->db, 'SELECT l.dsc_id, c.id, c.name FROM registers_dscclient l
            JOIN clients_client c ON c.id = l.client_id AND c.firm_id = ?
            WHERE l.dsc_id IN ('.implode(',', array_fill(0, count($ids), '?')).') ORDER BY c.name', [$this->firmId, ...$ids])->fetchAll();
        $byDsc = [];
        foreach ($links as $link) {
            $byDsc[$link['dsc_id']][] = ['id' => $link['id'], 'name' => $link['name']];
        }
        foreach ($rows as &$row) {
            $row['clients'] = $byDsc[$row['id']] ?? [];
        }

        return $rows;
    }

    /** DSCs linked to one client, for the client detail panel. */
    public function forClient(string $clientId): array
    {
        return Database::query($this->db, 'SELECT d.id, d.holder_name, d.holder_pan_masked, d.valid_to, d.custody, d.custody_name, d.is_active, d.authority
            FROM registers_dsc d JOIN registers_dscclient l ON l.dsc_id = d.id
            WHERE d.firm_id = ? AND l.client_id = ? ORDER BY d.is_active DESC, d.valid_to', [$this->firmId, $clientId])->fetchAll();
    }

    public function history(string $id): array
    {
        return Database::query($this->db, 'SELECT m.*, r.full_name AS recorded_by_name, c.name AS client_name
            FROM registers_dscmovement m
            LEFT JOIN accounts_user r ON r.id = m.recorded_by_id
            LEFT JOIN clients_client c ON c.id = m.client_id AND c.firm_id = m.firm_id
            WHERE m.firm_id = ? AND m.dsc_id = ? ORDER BY m.occurred_at DESC, m.created_at DESC', [$this->firmId, $id])->fetchAll();
    }

    public function serialize(array $row): array
    {
        $today = RegisterSupport::today($this->firm);
        $out = array_intersect_key($row, array_flip(['id', 'holder_name', 'holder_pan_masked', 'dsc_class', 'dsc_type', 'authority',
            'valid_from', 'valid_to', 'token_serial', 'storage_location', 'password_hint', 'custody', 'custody_name',
            'custody_user_id', 'custody_client_id', 'notes', 'clients']));

        return $out + [
            'is_active' => (bool) $row['is_active'],
            'status' => self::status($row['valid_to'], $today),
            'days_left' => self::daysLeft($row['valid_to'], $today),
            'custody_since' => $row['custody_since'] ? Auth::iso($row['custody_since']) : null,
            'created_at' => Auth::iso($row['created_at']),
            'updated_at' => Auth::iso($row['updated_at']),
        ];
    }

    /** Create (id null) or update a DSC. Returns the saved row. */
    public function save(array $actor, array $input, ?string $id): array
    {
        $before = $id ? $this->find($id) : null;
        if ($id && !$before) {
            throw new RequestProblem(404, ['detail' => 'Not found.']);
        }
        $data = $before ? array_replace($before, ['client_ids' => array_column($before['clients'], 'id')], $input) : $input;
        $errors = [];
        $values = [
            'holder_name' => RegisterSupport::text($data, 'holder_name', 150, $errors, true, 'Holder name'),
            'dsc_class' => RegisterSupport::choice($data, 'dsc_class', self::CLASSES, $errors, 'class3', 'Class'),
            'dsc_type' => RegisterSupport::choice($data, 'dsc_type', self::TYPES, $errors, 'signing', 'Type'),
            'authority' => RegisterSupport::choice($data, 'authority', self::AUTHORITIES, $errors, 'emudhra', 'Issuing authority'),
            'valid_from' => RegisterSupport::date($data, 'valid_from', $errors, true, 'Valid from'),
            'valid_to' => RegisterSupport::date($data, 'valid_to', $errors, true, 'Valid to'),
            'token_serial' => RegisterSupport::text($data, 'token_serial', 100, $errors, false, 'Token serial'),
            'storage_location' => RegisterSupport::text($data, 'storage_location', 100, $errors, false, 'Slot / box'),
            'password_hint' => RegisterSupport::text($data, 'password_hint', 255, $errors, false, 'Password hint'),
            'notes' => RegisterSupport::text($data, 'notes', 5000, $errors, false, 'Notes'),
            'is_active' => RegisterSupport::bool($data, 'is_active', true) ? 1 : 0,
        ];
        if ($values['valid_from'] && $values['valid_to'] && $values['valid_to'] <= $values['valid_from']) {
            $errors['valid_to'] = 'Valid to must be after valid from.';
        }
        if (array_key_exists('password', $input) || array_key_exists('pin', $input) || array_key_exists('token_password', $input)) {
            $errors['password_hint'] = 'Never store the token PIN or password. Save a hint only.';
        }

        $pan = is_string($input['pan'] ?? null) ? strtoupper(trim($input['pan'])) : '';
        if ($pan !== '') {
            if (!(new ClientIdentifiers())->isPan($pan)) {
                $errors['pan'] = 'Invalid PAN format. Must be 5 letters, 4 digits, 1 letter (e.g. ABCDE1234F).';
            } elseif (!$this->pan) {
                $errors['pan'] = 'PAN storage is not configured.';
            } else {
                $values += ['holder_pan_encrypted' => $this->pan->encrypt($pan), 'holder_pan_masked' => $this->pan->mask($pan),
                    'holder_pan_hash' => $this->pan->blindIndex($pan)];
            }
        } elseif (RegisterSupport::bool($input, 'remove_pan', false)) {
            $values += ['holder_pan_encrypted' => '', 'holder_pan_masked' => '', 'holder_pan_hash' => ''];
        }

        $clientIds = $data['client_ids'] ?? [];
        if (!is_array($clientIds) || array_filter($clientIds, static fn ($value) => RegisterSupport::uuid($value) === null)) {
            $errors['client_ids'] = 'Choose valid clients.';
            $clientIds = [];
        }
        $clientIds = array_values(array_unique($clientIds));
        if ($clientIds) {
            $found = (int) Database::query($this->db, 'SELECT COUNT(*) FROM clients_client WHERE firm_id = ? AND id IN ('
                .implode(',', array_fill(0, count($clientIds), '?')).')', [$this->firmId, ...$clientIds])->fetchColumn();
            if ($found !== count($clientIds)) {
                $errors['client_ids'] = 'One or more linked clients do not belong to this practice.';
            }
        }

        $custody = null;
        if (!$before) {
            $custody = $this->custodyInput($input, $errors, 'custody');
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
                Database::query($this->db, "UPDATE registers_dsc SET {$sets}, updated_at = ? WHERE firm_id = ? AND id = ?",
                    [...array_values($values), $now, $this->firmId, $id]);
                if ($values['valid_to'] !== $before['valid_to'] || $values['valid_from'] !== $before['valid_from']) {
                    $this->movement($actor, $id, 'renew', ['purpose' => 'Validity updated', 'old_valid_from' => $before['valid_from'],
                        'old_valid_to' => $before['valid_to'], 'new_valid_to' => $values['valid_to'], 'occurred_at' => $now]);
                }
            } else {
                $id = Database::uuid();
                Database::insert($this->db, 'registers_dsc', $values + [
                    'id' => $id, 'firm_id' => $this->firmId, 'custody' => $custody['custody'], 'custody_name' => $custody['name'],
                    'custody_user_id' => $custody['user_id'], 'custody_client_id' => $custody['client_id'],
                    'custody_since' => $custody['custody'] === 'office' ? null : $now,
                    'created_by_id' => $actor['id'], 'created_at' => $now, 'updated_at' => $now,
                ]);
                if ($custody['custody'] !== 'office') {
                    $this->movement($actor, $id, 'out', ['party_type' => $custody['custody'], 'party_name' => $custody['name'],
                        'party_user_id' => $custody['user_id'], 'client_id' => $custody['client_id'],
                        'purpose' => 'Already out when added to the register', 'occurred_at' => $now]);
                }
            }
            $current = $before ? array_column($before['clients'], 'id') : [];
            $removed = array_diff($current, $clientIds);
            if ($removed) {
                Database::query($this->db, 'DELETE FROM registers_dscclient WHERE dsc_id = ? AND client_id IN ('
                    .implode(',', array_fill(0, count($removed), '?')).')', [$id, ...array_values($removed)]);
            }
            foreach (array_diff($clientIds, $current) as $clientId) {
                Database::insert($this->db, 'registers_dscclient', ['id' => Database::uuid(), 'dsc_id' => $id, 'client_id' => $clientId,
                    'created_at' => $now, 'updated_at' => $now]);
            }
            $snapshot = fn (array $row): array => array_diff_key($row, array_flip(['holder_pan_encrypted', 'holder_pan_hash', 'created_at', 'updated_at', 'clients']));
            $after = $snapshot($values + ['client_ids' => $clientIds]);
            unset($after['holder_pan_encrypted'], $after['holder_pan_hash']);
            RegisterSupport::audit($this->db, $actor, $this->firmId, $before ? 'dsc.update' : 'dsc.create', 'DSC', $id,
                $before ? $snapshot($before) + ['client_ids' => $current] : null, $after);
            $this->db->commit();
        } finally {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
        }

        return $this->find($id);
    }

    /** Reads a custody target (client / staff / office) from input. */
    private function custodyInput(array $input, array &$errors, string $key): array
    {
        $type = RegisterSupport::choice($input, $key, self::CUSTODY, $errors, 'office', 'Custody');
        $result = ['custody' => $type, 'name' => '', 'user_id' => null, 'client_id' => null];
        if ($type === 'staff') {
            $user = RegisterSupport::firmUser($this->db, $this->firmId, RegisterSupport::uuid($input['party_user_id'] ?? null));
            if (!$user) {
                $errors['party_user_id'] = 'Choose an active staff member of this practice.';
            } else {
                $result['user_id'] = $user['id'];
                $result['name'] = $user['full_name'];
            }
        } elseif ($type === 'client') {
            $result['name'] = RegisterSupport::text($input, 'party_name', 150, $errors, true, 'Client contact name');
            $clientId = $input['party_client_id'] ?? null;
            if ($clientId !== null && $clientId !== '') {
                $clientId = RegisterSupport::uuid($clientId);
                $exists = $clientId && Database::query($this->db, 'SELECT 1 FROM clients_client WHERE firm_id = ? AND id = ?',
                    [$this->firmId, $clientId])->fetchColumn();
                if (!$exists) {
                    $errors['party_client_id'] = 'Choose a client of this practice.';
                } else {
                    $result['client_id'] = $clientId;
                }
            }
        }

        return $result;
    }

    private function movement(array $actor, string $dscId, string $direction, array $values): void
    {
        $now = Database::timestamp();
        Database::insert($this->db, 'registers_dscmovement', $values + [
            'id' => Database::uuid(), 'firm_id' => $this->firmId, 'dsc_id' => $dscId, 'direction' => $direction,
            'recorded_by_id' => $actor['id'], 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    /** Hand the token to a client contact or a staff member. */
    public function giveOut(array $actor, string $id, array $input): array
    {
        $errors = [];
        $input['custody'] = $input['party_type'] ?? null;
        if (!in_array($input['custody'], ['client', 'staff'], true)) {
            $errors['party_type'] = 'Choose who receives the DSC: a client contact or a staff member.';
        }
        $target = $errors ? null : $this->custodyInput($input, $errors, 'custody');
        $purpose = RegisterSupport::text($input, 'purpose', 255, $errors, true, 'Purpose');
        $when = RegisterSupport::moment($input, 'occurred_at', $this->firm, $errors);

        return $this->move($actor, $id, $errors, function (array $dsc) use ($actor, $target, $purpose, $when): void {
            if ($dsc['custody'] !== 'office') {
                throw new InvalidFields(['custody' => 'This DSC is already out ('.self::CUSTODY[$dsc['custody']].': '.$dsc['custody_name'].'). Receive it back first.']);
            }
            $this->movement($actor, $dsc['id'], 'out', ['party_type' => $target['custody'], 'party_name' => $target['name'],
                'party_user_id' => $target['user_id'], 'client_id' => $target['client_id'], 'purpose' => $purpose, 'occurred_at' => $when]);
            Database::query($this->db, 'UPDATE registers_dsc SET custody = ?, custody_name = ?, custody_user_id = ?, custody_client_id = ?,
                custody_since = ?, updated_at = ? WHERE firm_id = ? AND id = ?',
                [$target['custody'], $target['name'], $target['user_id'], $target['client_id'], $when, Database::timestamp(), $this->firmId, $dsc['id']]);
            RegisterSupport::audit($this->db, $actor, $this->firmId, 'dsc.give_out', 'DSC', $dsc['id'],
                ['custody' => $dsc['custody']], ['custody' => $target['custody'], 'to' => $target['name'], 'purpose' => $purpose]);
        });
    }

    /** Record the token coming back to the office. */
    public function receiveBack(array $actor, string $id, array $input): array
    {
        $errors = [];
        $name = RegisterSupport::text($input, 'party_name', 150, $errors, false, 'Received from');
        $purpose = RegisterSupport::text($input, 'purpose', 255, $errors, false, 'Remarks');
        $when = RegisterSupport::moment($input, 'occurred_at', $this->firm, $errors);

        return $this->move($actor, $id, $errors, function (array $dsc) use ($actor, $name, $purpose, $when): void {
            if ($dsc['custody'] === 'office') {
                throw new InvalidFields(['custody' => 'This DSC is already in the office.']);
            }
            if ($dsc['custody_since'] && $when < $dsc['custody_since']) {
                throw new InvalidFields(['occurred_at' => 'The return cannot be before the DSC was given out.']);
            }
            $this->movement($actor, $dsc['id'], 'in', ['party_type' => $dsc['custody'], 'party_name' => $name !== '' ? $name : $dsc['custody_name'],
                'party_user_id' => $dsc['custody_user_id'], 'client_id' => $dsc['custody_client_id'], 'purpose' => $purpose, 'occurred_at' => $when]);
            Database::query($this->db, "UPDATE registers_dsc SET custody = 'office', custody_name = '', custody_user_id = NULL,
                custody_client_id = NULL, custody_since = ?, updated_at = ? WHERE firm_id = ? AND id = ?",
                [$when, Database::timestamp(), $this->firmId, $dsc['id']]);
            RegisterSupport::audit($this->db, $actor, $this->firmId, 'dsc.receive_back', 'DSC', $dsc['id'],
                ['custody' => $dsc['custody'], 'with' => $dsc['custody_name']], ['custody' => 'office']);
        });
    }

    private function move(array $actor, string $id, array $errors, \Closure $apply): array
    {
        if ($errors) {
            throw new InvalidFields($errors);
        }
        $this->db->beginTransaction();
        try {
            $dsc = Database::query($this->db, 'SELECT * FROM registers_dsc WHERE firm_id = ? AND id = ? FOR UPDATE', [$this->firmId, $id])->fetch();
            if (!$dsc) {
                throw new RequestProblem(404, ['detail' => 'Not found.']);
            }
            $apply($dsc);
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
        $dsc = $this->find($id);
        if (!$dsc) {
            throw new RequestProblem(404, ['detail' => 'Not found.']);
        }
        $this->db->beginTransaction();
        try {
            Database::query($this->db, 'DELETE FROM registers_dsc WHERE firm_id = ? AND id = ?', [$this->firmId, $id]);
            RegisterSupport::audit($this->db, $actor, $this->firmId, 'dsc.delete', 'DSC', $id, [
                'holder_name' => $dsc['holder_name'], 'valid_to' => $dsc['valid_to'], 'token_serial' => $dsc['token_serial'],
                'client_ids' => array_column($dsc['clients'], 'id'),
            ]);
            $this->db->commit();
        } finally {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
        }
    }
}
