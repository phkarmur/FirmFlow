<?php

namespace Tests\Feature;

use App\Models\Firm;
use App\Models\OperationsGroup;
use App\Models\OperationsJobSchedule;
use App\Models\User;
use App\Services\AccountPasswords;
use App\Services\OperationsSchedules;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

final class OperationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_group_and_schedule_access_is_separate_from_firm_roles(): void
    {
        $this->withoutVite();
        $firm = Firm::create(['name' => 'Sandbox Firm']);
        $owner = $this->user($firm, 'owner', privileged: true);
        $other = $this->user($firm, 'other-owner', privileged: true);
        $delegate = $this->user($firm, 'delegate');
        config(['firmflow.operations.administrators' => [$owner->id], 'firmflow.operations.delegates' => [$delegate->id]]);

        $this->login($other);
        $this->get('/admin')->assertForbidden();
        $this->login($delegate);
        $this->get('/admin')->assertForbidden();

        $this->login($owner);
        $this->get('/admin')->assertOk()->assertSee('Periodic tasks')->assertSee('Groups');
        $this->get('/admin/groups/new')->assertOk()->assertSee('Change schedules');
        $this->post('/admin/groups', ['name' => 'Operators', 'permissions' => ['view-schedules'], 'members' => [$delegate->id]])
            ->assertRedirect('/admin');
        $group = OperationsGroup::where('name', 'Operators')->firstOrFail();
        $this->assertSame([$delegate->id], $group->members()->pluck('accounts_user.id')->all());

        $this->login($delegate);
        $this->get('/admin')->assertOk()->assertDontSee('Add group')->assertDontSee('Edit schedule');
        $this->get('/admin/groups/'.$group->id)->assertForbidden();
        $this->put('/admin/schedules/daily-digest', ['type' => 'cron'])->assertForbidden();

        $this->login($owner);
        $this->put('/admin/groups/'.$group->id, ['name' => 'Scheduling', 'permissions' => ['edit-schedules'], 'members' => [$delegate->id]])
            ->assertRedirect('/admin');
        $this->login($delegate);
        $this->get('/admin/schedules/daily-digest')->assertOk()->assertSee('Crontab');
        $this->from('/admin/schedules/daily-digest')->put('/admin/schedules/daily-digest', [
            'is_enabled' => true, 'type' => 'cron', 'timezone' => 'UTC', 'expression' => 'unrecognized',
        ])->assertSessionHasErrors('expression');
        $this->put('/admin/schedules/daily-digest', [
            'is_enabled' => true, 'type' => 'cron', 'timezone' => 'UTC', 'expression' => '15 7 * * *',
        ])->assertRedirect('/admin');
        $scheduler = new Schedule;
        app(OperationsSchedules::class)->register($scheduler);
        $digest = collect($scheduler->events())->first(fn ($event) => str_contains($event->command, 'firmflow:send-daily-digest'));
        $this->assertSame('15 7 * * *', $digest->expression);
        $this->assertDatabaseHas('common_auditlog', ['action' => 'operations.schedule.update', 'entity_id' => 'daily-digest']);

        $this->login($owner);
        $this->delete('/admin/groups/'.$group->id)->assertBadRequest();
        $this->delete('/admin/groups/'.$group->id, ['confirm_delete' => true])->assertRedirect('/admin');
        $this->login($delegate);
        $this->get('/admin')->assertForbidden();
    }

    public function test_interval_one_off_and_solar_rules_claim_only_due_runs(): void
    {
        $schedules = app(OperationsSchedules::class);
        $time = CarbonImmutable::parse('2026-12-01 07:00:00', 'UTC');
        $base = ['timezone' => 'Asia/Kolkata', 'is_enabled' => true];
        $interval = OperationsJobSchedule::create($base + ['job' => 'daily-digest', 'type' => 'interval', 'settings' => ['minutes' => 45]]);
        $this->assertTrue($schedules->claim($interval, $time));
        $this->assertFalse($schedules->claim($interval, $time->addMinutes(44)));
        $this->assertTrue($schedules->claim($interval, $time->addMinutes(45)));
        $this->assertFalse($schedules->claim($interval, $time->addMinutes(45)));

        $oneOff = OperationsJobSchedule::create($base + ['job' => 'due-reminders', 'type' => 'clocked', 'settings' => ['at' => $time->toIso8601String()]]);
        $this->assertFalse($schedules->claim($oneOff, $time->subMinute()));
        $this->assertTrue($schedules->claim($oneOff, $time));
        $this->assertFalse($schedules->claim($oneOff, $time->addDay()));

        $solar = OperationsJobSchedule::create($base + ['job' => 'financial-years', 'type' => 'solar',
            'settings' => ['event' => 'sunrise', 'latitude' => 28.61, 'longitude' => 77.20]]);
        $sunrise = date_sun_info($time->timestamp, 28.61, 77.20)['sunrise'];
        $due = CarbonImmutable::createFromTimestampUTC($sunrise)->startOfMinute();
        $this->assertFalse($schedules->claim($solar, $due->subMinute()));
        $this->assertTrue($schedules->claim($solar, $due));
        $this->assertFalse($schedules->claim($solar, $due));
    }

    private function user(Firm $firm, string $name, bool $privileged = false): User
    {
        $user = $firm->users()->make(['email' => $name.'@example.test', 'full_name' => $name, 'system_role' => $privileged ? 'superadmin' : 'staff']);
        $user->forceFill(['password' => app(AccountPasswords::class)->make('Fir!Sunset70Brook'),
            'is_staff' => $privileged, 'is_superuser' => $privileged])->save();

        return $user;
    }

    private function login(User $user): void
    {
        Auth::forgetGuards();
        $this->postJson('/api/v1/auth/login/', ['email' => $user->email, 'password' => 'Fir!Sunset70Brook'])->assertOk();
    }
}
