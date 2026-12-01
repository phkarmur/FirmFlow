<?php

namespace Tests\Feature;

use App\Models\ComplianceEvent;
use App\Models\Firm;
use App\Models\Period;
use App\Models\TaskType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class InitializeFirmTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_fresh_database_can_initialize_and_sign_in(): void
    {
        $this->artisan('firmflow:initialize', [
            '--firm' => 'Example Practice', '--owner' => 'Anita Rao', '--email' => 'owner@example.test',
        ])->expectsQuestion('Choose a password for the Superadmin', 'Yarrow!Sparrow77Tide')
            ->assertSuccessful();

        $this->assertSame(1, Firm::count());
        $this->assertTrue(User::firstOrFail()->isSuperadmin());
        $this->assertSame(15, TaskType::count());
        $this->assertSame(9, ComplianceEvent::count());
        $this->assertGreaterThan(19, Period::count());

        $this->postJson('/api/v1/auth/login/', ['email' => 'owner@example.test', 'password' => 'Yarrow!Sparrow77Tide'])
            ->assertOk()->assertJsonPath('user.branches.0.name', 'Main Branch');
        $this->artisan('firmflow:initialize')->assertFailed();
        $this->assertSame(1, Firm::count());
    }
}
