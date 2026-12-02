<?php

declare(strict_types=1);

namespace FirmFlow;

use PDO;

final class ClientPages
{
    public function __construct(private readonly PDO $db, private readonly Clients $clients, private readonly string $panKey) {}

    public function api(string $path, string $method, array $actor, ?array $firm, array $input, Http $http): never
    {
        if (!$actor['firm_id'] && !$actor['is_superuser']) {
            Http::json(['detail' => 'You do not have permission to perform this action.'], 403);
        }
        $suffix = substr($path, strlen('/api/v1/clients'));
        $suffix = $suffix === '' ? '' : substr($suffix, 1);
        if ($method === 'GET' && $suffix === '') {
            $picker = ($_GET['picker'] ?? null) === 'true';
            $list = $this->clients->list($actor, $firm, $_GET, $picker);
            $page = Page::for($this->clients->count($list), $http, $path);
            $rows = array_map(fn (array $row) => $this->clients->serialize($row, $picker ? 'picker' : 'list'),
                $this->clients->rows($list, $page->limit()));
            Http::json($page->result($rows));
        }

        if (preg_match('~\A(groups|contacts)(?:/([a-f0-9-]{36}))?\z~', $suffix, $route)) {
            $relations = new ClientRelations($this->db, $this->clients);
            if ($route[1] === 'groups') {
                $relations->groups($method, $route[2] ?? null, $actor, $input, $http, $path);
            }
            $relations->contacts($method, $route[2] ?? null, $actor, $firm, $input, $http, $path);
        }

        if (($method === 'GET' && $suffix === 'download_template') || ($method === 'POST' && $suffix === 'import_spreadsheet')) {
            if (!Clients::mayManage($actor) || !$firm) {
                Http::json(['detail' => 'You do not have permission to perform this action.'], 403);
            }
            $importer = new ClientImport($this->db, $this->clients, new PanEncryption($this->panKey));
            if ($method === 'GET') {
                $importer->template();
            }
            try {
                Http::json($importer->import($actor, $firm, $_FILES['file'] ?? []));
            } catch (InvalidFields $error) {
                Http::json(array_map(static fn ($problem) => (array) $problem, $error->errors), 400);
            }
        }

        $id = $action = null;
        if (preg_match('~\A([a-f0-9-]{36})(?:/(summary|reveal_pan))?\z~', $suffix, $matches)) {
            $id = $matches[1];
            $action = $matches[2] ?? null;
        } elseif ($suffix !== '') {
            Http::json(['detail' => 'Not found.'], 404);
        }
        if ($method === 'GET' && $id) {
            $client = $this->clients->find($actor, $firm, $id);
            if (!$client || $action === 'reveal_pan') {
                Http::json(['detail' => 'Not found.'], 404);
            }
            $payload = $action === 'summary' ? $this->clients->summary($actor, $firm, $id) : $this->clients->serialize($client);
            Http::json($payload);
        }

        if (!Clients::mayManage($actor)) {
            Http::json(['detail' => 'You do not have permission to perform this action.'], 403);
        }
        try {
            if ($method === 'POST' && $action === 'reveal_pan' && $id) {
                $client = $this->clients->find($actor, $firm, $id);
                if (!$client) {
                    Http::json(['detail' => 'Not found.'], 404);
                }
                [$status, $result] = $this->clients->reveal($actor, $client, $input['reason'] ?? null);
                Http::json($result, $status);
            }
            if (($method === 'POST' && $suffix === '') || (in_array($method, ['PUT', 'PATCH'], true) && $id && !$action)) {
                [$status, $result] = $this->clients->save($actor, $input, $id, $method);
                Http::json($result, $status);
            }
            if ($method === 'DELETE' && $id && !$action) {
                [$status, $result] = $this->clients->delete($actor, $id);
                if ($status === 204) {
                    http_response_code(204);
                    exit;
                }
                Http::json($result, $status);
            }
        } catch (InvalidFields $error) {
            Http::json(array_map(static fn ($problem) => (array) $problem, $error->errors), 400);
        }

        Http::json(['detail' => 'Method not allowed.'], 405);
    }

