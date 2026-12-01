<?php

namespace App\Jobs;

use App\Models\Notification;
use App\Services\StructuredLog;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Throwable;

final class SendFirmFlowNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly string $notificationId) {}

    public function handle(StructuredLog $log): void
    {
        $lock = Cache::lock('firmflow.mail.'.$this->notificationId, 90);
        if (! $lock->get()) {
            return;
        }
        try {
            $item = Notification::with(['user', 'firm', 'task'])->find($this->notificationId);
            if (! $item || ($item->channels_sent['email'] ?? null) !== 'pending') {
                return;
            }
            $link = $item->task_id ? "/tasks?taskId={$item->task_id}" : $item->link;
            $message = $item->title."\n\n".$item->body;
            if ($link) {
                $message .= "\n\nOpen: ".rtrim(config('app.url'), '/').$link;
            }
            $message .= "\n\n— {$item->firm->name} (FirmFlow). Change email settings on your Profile page.";
            Mail::raw($message, fn ($mail) => $mail->to($item->user->email)->subject(mb_substr("[{$item->firm->name}] {$item->title}", 0, 200)));
            $item->update(['channels_sent' => [...$item->channels_sent, 'email' => true]]);
            $log->event('notify.send', 'Notification', $item->id, detail: ['channel' => 'email']);
        } finally {
            $lock->release();
        }
    }

    public function failed(?Throwable $error): void
    {
        $item = Notification::find($this->notificationId);
        if ($item && ($item->channels_sent['email'] ?? null) === 'pending') {
            $item->update(['channels_sent' => [...$item->channels_sent, 'email' => 'failed']]);
        }
        app(StructuredLog::class)->event('notify.send', 'Notification', $this->notificationId,
            result: 'error', level: 'error', detail: ['channel' => 'email', 'exception' => $error ? $error::class : null]);
    }
}
