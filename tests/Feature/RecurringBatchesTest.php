<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Firm;
use App\Models\Task;
use App\Models\TaskType;
use App\Services\AccountPasswords;
use App\Services\FinancialCalendar;
use Carbon\CarbonImmutable;
use Database\Seeders\ServiceCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class RecurringBatchesTest extends TestCase
{
    use RefreshDatabase;

    public function test_preview_commit_duplicate_guard_and_schedule(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 04:00:00', 'Asia/Kolkata'));
        $this->withoutVite();
        $firm = Firm::create(['name' => 'Example'])->fresh();
        $firm->branches()->create(['name' => 'Main', 'code' => 'MAIN', 'is_default' => true]);
        $owner = $firm->users()->make(['email' => 'owner@example.test', 'full_name' => 'Owner', 'system_role' => 'admin']);
        $owner->forceFill(['password' => app(AccountPasswords::class)->make('Stone!Sparrow70Sky')])->save();
        $this->postJson('/api/v1/auth/login/', ['email' => $owner->email, 'password' => 'Stone!Sparrow70Sky'])->assertOk();
        $calendar = app(FinancialCalendar::class);
        $calendar->ensure($firm);
        $this->seed(ServiceCatalogSeeder::class);
        $type = TaskType::where('code', 'GSTR3B')->firstOrFail();
        $period = $calendar->findPeriod($firm, 'month', CarbonImmutable::parse('2026-12-01'));
        $active = Client::create(['firm_id' => $firm->id, 'name' => 'Active']);
        Client::create(['firm_id' => $firm->id, 'name' => 'Inactive', 'is_active' => false]);
        Client::create(['firm_id' => $firm->id, 'name' => 'Blocked', 'is_blocked_for_new_tasks' => true]);

        $api = '/api/v1/bulk/batches/';
        $id = $this->postJson($api, ['name' => 'Monthly filing', 'task_type' => $type->id,
            'schedule' => ['day_of_month' => 1, 'period_offset' => -1]])->assertCreated()->json('id');
        $run = $this->postJson($api.$id.'/preview/', ['period_id' => $period->id])
            ->assertCreated()->assertJsonPath('created_count', 1)->assertJsonPath('skipped_count', 2)->json('id');
        $this->assertSame(0, Task::count());
        $this->postJson($api.$id.'/commit/', ['run_id' => $run])->assertOk()->assertJsonPath('created_count', 1);
        $this->postJson($api.$id.'/commit/', ['run_id' => $run])->assertBadRequest();
        $this->artisan('firmflow:run-scheduled-batches')->assertSuccessful();
        $this->artisan('firmflow:run-scheduled-batches')->assertSuccessful();
        $this->assertSame(2, Task::count());
        $this->patchJson('/api/v1/services/task-types/'.$type->id.'/', ['is_active' => false])->assertBadRequest();
        $this->get('/batches')->assertOk()->assertSee('Monthly filing');
        $this->get('/batches/'.$id)->assertOk()->assertSee('Preview a run');
        $this->get('/batches/'.$id.'/runs/'.$run)->assertOk()->assertSee('Client is deactivated');
        $this->get('/batches/new?fragment=1')->assertOk()->assertSee('Schedule months');
        $this->get('/batches/'.$id.'?action=run&fragment=1')->assertOk()->assertSee('data-batch-preview', false);
        $this->get('/batches/'.$id.'?action=edit&fragment=1')->assertOk()->assertSee('Monthly filing');
        $repeat = $this->postJson($api.$id.'/preview/', ['period_id' => $period->id])->assertCreated()
            ->assertJsonPath('created_count', 0)->json('id');
        $this->get('/batches/'.$id.'/runs/'.$repeat.'?fragment=1')->assertOk()
            ->assertSee('0 to create')->assertDontSee('Commit run');
        $selection = 'list:['.$active->id.']';
        $this->patchJson($api.$id.'/', ['client_selection' => $selection])->assertOk()->assertJsonPath('client_selection', $selection);
        $this->patchJson($api.$id.'/', ['client_selection' => 'list:[]'])->assertBadRequest()
            ->assertExactJson(['client_selection' => ['Choose at least one client.']]);
        $this->patchJson($api.$id.'/', ['schedule' => ['months' => [13]]])->assertBadRequest()
            ->assertExactJson(['schedule' => ['months must be numbers 1-12.']]);
    }
}