    public function render(string $path, array $actor, ?array $firm, Http $http): never
    {
        if (!$actor['firm_id'] && !$actor['is_superuser']) {
            Http::fail(403, 'You do not have permission to perform this action.');
        }
        $canManage = Clients::mayManage($actor);
        $types = Clients::TYPES;
        $fragment = ($_GET['fragment'] ?? '');
        $params = $_GET;
        unset($params['fragment']);
        $viewPath = dirname(__DIR__).'/views';
        $view = 'client-directory';
        if ($path === '/clients') {
            $title = 'Clients Directory';
            $list = $this->clients->list($actor, $firm, $params, false);
            $total = $this->clients->count($list);
            $lastPage = max(1, (int) ceil($total / 50));
            $requested = $params['page'] ?? null;
            $page = is_scalar($requested) ? (filter_var($requested, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1) : 1;
            $offset = $page > $lastPage ? 0 : ($page - 1) * 50;
            $rows = $page > $lastPage ? [] : $this->clients->rows($list, ' LIMIT 50 OFFSET '.$offset);
            if ($fragment === 'directory') {
                require $viewPath.'/client-directory-rows.php';
                exit;
            }
        } elseif ($path === '/clients/groups') {
            if (!$canManage) {
                Http::fail(403, 'You do not have permission to perform this action.');
            }
            $heading = $title = 'Client groups';
            $part = 'client-groups';
            $view = 'client-action';
            $groups = $this->groupNames($actor['firm_id']);
        } elseif ($path === '/clients/new') {
            if (!$canManage) {
                Http::fail(403, 'You do not have permission to perform this action.');
            }
            $heading = $title = 'New client';
            $part = filter_var($fragment, FILTER_VALIDATE_BOOLEAN) ? 'client-registration' : 'client-edit';
            $client = null;
            $groups = $this->groupNames($actor['firm_id']);
            $breadcrumbs = ['Clients' => $http->url('/clients'), $title => null];
            $view = 'client-action';
        } elseif (preg_match('~\A/clients/([a-f0-9-]{36})(?:/(edit|delete|reveal))?\z~', $path, $match)) {
            $action = $match[2] ?? 'detail';
            if ($action !== 'detail' && !$canManage) {
                Http::fail(403, 'You do not have permission to perform this action.');
            }
            $client = $this->clients->find($actor, $firm, $match[1]);
            if (!$client) {
                Http::fail(404, 'Not found.');
            }
            $title = $heading = match ($action) {
                'edit' => 'Edit client',
                'delete' => 'Delete client',
                'reveal' => 'Admin PAN Decryption',
                default => $client['name'],
            };
            $part = 'client-'.$action;
            $view = 'client-action';
            if ($action === 'edit') {
                $heading = 'Edit '.$client['name'];
            }
            if (in_array($action, ['detail', 'edit'], true)) {
                $breadcrumbs = ['Clients' => $http->url('/clients'), $title => null];
            }
            $detail = $this->clients->serialize($client);
            $summary = $action === 'detail' ? $this->clients->summary($actor, $firm, $client['id']) : [];
            $groups = $canManage && in_array($action, ['edit', 'detail'], true) ? $this->groupNames($actor['firm_id']) : [];
            $contactRoles = ClientRelations::ROLES;
        } else {
            Http::fail(404, 'Not found.');
        }
        if (isset($part) && filter_var($fragment, FILTER_VALIDATE_BOOLEAN)) {
            require $viewPath.'/'.$part.'.php';
            exit;
        }
        require $viewPath.'/workspace.php';
        exit;
    }

    private function groupNames(string $firmId): array
    {
        return Database::query($this->db, 'SELECT g.id, g.name, (SELECT COUNT(*) FROM clients_client c
            WHERE c.client_group_id = g.id AND c.firm_id = g.firm_id) AS client_count
            FROM clients_clientgroup g WHERE g.firm_id = ? ORDER BY g.name', [$firmId])->fetchAll();
    }
}
