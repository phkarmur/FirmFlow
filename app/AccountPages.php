<?php

declare(strict_types=1);

namespace FirmFlow;

use PDO;

final class AccountPages
{
    public function __construct(private readonly PDO $db) {}

    public function api(string $path, string $method, array $actor, ?array $firm, array $input, Http $http): never
    {
        try {
            $root = '/api/v1/accounts';
            $route = substr($path, strlen($root));
            if ($method === 'GET' && $route === '') {
                $absolute = rtrim($http->config['app_url'], '/').$http->url($root);
                Http::json(['users' => $absolute.'/users/', 'branches' => $absolute.'/branches/']);
            }
            if (!$firm && !$actor['is_superuser']) {
                throw new RequestProblem(403, ['detail' => 'You do not have permission to perform this action.']);
            }
            if ($method === 'GET' && $route === '/users/mentionable') {
                Http::json($firm ? Database::query($this->db, 'SELECT id, full_name, email, designation, system_role
                    FROM accounts_user WHERE firm_id=? AND is_active=1 ORDER BY id', [$firm['id']])->fetchAll() : []);
            }
            if ($method === 'GET' && preg_match('~\A/branches(?:/([a-f0-9-]{36}))?\z~', $route, $matches)) {
                $this->branches($firm, $matches[1] ?? null, $http, $path);
            }
            if (!Auth::isAdmin($actor)) {
                throw new RequestProblem(403, ['detail' => 'You do not have permission to perform this action.']);
            }
            if (!$firm) {
                throw new RequestProblem(404, ['detail' => 'No firm associated with current user.']);
            }
            $settings = new FirmSettings($this->db, $firm);
            $team = new Team($this->db, $firm);
            if ($route === '/firm') {
                if ($method === 'GET') {
                    Http::json($settings->resource());
                } elseif ($method === 'PATCH') {
                    Http::json($settings->update($actor, $input));
                }
            } elseif ($route === '/firm/logo' && in_array($method, ['POST','DELETE'], true)) {
                Http::json($settings->logo($actor, $http->config['public_media'], $method === 'POST' ? ($_FILES['logo'] ?? []) : null));
            } elseif ($route === '/users') {
                if ($method === 'GET') {
                    Http::json($team->directory($http, $path, ui: false));
                } elseif ($method === 'POST') {
                    Http::json($team->save($actor, null, $input), 201);
                }
            } elseif (preg_match('~\A/users/([a-f0-9-]{36})(?:/(move_tasks|set_temporary_password))?\z~', $route, $matches)) {
                $id = $matches[1];
                $action = $matches[2] ?? '';
                if ($action === '' && $method === 'GET') {
                    Http::json((new Auth($this->db))->userResource($team->find($id)));
                } elseif ($action === '' && $method === 'PATCH') {
                    Http::json($team->save($actor, $id, $input));
                } elseif ($method === 'POST' && $action === 'set_temporary_password') {
                    header('Cache-Control: no-store');
                    Http::json($team->temporary($actor, $id));
                } elseif ($method === 'POST' && $action === 'move_tasks') {
                    Http::json((new TeamHandover($this->db, $http->config['pan_key']))->run($team, $actor, $firm, $id, $input));
                }
            }
            Http::json(['detail' => 'Not found.'], 404);
        } catch (RequestProblem $error) {
            Http::json($error->body, $error->status);
        } catch (InvalidFields $error) {
            Http::json(array_map(static fn ($value) => (array) $value, $error->errors), 400);
        }
    }

    private function branches(?array $firm, ?string $id, Http $http, string $path): never
    {
        $source = 'FROM accounts_branch WHERE firm_id=? AND is_active=1';
        $bind = [$firm['id'] ?? null];
        $resource = static fn (array $row) => ['id' => $row['id'], 'name' => $row['name'], 'code' => $row['code'],
            'is_default' => (bool) $row['is_default'], 'is_active' => (bool) $row['is_active'],
            'firm' => $row['firm_id'], 'created_at' => Auth::iso($row['created_at'])];
        if ($id !== null) {
            $row = Database::query($this->db, 'SELECT * '.$source.' AND id=?', [...$bind,$id])->fetch();
            Http::json($row ? $resource($row) : ['detail' => 'Not found.'], $row ? 200 : 404);
        }
        $page = Page::for((int) Database::query($this->db, 'SELECT COUNT(*) '.$source, $bind)->fetchColumn(), $http, $path);
        $rows = Database::query($this->db, 'SELECT * '.$source.' ORDER BY id'.$page->limit(), $bind)->fetchAll();
        Http::json($page->result(array_map($resource,$rows)));
    }

    public function render(string $path, array $actor, ?array $firm, Http $http): never
    {
        if (!$firm || !Auth::isAdmin($actor)) {
            Http::fail(403, 'You do not have permission to perform this action.');
        }
        $viewDir = dirname(__DIR__).'/views';
        try {
            if ($path === '/settings') {
                $title = 'Firm settings';
                $view = 'settings';
                $catalog = new ServiceCatalog($this->db, $firm);
                $events = array_map(fn ($row) => $catalog->serialize(CatalogSection::Calendar, $row), $catalog->rows(CatalogSection::Calendar));
                $canManage = true;
                $canEdit = Auth::isSuperadmin($actor);
                $hasTasks = (new FirmSettings($this->db, $firm))->resource()['has_tasks'];
            } else {
                $team = new Team($this->db, $firm);
                $roles = Auth::isSuperadmin($actor) ? Team::LABELS : array_diff_key(Team::LABELS,['superadmin'=>true]);
                if ($path === '/team') {
                    $title = 'Team Members';
                    $view = 'team';
                    $params = $_GET;
                    unset($params['fragment']);
                    $directory = $team->directory($http, $path, ui: true, filters: $params);
                    $counts = Database::query($this->db, "SELECT COUNT(*) AS total, COUNT(CASE WHEN is_active=1 THEN 1 END) AS active,
                        COUNT(CASE WHEN system_role IN ('admin','superadmin') THEN 1 END) AS admins,
                        COUNT(CASE WHEN system_role='staff' THEN 1 END) AS staff FROM accounts_user WHERE firm_id=?", [$firm['id']])->fetch();
                    $branches = Database::query($this->db, 'SELECT id,name FROM accounts_branch WHERE firm_id=? AND is_active=1 ORDER BY name', [$firm['id']])->fetchAll();
                    if (($_GET['fragment'] ?? null) === 'directory') {
                        require $viewDir.'/team-directory.php';
                        exit;
                    }
                } elseif (preg_match('~\A/team/([a-f0-9-]{36})/edit\z~', $path, $matches)) {
                    $target = $team->find($matches[1]);
                    if (!Team::manage($actor,$target)) {
                        throw new RequestProblem(403, ['detail'=>'You do not have permission to perform this action.']);
                    }
                    $action = $_GET['action'] ?? 'edit';
                    $self = $target['id'] === $actor['id'];
                    if (!in_array($action, ['edit','move','deactivate','reactivate','password'], true)
                        || $action === 'reactivate' && $target['is_active']
                        || in_array($action,['move','deactivate','password'],true) && !$target['is_active']) {
                        throw new RequestProblem(404,['detail'=>'Not found.']);
                    }
                    if ($self && in_array($action,['password','deactivate','reactivate'],true)) {
                        throw new RequestProblem(403,['detail'=>'You do not have permission to perform this action.']);
                    }
                    $handover = Database::query($this->db, "SELECT id,full_name,CONCAT(full_name, IF(designation='', '', CONCAT(' · ',designation))) AS label FROM accounts_user
                        WHERE firm_id=? AND is_active=1 AND id<>? ORDER BY full_name", [$firm['id'],$target['id']])->fetchAll();
                    $title = $target['full_name'];
                    $view = 'team-edit';
                    $breadcrumbs = ['Team' => $http->url('/team'), $title => null];
                    if (filter_var($_GET['fragment'] ?? false,FILTER_VALIDATE_BOOLEAN)) {
                        require $viewDir.'/team-action.php';
                        exit;
                    }
                } else {
                    Http::fail(404, 'Not found.');
                }
            }
            require $viewDir.'/workspace.php';
            exit;
        } catch (RequestProblem $error) {
            Http::fail($error->status, $error->getMessage());
        }
    }
}
