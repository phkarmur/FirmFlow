<?php

declare(strict_types=1);

namespace FirmFlow;

use PDO;

final class TaskPages
{
    private readonly TaskRead $tasks;
    private readonly TaskCreate $creator;
    private readonly TaskStatus $status;

    public function __construct(private readonly PDO $db, private readonly string $panKey)
    {
        $this->tasks = new TaskRead($db, $panKey);
        $this->creator = new TaskCreate($db);
        $this->status = new TaskStatus($db, $this->tasks);
    }

    public function api(string $path, string $method, array $actor, ?array $firm, array $input, Http $http): never
    {
        if (!$firm) {
            Http::json(['detail' => 'You do not have permission to perform this action.'], 403);
        }

        try {
            if ($method === 'GET' && $path === '/api/v1/tasks/export') {
                TaskSpreadsheet::export($this->tasks->index($actor, $firm, $_GET, $http, $path, export: true),
                    ($_GET['format_type'] ?? null) === 'xlsx');
            }
            if ($method === 'GET' && $path === '/api/v1/tasks/download_template'
                || $method === 'POST' && in_array($path, ['/api/v1/tasks/import_spreadsheet', '/api/v1/tasks/bulk_action', '/api/v1/tasks/bulk_shift_due_date'], true)) {
                if (!Auth::isAdmin($actor)) {
                    Http::json(['detail' => 'You do not have permission to perform this action.'], 403);
                }
                if ($method === 'GET') {
                    SpreadsheetDownload::csv('tasks_import_template.csv', TaskSpreadsheet::TEMPLATE);
                }
                if (str_ends_with($path, '/import_spreadsheet')) {
                    Http::json((new TaskSpreadsheet($this->db, $this->panKey, $this->creator))->import($actor, $firm, $_FILES['file'] ?? []));
                }
                $bulk = new TaskBulk($this->db, new TaskActions($this->db, $this->tasks, $this->status), $this->status);
                Http::json(str_ends_with($path, '/bulk_action') ? $bulk->apply($actor, $firm, $input) : $bulk->shift($actor, $firm, $input));
            }
            if ($method === 'GET' && $path === '/api/v1/tasks') {
                Http::json($this->tasks->index($actor, $firm, $_GET, $http, $path));
            }
            if ($method === 'POST' && $path === '/api/v1/tasks') {
                if (!Auth::mayCreateTasks($actor, $firm)) {
                    Http::json(['error' => 'You are not allowed to create tasks. Ask an admin to allow it for you (Team page) or for all staff (Settings).'], 403);
                }
                $task = $this->creator->create($actor, $firm, $input);
                // Creating for another assignee can immediately remove the creator's normal read access.
                $detail = $this->tasks->detail($actor, $firm, $task['id'], justCreated: true);
                Http::json($detail, 201);
            }
            if ($method === 'POST' && preg_match('~\A/api/v1/tasks/([a-f0-9-]{36})/(upload_attachment|delete_attachment)\z~', $path, $route)) {
                $files = new TaskFiles($this->db, $this->tasks, $http->config['private_storage']);
                if ($route[2] === 'upload_attachment') {
                    $result = $files->upload($actor, $firm, $route[1], $_FILES['file'] ?? [],
                        filter_var($input['confirm_duplicate'] ?? false, FILTER_VALIDATE_BOOLEAN));
                    Http::json($result, 201);
                }
                Http::json($files->delete($actor, $firm, $route[1], TaskInput::id($input, 'attachment_id')));
            }
            if ($method === 'GET' && preg_match('~\A/api/v1/tasks/([a-f0-9-]{36})/attachments/([a-f0-9-]{36})/download\z~', $path, $route)) {
                (new TaskFiles($this->db, $this->tasks, $http->config['private_storage']))->download($actor, $firm, $route[1], $route[2]);
            }
            if ($path === '/api/v1/tasks/time-logs' || str_starts_with($path, '/api/v1/tasks/time-logs/')) {
                (new TimeLogs($this->db))->dispatch($path, $method, $actor, $firm, $input, $http);
            }
            if ($method === 'PATCH' && preg_match('~\A/api/v1/tasks/([a-f0-9-]{36})\z~', $path, $route)
                || $method === 'POST' && preg_match('~\A/api/v1/tasks/([a-f0-9-]{36})/(pickup|reassign|toggle_todo|tick_milestone|add_comment|raise_issue|resolve_issue|log_time|add_member|remove_member)\z~', $path, $route)) {
                [$status, $result] = (new TaskActions($this->db, $this->tasks, $this->status))->run($route[2] ?? 'edit', $actor, $firm, $route[1], $input);
                Http::json($result, $status);
            }
            if ($method === 'POST' && preg_match('~\A/api/v1/tasks/([a-f0-9-]{36})/change_status\z~', $path, $route)) {
                [$status, $result] = $this->status->change($actor, $firm, $route[1], $input, false);
                Http::json($result, $status);
            }
            if ($method === 'DELETE' && preg_match('~\A/api/v1/tasks/([a-f0-9-]{36})\z~', $path, $route)) {
                [$status, $result] = $this->status->change($actor, $firm, $route[1], $input, true);
                Http::json($result, $status);
            }
            if ($method === 'GET' && preg_match('~\A/api/v1/tasks/([a-f0-9-]{36})\z~', $path, $route)) {
                $detail = $this->tasks->detail($actor, $firm, $route[1]);
                Http::json($detail ?? ['detail' => 'Not found.'], $detail ? 200 : 404);
            }
        } catch (RequestProblem $error) {
            Http::json($error->body, $error->status);
        } catch (InvalidFields $error) {
            $problems = $error->errors;
            Http::json(isset($problems['duplicate']) ? $problems : array_map(static fn ($field) => (array) $field, $problems), 400);
        }

        Http::json(['detail' => 'Not found.'], 404);
    }

