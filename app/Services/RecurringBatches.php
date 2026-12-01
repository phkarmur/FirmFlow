<?php

namespace App\Services;

use App\Events\FirmNotificationRequested;
use App\Helpers\FirmDate;
use App\Models\BulkBatch;
use App\Models\BulkBatchRun;
use App\Models\BulkBatchRunItem;
use App\Models\Client;
use App\Models\Period;
use App\Models\Task;
use App\Models\User;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

final class RecurringBatches
{
    public function __construct(private readonly TaskWorkflow $tasks, private readonly FinancialCalendar $calendar) {}

    public function preview(BulkBatch $batch, Period $period, ?User $actor = null): BulkBatchRun
    {
        return DB::transaction(function () use ($batch, $period, $actor): BulkBatchRun {
            $row = $batch->runs()->create([
                'fy_id' => $period->fy_id, 'period_id' => $period->id, 'run_by_id' => $actor?->id,
                'run_at' => now(), 'status' => 'preview',
            ]);
            $clients = Client::where('firm_id', $batch->firm_id)->orderBy('name');
            $selection = $batch->client_selection ?: 'all';
            if (str_starts_with($selection, 'group:')) {
                $clients->where('client_group_id', substr($selection, 6));
            } elseif (str_starts_with($selection, 'list:')) {
                $clients->whereIn('id', explode(',', trim(substr($selection, 5), '[] ')));
            }
            $existing = $this->existing($row, $batch)->pluck('task_number', 'client_id');
            $planned = 0;
            $skipped = 0;
            foreach ($clients->get() as $client) {
                [$outcome, $message] = match (true) {
                    ! $client->is_active => ['skipped_inactive', 'Client is deactivated'],
                    $client->is_blocked_for_new_tasks => ['skipped_blocked', 'Client is blocked for new tasks'],
                    $existing->has($client->id) => ['skipped_duplicate', 'Task already exists: '.$existing->get($client->id)],
                    default => ['created', 'Will be created on commit'],
                };
                $row->items()->create(['client_id' => $client->id, 'outcome' => $outcome, 'message' => $message]);
                $outcome === 'created' ? $planned++ : $skipped++;
            }
            $row->update(['created_count' => $planned, 'skipped_count' => $skipped]);

            return $row->refresh();
        });
    }

    public function commit(BulkBatchRun $run, ?User $actor = null): BulkBatchRun
    {
        $lock = Cache::lock('firmflow.bulk.run.'.$run->id, 900);
        if (! $lock->get()) {
            throw new HttpResponseException(response()->json(['error' => 'This run is already being committed.'], 409));
        }

        try {
            $run->refresh()->load(['batch.firm', 'period']);
            if ($run->status !== 'preview') {
                return $run;
            }
            $batch = $run->batch;
            $run->items()->where('outcome', 'created')->whereNull('task_id')->eachById(function (BulkBatchRunItem $item) use ($run, $batch, $actor): void {
                try {
                    DB::transaction(function () use ($item, $run, $batch, $actor): void {
                        $item = BulkBatchRunItem::whereKey($item->id)->lockForUpdate()->firstOrFail();
                        if ($item->task_id || $item->outcome !== 'created') {
                            return;
                        }
                        $existing = $this->existing($run, $batch)->where('client_id', $item->client_id)->first();
                        if ($existing) {
                            $item->update(['task_id' => $existing->id, 'outcome' => 'skipped_duplicate', 'message' => 'Task already exists: '.$existing->task_number]);

                            return;
                        }
                        $task = $this->tasks->create($batch->firm, [
                            'client' => $item->client_id, 'task_type' => $batch->task_type_id, 'branch' => $batch->branch_id,
                            'fy' => $run->fy_id, 'period' => $run->period_id, 'assigned_user' => $batch->default_assigned_user_id,
                            'leader_user' => $batch->default_leader_user_id, 'manager_user' => $batch->default_manager_user_id,
                            'source' => 'bulk', 'bulk_batch_run_id' => $run->id,
                        ], $actor);
                        $item->update(['task_id' => $task->id, 'message' => 'Created task: '.$task->task_number]);
                    });
                } catch (Throwable $exception) {
                    if ($exception instanceof ValidationException) {
                        $item->update(['outcome' => 'error', 'message' => mb_substr($exception->getMessage(), 0, 255)]);
                    } else {
                        report($exception);
                        $item->update(['outcome' => 'error', 'message' => 'Could not create task. See server log.']);
                    }
                }
            });

            $run->update([
                'status' => 'committed', 'run_at' => now(),
                'created_count' => $run->items()->where('outcome', 'created')->whereNotNull('task_id')->count(),
                'skipped_count' => $run->items()->whereIn('outcome', ['skipped_duplicate', 'skipped_inactive', 'skipped_blocked'])->count(),
                'error_count' => $run->items()->where('outcome', 'error')->count(),
            ]);
            $this->notifyAdmins($batch, "Batch \"{$batch->name}\" for {$run->period->label} finished",
                "{$run->created_count} created, {$run->skipped_count} skipped, {$run->error_count} errors.", $actor);

            return $run;
        } finally {
            $lock->release();
        }
    }

    public function scheduled(): int
    {
        $count = 0;
        BulkBatch::where('is_active', true)->with(['firm', 'taskType'])->each(function (BulkBatch $batch) use (&$count): void {
            $today = FirmDate::today($batch->firm->timezone);
            $months = $batch->schedule['months'] ?? [];
            if ($today->day !== (int) ($batch->schedule['day_of_month'] ?? 0) || ($months && ! in_array($today->month, $months))) {
                return;
            }
            $period = $this->calendar->findPeriod($batch->firm, $batch->taskType->period_kind, $today, (int) ($batch->schedule['period_offset'] ?? -1));
            if (! $period) {
                return;
            }
            $lock = Cache::lock("firmflow.bulk.schedule.{$batch->id}.{$period->id}", 900);
            if (! $lock->get()) {
                return;
            }
            try {
                if (! $batch->runs()->where('period_id', $period->id)->where('status', 'committed')->exists()) {
                    $run = $batch->runs()->where('period_id', $period->id)->whereNull('run_by_id')->where('status', 'preview')->first()
                        ?? $this->preview($batch, $period);
                    $this->commit($run);
                    $count++;
                }
            } catch (Throwable $exception) {
                report($exception);
                $this->notifyAdmins($batch, "Batch \"{$batch->name}\" failed for {$period->label}", 'See the server log for details.');
            } finally {
                $lock->release();
            }
        });

        return $count;
    }

    private function existing(BulkBatchRun $run, BulkBatch $batch)
    {
        return Task::where('firm_id', $batch->firm_id)->where('task_type_id', $batch->task_type_id)
            ->where('fy_id', $run->fy_id)->where('period_id', $run->period_id)->where('status', '<>', 'deleted');
    }

    private function notifyAdmins(BulkBatch $batch, string $title, string $body, ?User $actor = null): void
    {
        $ids = $batch->firm->users()->where('is_active', true)->whereIn('system_role', ['admin', 'superadmin'])->pluck('id')->all();
        event(new FirmNotificationRequested($batch->firm_id, 'bulk_run', $ids, $title, $body, '/tasks?tile=pending', $actor?->id));
    }
}
