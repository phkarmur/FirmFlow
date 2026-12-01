<?php

namespace App\Http\Controllers\Api;

use App\Enums\CatalogSection;
use App\Http\Controllers\ApiPagination;
use App\Http\Resources\CatalogResource;
use App\Models\Firm;
use App\Models\TaskType;
use App\Services\ServiceCatalog;
use App\Services\StructuredLog;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class ServiceCatalogController
{
    public function __construct(private readonly ServiceCatalog $catalog, private readonly StructuredLog $log) {}

    public function index(Request $request, CatalogSection $section, ApiPagination $pages): JsonResponse
    {
        $this->authorize($request, $section);
        $query = $this->catalog->listing($section, $request);
        if ($section === CatalogSection::Calendar) {
            $items = $query->get()->map(fn ($event) => (new CatalogResource($event))->resolve($request));
            if ($request->query('active') === 'true') {
                $items = $items->sortBy([['next_due_date', 'asc'], ['sort_order', 'asc']])->values();
            }

            return response()->json($items);
        }

        return response()->json($pages->paginate($request, $query, fn ($record) => new CatalogResource($record)));
    }

    public function show(Request $request, CatalogSection $section, string $id): JsonResponse
    {
        $this->authorize($request, $section);

        return response()->json(new CatalogResource($this->catalog->listing($section, $request)->findOrFail($id)));
    }

    public function store(Request $request, CatalogSection $section): JsonResponse
    {
        $this->authorize($request, $section, true);

        return DB::transaction(function () use ($section, $request): JsonResponse {
            Firm::whereKey($request->user()->firm_id)->lockForUpdate()->firstOrFail();
            $created = $section->model()::create($this->catalog->attributes($section, $request));

            return response()->json(new CatalogResource($this->catalog->listing($section, $request)->find($created->id) ?? $created->refresh()), 201);
        });
    }

    public function update(Request $request, CatalogSection $section, string $id): JsonResponse
    {
        $this->authorize($request, $section, true);

        return DB::transaction(function () use ($section, $request, $id): JsonResponse {
            Firm::whereKey($request->user()->firm_id)->lockForUpdate()->firstOrFail();
            $record = $this->catalog->listing($section, $request)->lockForUpdate()->findOrFail($id);
            $changes = $this->catalog->attributes($section, $request, $record);
            $record->update($changes);
            $record->unsetRelations();
            if ($section === CatalogSection::TaskTypes) {
                $this->log->event('task_type.update', 'TaskType', $id, detail: ['fields' => array_keys($changes)]);
            }

            return response()->json(new CatalogResource($this->catalog->listing($section, $request)->find($id) ?? $record->refresh()));
        });
    }

    public function destroy(Request $request, CatalogSection $section, string $id): Response
    {
        $this->authorize($request, $section, true);
        $record = $this->catalog->listing($section, $request)->findOrFail($id);
        $entity = class_basename($record);
        try {
            $record->delete();
        } catch (QueryException $exception) {
            $foreignKeyError = (int) ($exception->errorInfo[1] ?? 0) === 1451
                || str_contains((string) ($exception->errorInfo[2] ?? ''), 'FOREIGN KEY constraint failed');
            if (! $foreignKeyError) {
                throw $exception;
            }
            $this->log->event('service_tree.delete', $entity, $id, result: 'error', level: 'warning', detail: ['reason' => 'in use by tasks']);

            return response()->json(['error' => '"'.($record->name ?? $record->text ?? $record->title).'" is used by existing tasks. Deactivate it instead of deleting.'], 400);
        }
        $this->log->event('service_tree.delete', $entity, $id);

        return response()->noContent();
    }

    public function reorder(Request $request, string $id, string $items): JsonResponse
    {
        $section = CatalogSection::TaskTypes;
        $this->authorize($request, $section, true);
        $type = $this->catalog->query($section, $request->user())->findOrFail($id);
        $ids = $request->validate(['ids' => ['present', 'array', 'list'], 'ids.*' => ['uuid']])['ids'];

        return response()->json(new CatalogResource($this->catalog->reorder($type, $items === 'milestones' ? 'milestones' : 'todoTemplates', $ids)));
    }

    public function flatList(Request $request): JsonResponse
    {
        $section = CatalogSection::TaskTypes;
        $this->authorize($request, $section);

        return response()->json($this->catalog->query($section, $request->user())
            ->where('is_active', true)->with('service.category')->orderBy('name')->get()
            ->map(fn (TaskType $type) => $type->only(['id', 'name', 'code', 'recurrence', 'period_kind', 'uses_assessment_year']) + [
                'full_name' => "{$type->service->category->name} → {$type->service->name} → {$type->name}",
                'default_due_rule' => (object) $type->default_due_rule,
            ]));
    }

    private function authorize(Request $request, CatalogSection $section, bool $write = false): void
    {
        $actor = $request->user();
        $admin = $write || in_array($section, [CatalogSection::Checklists, CatalogSection::Milestones], true);
        abort_unless($admin ? $actor->isAdmin() && $actor->firm_id : $actor->firm_id || $actor->is_superuser, 403);
    }
}