    public function render(string $path, array $actor, ?array $firm, Http $http): never
    {
        if (!$firm) {
            Http::fail(403, 'You do not have permission to perform this action.');
        }
        $canCreate = Auth::mayCreateTasks($actor, $firm);
        $viewDir = dirname(__DIR__).'/views';
        $fragment = filter_var($_GET['fragment'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $view = 'task-list';
        if ($path === '/tasks') {
            $taskId = $_GET['taskId'] ?? null;
            if (is_string($taskId) && preg_match('/\A[a-f0-9-]{36}\z/', $taskId)) {
                $http->redirect('/tasks/'.$taskId);
            }
            if ($canCreate && filter_var($_GET['create'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                $http->redirect('/tasks/new');
            }
            $title = 'Tasks';
            try {
                $listing = $this->tasks->index($actor, $firm, $_GET, $http, $path, defaultSize: 50);
            } catch (InvalidFields $error) {
                Http::fail(400, implode(' ', $error->errors));
            }
            $options = $this->creator->options($firm);
        } elseif ($path === '/tasks/new') {
            if (!$canCreate) {
                Http::fail(403, 'You do not have permission to perform this action.');
            }
            $title = 'Create task';
            $breadcrumbs = ['Tasks' => $http->url('/tasks'), $title => null];
            extract($this->creator->options($firm), EXTR_SKIP);
            $view = 'task-create';
        } elseif (preg_match('~\A/tasks/([a-f0-9-]{36})(/print)?\z~', $path, $route)) {
            $task = $this->tasks->detail($actor, $firm, $route[1], view: true);
            if (!$task) {
                Http::fail(404, 'Not found.');
            }
            if (isset($route[2])) {
                header('Cache-Control: private, no-store');
                require $viewDir.'/task-print.php';
                exit;
            }
            $title = $task['task_number'];
            $breadcrumbs = ['Tasks' => $http->url('/tasks'), $title => null];
            $staff = Database::query($this->db, 'SELECT id, full_name FROM accounts_user
                WHERE firm_id=? AND is_active=1 ORDER BY full_name', [$firm['id']])->fetchAll();
            $labels = Database::query($this->db, 'SELECT id, name, is_client_side FROM services_pendingissuelabel
                WHERE firm_id=? AND is_active=1 ORDER BY name', [$firm['id']])->fetchAll();
            $view = 'task-overview';
        } else {
            Http::fail(404, 'Not found.');
        }
        if ($fragment && $view !== 'task-list') {
            require $viewDir.'/'.$view.'.php';
            exit;
        }
        require $viewDir.'/workspace.php';
        exit;
    }
}
