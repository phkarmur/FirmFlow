<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Firm;
use App\Models\User;
use App\Services\AccountPasswords;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class TeamManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_can_mention_only_active_people_in_their_firm(): void
    {
        $firm = Firm::create(['name' => 'Test firm']);
        $otherFirm = Firm::create(['name' => 'Other firm']);
        $staff = $this->user($firm, 'staff@example.test', UserRole::Staff);
        $this->user($otherFirm, 'other@example.test', UserRole::Staff);
        $this->user($firm, 'inactive@example.test', UserRole::Staff)->update(['is_active' => false]);

        $this->signIn($staff);
        $this->withoutVite();
        $this->get('/profile')->assertOk()->assertDontSee(route('settings.index'), false);
        $this->getJson('/api/v1/accounts/users/')->assertForbidden();
        $this->getJson('/api/v1/accounts/users/mentionable/')
            ->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $staff->id);
    }

    public function test_admin_can_create_staff_with_default_branch_and_cannot_elevate_privileges(): void
    {
        $firm = Firm::create(['name' => 'Test firm']);
        $default = $firm->branches()->create(['name' => 'Main', 'code' => 'MAIN', 'is_default' => true]);
        $admin = $this->user($firm, 'admin@example.test', UserRole::Admin);
        $superadmin = $this->user($firm, 'owner@example.test', UserRole::Superadmin);
        $outside = $this->user(Firm::create(['name' => 'Outside']), 'outside@example.test', UserRole::Staff);

        $this->signIn($admin);
        $data = ['email' => 'New@example.test', 'full_name' => 'New person', 'system_role' => 'staff'];
        $created = $this->postJson('/api/v1/accounts/users/', $data)->assertCreated()->assertJsonPath('email', 'new@example.test')->json('id');

        $this->getJson("/api/v1/accounts/users/{$created}/")->assertOk()
            ->assertJsonPath('branches.0.id', $default->id)
            ->assertJsonPath('branches.0.is_default', true);
        $this->getJson('/api/v1/accounts/users/')->assertOk()->assertJsonPath('count', 3)
            ->assertJsonStructure(['results' => [['branches', 'system_role']]]);
        $this->getJson("/api/v1/accounts/users/{$outside->id}/")->assertNotFound();
        $this->patchJson("/api/v1/accounts/users/{$created}/", ['system_role' => 'superadmin'])->assertForbidden();
        $this->postJson("/api/v1/accounts/users/{$superadmin->id}/set_temporary_password/")->assertForbidden();
        $this->patchJson('/api/v1/accounts/firm/', ['name' => 'Forbidden'])->assertForbidden();

        $issued = $this->postJson("/api/v1/accounts/users/{$created}/set_temporary_password/")->assertOk();
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{4}(-[A-Za-z0-9]{4}){2}$/', $issued->json('temporary_password'));
        $this->assertDatabaseHas('common_auditlog', ['action' => 'user.temporary_password', 'entity_id' => $created]);

        Auth::forgetGuards();
        $this->postJson('/api/v1/auth/login/', ['email' => 'new@example.test', 'password' => $issued->json('temporary_password')])
            ->assertOk()->assertJsonPath('user.must_change_password', true);
    }

    public function test_superadmin_settings_logo_and_last_admin_invariant(): void
    {
        $firm = Firm::create(['name' => 'Test firm']);
        $owner = $this->user($firm, 'owner@example.test', UserRole::Superadmin);
        $this->signIn($owner);
        Storage::fake('public');

        $this->patchJson("/api/v1/accounts/users/{$owner->id}/", ['system_role' => 'admin'])
            ->assertBadRequest()->assertJsonPath('error.0', 'Cannot deactivate or demote the last active Superadmin.');
        $this->patchJson('/api/v1/accounts/firm/', ['fy_start_month' => 13])->assertBadRequest();
        $this->patchJson('/api/v1/accounts/firm/', ['name' => 'Updated Firm', 'fy_start_month' => 5])
            ->assertOk()->assertJsonPath('name', 'Updated Firm')->assertJsonPath('fy_start_month', 5);

        $this->post('/api/v1/accounts/firm/logo/', ['logo' => UploadedFile::fake()->create('fake.png', 1)])
            ->assertBadRequest();
        $logo = $this->post('/api/v1/accounts/firm/logo/', ['logo' => UploadedFile::fake()->image('logo.png')])
            ->assertOk()->json('logo_url');
        $this->assertStringStartsWith('/media/firm_logos/', $logo);
        $path = substr($logo, strlen('/media/'));
        Storage::disk('public')->assertExists($path);
        $this->deleteJson('/api/v1/accounts/firm/logo/')->assertOk()->assertJsonPath('logo_url', null);
        Storage::disk('public')->assertMissing($path);
        $this->assertDatabaseHas('common_auditlog', ['action' => 'firm.logo_remove', 'entity_id' => $firm->id]);
    }

    public function test_blade_account_pages_use_firm_scope_and_role_checks(): void
    {
        $this->withoutVite();
        $firm = Firm::create(['name' => 'Open Ledger']);
        $admin = $this->user($firm, 'admin@example.test', UserRole::Admin);
        $staff = $this->user($firm, 'staff@example.test', UserRole::Staff);
        $staff->update(['designation' => 'Tax specialist']);
        $outside = $this->user(Firm::create(['name' => 'Outside']), 'outside@example.test', UserRole::Staff);
        $this->signIn($admin);

        $this->get('/team')->assertOk()->assertSee('Open Ledger')->assertSee('admin@example.test')
            ->assertDontSee('outside@example.test')
            ->assertSee('aria-current="page"', false)
            ->assertSee('aria-controls="workspace-menu"', false)
            ->assertSee('Skip to content')
            ->assertSee('account-confirmation');
        $this->get('/team?role=staff&search=specialist&fragment=directory')->assertOk()
            ->assertSee($staff->email)->assertDontSee($admin->email)->assertSee('data-team-permission', false);
        $this->get("/team/{$admin->id}/edit")->assertOk()->assertSee('Can create tasks')->assertSee('aria-label="Breadcrumb"', false);
        $this->get("/team/{$staff->id}/edit?fragment=1&action=deactivate")->assertOk()->assertSee('Assigned tasks must move before deactivation.');
        $this->get("/team/{$staff->id}/edit?fragment=1&action=password")->assertOk()->assertSee('Make temporary password');
        $this->get("/team/{$admin->id}/edit?fragment=1&action=deactivate")->assertForbidden();
        $this->get("/team/{$outside->id}/edit")->assertNotFound();
        $this->get('/settings')->assertOk()->assertSee('Only the Superadmin can change firm settings.');
        $this->get('/profile')->assertOk()->assertSee('Daily digest');
    }

    private function user(Firm $firm, string $email, UserRole $role): User
    {
        $user = $firm->users()->make(['email' => $email, 'full_name' => $role->value, 'system_role' => $role]);
        $user->forceFill(['password' => app(AccountPasswords::class)->make('Stone!Sparrow70Sky')])->save();

        return $user->fresh();
    }

    private function signIn(User $user): void
    {
        $this->postJson('/api/v1/auth/login/', ['email' => $user->email, 'password' => 'Stone!Sparrow70Sky'])->assertOk();
    }
}
