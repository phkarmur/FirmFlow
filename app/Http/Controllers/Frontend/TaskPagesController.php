<?php

namespace App\Http\Controllers\Frontend;

use App\Enums\CatalogSection;
use App\Models\FinancialYear;
use App\Models\PendingIssueLabel;
use App\Policies\TaskPolicy;
use App\Services\ClientDirectory;
use App\Services\ServiceCatalog;
use App\Services\TaskCollaboration;
use App\Services\TaskQueries;
use App\Services\TaskWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

final class TaskPagesController
{
    public function __construct(private readonly TaskQueries $queries) {}

    public function index(Request $request, ServiceCatalog $catalog): View|RedirectResponse
    {
        $actor = $request->user();
        $this->authorize($request);
        $linkedTask = $request->query('taskId');
        if (is_string($linkedTask) && Str::isUuid($linkedTask)) {
            return redirect()->route('tasks.show', $linkedTask);
        }
        if ($request->boolean('create') && $actor->mayCreateTasks()) {
            return redirect()->route('tasks.create');
        }
        $board = $request->query('view') === 'board';
        $tasks = $this->queries->filtered($request)->paginate(50)->withQueryString();

        return view('frontend.tasks.index', [
            'tasks' => $tasks, 'board' => $board, 'canCreate' => $actor->mayCreateTasks(),
            'types' => $catalog->query(CatalogSection::TaskTypes, $actor)->where('is_active', true)->orderBy('name')->get(),
            'years' => FinancialYear::where('firm_id', $actor->firm_id)->orderByDesc('start_date')->get(),
            'staff' => $actor->isAdmin() ? $actor->firm->users()->where('is_active', true)->orderBy('full_name')->get() : [],
            'statuses' => array_keys(TaskWorkflow::TRANSITIONS), 'tiles' => TaskQueries::TILES,
        ]);
    }

    public function create(Request $request, ClientDirectory $clients, ServiceCatalog $catalog): View
    {
        $actor = $request->user();
        $this->authorize($request);
        abort_unless($actor->mayCreateTasks(), 403);
        $types = $catalog->query(CatalogSection::TaskTypes, $actor)->where('is_active', true)->with('service.category')->orderBy('name')->get();

        return view($request->boolean('fragment') ? 'frontend.tasks.form' : 'frontend.tasks.create', [
            'clients' => $clients->visible($actor, true)->where('is_active', true)->where('is_blocked_for_new_tasks', false)->orderBy('name')->get(),
            'types' => $types,
            'years' => FinancialYear::where('firm_id', $actor->firm_id)->orderByDesc('start_date')->get(),
            'staff' => $actor->firm->users()->where('is_active', true)->orderBy('full_name')->get(),
            'branches' => $actor->firm->branches()->where('is_active', true)->orderBy('name')->get(),
            'breadcrumbs' => ['Tasks' => route('tasks.index'), 'Create task' => null],
        ]);
    }

    public function show(Request $request, string $id, TaskPolicy $policy, TaskCollaboration $collaboration): View
    {
        $this->authorize($request);
        $actor = $request->user();
        $task = $this->queries->detail($actor, $id);
        abort_if(! $task, 404);
        $permissions = $policy->flags($task, $actor);
        $staff = $actor->firm->users()->where('is_active', true)->orderBy('full_name')->get();

        return view($request->boolean('fragment') ? 'frontend.tasks.detail' : 'frontend.tasks.show', [
            'task' => $task,
            'editableTimeLogs' => $task->timeLogs->filter(fn ($entry) => $collaboration->canEditTime($entry, $actor))->pluck('id')->all(),
            'permissions' => $permissions,
            'staff' => $staff,
            'labels' => PendingIssueLabel::where('firm_id', $actor->firm_id)->where('is_active', true)->orderBy('name')->get(),
            'statuses' => TaskWorkflow::TRANSITIONS[$task->status] ?? [],
            'breadcrumbs' => ['Tasks' => route('tasks.index'), $task->task_number => null],
        ]);
    }

    public function printable(Request $request, string $id): Response
    {
        $this->authorize($request);
        $task = $this->queries->detail($request->user(), $id);
        abort_unless($task, 404);

        return response()->view('frontend.tasks.print', ['task' => $task])->header('Cache-Control', 'private, no-store');
    }

    private function authorize(Request $request): void
    {
        abort_unless($request->user()->firm_id, 403);
    }
}
