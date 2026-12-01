<?php

namespace App\Http\Controllers\Api;

use App\Enums\CatalogSection;
use App\Services\ServiceCatalog;
use App\Services\TaskQueries;
use App\Services\TaskSpreadsheet;
use App\Services\TaskVisibility;
use App\Services\TaskWorkflow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class TaskOperationsController
{
    public function __construct(private readonly TaskWorkflow $workflow, private readonly TaskQueries $queries) {}

    public function bulk(Request $request): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor->isAdmin() && $actor->firm_id, 403);
        $data = $request->validate([
            'ids' => ['required', 'array', 'list', 'min:1', 'max:500'], 'ids.*' => ['uuid'],
            'action' => ['required', Rule::in(['assign', 'priority', 'due_date', 'delete'])],
            'reason' => ['nullable', 'required_if:action,assign,due_date,delete', 'string', 'min:3'],
        ]);
        $value = match ($data['action']) {
            'assign' => $request->validate(['value' => ['nullable', 'uuid']])['value'] ?? null,
            'priority' => $request->validate(['value' => ['required', Rule::in(['normal', 'high'])]])['value'],
            'due_date' => $request->validate(['value' => ['required', 'date_format:Y-m-d']])['value'],
            default => null,
        };
        if ($data['action'] === 'assign') {
            $this->workflow->activeUser($value, $actor->firm_id, 'value');
        }

        $done = 0;
        $errors = [];
        foreach ($this->queries->visible($actor, true)->whereKey(array_unique($data['ids']))->get() as $task) {
            $reason = trim($data['reason'] ?? '');
            try {
                match ($data['action']) {
                    'assign' => $this->workflow->reassign($task, 'assigned', $value, $actor, $reason, $request, trigger: 'bulk'),
                    'delete' => $this->workflow->transition($task, 'deleted', $actor, $reason, request: $request),
                    default => $this->workflow->edit($task, $actor, [$data['action'] => $value], null, $request),
                };
                $done++;
            } catch (ValidationException|HttpExceptionInterface $exception) {
                $errors[] = ['task_number' => $task->task_number, 'error' => mb_substr($exception->getMessage(), 0, 300)];
            }
        }

        return response()->json(['done' => $done, 'errors' => $errors]);
    }

    public function shift(Request $request, ServiceCatalog $catalog): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor->isAdmin() && $actor->firm_id, 403);
        $data = $request->validate([
            'task_type_id' => ['required', 'uuid'], 'period_id' => ['nullable', 'uuid'],
            'new_due_date' => ['required', 'date_format:Y-m-d'], 'reason' => ['nullable', 'string'],
        ]);
        if (! $catalog->query(CatalogSection::TaskTypes, $actor)->whereKey($data['task_type_id'])->exists()) {
            throw ValidationException::withMessages(['task_type_id' => 'Task type not found in this firm.']);
        }
        $date = $data['new_due_date'];
        $count = DB::transaction(function () use ($actor, $data, $date, $request): int {
            $rows = $this->queries->visible($actor)->where('task_type_id', $data['task_type_id'])
                ->when($data['period_id'] ?? null, fn ($q, $period) => $q->where('period_id', $period))
                ->whereIn('status', TaskVisibility::PENDING)->orderBy('id')->lockForUpdate()->get();
            $reason = trim($data['reason'] ?? 'Statutory extension');
            foreach ($rows as $task) {
                $old = $task->due_date->toDateString();
                $task->forceFill(['due_date' => $date, 'due_date_source' => 'manual', 'version' => $task->version + 1])->save();
                $this->workflow->auditTask($task, 'task.bulk_shift_due_date', $actor, $request, ['due_date' => $old], ['due_date' => $date, 'reason' => $reason]);
            }

            return $rows->count();
        });

        return response()->json(['message' => "Shifted due date for {$count} tasks to {$date}.", 'count' => $count]);
    }

    public function import(Request $request, TaskSpreadsheet $spreadsheet): JsonResponse
    {
        abort_unless($request->user()->isAdmin() && $request->user()->firm_id, 403);
        if ($request->file('file') === null) {
            return response()->json(['error' => 'Please upload a spreadsheet file.'], 400);
        }
        $data = $request->validate(['file' => ['required', 'file', 'max:51200']]);

        return response()->json($spreadsheet->import($request->user(), $data['file']));
    }

    public function template(Request $request): Response
    {
        abort_unless($request->user()->isAdmin() && $request->user()->firm_id, 403);

        return $this->csv('tasks_import_template.csv', TaskSpreadsheet::TEMPLATE);
    }

    public function export(Request $request): Response
    {
        abort_unless($request->user()->firm_id || $request->user()->is_superuser, 403);
        $rows = [
            ['Task No', 'Client', 'Task type', 'FY', 'Period', 'Title', 'Status', 'Priority', 'Due date', 'Assigned to', 'Leader', 'Manager', 'Billing', 'Blocked', 'Created'],
        ];
        foreach ($this->queries->filtered($request)->take(10000)->get() as $task) {
            $rows[] = [
                $task->task_number, $task->client->name, $task->task_type_name_snapshot, $task->financialYear?->label ?? '',
                $task->period?->label ?? '', $task->title, $task->status, $task->priority, $task->due_date->toDateString(),
                $task->assignedUser?->full_name ?? '', $task->leaderUser?->full_name ?? '', $task->managerUser?->full_name ?? '',
                $task->billing_state, $task->has_open_issue ? 'yes' : '', $task->created_at->toDateString(),
            ];
        }
        if ($request->query('format_type') !== 'xlsx') {
            return $this->csv('tasks.csv', $rows);
        }

        return response()->streamDownload(function () use ($rows): void {
            $book = new Spreadsheet;
            $sheet = $book->getActiveSheet()->setTitle('Tasks');
            foreach ($rows as $index => $row) {
                foreach ($row as $column => $value) {
                    $sheet->setCellValueExplicit([$column + 1, $index + 1], $value, DataType::TYPE_STRING);
                }
            }
            (new Xlsx($book))->save('php://output');
            $book->disconnectWorksheets();
        }, 'tasks.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    private function csv(string $name, array $rows): Response
    {
        return response()->streamDownload(function () use ($rows): void {
            $file = fopen('php://output', 'wb');
            foreach ($rows as $row) {
                $safe = array_map(fn (string $value) => preg_match('/\A[=+\-@\t\r]/', $value) ? "'".$value : $value, $row);
                fputcsv($file, $safe, escape: '', eol: "\r\n");
            }
            fclose($file);
        }, $name, ['Content-Type' => 'text/csv']);
    }
}
