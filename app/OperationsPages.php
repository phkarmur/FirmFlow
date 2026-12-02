<?php

declare(strict_types=1);

namespace FirmFlow;

use PDO;

final class OperationsPages
{
    public function __construct(private readonly PDO $db) {}

    public function render(string $path, string $method, array $actor, ?array $firm, array $input, Http $http, ?string $notice): never
    {
        $access = new OperationsAdmin($this->db, $http->config);
        $schedules = new OperationsSchedules($this->db, $http->config['daily_backup']);
        $manageGroups = $access->administrator($actor);
        $canEdit = $access->allows($actor, 'edit-schedules');
        $method = $method === 'POST' && in_array($input['_method'] ?? null, ['PUT', 'DELETE'], true) ? $input['_method'] : $method;
        $errors = [];
        $saved = 'Schedule saved.';
        try {
            if ($path === '/admin' && $method === 'GET') {
                if (!$access->allows($actor, 'view-schedules')) {
                    Http::fail(403, 'You do not have permission to perform this action.');
                }
                $title = 'Administration';
                $view = 'operations';
                $rules = $schedules->policies();
                $groups = $manageGroups ? $access->groups() : null;
            } elseif (preg_match('~\A/admin/schedules/([a-z-]+)\z~', $path, $matches)) {
                if (!$canEdit) {
                    Http::fail(403, 'You do not have permission to perform this action.');
                }
                $job = $matches[1];
                $rule = $schedules->policies()[$job] ?? null;
                if (!$rule || !in_array($method, ['GET', 'PUT'], true)) {
                    Http::fail(404, 'Not found.');
                }
                $title = 'Edit schedule';
                $view = 'operations-schedule';
                if ($method === 'PUT') {
                    $access->saveSchedule($actor, $job, $input, $schedules);
                }
            } elseif ($path === '/admin/groups' || preg_match('~\A/admin/groups/(new|[a-f0-9-]{36})\z~', $path, $matches)) {
                if (!$manageGroups) {
                    Http::fail(403, 'You do not have permission to perform this action.');
                }
                $id = isset($matches[1]) && $matches[1] !== 'new' ? $matches[1] : null;
                $group = $id ? $access->group($id) : null;
                $operators = $access->operators();
                $title = $group ? 'Edit group' : 'Add group';
                $view = 'operations-group';
                $saved = 'Group saved.';
                if ($method === 'DELETE' && $id !== null) {
                    $access->deleteGroup($actor, $id, $input);
                    $saved = 'Group deleted.';
                } elseif ($method === 'POST' && $path === '/admin/groups' || $method === 'PUT' && $id !== null) {
                    $access->storeGroup($actor, $id, $input);
                } elseif ($method !== 'GET' || $path === '/admin/groups') {
                    Http::fail(404, 'Not found.');
                }
            } else {
                Http::fail(404, 'Not found.');
            }
            if ($method !== 'GET') {
                $_SESSION['notice'] = $saved;
                $http->redirect('/admin', 303);
            }
        } catch (InvalidFields $error) {
            $errors = $error->errors;
            http_response_code(422);
        } catch (RequestProblem $error) {
            Http::fail($error->status, $error->getMessage());
        }

        require dirname(__DIR__).'/views/workspace.php';
        exit;
    }
}
