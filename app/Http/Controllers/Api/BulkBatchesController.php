<?php

namespace App\Http\Controllers\Api;

use App\Enums\CatalogSection;
use App\Http\Controllers\ApiPagination;
use App\Http\Resources\BulkBatchResource;
use App\Http\Resources\BulkRunResource;
use App\Models\BulkBatch;
use App\Models\Client;
use App\Models\ClientGroup;
use App\Services\FinancialCalendar;
use App\Services\RecurringBatches;
use App\Services\ServiceCatalog;
use App\Services\TaskWorkflow;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

final class BulkBatchesController
{
    public function __construct(
        private readonly RecurringBatches $batches,
        private readonly ServiceCatalog $catalog,
        private readonly TaskWorkflow $workflow,
        private readonly FinancialCalendar $calendar,
    ) {}

    public function index(Request $request, ApiPagination $pages): JsonResponse
    {
        return response()->json($pages->paginate($request, $this->query($request), fn ($batch) => new BulkBatchResource($batch)));
    }

    public function show(Request $request, string $id): JsonResponse
    {
        return response()->json(new BulkBatchResource($this->query($request)->findOrFail($id)));
    }

    public function store(Request $request): JsonResponse
    {
        $query = $this->query($request);
        $actor = $request->user();
        $branch = $actor->firm->branches()->orderByDesc('is_default')->orderBy('id')->first();
        if (! $branch) {
            throw ValidationException::withMessages(['branch' => 'Configure a branch before creating batches.']);
        }
        $record = $query->create([
            ...$this->validate($request), 'firm_id' => $actor->firm_id, 'created_by_id' => $actor->id, 'branch_id' => $branch->id,
        ]);

        return response()->json(new BulkBatchResource($record->refresh()), 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $record = $this->query($request)->findOrFail($id);
        $record->update($this->validate($request));

        return response()->json(new BulkBatchResource($record->refresh()));
    }

    public function destroy(Request $request, string $id): Response
    {
        $this->query($request)->findOrFail($id)->delete();

        return response()->noContent();
    }

    public function preview(Request $request, string $id): JsonResponse
    {
        $batch = $this->query($request)->findOrFail($id);
        $periodId = $request->string('period_id')->toString();
        $period = Str::isUuid($periodId) ? $this->calendar->periods($batch->firm_id)->find($periodId) : null;
        if (! $period) {
            return response()->json(['error' => 'Select a valid period.'], 400);
        }
        $kind = $batch->taskType->period_kind;
        if ($kind !== 'none' && $kind !== $period->kind) {
            return response()->json(['error' => "This task type needs a {$kind} period, not {$period->kind}."], 400);
        }

        return response()->json(new BulkRunResource($this->batches->preview($batch, $period, $request->user())), 201);
    }

    public function runDetail(Request $request, string $id): JsonResponse
    {
        $batch = $this->query($request)->findOrFail($id);
        $runId = $request->string('run_id')->toString();
        $run = Str::isUuid($runId) ? $batch->runs()->find($runId) : null;

        return $run ? response()->json(new BulkRunResource($run)) : response()->json(['error' => 'Run not found.'], 404);
    }

    public function commit(Request $request, string $id): JsonResponse
    {
        $batch = $this->query($request)->findOrFail($id);
        $runId = $request->string('run_id')->toString();
        $run = Str::isUuid($runId) ? $batch->runs()->find($runId) : null;
        if (! $run) {
            return response()->json(['error' => 'Preview run not found.'], 404);
        }

        return $run->status === 'preview'
            ? response()->json(new BulkRunResource($this->batches->commit($run, $request->user())))
            : response()->json(['error' => 'Can only commit a run in PREVIEW state.'], 400);
    }

    private function query(Request $request): Builder
    {
        $actor = $request->user();
        abort_unless($actor->isAdmin() && $actor->firm_id, 403);

        return BulkBatch::where('firm_id', $actor->firm_id)->with(['firm', 'taskType'])->orderBy('name');
    }

    private function validate(Request $request): array
    {
        $actor = $request->user();
        $presence = $request->isMethod('PATCH') ? 'sometimes' : 'required';
        $data = $request->validate([
            'name' => [$presence, 'required', 'string', 'max:150'], 'task_type' => [$presence, 'required', 'uuid'],
            'client_selection' => ['nullable', 'string', 'max:255'], 'is_active' => ['boolean'],
            'schedule' => ['nullable', 'array'],
            'default_assigned_user' => ['nullable', 'uuid'], 'default_leader_user' => ['nullable', 'uuid'], 'default_manager_user' => ['nullable', 'uuid'],
        ]);
        if (isset($data['task_type'])) {
            if (! $this->catalog->query(CatalogSection::TaskTypes, $actor)->where('is_active', true)->whereKey($data['task_type'])->exists()) {
                throw ValidationException::withMessages(['task_type' => 'Task type is inactive or does not belong to this firm.']);
            }
            $data['task_type_id'] = $data['task_type'];
            unset($data['task_type']);
        }
        foreach (['default_assigned_user', 'default_leader_user', 'default_manager_user'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field.'_id'] = $this->workflow->activeUser($data[$field], $actor->firm_id, $field)?->id;
                unset($data[$field]);
            }
        }
        if (array_key_exists('client_selection', $data)) {
            $data['client_selection'] = $this->selection($data['client_selection'] ?: 'all', $actor->firm_id);
        }
        if (array_key_exists('schedule', $data)) {
            $data['schedule'] = $this->schedule($data['schedule'] ?? []);
        }

        return $data;
    }

