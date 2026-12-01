<?php

namespace App\Http\Controllers\Api;

use App\Services\PracticeReports;
use App\Services\StructuredLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ReportsController
{
    public function office(Request $request, PracticeReports $reports): JsonResponse
    {
        return response()->json($reports->office($request->user(), $request->string('fy_id')->toString() ?: null));
    }

    public function mine(Request $request, PracticeReports $reports): JsonResponse
    {
        abort_unless($request->user()->firm_id || $request->user()->is_superuser, 403);

        return response()->json($reports->mine($request->user()));
    }

    public function report(Request $request, string $name, PracticeReports $reports, StructuredLog $log): Response
    {
        $started = hrtime(true);
        $export = $request->query('export') === 'csv' && isset(PracticeReports::EXPORTS[$name]);
        $data = $reports->run($name, $request, $export);
        $log->event('report.run', 'Report', $name, durationMs: round((hrtime(true) - $started) / 1e6, 2),
            detail: ['rows' => count($data['results'] ?? $data)]);

        if (! $export) {
            return response()->json($data);
        }

        [$headers, $rows] = $this->csvData($name, $data);

        return response()->streamDownload(function () use ($headers, $rows): void {
            $output = fopen('php://output', 'wb');
            fputcsv($output, $headers, escape: '', eol: "\r\n");
            foreach ($rows as $row) {
                $cells = array_map(function (mixed $value): string {
                    $value = match (true) {
                        is_array($value) => json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                        is_bool($value) => $value ? 'True' : 'False',
                        default => (string) $value,
                    };

                    return preg_match('/\A[=+\-@\t\r]/', $value) ? "'".$value : $value;
                }, $row);
                fputcsv($output, $cells, escape: '', eol: "\r\n");
            }
            fclose($output);
        }, PracticeReports::EXPORTS[$name], ['Content-Type' => 'text/csv']);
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
        };
        $keys = array_keys($columns);
        $rows = $data['results'] ?? $data['rows'] ?? $data;

        return [array_values($columns), array_map(fn ($row) => array_map(fn ($key) => $row[$key] ?? '', $keys), $rows)];
    }
}
