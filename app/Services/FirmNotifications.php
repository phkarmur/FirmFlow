<?php

namespace App\Services;

use App\Events\FirmNotificationRequested;
use App\Events\TaskActivity;
use App\Jobs\SendFirmFlowNotification;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

final class FirmNotifications
{
    public function __construct(private readonly StructuredLog $log) {}

    public function fromTask(TaskActivity $event): void
    {
        $this->record($event->task->firm_id, $event->kind, $event->recipientIds, $event->title,
            $event->body, $event->actorId, $event->task->id);
    }

    public function fromFirm(FirmNotificationRequested $event): void
    {
        $this->record($event->firmId, $event->kind, $event->recipientIds, $event->title,
            $event->body, $event->actorId, link: $event->link);
    }

    public function record(
        string $firmId,
        string $kind,
        array $recipientIds,
        string $title,
        string $body,
        ?string $actorId = null,
        ?string $taskId = null,
        string $link = '',
    ): void {
        $recipients = User::where('firm_id', $firmId)->where('is_active', true)->whereKey(array_values(array_unique($recipientIds)))
            ->when($actorId, fn ($people) => $people->whereKeyNot($actorId))->with('notificationPreference')->get();

        foreach ($recipients as $recipient) {
            $wantsEmail = $recipient->email && ($recipient->notificationPreference?->email_enabled ?? true);
            $item = Notification::create([
                'firm_id' => $firmId, 'user_id' => $recipient->id, 'kind' => $kind, 'task_id' => $taskId,
                'title' => mb_substr($title, 0, 255), 'body' => mb_substr($body, 0, 2000), 'link' => mb_substr($link, 0, 255),
                'channels_sent' => ['in_app' => true, 'email' => $wantsEmail ? 'pending' : false],
            ]);
            $this->log->event('notify.send', 'Notification', $item->id, detail: ['channel' => 'in_app', 'kind' => $kind]);
            if ($wantsEmail) {
                DB::afterCommit(function () use ($item): void {
                    $id = $item->id;
                    if (config('firmflow.notifications.async')) {
                        try {
                            SendFirmFlowNotification::dispatch($id);

                            return;
                        } catch (Throwable $exception) {
                            report($exception);
                        }
                    }
                    try {
                        SendFirmFlowNotification::dispatchSync($id);
                    } catch (Throwable $exception) {
                        (new SendFirmFlowNotification($id))->failed($exception);
                    }
                });
            }
        }
    }
}
