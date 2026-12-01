<?php

namespace App\Http\Controllers\Frontend;

use App\Helpers\FirmDate;
use App\Models\ComplianceEvent;
use App\Models\FinancialYear;
use App\Models\PersonalTodo;
use App\Models\StickyNote;
use App\Services\ComplianceCalendar;
use App\Services\PracticeReports;
use App\Services\TaskQueries;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class DashboardController
{
    public function __invoke(Request $request, PracticeReports $reports, TaskQueries $tasks, ComplianceCalendar $calendar): View
    {
        $actor = $request->user();
        abort_unless($actor->firm_id, 403);
        $showOffice = $actor->isAdmin() && $request->query('scope') !== 'mine';
        $fy = $showOffice ? ($request->string('fy_id')->toString() ?: null) : null;
        $officeTiles = [
            'pending' => 'Pending Tasks', 'overdue' => 'Overdue Tasks', 'due_today' => 'Due Today',
            'due_in_7_days' => 'Due in 7 Days', 'with_issues' => 'With Pending Issues', 'unassigned' => 'Unassigned Pool',
            'completed_fy' => 'Completed (FY)', 'not_started' => 'Not Started', 'in_process' => 'In Process',
            'on_hold' => 'On Hold', 'priority_high' => 'High Priority', 'long_due' => 'Long Due', 'unbilled' => 'Unbilled Deliverables',
        ];
        $mineTiles = [
            'my_pending' => ['My Pending Tasks', 'pending'], 'my_overdue' => ['My Overdue Tasks', 'overdue'],
            'my_due_today' => ['My Due Today', 'due_today'], 'my_due_7_days' => ['Due in 7 Days', 'due_in_7_days'],
            'my_with_issues' => ['With Pending Issues', 'with_issues'], 'my_priority' => ['High Priority', 'priority_high'],
            'my_completed_this_month' => ['Completed This Month', 'completed_this_month'], 'unassigned_available_to_pickup' => ['Unassigned (Can Pick Up)', 'unassigned'],
        ];
        $stats = $showOffice ? $reports->office($actor, $fy) : $reports->mine($actor);
        $tiles = [];
        foreach ($showOffice ? $officeTiles : $mineTiles as $key => $label) {
            [$name, $tile] = is_array($label) ? $label : [$label, $key];
            $tiles[] = [$name, $stats[$key], $tile];
        }
        $base = $tasks->visible($actor)->with(['client', 'assignedUser'])
            ->when($fy, fn ($q) => $q->where('fy_id', $fy))
            ->when(! $showOffice, fn ($q) => $tasks->byRole($q, $actor->id, 'assigned'));
        $urgent = $tasks->tile($base, 'pending', $actor)->orderBy('due_date')->orderBy('id')->limit(5)->get();
        $events = ComplianceEvent::where('firm_id', $actor->firm_id)->where('is_active', true)->with('firm')->orderBy('sort_order')->get()
            ->map(fn ($event) => [$event, $calendar->details($event)])->sortBy(fn ($pair) => $pair[1]['next_due_date'])->values();

        return view('frontend.dashboard', [
            'showOffice' => $showOffice, 'selectedYear' => $fy, 'tiles' => $tiles, 'byRole' => $stats['by_role'] ?? [],
            'years' => FinancialYear::where('firm_id', $actor->firm_id)->orderByDesc('start_date')->get(),
            'events' => $events, 'urgent' => $urgent, 'today' => FirmDate::today($actor->firm->timezone)->toDateString(),
            'todos' => PersonalTodo::where('user_id', $actor->id)->orderBy('is_done')->orderByDesc('created_at')->limit(50)->get(),
            'notes' => StickyNote::where('user_id', $actor->id)->orderByDesc('created_at')->limit(50)->get(),
        ]);
    }
}
