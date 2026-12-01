<?php

namespace App\Services;

use App\Helpers\FirmDate;
use App\Models\Firm;
use App\Models\Notification;
use App\Models\Task;
use App\Models\TaskIssue;
use App\Models\TaskTimeLog;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Throwable;

final class PracticeDigest
{
    public function reminders(FirmNotifications $notifier): void
    {
        Firm::query()->each(function (Firm $firm) use ($notifier): void {
            $today = FirmDate::today($firm->timezone);
            $date = $today->toDateString();
            $firm->users()->where('is_active', true)->each(function (User $user) use ($firm, $notifier, $today, $date): void {
                $mine = Task::where('firm_id', $firm->id)->where('assigned_user_id', $user->id);
                foreach (['due_today' => 'due today', 'overdue' => 'overdue'] as $kind => $label) {
                    $count = (clone $mine)->whereIn('status', $kind === 'due_today' ? TaskVisibility::PENDING : TaskVisibility::ACTIVE)
                        ->where('due_date', $kind === 'due_today' ? '=' : '<', $date)->count();
                    if ($count === 0) {
                        continue;
                    }
                    Cache::lock("firmflow.reminder.{$user->id}.{$kind}.{$date}", 60)->get(function () use ($firm, $kind, $user, $today, $count, $label, $notifier): void {
                        $sent = Notification::where('user_id', $user->id)->where('kind', $kind)
                            ->where('created_at', '>=', $today->utc())->where('created_at', '<', $today->addDay()->utc())->exists();
                        if (! $sent) {
                            $noun = $count === 1 ? 'task' : 'tasks';
                            $notifier->record($firm->id, $kind, [$user->id], "You have {$count} {$noun} {$label}",
                                'Open the task list to see them.', link: "/tasks?tile={$kind}&role=assigned");
                        }
                    });
                }
            });
        });
    }

    public function send(StructuredLog $log): void
    {
        Firm::query()->each(function (Firm $firm) use ($log): void {
            $today = FirmDate::today($firm->timezone);
            $yesterday = $today->subDay();
            $recipients = $firm->users()->where('is_active', true)->whereIn('system_role', ['superadmin', 'admin'])
                ->whereDoesntHave('notificationPreference', fn ($p) => $p->where('digest_enabled', false))->pluck('email')->filter()->all();
            if ($recipients === []) {
                return;
            }
            $tasks = Task::where('firm_id', $firm->id);
            $issues = TaskIssue::whereHas('task', fn ($task) => $task->where('firm_id', $firm->id));
            $count = fn ($base, string $column): int => (clone $base)->where($column, '>=', $yesterday->utc())->where($column, '<', $today->utc())->count();
            $due = (clone $tasks)->where('due_date', $today->toDateString())->whereIn('status', TaskVisibility::PENDING)->count();
            $overdue = (clone $tasks)->where('due_date', '<', $today->toDateString())->whereIn('status', TaskVisibility::ACTIVE)->count();
            $withoutTime = $firm->users()->where('system_role', 'staff')->where('is_active', true)
                ->whereNotIn('id', TaskTimeLog::where('work_date', $yesterday->toDateString())->whereHas('task', fn ($task) => $task->where('firm_id', $firm->id))->select('user_id'))
                ->pluck('full_name')->implode(', ');

            $message = implode("\n", [
                'Good morning,', '', "Here is your FirmFlow Daily Digest for {$firm->name} ({$today->format('d-m-Y')}).", '',
                "Due Today: {$due}", "Overdue Pending: {$overdue}",
                'Created Yesterday: '.$count($tasks, 'created_at'),
                'Completed Yesterday: '.$count($tasks, 'completed_at'),
                'Deleted Yesterday: '.$count($tasks, 'deleted_at'), '',
                'Issues Raised Yesterday: '.$count($issues, 'raised_at'),
                'Issues Resolved Yesterday: '.$count($issues, 'resolved_at'), '',
                'Staff without time logs yesterday: '.($withoutTime ?: 'None (All logged!)'),
            ]);
            try {
                Mail::raw($message, fn ($mail) => $mail->to($recipients)->subject("[{$firm->name}] Daily Digest - {$today->format('d M Y')}"));
                $log->event('digest.send', 'Firm', $firm->id, detail: ['recipients' => count($recipients)]);
            } catch (Throwable $exception) {
                $log->event('digest.send', 'Firm', $firm->id, result: 'error', level: 'error', detail: ['exception' => $exception::class]);
            }
        });
    }
}
