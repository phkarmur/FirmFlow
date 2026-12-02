<?php

declare(strict_types=1);

namespace FirmFlow;

use PDO;

/**
 * DSC register and document inward/outward register: pages under /registers and JSON under /api/v1/registers.
 * Every staff member of the firm may read and record; deleting needs an admin.
 */
final class RegisterPages
{
    private const ID = '([a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12})';

    public function __construct(private readonly PDO $db, private readonly ?string $panKey = null) {}

    public function handle(string $path, string $method, ?array $actor, ?array $firm, array $input, Http $http): never
    {
        $api = str_starts_with($path, '/api/');
        if (!$actor) {
            if ($api) {
                Http::json(['detail' => 'Authentication credentials were not provided.'], 401);
            }
            $http->redirect('/login');
        }
        if (!$firm || !$actor['firm_id']) {
            if ($api) {
                Http::json(['detail' => 'You do not have permission to perform this action.'], 403);
            }
            Http::fail(403, 'You do not have permission to perform this action.');
        }
        if ($api) {
            $this->api(substr($path, strlen('/api/v1/registers')), $method, $actor, $firm, $input, $http);
        }
        if ($method !== 'GET') {
            Http::fail(405, 'Method not allowed.');
        }
        $this->render($path, $actor, $firm, $http);
    }

    private function dsc(array $firm): DscRegister
    {
        $key = $this->panKey ?? ($GLOBALS['config']['pan_key'] ?? '');

        return new DscRegister($this->db, $firm, preg_match('/\A[a-f0-9]{64}\z/i', (string) $key) ? new PanEncryption($key) : null);
    }

    private function api(string $route, string $method, array $actor, array $firm, array $input, Http $http): never
    {
        $admin = Auth::isAdmin($actor);
        try {
            if (preg_match('~\A/dsc(?:/'.self::ID.'(?:/(give_out|receive_back|history))?)?\z~', $route, $match)) {
                $register = $this->dsc($firm);
                $id = $match[1] ?? null;
                $action = $match[2] ?? null;
                if (!$id) {
                    if ($method === 'GET') {
                        $filters = $register->filters($_GET);
                        $page = Page::for($register->count($filters), $http, '/api/v1/registers/dsc', DscRegister::PAGE_SIZE);
                        preg_match('~LIMIT (\d+) OFFSET (\d+)~', $page->limit(), $limit);
                        $rows = array_map($register->serialize(...), $register->rows($filters, (int) $limit[1], (int) $limit[2]));
                        Http::json($page->result($rows) + ['summary' => $register->summary()]);
                    }
                    if ($method === 'POST') {
                        Http::json($register->serialize($register->save($actor, $input, null)), 201);
                    }
                } elseif ($action === null) {
                    if ($method === 'GET') {
                        $row = $register->find($id) ?? throw new RequestProblem(404, ['detail' => 'Not found.']);
                        Http::json($register->serialize($row));
                    }
                    if (in_array($method, ['PATCH', 'PUT'], true)) {
                        Http::json($register->serialize($register->save($actor, $input, $id)));
                    }
                    if ($method === 'DELETE') {
                        if (!$admin) {
                            Http::json(['detail' => 'Only an admin can delete a DSC.'], 403);
                        }
                        $register->delete($actor, $id);
                        http_response_code(204);
                        exit;
                    }
                } elseif ($action === 'history' && $method === 'GET') {
                    $register->find($id) ?? throw new RequestProblem(404, ['detail' => 'Not found.']);
                    Http::json(['results' => $register->history($id)]);
                } elseif ($method === 'POST') {
                    $row = $action === 'give_out' ? $register->giveOut($actor, $id, $input) : $register->receiveBack($actor, $id, $input);
                    Http::json($register->serialize($row) + ['message' => $action === 'give_out' ? 'DSC given out.' : 'DSC received back.']);
                }
                Http::json(['detail' => 'Method not allowed.'], 405);
            }

            if (preg_match('~\A/documents(?:/'.self::ID.'(?:/(mark_returned))?)?\z~', $route, $match)) {
                $register = new DocumentRegister($this->db, $firm);
                $id = $match[1] ?? null;
                $action = $match[2] ?? null;
                if (!$id) {
                    if ($method === 'GET') {
                        $filters = $register->filters($_GET);
                        if (($_GET['export'] ?? null) === 'csv') {
                            $this->csv($register, $filters, $firm);
                        }
                        $page = Page::for($register->count($filters), $http, '/api/v1/registers/documents', DocumentRegister::PAGE_SIZE);
                        preg_match('~LIMIT (\d+) OFFSET (\d+)~', $page->limit(), $limit);
                        $rows = array_map($register->serialize(...), $register->rows($filters, (int) $limit[1], (int) $limit[2]));
                        Http::json($page->result($rows) + ['summary' => $register->summary()]);
                    }
                    if ($method === 'POST') {
                        Http::json($register->serialize($register->save($actor, $input, null)), 201);
                    }
                } elseif ($action === null) {
                    if ($method === 'GET') {
                        $row = $register->find($id) ?? throw new RequestProblem(404, ['detail' => 'Not found.']);
                        Http::json($register->serialize($row));
                    }
                    if (in_array($method, ['PATCH', 'PUT'], true)) {
                        Http::json($register->serialize($register->save($actor, $input, $id)));
                    }
                    if ($method === 'DELETE') {
                        if (!$admin) {
                            Http::json(['detail' => 'Only an admin can delete a register entry.'], 403);
                        }
                        $register->delete($actor, $id);
                        http_response_code(204);
                        exit;
                    }
                } elseif ($method === 'POST') {
                    Http::json($register->serialize($register->markReturned($actor, $id, $input)) + ['message' => 'Marked returned.']);
                }
                Http::json(['detail' => 'Method not allowed.'], 405);
            }

            if ($route === '/tasks' && $method === 'GET') {
                $client = RegisterSupport::uuid($_GET['client'] ?? null);
                Http::json(['results' => $client ? (new DocumentRegister($this->db, $firm))->tasksFor($client) : []]);
            }
        } catch (RequestProblem $problem) {
            Http::json($problem->body, $problem->status);
        } catch (InvalidFields $problem) {
            Http::json(array_map(static fn ($value) => (array) $value, $problem->errors), 400);
        }

        Http::json(['detail' => 'Not found.'], 404);
    }

