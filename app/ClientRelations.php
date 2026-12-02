<?php

declare(strict_types=1);

namespace FirmFlow;

use PDO;
use PDOException;

final class ClientRelations
{
    public const ROLES = [
        'owner' => 'Owner / Proprietor', 'director' => 'Director / Partner',
        'accountant' => 'Accountant / Manager', 'other' => 'Other',
    ];

    public function __construct(private readonly PDO $db, private readonly Clients $clients) {}

    public function groups(string $method, ?string $id, array $actor, array $input, Http $http, string $path): never
    {
        if (!Clients::mayManage($actor)) {
            Http::json(['detail' => 'You do not have permission to perform this action.'], 403);
        }
        $firmId = $actor['firm_id'];
        $from = 'FROM clients_clientgroup g WHERE g.firm_id = ?';
        $select = 'SELECT g.id, g.name, g.created_at, (SELECT COUNT(*) FROM clients_client c
            WHERE c.client_group_id = g.id AND c.firm_id = g.firm_id) AS client_count ';
        $read = fn (string $group) => Database::query($this->db, $select.$from.' AND g.id = ?', [$firmId, $group])->fetch();
        $serialize = static function (array $row): array {
            $row['created_at'] = Auth::iso($row['created_at']);
            return $row;
        };
        if ($method === 'GET' && !$id) {
            $count = (int) Database::query($this->db, 'SELECT COUNT(*) '.$from, [$firmId])->fetchColumn();
            $page = Page::for($count, $http, $path);
            $rows = Database::query($this->db, $select.$from.' ORDER BY g.name, g.id'.$page->limit(), [$firmId])->fetchAll();
            Http::json($page->result(array_map($serialize, $rows)));
        }
        $group = $id ? $read($id) : null;
        if ($id && !$group) {
            Http::json(['detail' => 'Not found.'], 404);
        }
        if ($method === 'GET') {
            Http::json($serialize($group));
        }
        if ($method === 'DELETE' && $id) {
            Database::query($this->db, 'DELETE FROM clients_clientgroup WHERE id = ? AND firm_id = ?', [$id, $firmId]);
            http_response_code(204);
            exit;
        }
        if (($id && !in_array($method, ['PATCH', 'PUT'], true)) || (!$id && $method !== 'POST')) {
            Http::json(['detail' => 'Method not allowed.'], 405);
        }

