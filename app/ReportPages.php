<?php

declare(strict_types=1);

namespace FirmFlow;

use PDO;

final class ReportPages
{
    private const COLUMNS = [
        'employees' => ['name' => 'Staff', 'designation' => 'Designation', 'pending' => 'Pending', 'due_today' => 'Due today',
            'due_in_7_days' => 'Due in 7 days', 'overdue' => 'Overdue', 'long_due' => 'Long due', 'with_issues' => 'With issues', 'completed' => 'Completed'],
        'clients' => ['client_name' => 'Client', 'pan_masked' => 'PAN', 'gstin' => 'GSTIN', 'total_tasks' => 'Tasks',
            'pending' => 'Pending', 'completed' => 'Completed', 'unbilled' => 'Unbilled'],
        'task-types' => ['name' => 'Task type', 'service' => 'Service', 'total' => 'Total', 'not_started' => 'Not started',
            'in_process' => 'In process', 'on_hold' => 'On hold', 'completed' => 'Completed'],
        'issues' => ['task_number' => 'Task', 'client_name' => 'Client', 'label' => 'Issue', 'detail' => 'Detail',
            'raised_by' => 'Raised by', 'raised_at' => 'Raised', 'due_date' => 'Follow-up', 'status' => 'Status'],
        'performers' => ['name' => 'Staff', 'completed' => 'Tasks completed', 'hours' => 'Hours logged', 'issues_resolved' => 'Issues resolved', 'comments' => 'Comments'],
        'timelogs' => ['work_date' => 'Date', 'user_name' => 'Staff', 'task_number' => 'Task', 'client_name' => 'Client', 'hours' => 'Hours',
            'note' => 'Note', 'task_status' => 'Task status'],
        'assignment-changes' => ['changed_at' => 'When', 'task_number' => 'Task', 'field' => 'Role', 'old_user' => 'From', 'new_user' => 'To',
            'changed_by' => 'By', 'trigger' => 'How', 'reason' => 'Reason'],
        'deleted' => ['task_number' => 'Task', 'title' => 'Title', 'client_name' => 'Client', 'deleted_by' => 'Deleted by',
            'deleted_at' => 'When', 'delete_reason' => 'Reason'],
        'inactive-staff-tasks' => ['task_number' => 'Task', 'title' => 'Title', 'client_name' => 'Client',
            'inactive_staff_name' => 'Inactive person', 'due_date' => 'Due', 'status' => 'Status'],
        'audit-log' => ['created_at' => 'When', 'actor' => 'Who', 'action' => 'Action', 'entity_type' => 'What', 'details' => 'Details'],
        'billing-services' => ['service' => 'Service', 'clients' => 'Clients', 'invoices' => 'Invoices', 'lines_billed' => 'Lines',
            'fees' => 'Fees (₹, before discount)', 'reimbursements' => 'Reimbursements (₹)', 'total' => 'Total (₹)'],
    ];

    public function __construct(private readonly PDO $db) {}

    public function api(string $path,array $actor,?array $firm,Http $http): never
    {
        if (!$firm) Http::json(['detail'=>'You do not have permission to perform this action.'],403);
        $name=substr($path,strlen('/api/v1/reports/'));
        $export=($_GET['export'] ?? null)==='csv' && isset(PracticeReports::EXPORTS[$name]);
        try {
            if ($name === 'task-overview') {
                Http::json((new TaskOverviewReport($this->db, $firm, $actor))->read($_GET, $http, $path));
            }
            $data=(new PracticeReports($this->db,$firm,$actor,$_GET))->run($name,$export);
            if (!$export) Http::json($data);
            [$headers,$rows]=$this->csvData($name,$data);
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="'.PracticeReports::EXPORTS[$name].'"');
            $output=fopen('php://output','wb');
            fputcsv($output,$headers,escape:'',eol:"\r\n");
            foreach ($rows as $row) {
                $cells=array_map(static function ($value): string {
                    $text=match(true) {
                        is_array($value)=>json_encode($value,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),
                        is_bool($value)=>$value ? 'True' : 'False',
                        default=>(string)$value,
                    };
                    return preg_match('/\A[=+\-@\t\r]/',$text) ? "'".$text : $text;
                },$row);
                fputcsv($output,$cells,escape:'',eol:"\r\n");
            }
            fclose($output);
            exit;
        } catch (RequestProblem $problem) {
            Http::json($problem->body,$problem->status);
        } catch (InvalidFields $problem) {
            Http::json(array_map(static fn($value)=>(array)$value,$problem->errors),400);
        }
    }

