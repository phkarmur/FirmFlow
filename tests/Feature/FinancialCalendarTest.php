<?php

namespace Tests\Feature;

use App\Models\Firm;
use App\Models\Period;
use App\Models\ServiceCategory;
use App\Services\AccountPasswords;
use App\Services\FinancialCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class FinancialCalendarTest extends TestCase
{
    use RefreshDatabase;

    public function test_generation_is_idempotent_across_firms_and_calendar_years(): void
    {
        $calendar = app(FinancialCalendar::class);
        $firm = Firm::create(['name' => 'April firm'])->fresh();
        $reference = CarbonImmutable::parse('2026-04-01', 'Asia/Kolkata');
        $this->assertSame([2004, 2027], $calendar->ensure($firm, $reference));
        $this->assertSame([2004, 2027], $calendar->ensure($firm, $reference));
        $fy = $calendar->currentYear($firm, $reference);

        $this->assertSame('2026-27', $fy->label);
        $this->assertSame('2027-28', $fy->assessmentYearLabel());
        $this->assertSame(19, $fy->periods()->count());
        $this->assertSame('2027-03-31', $fy->end_date->toDateString());
        $this->assertSame('Mar 2026', $calendar->findPeriod($firm, 'month', $reference, -1)->label);
        $this->assertSame('Q2 2026-27', $calendar->findPeriod($firm, 'quarter', $reference, 1)->label);
        $this->assertSame('H1 2026-27', $calendar->findPeriod($firm, 'half', $reference)->label);
        $this->assertNull($calendar->findPeriod($firm, 'month', $reference, 500));

        $other = Firm::create(['name' => 'January firm', 'fy_start_month' => 1])->fresh();
        $calendar->ensure($other, $reference);
        $this->assertSame('2026', $calendar->currentYear($other, $reference)->label);
        $this->assertSame(24 * 19 * 2, Period::count());
    }

    public function test_api_filters_periods_and_suggests_the_previous_fiscal_month(): void
    {
        $firm = Firm::create(['name' => 'Test Firm'])->fresh();
        $this->travelTo(CarbonImmutable::parse('2026-03-31 20:00:00', 'UTC'));
        $calendar = app(FinancialCalendar::class);
        $calendar->ensure($firm);

        $category = ServiceCategory::create(['firm_id' => $firm->id, 'name' => 'Tax']);
        $service = $category->services()->create(['name' => 'GST']);
        $type = $service->taskTypes()->create(['name' => 'Returns', 'period_kind' => 'month']);
        $user = $firm->users()->make(['email' => 'person@example.test', 'full_name' => 'Anita Rao']);
        $user->forceFill(['password' => app(AccountPasswords::class)->make('Stone!Sparrow70Sky')])->save();
        $this->postJson('/api/v1/auth/login/', ['email' => $user->email, 'password' => 'Stone!Sparrow70Sky'])->assertOk();

        $api = '/api/v1/periods/';
        $fy = $calendar->currentYear($firm);
        $this->getJson($api.'financial-years/'.$fy->id.'/')->assertOk()->assertJsonCount(19, 'periods');
        $this->getJson($api.'periods/?kind=month&order=asc&fy_id='.$fy->id)
            ->assertOk()->assertJsonPath('count', 12)->assertJsonPath('results.0.label', 'Apr 2026');
        $this->getJson($api.'periods/suggest/?task_type='.$type->id)
            ->assertOk()->assertJsonPath('period.label', 'Mar 2026')->assertJsonPath('fy.label', '2025-26');
        $this->getJson($api.'periods/suggest/?task_type='.$type->id.'&offset=no')->assertBadRequest()
            ->assertExactJson(['offset' => 'Offset must be a number.']);
        $this->artisan('firmflow:ensure-financial-years')->assertSuccessful();
    }
}
