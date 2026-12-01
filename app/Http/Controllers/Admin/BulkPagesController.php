<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CatalogSection;
use App\Helpers\FirmDate;
use App\Models\BulkBatch;
use App\Models\ClientGroup;
use App\Services\FinancialCalendar;
use App\Services\ServiceCatalog;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class BulkPagesController
{
    public function index(Request $request): View
    {
        $actor = $request->user();
        abort_unless($actor->isAdmin() && $actor->firm_id, 403);

        return view('admin.batches.index', [
            'batches' => BulkBatch::where('firm_id', $actor->firm_id)->with(['firm', 'taskType', 'recentRuns.period'])->orderBy('name')->paginate(25),
            'groups' => ClientGroup::where('firm_id', $actor->firm_id)->pluck('name', 'id'),
        ]);
    }

    public function create(Request $request, ServiceCatalog $catalog): View
    {
        abort_unless($request->user()->isAdmin() && $request->user()->firm_id, 403);

        return view($request->boolean('fragment') ? 'admin.batches.editor' : 'admin.batches.create', [
            'batch' => null, ...$this->editorData($request, $catalog),
        ]);
    }

    public function show(Request $request, string $id, FinancialCalendar $calendar, ServiceCatalog $catalog): View
    {
        $batch = $this->find($request, $id);
        $action = $request->string('action')->toString();
        $fragment = $request->boolean('fragment');
        if ($action === 'edit' && $fragment) {
            return view('admin.batches.editor', ['batch' => $batch, ...$this->editorData($request, $catalog)]);
        }

        $kind = $batch->taskType->period_kind;
        $periods = $calendar->periods($batch->firm_id)->where('kind', $kind === 'none' ? 'year' : $kind)
            ->orderByDesc('start_date')->limit(40)->get();
        $suggested = $kind === 'none' ? null : $calendar->findPeriod($batch->firm, $kind,
            FirmDate::today($batch->firm->timezone), (int) ($batch->schedule['period_offset'] ?? -1));
        if ($suggested && ! $periods->contains($suggested)) {
            $periods->push($suggested);
        }
        $preview = ['batch' => $batch, 'periods' => $periods, 'suggested' => $suggested];
        if ($action === 'run' && $fragment) {
            abort_unless($batch->is_active, 404);

            return view('admin.batches.preview', $preview);
        }

        return view('admin.batches.show', [
            ...$preview,
            'runs' => $batch->runs()->with('period')->limit(25)->get(),
            ...$this->editorData($request, $catalog),
        ]);
    }

    public function run(Request $request, string $id, string $run): View
    {
        $batch = $this->find($request, $id);
        $record = $batch->runs()->with('period')->findOrFail($run);

        return view($request->boolean('fragment') ? 'admin.batches.run-details' : 'admin.batches.run', [
            'batch' => $batch, 'run' => $record, 'items' => $record->items()->with(['client', 'task'])->get()->sortBy('client.name'),
        ]);
    }

    private function editorData(Request $request, ServiceCatalog $catalog): array
    {
        $actor = $request->user();

        return [
            'types' => $catalog->query(CatalogSection::TaskTypes, $actor)->where('is_active', true)->with('service')->orderBy('name')->get(),
            'staff' => $actor->firm->users()->where('is_active', true)->orderBy('full_name')->get(),
            'groups' => ClientGroup::where('firm_id', $actor->firm_id)->orderBy('name')->get(),
        ];
    }

    private function find(Request $request, string $id): BulkBatch
    {
        $actor = $request->user();
        abort_unless($actor->isAdmin() && $actor->firm_id, 403);

        return BulkBatch::where('firm_id', $actor->firm_id)->with('taskType')->findOrFail($id);
    }
}
