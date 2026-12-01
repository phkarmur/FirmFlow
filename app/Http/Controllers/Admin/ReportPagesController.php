<?php

namespace App\Http\Controllers\Admin;

use App\Services\PracticeReports;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class ReportPagesController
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
    ];

    public function __invoke(Request $request, PracticeReports $reports): View
    {
        abort_unless($request->user()->isAdmin(), 403);
        $name = $request->string('report')->toString() ?: 'employees';
        abort_unless(isset(PracticeReports::LABELS[$name]), 404);
        $data = $reports->run($name, $request);
        $rows = $data['results'] ?? $data['rows'] ?? (array_is_list($data) ? $data : []);
        $columns = self::COLUMNS[$name] ?? [];
        if ($name === 'service-staff') {
            $columns = ['service' => 'Service', ...array_column($data['users'], 'name', 'id'), 'total' => 'Total'];
            $counts = (array) $data['grid'];
            foreach ($data['services'] as $service) {
                $row = $counts[$service['id']] ?? [];
                $rows[] = ['service' => $service['name'], ...$row, 'total' => array_sum($row)];
            }
        }

        return view('admin.reports.index', [
            'name' => $name, 'labels' => PracticeReports::LABELS, 'data' => $data, 'rows' => $rows, 'columns' => $columns,
            'exportable' => isset(PracticeReports::EXPORTS[$name]),
        ]);
    }
}
