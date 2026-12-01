<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\ComplianceEvent;
use App\Models\Firm;
use App\Models\Milestone;
use App\Models\ServiceCategory;
use App\Models\TaskType;
use App\Services\AccountPasswords;
use App\Services\DueDateRules;
use Carbon\CarbonImmutable;
use Database\Seeders\ServiceCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ServiceCatalogTest extends TestCase
{
    use RefreshDatabase;

    private const PATH = '/api/v1/services/';

    public function test_service_hierarchy_and_reordering(): void
    {
        $this->signIn(UserRole::Admin);
        $category = $this->postJson(self::PATH.'categories/', ['name' => 'Tax'])
            ->assertCreated()->json('id');
        $service = $this->postJson(self::PATH.'services/', ['category' => $category, 'name' => 'GST'])
            ->assertCreated()->assertJsonPath('category_name', 'Tax')->json('id');
        $type = $this->postJson(self::PATH.'task-types/', [
            'service' => $service, 'name' => 'Returns', 'period_kind' => 'none',
            'default_due_rule' => ['kind' => 'fixed_day_after_period_end', 'day' => 20],
        ])->assertCreated()->assertJsonPath('requires_period', false)->assertJsonPath('default_due_rule.months_after', 1)->json('id');
        $this->postJson(self::PATH.'milestones/', [
            'task_type' => $type, 'name' => 'Invalid label', 'auto_resolve_issue_labels' => ['not in firm'],
        ])->assertBadRequest();

        $first = $this->postJson(self::PATH.'milestones/', ['task_type' => $type, 'name' => 'Review', 'sort_order' => 1])
            ->assertCreated()->json('id');
        $second = $this->postJson(self::PATH.'milestones/', ['task_type' => $type, 'name' => 'File', 'sort_order' => 2, 'is_terminal' => true])
            ->assertCreated()->json('id');
        $this->postJson(self::PATH."task-types/{$type}/reorder_milestones/", ['ids' => [$first, $first]])->assertBadRequest();
        $this->postJson(self::PATH."task-types/{$type}/reorder_milestones/", ['ids' => [$second, $first]])
            ->assertOk()->assertJsonPath('milestones.0.id', $second);
        $this->assertSame(1, Milestone::findOrFail($second)->sort_order);
        $this->getJson(self::PATH.'categories/')->assertOk()->assertJsonPath('results.0.services.0.task_types.0.name', 'Returns');
        $this->getJson(self::PATH.'task-types/flat_list/')->assertOk()->assertJsonPath('0.full_name', 'Tax → GST → Returns');

        $this->withoutVite();
        $this->get('/services')->assertOk()->assertSee('Returns');
        $this->get('/services?task_type='.$type)->assertOk()->assertSee('Due date rule')->assertSee('Milestones');
        $this->get('/services/task-types/'.$type.'/edit?fragment=1')->assertOk()->assertSee('Due date rule')->assertDontSee('<html', false);
        $this->get('/services/task-types/'.$type)->assertOk()->assertSee('Change order');
        $this->get('/services/task-types/'.$type.'/edit')->assertOk()->assertSee('Due date rule');
        $this->get('/services/calendar')->assertOk()->assertSee('Compliance calendar');
    }

    public function test_calendar_clamps_month_end_and_staff_cannot_edit(): void
    {
        $firm = $this->signIn(UserRole::Staff);
        $this->travelTo(CarbonImmutable::parse('2026-02-27 20:30:00', 'UTC'));
        $event = ComplianceEvent::create([
            'firm_id' => $firm->id, 'code' => 'EXAMPLE', 'title' => 'Example deadline',
            'due_day' => 31, 'due_months' => [2],
        ]);
        ComplianceEvent::create([
            'firm_id' => $firm->id, 'code' => 'INACTIVE', 'title' => 'Inactive',
            'due_day' => 28, 'is_active' => false,
        ]);
        $this->getJson(self::PATH.'compliance-calendar/?active=true')->assertOk()->assertJsonCount(1)
            ->assertJsonPath('0.next_due_date', '2026-02-28')->assertJsonPath('0.days_left', 0)
            ->assertJsonPath('0.state', 'due_today')->assertJsonPath('0.due_text', '31st Feb');
        $this->patchJson(self::PATH."compliance-calendar/{$event->id}/", ['title' => 'Forbidden'])->assertForbidden();
        $this->getJson(self::PATH.'todo-templates/')->assertForbidden();
    }

    public function test_due_rules_and_idempotent_seed_catalog(): void
    {
        $this->signIn(UserRole::Admin);
        $this->seed(ServiceCatalogSeeder::class);
        $this->seed(ServiceCatalogSeeder::class);
        $this->assertSame(4, ServiceCategory::count());
        $this->assertSame(15, TaskType::count());
        $this->assertSame(9, ComplianceEvent::count());
        $this->assertSame(5, TaskType::where('code', 'GSTR3B')->firstOrFail()->todoTemplates()->count());
        $event = ComplianceEvent::firstOrFail();
        $this->withoutVite();
        $this->get('/settings')->assertOk()->assertSee('Show '.$event->title.' on dashboard');
        $this->get('/')->assertOk()->assertSee($event->title);
        $this->patchJson(self::PATH.'compliance-calendar/'.$event->id.'/', ['is_active' => false])
            ->assertOk()->assertJsonPath('is_active', false);
        $this->get('/')->assertOk()->assertDontSee($event->title);

        $rules = app(DueDateRules::class);
        $today = CarbonImmutable::parse('2026-01-15');
        [$date] = $rules->calculate(['kind' => 'fixed_day_after_period_end', 'day' => 31], $today, periodEnd: $today->endOfMonth()->startOfDay());
        $this->assertSame('2026-02-28', $date->toDateString());
        [$date] = $rules->calculate(['kind' => 'fixed_date', 'month' => 7, 'day' => 31], $today, yearEnd: CarbonImmutable::parse('2026-03-31'));
        $this->assertSame('2026-07-31', $date->toDateString());
        [$date] = $rules->calculate(['kind' => 'per_period_sequence', 'dates' => ['4' => '05-31']], $today, periodStart: $today, sequence: 4);
        $this->assertSame('2026-05-31', $date->toDateString());
        [$date] = $rules->calculate(['kind' => 'none'], $today);
        $this->assertSame('2026-01-30', $date->toDateString());
    }

    private function signIn(UserRole $role): Firm
    {
        $firm = Firm::create(['name' => 'Example Firm']);
        $user = $firm->users()->make(['email' => 'person@example.test', 'full_name' => 'Anita Rao', 'system_role' => $role]);
        $user->forceFill(['password' => app(AccountPasswords::class)->make('Stone!Sparrow70Sky')])->save();
        $this->postJson('/api/v1/auth/login/', ['email' => $user->email, 'password' => 'Stone!Sparrow70Sky'])->assertOk();

        return $firm;
    }
}
