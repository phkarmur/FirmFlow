<?php

namespace App\Http\Controllers\Frontend;

use App\Enums\CatalogSection;
use App\Models\Milestone;
use App\Models\TaskType;
use App\Services\ComplianceCalendar;
use App\Services\ServiceCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

final class ServicePagesController
{
    public function __construct(private readonly ServiceCatalog $catalog) {}

    public function index(Request $request): View
    {
        $actor = $request->user();
        abort_unless($actor->firm_id || $actor->is_superuser, 403);

        $selection = $request->query('task_type');
        $type = is_string($selection) && Str::isUuid($selection)
            ? $this->catalog->listing(CatalogSection::TaskTypes, $request)->find($selection)
            : null;

        return view('frontend.services.index', [
            'canManage' => $actor->isAdmin() && $actor->firm_id,
            'categories' => $this->catalog->listing(CatalogSection::Categories, $request)->paginate(100)->withQueryString(),
            'selectedType' => $type,
            'typeFields' => $type ? $this->editorData($request, CatalogSection::TaskTypes, $type) : [],
            'labels' => $this->catalog->query(CatalogSection::IssueLabels, $actor)->orderBy('name')->get(),
        ]);
    }

    public function calendar(Request $request, ComplianceCalendar $calendar): View
    {
        $actor = $request->user();
        abort_unless($actor->firm_id || $actor->is_superuser, 403);
        $query = $this->catalog->listing(CatalogSection::Calendar, $request);
        if (! $actor->isAdmin()) {
            $query->where('is_active', true);
        }

        return view('frontend.services.calendar', [
            'events' => $query->get()->map(fn ($event) => [$event, $calendar->details($event)]),
            'canManage' => $actor->isAdmin() && $actor->firm_id,
            'breadcrumbs' => ['Services' => route('services.index'), 'Compliance calendar' => null],
        ]);
    }

    public function taskType(Request $request, string $id): View
    {
        $actor = $request->user();
        abort_unless($actor->firm_id || $actor->is_superuser, 403);
        $type = $this->catalog->listing(CatalogSection::TaskTypes, $request)->findOrFail($id);

        return view('frontend.services.task-type', [
            'type' => $type,
            'typeFields' => $this->editorData($request, CatalogSection::TaskTypes, $type),
            'canManage' => $actor->isAdmin() && $actor->firm_id,
            'breadcrumbs' => ['Services' => route('services.index'), $type->name => null],
        ]);
    }

    public function edit(Request $request, CatalogSection $section, ?string $id = null): View
    {
        $actor = $request->user();
        abort_unless($actor->isAdmin() && $actor->firm_id, 403);
        $record = $id ? $this->catalog->query($section, $actor)->findOrFail($id) : null;

        return view($request->boolean('fragment') ? 'frontend.services.form' : 'frontend.services.edit',
            $this->editorData($request, $section, $record));
    }

    private function editorData(Request $request, CatalogSection $section, ?Model $record): array
    {
        $actor = $request->user();
        $parent = $section->parent();
        $parents = $parent && $actor->isAdmin() ? $this->catalog->query($parent, $actor)->orderBy('name')->get() : collect();
        $label = match ($section) {
            CatalogSection::Categories => 'Category',
            CatalogSection::Services => 'Service',
            CatalogSection::TaskTypes => 'Task type',
            CatalogSection::Checklists => 'Checklist item',
            CatalogSection::Milestones => 'Milestone',
            CatalogSection::IssueLabels => 'Issue label',
            CatalogSection::Calendar => 'Calendar event',
        };

        return [
            'section' => $section,
            'label' => $label,
            'record' => $record,
            'parent' => $section->parentField(),
            'parents' => $parents,
            'labels' => $this->catalog->query(CatalogSection::IssueLabels, $actor)->orderBy('name')->pluck('name'),
            'recurrences' => TaskType::RECURRENCES,
            'periodKinds' => TaskType::PERIOD_KINDS,
            'roles' => Milestone::ROLES,
            'breadcrumbs' => ['Services' => route('services.index'), ($record ? 'Edit ' : 'Add ').strtolower($label) => null],
            'back' => $section === CatalogSection::Calendar ? route('services.calendar') : route('services.index'),
        ];
    }
}
