<?php

namespace Tests\Feature;

use App\Events\FirmNotificationRequested;
use App\Models\Client;
use App\Models\Firm;
use App\Models\Notification;
use App\Models\TaskType;
use App\Services\AccountPasswords;
use App\Services\FinancialCalendar;
use App\Services\TaskWorkflow;
use Database\Seeders\ServiceCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

final class NotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_assignment_inbox_access_preferences_and_idempotent_reminders(): void
    {
        $firm = Firm::create(['name' => 'Test firm'])->fresh();
        $firm->branches()->create(['name' => 'Main', 'code' => 'MAIN', 'is_default' => true]);
        $users = [];
        foreach (['admin', 'staff'] as $role) {
            $user = $firm->users()->make(['email' => $role.'@example.test', 'full_name' => $role, 'system_role' => $role]);
            $user->forceFill(['password' => app(AccountPasswords::class)->make('Stone!Sparrow70Sky')])->save();
            $users[$role] = $user->fresh();
        }
        $admin = $users['admin'];
        $staff = $users['staff'];
        app(FinancialCalendar::class)->ensure($firm);
        $this->seed(ServiceCatalogSeeder::class);
        $client = Client::create(['firm_id' => $firm->id, 'name' => 'Client']);
        $type = TaskType::where('code', 'GSTREG')->firstOrFail();
        $task = app(TaskWorkflow::class)->create($firm, [
            'client' => $client->id, 'task_type' => $type->id, 'assigned_user' => $staff->id, 'due_date' => now()->toDateString(),
        ], $admin);
        $assignment = Notification::where('task_id', $task->id)->firstOrFail();
        $this->assertSame('task_assigned', $assignment->kind);
        $this->assertSame($staff->id, $assignment->user_id);

        $staff->notificationPreference()->create(['email_enabled' => false]);
        event(new FirmNotificationRequested($firm->id, 'bulk_run', [$staff->id, $staff->id, $admin->id], 'Batch finished', 'Body', '/tasks', $admin->id));
        $this->assertFalse(Notification::where('kind', 'bulk_run')->firstOrFail()->channels_sent['email']);

        $this->artisan('firmflow:send-due-reminders')->assertSuccessful();
        $this->artisan('firmflow:send-due-reminders')->assertSuccessful();
        $this->assertSame(1, Notification::where('kind', 'due_today')->count());
        $this->artisan('firmflow:send-daily-digest')->assertSuccessful();
        $this->assertTrue(collect(Mail::getSymfonyTransport()->messages())->contains(fn ($mail) => str_contains($mail->getOriginalMessage()->getSubject(), 'Daily Digest')));

        $this->postJson('/api/v1/auth/login/', ['email' => $admin->email, 'password' => 'Stone!Sparrow70Sky'])->assertOk();
        $api = '/api/v1/notifications/';
        $this->getJson($api.$assignment->id.'/')->assertNotFound();
        Auth::forgetGuards();
        $this->postJson('/api/v1/auth/login/', ['email' => $staff->email, 'password' => 'Stone!Sparrow70Sky'])->assertOk();
        $this->getJson($api.$assignment->id.'/')->assertOk()->assertJsonPath('can_open', true);
        $this->postJson($api.'mark_all_read/')->assertOk();
        $this->getJson($api.'unread_count/')->assertOk()->assertJsonPath('unread_count', 0);
    }
}