    private function csv(DocumentRegister $register, array $filters, array $firm): never
    {
        [$headers, $rows] = $register->csv($filters);
        $stamp = RegisterSupport::today($firm)->format('Y-m-d');
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="document-register-'.$stamp.'.csv"');
        $output = fopen('php://output', 'wb');
        fputcsv($output, $headers, escape: '', eol: "\r\n");
        foreach ($rows as $row) {
            // Formula-injection guard, as in ReportPages: neutralise cells a spreadsheet would evaluate.
            $cells = array_map(static fn (string $text): string => preg_match('/\A[=+\-@\t\r]/', $text) ? "'".$text : $text, $row);
            fputcsv($output, $cells, escape: '', eol: "\r\n");
        }
        fclose($output);
        exit;
    }

    private function render(string $path, array $actor, array $firm, Http $http): never
    {
        if ($path === '/registers') {
            $http->redirect('/registers/dsc');
        }
        $isAdmin = Auth::isAdmin($actor);
        $fragment = filter_var($_GET['fragment'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $today = RegisterSupport::today($firm);
        $viewDir = dirname(__DIR__).'/views';
        $part = null;

        if ($path === '/registers/dsc' || $path === '/registers/documents') {
            $tab = $path === '/registers/dsc' ? 'dsc' : 'documents';
            $requested = $_GET['page'] ?? 1;
            $pageNumber = is_scalar($requested) ? (filter_var($requested, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1) : 1;
            if ($tab === 'dsc') {
                $register = $this->dsc($firm);
                $title = 'DSC register';
                $pageSize = DscRegister::PAGE_SIZE;
            } else {
                $register = new DocumentRegister($this->db, $firm);
                $title = 'Document register';
                $pageSize = DocumentRegister::PAGE_SIZE;
            }
            $filters = $register->filters($_GET);
            $summary = $register->summary();
            $total = $register->count($filters);
            $lastPage = max(1, (int) ceil($total / $pageSize));
            $pageNumber = min($pageNumber, $lastPage);
            $offset = ($pageNumber - 1) * $pageSize;
            $rows = $register->rows($filters, $pageSize, $offset);
            $clientOptions = RegisterSupport::clients($this->db, $firm['id'], [$filters['client']]);
            if ($tab === 'documents' && $filters['task'] !== '') {
                $filterTask = Database::query($this->db, 'SELECT id, task_number, title FROM tasks_task WHERE firm_id = ? AND id = ?',
                    [$firm['id'], $filters['task']])->fetch() ?: null;
            }
            $view = 'registers';
            require $viewDir.'/workspace.php';
            exit;
        }

        if (preg_match('~\A/registers/dsc/(?:new|'.self::ID.'(?:/(edit|give|receive))?)\z~', $path, $match)) {
            $register = $this->dsc($firm);
            $dsc = null;
            if (!empty($match[1])) {
                $dsc = $register->find($match[1]) ?? Http::fail(404, 'Not found.');
            }
            $action = $dsc ? ($match[2] ?? 'detail') : 'new';
            $staff = RegisterSupport::staff($this->db, $firm['id']);
            $clientOptions = RegisterSupport::clients($this->db, $firm['id'], $dsc ? array_column($dsc['clients'], 'id') : []);
            [$part, $title] = match ($action) {
                'new' => ['register-dsc-form', 'Add DSC'],
                'edit' => ['register-dsc-form', 'Edit DSC'],
                'give' => ['register-dsc-move', 'Give out DSC'],
                'receive' => ['register-dsc-move', 'Receive DSC back'],
                default => ['register-dsc-detail', $dsc['holder_name']],
            };
            if ($action === 'detail') {
                $history = $register->history($dsc['id']);
            }
            $backUrl = $http->url('/registers/dsc');
            $breadcrumbs = ['DSC register' => $backUrl, $title => null];
        } elseif (preg_match('~\A/registers/documents/(?:new|'.self::ID.'(?:/(edit|return))?)\z~', $path, $match)) {
            $register = new DocumentRegister($this->db, $firm);
            $document = null;
            if (!empty($match[1])) {
                $document = $register->find($match[1]) ?? Http::fail(404, 'Not found.');
            }
            $action = $document ? ($match[2] ?? 'edit') : 'new';
            $staff = RegisterSupport::staff($this->db, $firm['id']);
            $preset = [
                'client' => RegisterSupport::uuid($_GET['client'] ?? null),
                'task' => RegisterSupport::uuid($_GET['task'] ?? null),
            ];
            if ($preset['task'] && !$preset['client']) {
                $preset['client'] = Database::query($this->db, 'SELECT client_id FROM tasks_task WHERE firm_id = ? AND id = ?',
                    [$firm['id'], $preset['task']])->fetchColumn() ?: null;
            }
            $selectedClient = $document['client_id'] ?? $preset['client'];
            $clientOptions = RegisterSupport::clients($this->db, $firm['id'], [$selectedClient]);
            $taskOptions = $selectedClient ? $register->tasksFor($selectedClient) : [];
            [$part, $title] = match ($action) {
                'new' => ['register-document-form', 'Record document'],
                'edit' => ['register-document-form', 'Edit document entry'],
                'return' => ['register-document-return', 'Mark returned'],
            };
            $backUrl = $http->url('/registers/documents');
            $breadcrumbs = ['Document register' => $backUrl, $title => null];
        } else {
            Http::fail(404, 'Not found.');
        }

        if ($fragment) {
            require $viewDir.'/'.$part.'.php';
            exit;
        }
        $view = 'register-action';
        require $viewDir.'/workspace.php';
        exit;
    }
}