        $name = $input['name'] ?? ($method === 'PATCH' ? $group['name'] : '');
        if (!is_string($name) || trim($name) === '' || mb_strlen($name) > 150) {
            Http::json(['name' => ['Enter a group name of up to 150 characters.']], 400);
        }
        try {
            if ($id) {
                Database::query($this->db, 'UPDATE clients_clientgroup SET name = ?, updated_at = UTC_TIMESTAMP()
                    WHERE id = ? AND firm_id = ?', [trim($name), $id, $firmId]);
                Http::json($serialize($read($id)));
            }
            $id = Database::uuid();
            Database::query($this->db, 'INSERT INTO clients_clientgroup (id, firm_id, name, created_at, updated_at)
                VALUES (?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())', [$id, $firmId, trim($name)]);
        } catch (PDOException $error) {
            if (($error->errorInfo[1] ?? null) === 1062) {
                Http::json(['name' => ['The name has already been taken.']], 400);
            }
            throw $error;
        }
        Http::json($serialize($read($id)), 201);
    }

    public function contacts(string $method, ?string $id, array $actor, ?array $firm, array $input, Http $http, string $path): never
    {
        [$scope, $bind] = $this->clients->scope($actor, $firm, false);
        $source = 'FROM clients_clientcontact x JOIN clients_client c ON c.id = x.client_id WHERE '.$scope;
        $client = $_GET['client_id'] ?? null;
        if (is_string($client) && $client !== '') {
            $source .= ' AND x.client_id = ?';
            $bind[] = $client;
        }
        $read = fn (string $contactId) => Database::query($this->db, "SELECT x.* {$source} AND x.id = ?", [...$bind, $contactId])->fetch();
        if ($method === 'GET' && !$id) {
            $count = (int) Database::query($this->db, 'SELECT COUNT(*) '.$source, $bind)->fetchColumn();
            $page = Page::for($count, $http, $path);
            $rows = Database::query($this->db, 'SELECT x.* '.$source.' ORDER BY x.is_primary DESC, x.name, x.id'.$page->limit(), $bind)->fetchAll();
            Http::json($page->result(array_map(self::contact(...), $rows)));
        }
        if ($method !== 'GET' && !Clients::mayManage($actor)) {
            Http::json(['detail' => 'You do not have permission to perform this action.'], 403);
        }
        if ($id && !($contact = $read($id))) {
            Http::json(['detail' => 'Not found.'], 404);
        }
        if ($method === 'GET') {
            Http::json(self::contact($contact));
        }
        if ($method === 'DELETE' && $id) {
            Database::query($this->db, 'DELETE x FROM clients_clientcontact x JOIN clients_client c ON c.id = x.client_id
                WHERE x.id = ? AND c.firm_id = ?', [$id, $actor['firm_id']]);
            http_response_code(204);
            exit;
        }
        if (($id && !in_array($method, ['PATCH', 'PUT'], true)) || (!$id && $method !== 'POST')) {
            Http::json(['detail' => 'Method not allowed.'], 405);
        }
        $fields = $this->contactFields($input, $actor, $firm, $method !== 'PATCH');
        $stamp = gmdate('Y-m-d H:i:s');
        $created = $id === null;
        if ($created) {
            $id = Database::uuid();
            Database::insert($this->db, 'clients_clientcontact', ['id' => $id, 'created_at' => $stamp, 'updated_at' => $stamp] + $fields);
        } elseif ($fields) {
            $set = implode(', ', array_map(static fn ($field) => 'x.`'.$field.'` = ?', array_keys($fields)));
            Database::query($this->db, 'UPDATE clients_clientcontact x JOIN clients_client c ON c.id = x.client_id
                SET '.$set.', x.updated_at = ? WHERE x.id = ? AND c.firm_id = ?', [...array_values($fields), $stamp, $id, $actor['firm_id']]);
        }

        $result = Database::query($this->db, 'SELECT x.* FROM clients_clientcontact x
            JOIN clients_client c ON c.id = x.client_id WHERE x.id = ? AND c.firm_id = ?', [$id, $actor['firm_id']])->fetch();
        if (!$result) {
            Http::json(['detail' => 'Not found.'], 404);
        }
        Http::json(self::contact($result), $created ? 201 : 200);
    }

    private function contactFields(array $input, array $actor, ?array $firm, bool $required): array
    {
        $data = [];
        $errors = [];
        foreach (['name' => 150, 'email' => 254, 'phone' => 25] as $field => $max) {
            if (!array_key_exists($field, $input) && !($required && $field === 'name')) {
                continue;
            }
            $value = $input[$field] ?? '';
            if (!is_string($value) || mb_strlen($value) > $max || ($field === 'name' && trim($value) === '')
                || ($field === 'email' && trim($value) !== '' && !filter_var(trim($value), FILTER_VALIDATE_EMAIL))) {
                $errors[$field] = ['Enter a valid '.$field.'.'];
            } else {
                $data[$field] = trim($value);
            }
        }
        if ($required || array_key_exists('client', $input)) {
            $client = $input['client'] ?? null;
            if (!is_string($client) || !$this->clients->find($actor, $firm, $client)) {
                $errors['client'] = ['The selected client is invalid.'];
            } else {
                $data['client_id'] = $client;
            }
        }
        if (array_key_exists('role', $input)) {
            $role = $input['role'];
            if (!is_string($role) || !isset(self::ROLES[$role])) {
                $errors['role'] = ['The selected role is invalid.'];
            } else {
                $data['role'] = $role;
            }
        }
        foreach (['is_primary', 'receives_task_emails'] as $field) {
            if (!array_key_exists($field, $input)) {
                continue;
            }
            if (!in_array($input[$field], [0, 1, '0', '1', true, false], true)) {
                $errors[$field] = ['The field must be true or false.'];
            } else {
                $data[$field] = (int) $input[$field];
            }
        }
        if ($errors) {
            Http::json($errors, 400);
        }

        return $data;
    }

    public static function contact(array $row): array
    {
        return array_intersect_key($row, array_flip(['id', 'name', 'role', 'email', 'phone'])) + [
            'is_primary' => (bool) $row['is_primary'], 'receives_task_emails' => (bool) $row['receives_task_emails'],
            'client' => $row['client_id'], 'created_at' => Auth::iso($row['created_at']),
        ];
    }
}