    public function render(string $path,array $actor,?array $firm,Http $http): never
    {
        if (!$firm) Http::fail(403,'You do not have permission to perform this action.');
        $name=$_GET['report'] ?? 'task-overview';
        $labels=PracticeReports::LABELS;
        $admin = Auth::isAdmin($actor);
        if (!$admin && $name !== 'task-overview') Http::fail(403,'You do not have permission to perform this action.');
        if ($name === 'task-overview') {
            try {
                $overview = new TaskOverviewReport($this->db, $firm, $actor);
                $data = $overview->read($_GET, $http, $path);
                $people = $overview->people();
            } catch (RequestProblem $problem) {
                Http::fail($problem->status, $problem->body['detail']);
            } catch (InvalidFields $problem) {
                Http::fail(400, implode(' ', $problem->errors));
            }
            $view = 'task-overview-report';
            $title = 'Reports and analytics';
            require dirname(__DIR__).'/views/workspace.php';
            exit;
        }
        if (!is_string($name) || !isset($labels[$name])) Http::fail(404,'Not found.');
        try {
            $data=(new PracticeReports($this->db,$firm,$actor,$_GET))->run($name);
        } catch (InvalidFields $problem) {
            Http::fail(400,implode(' ',array_merge(...array_map(static fn($value)=>(array)$value,$problem->errors))));
        }
        $rows=$data['results'] ?? $data['rows'] ?? (array_is_list($data) ? $data : []);
        $columns=self::COLUMNS[$name] ?? [];
        if ($name==='service-staff') {
            $columns=['service'=>'Service',...array_column($data['users'],'name','id'),'total'=>'Total'];
            $grid=(array)$data['grid'];
            foreach ($data['services'] as $service) {
                $counts=$grid[$service['id']] ?? [];
                $rows[]=['service'=>$service['name'],...$counts,'total'=>array_sum($counts)];
            }
        }
        $view='reports';
        $title='Reports and analytics';
        $exportable=isset(PracticeReports::EXPORTS[$name]);
        require dirname(__DIR__).'/views/workspace.php';
        exit;
    }

    private function csvData(string $name, array $data): array
    {
        if ($name === 'service-staff') {
            $grid = (array) $data['grid'];

            return [
                ['Service', ...array_column($data['users'], 'name')],
                array_map(fn ($service) => [$service['name'], ...array_map(fn ($user) => $grid[$service['id']][$user['id']] ?? 0, $data['users'])], $data['services']),
            ];
        }

        $columns = match ($name) {
            'employees' => ['name' => 'Staff Name', 'email' => 'Email', 'designation' => 'Designation', 'task_role' => 'Task Role',
                'pending' => 'Pending', 'due_today' => 'Due Today', 'due_in_7_days' => 'Due in 7 Days', 'overdue' => 'Overdue',
                'long_due' => 'Long Due', 'with_issues' => 'With Issues', 'completed' => 'Completed'],
            'timelogs' => ['work_date' => 'Date', 'user_name' => 'Staff', 'task_number' => 'Task', 'client_name' => 'Client',
                'hours' => 'Hours', 'is_billable' => 'Billable', 'note' => 'Note'],
            'clients' => ['client_name' => 'Client Name', 'pan_masked' => 'PAN', 'gstin' => 'GSTIN', 'total_tasks' => 'Total Tasks',
                'pending' => 'Pending', 'completed' => 'Completed', 'unbilled' => 'Unbilled'],
            'issues' => ['task_number' => 'Task', 'client_name' => 'Client', 'label' => 'Issue', 'detail' => 'Detail', 'status' => 'Status',
                'raised_by' => 'Raised by', 'raised_at' => 'Raised at', 'due_date' => 'Follow-up', 'resolved_by' => 'Resolved by', 'resolved_at' => 'Resolved at'],
            'performers' => ['name' => 'Staff', 'completed' => 'Completed', 'hours' => 'Hours', 'issues_resolved' => 'Issues resolved', 'comments' => 'Comments'],
            'audit-log' => ['created_at' => 'Time', 'actor' => 'Actor', 'action' => 'Action', 'entity_type' => 'Entity', 'entity_id' => 'Entity id',
                'old_value' => 'Old', 'new_value' => 'New', 'ip' => 'IP'],
            'billing-services' => ['service' => 'Service', 'clients' => 'Clients', 'invoices' => 'Invoices', 'lines_billed' => 'Lines',
                'fees' => 'Fees before discount', 'reimbursements' => 'Reimbursements', 'total' => 'Total'],
        };
        $keys = array_keys($columns);
        $rows = $data['results'] ?? $data['rows'] ?? $data;

        return [array_values($columns), array_map(fn ($row) => array_map(fn ($key) => $row[$key] ?? '', $keys), $rows)];
    }
}
