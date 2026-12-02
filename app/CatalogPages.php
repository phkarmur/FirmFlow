<?php

declare(strict_types=1);

namespace FirmFlow;

use PDO;

final class CatalogPages
{
    public function __construct(private readonly PDO $db) {}

    public function api(string $path, string $method, array $actor, ?array $firm, array $input, Http $http): never
    {
        if (!$firm) {
            Http::json(['detail' => 'You do not have permission to perform this action.'], 403);
        }
        $catalog = new ServiceCatalog($this->db, $firm);
        $manage = Auth::isAdmin($actor);
        $prefix = '/api/v1/services';
        $suffix = substr($path, strlen($prefix));

        try {
            if ($method === 'GET' && $suffix === '') {
                $routes = [];
                foreach (CatalogSection::cases() as $section) {
                    $routes[$section->value] = rtrim($http->config['app_url'], '/').$http->url($prefix.'/'.$section->value.'/');
                }
                Http::json($routes);
            }
            if ($method === 'GET' && $suffix === '/task-types/flat_list') {
                Http::json($catalog->flat());
            }
            if ($method === 'POST' && preg_match('~\A/task-types/([a-f0-9-]{36})/reorder_(milestones|todos)\z~', $suffix, $route)) {
                if (!$manage) {
                    throw new RequestProblem(403, ['detail' => 'You do not have permission to perform this action.']);
                }
                Http::json($catalog->reorder($route[1], $route[2] === 'milestones' ? CatalogSection::Milestones : CatalogSection::Checklists, $input));
            }
            if (preg_match('~\A/([a-z-]+)(?:/([a-f0-9-]{36}))?\z~', $suffix, $route) !== 1 || !($section = CatalogSection::tryFrom($route[1]))) {
                throw new RequestProblem(404, ['detail' => 'Not found.']);
            }
            $id = $route[2] ?? null;
            if (($method !== 'GET' || in_array($section, [CatalogSection::Milestones, CatalogSection::Checklists], true)) && !$manage) {
                throw new RequestProblem(403, ['detail' => 'You do not have permission to perform this action.']);
            }
            if ($method === 'GET' && $id !== null) {
                $row = $catalog->row($section, $id, $_GET);
                Http::json($row ? $catalog->serialize($section, $row) : ['detail' => 'Not found.'], $row ? 200 : 404);
            }
            if ($method === 'GET') {
                if ($section === CatalogSection::Calendar) {
                    $rows = array_map(fn ($row) => $catalog->serialize($section, $row), $catalog->rows($section, $_GET));
                    if (($_GET['active'] ?? null) === 'true') {
                        usort($rows, static fn ($a, $b) => [$a['next_due_date'], $a['sort_order']] <=> [$b['next_due_date'], $b['sort_order']]);
                    }
                    Http::json($rows);
                }
                $page = Page::for($catalog->count($section, $_GET), $http, $path);
                $rows = array_map(fn ($row) => $catalog->serialize($section, $row), $catalog->rows($section, $_GET, limit: $page->limit()));
                Http::json($page->result($rows));
            }
            if ($method === 'POST' && $id === null || in_array($method, ['PATCH', 'PUT'], true) && $id !== null) {
                Http::json($catalog->save($section, $method, $input, $_GET, $id), $id === null ? 201 : 200);
            }
            if ($method === 'DELETE' && $id !== null) {
                $catalog->delete($section, $id, $_GET);
                http_response_code(204);
                exit;
            }
            Http::json(['detail' => 'Method not allowed.'], 405);
        } catch (InvalidFields $error) {
            Http::json(array_map(static fn ($value) => (array) $value, $error->errors), 400);
        } catch (RequestProblem $error) {
            Http::json($error->body, $error->status);
        }
    }

    public function render(string $path, array $actor, ?array $firm, Http $http): never
    {
        if (!$firm) {
            Http::fail(403, 'You do not have permission to perform this action.');
        }
        $catalog = new ServiceCatalog($this->db, $firm);
        $canManage = Auth::isAdmin($actor);
        $viewDir = dirname(__DIR__).'/views';
        $labels = $catalog->rows(CatalogSection::IssueLabels, ['include_inactive' => 'true']);
        if ($path === '/services') {
            $title = 'Service catalogue';
            $view = 'catalog';
            $page = Page::for($catalog->count(CatalogSection::Categories, []), $http, $path, 100);
            $categories = array_map(fn ($row) => $catalog->serialize(CatalogSection::Categories, $row), $catalog->rows(CatalogSection::Categories, limit: $page->limit()));
            $paging = $page->result([]);
            $selection = $_GET['task_type'] ?? null;
            $typeRow = is_string($selection) ? $catalog->row(CatalogSection::TaskTypes, $selection) : null;
            $type = $typeRow ? $catalog->serialize(CatalogSection::TaskTypes, $typeRow) : null;
        } elseif ($path === '/services/calendar') {
            $title = 'Compliance calendar';
            $view = 'catalog-calendar';
            $events = array_map(fn ($row) => $catalog->serialize(CatalogSection::Calendar, $row),
                $catalog->rows(CatalogSection::Calendar, $canManage ? [] : ['active' => 'true']));
            $breadcrumbs = ['Services' => $http->url('/services'), 'Compliance calendar' => null];
        } elseif (preg_match('~\A/services/task-types/([a-f0-9-]{36})\z~', $path, $route)) {
            $row = $catalog->row(CatalogSection::TaskTypes, $route[1]);
            if (!$row) {
                Http::fail(404, 'Not found.');
            }
            $type = $catalog->serialize(CatalogSection::TaskTypes, $row);
            $title = $type['name'];
            $view = 'catalog-type';
            $breadcrumbs = ['Services' => $http->url('/services'), $type['name'] => null];
        } elseif (preg_match('~\A/services/([a-z-]+)/(new|([a-f0-9-]{36})/edit)\z~', $path, $route) && ($section = CatalogSection::tryFrom($route[1]))) {
            if (!$canManage) {
                Http::fail(403, 'You do not have permission to perform this action.');
            }
            $id = $route[3] ?? null;
            $row = $id === null ? null : $catalog->row($section, $id, ['include_inactive' => 'true']);
            if ($id !== null && !$row) {
                Http::fail(404, 'Not found.');
            }
            $record = $row ? $catalog->serialize($section, $row) : null;
            $title = ($record ? 'Edit ' : 'Add ').strtolower($section->label());
            $fragment = filter_var($_GET['fragment'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $inline = false;
            if ($fragment) {
                require $viewDir.'/catalog-form.php';
                exit;
            }
            $view = 'catalog-edit';
            $breadcrumbs = ['Services' => $http->url('/services'), $title => null];
        } else {
            Http::fail(404, 'Not found.');
        }
        require $viewDir.'/workspace.php';
        exit;
    }
}
