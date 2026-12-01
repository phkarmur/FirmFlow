<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\FinancialYear;
use App\Models\Firm;
use App\Models\TaskType;
use App\Services\AccountPasswords;
use App\Services\FinancialCalendar;
use App\Services\TaskWorkflow;
use Database\Seeders\ServiceCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

final class ReportsTest extends TestCase
{
    use RefreshDatabase;

    public function test_office_report_counts_exports_and_staff_scope(): void
    {
        $firm = Firm::create(['name' => 'Test firm', 'date_format' => 'DD/MM/YYYY'])->fresh();
        $firm->branches()->create(['name' => 'Main', 'code' => 'MAIN', 'is_default' => true]);
        $users = [];
        foreach (['admin', 'staff'] as $role) {
            $person = $firm->users()->make(['email' => $role.'@example.test', 'full_name' => ucfirst($role), 'system_role' => $role]);
            $person->forceFill(['password' => app(AccountPasswords::class)->make('Stone!Sparrow70Sky')])->save();
            $users[$role] = $person->fresh();
        }
        $calendar = app(FinancialCalendar::class);
        $calendar->ensure($firm);
        $year = $calendar->currentYear($firm);
        $otherYear = FinancialYear::where('firm_id', $firm->id)->orderBy('start_date')->firstOrFail();
        $this->seed(ServiceCatalogSeeder::class);
        $client = Client::create(['firm_id' => $firm->id, 'name' => 'Reporting Client']);
        $type = TaskType::where('code', 'GSTREG')->firstOrFail();
        $task = app(TaskWorkflow::class)->create($firm, [
            'client' => $client->id, 'task_type' => $type->id, 'assigned_user' => $users['staff']->id,
            'due_date' => now($firm->timezone)->toDateString(), 'fy' => $year->id,
        ], $users['admin']);
        $task->timeLogs()->create([
            'user_id' => $users['staff']->id, 'work_date' => now($firm->timezone)->toDateString(),
            'minutes' => 90, 'note' => 'Client call', 'is_billable' => true,
        ]);

        $api = '/api/v1/reports/';
        $this->postJson('/api/v1/auth/login/', ['email' => $users['admin']->email, 'password' => 'Stone!Sparrow70Sky'])->assertOk();
        $this->getJson($api.'dashboard/office/')->assertOk()->assertJsonPath('pending', 1)->assertJsonPath('due_today', 1);
        $this->getJson($api.'clients/')->assertOk()->assertJsonPath('results.0.client_name', $client->name)->assertJsonPath('results.0.total_tasks', 1);
        $this->getJson($api.'timelogs/')->assertOk()->assertJsonPath('total_hours', 1.5)->assertJsonPath('results.0.minutes', 90);
        foreach (['employees', 'task-types', 'activity', 'deleted', 'inactive-staff-tasks', 'assignment-changes', 'service-staff', 'issues', 'performers', 'audit-log'] as $name) {
            $this->getJson($api.$name.'/')->assertOk();
            $this->get('/reports?report='.$name)->assertOk();
        }
        $csv = $this->get($api.'timelogs/?export=csv')->assertOk();
        $this->assertStringContainsString('Client call', $csv->streamedContent());
        $this->get('/?fy_id='.$year->id)->assertOk()->assertSee($task->task_number)
            ->assertSee('href="'.route('tasks.index', ['fy' => $year->id]).'">View all tasks', false);
        $this->get('/?fy_id='.$otherYear->id)->assertOk()->assertDontSee($task->task_number);
        $this->get('/?scope=mine')->assertOk()->assertDontSee($task->task_number);
        $this->get('/reports?report=timelogs')->assertOk()->assertSee(now($firm->timezone)->format('d/m/Y'));

        Auth::forgetGuards();
        $this->postJson('/api/v1/auth/login/', ['email' => $users['staff']->email, 'password' => 'Stone!Sparrow70Sky'])->assertOk();
        $this->get('/?fy_id='.$otherYear->id)->assertOk()->assertSee($task->task_number)
            ->assertSee('href="'.route('tasks.index', ['role' => 'assigned']).'">View all tasks', false);
        $this->getJson($api.'dashboard/my/')->assertOk()->assertJsonPath('my_pending', 1);
        $this->getJson($api.'dashboard/office/')->assertForbidden();
        $this->getJson($api.'employees/')->assertOk()->assertJsonCount(1);
        $this->getJson($api.'timelogs/?user_id='.$users['admin']->id)->assertForbidden()->assertExactJson(['error' => 'You can only see your own time logs.']);
        $this->getJson($api.'audit-log/')->assertForbidden();
    }
}