    private function selection(string $value, string $firmId): string
    {
        if ($value === 'all') {
            return 'all';
        }
        if (str_starts_with($value, 'group:')) {
            $id = substr($value, 6);
            if (! Str::isUuid($id)) {
                throw ValidationException::withMessages(['client_selection' => 'Invalid client id in the selection.']);
            }
            if (! ClientGroup::where('firm_id', $firmId)->whereKey($id)->exists()) {
                throw ValidationException::withMessages(['client_selection' => 'Client group not found.']);
            }

            return 'group:'.$id;
        }
        if (str_starts_with($value, 'list:')) {
            $ids = array_values(array_unique(array_filter(array_map('trim', explode(',', trim(substr($value, 5), '[] '))))));
            if ($ids === []) {
                throw ValidationException::withMessages(['client_selection' => 'Choose at least one client.']);
            }
            if (! array_all($ids, fn ($id) => Str::isUuid($id))) {
                throw ValidationException::withMessages(['client_selection' => 'Invalid client id in the selection.']);
            }
            if (Client::where('firm_id', $firmId)->whereKey($ids)->count() !== count($ids)) {
                throw ValidationException::withMessages(['client_selection' => 'Some chosen clients were not found.']);
            }

            return 'list:['.implode(',', $ids).']';
        }

        throw ValidationException::withMessages(['client_selection' => 'Use "all", "group:<id>" or "list:[id,id]".']);
    }

    private function schedule(array $schedule): array
    {
        $day = $schedule['day_of_month'] ?? null;
        if ($day !== null) {
            $day = filter_var($day, FILTER_VALIDATE_INT);
            if ($day === false) {
                throw ValidationException::withMessages(['schedule' => 'day_of_month must be a number 1-28.']);
            }
            if ($day < 1 || $day > 28) {
                throw ValidationException::withMessages(['schedule' => 'day_of_month must be 1-28 so it runs every month.']);
            }
        }
        $months = $schedule['months'] ?? [];
        $validMonth = fn ($month) => (is_string($month) || is_int($month))
            && ctype_digit((string) $month) && (int) $month >= 1 && (int) $month <= 12;
        if (! is_array($months) || ! array_is_list($months) || ! array_all($months, $validMonth)) {
            throw ValidationException::withMessages(['schedule' => 'months must be numbers 1-12.']);
        }
        $offset = array_key_exists('period_offset', $schedule) ? $schedule['period_offset'] : -1;
        if (! in_array($offset, [-1, 0, '-1', '0'], true)) {
            throw ValidationException::withMessages(['schedule' => 'period_offset must be -1 (previous period) or 0 (current period).']);
        }

        return ['day_of_month' => $day, 'months' => array_map('intval', $months), 'period_offset' => (int) $offset];
    }
}
