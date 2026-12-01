<?php

namespace Tests\Feature;

use App\Models\Firm;
use App\Models\User;
use App\Services\AccountPasswords;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

final class AccountAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    private const LEGACY = 'argon2$argon2id$v=19$m=102400,t=2,p=8$RmlybWZsb3dQYXJpdHkyMw$A63ZBzJ3XBz7DzuY1V+pAAubjOEJtDktybU+BwHMPto';

    private const CURRENT = 'Cedar!Quartz$6Folds';

    private const NEW_PASSWORD = 'Oak!Hills42Brook+Moon';

    public function test_legacy_login_rehashes_and_returns_the_session_contract(): void
    {
        $firm = Firm::create(['name' => 'Example Firm']);
        $user = $this->createUser($firm);
        $branch = $firm->branches()->create(['name' => 'Main', 'code' => 'MUM', 'is_default' => true]);
        $user->branches()->attach($branch, ['is_default' => true]);

        $this->getJson('/api/v1/auth/me/')->assertForbidden()
            ->assertJsonPath('detail', 'Authentication credentials were not provided.');
        $login = $this->login();
        $login->assertOk()->assertPlainCookie('csrftoken')
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('user.branches.0.is_default', true)
            ->assertJsonMissingPath('user.password');
        $this->assertStringStartsWith('$argon2id$', $user->fresh()->password);
        $this->assertNotNull($user->fresh()->last_login);

        $this->getJson('/api/v1/auth/me/')->assertOk()
            ->assertJsonPath('firm.name', 'Example Firm')
            ->assertJsonPath('firm.has_tasks', false)
            ->assertJsonStructure(['csrf_token']);
    }

    public function test_lockout_and_inactive_account_match_legacy_statuses(): void
    {
        config(['firmflow.auth.max_failures' => 2]);
        $firm = Firm::create(['name' => 'Example Firm']);
        $user = $this->createUser($firm);

        foreach (['agent@example.test', 'nobody@example.test'] as $email) {
            $this->login($email, 'incorrect')->assertBadRequest();
            $this->login($email, 'incorrect')->assertBadRequest();
            $this->login($email)->assertTooManyRequests()->assertJsonPath('code', 'locked');
        }

        $this->travel(16)->minutes();
        $user->update(['is_active' => false]);
        $this->login()->assertForbidden()->assertJsonPath('error', 'This account has been deactivated. Please contact your firm admin.');
    }

    public function test_temporary_password_restricts_the_session_until_changed(): void
    {
        $firm = Firm::create(['name' => 'Example Firm']);
        $user = $this->createUser($firm, true);

        $this->login()->assertOk()->assertJsonPath('user.must_change_password', true);
        $this->getJson('/api/v1/auth/profile/')->assertForbidden()->assertJsonPath('code', 'password_change_required');
        $this->get('/')->assertRedirect(route('auth.change.form'));

        $this->postJson('/api/v1/auth/change_password/', [
            'current_password' => self::CURRENT,
            'new_password' => self::NEW_PASSWORD,
        ])->assertOk();

        $this->getJson('/api/v1/auth/me/')->assertOk()->assertJsonPath('user.must_change_password', false);
        $this->patchJson('/api/v1/auth/profile/', ['full_name' => ' '])->assertBadRequest()
            ->assertExactJson(['full_name' => 'Name is required.']);
        $this->patchJson('/api/v1/auth/profile/', [
            'full_name' => 'Updated Name', 'notifications' => ['digest_enabled' => false],
        ])->assertOk()->assertJsonPath('notifications.digest_enabled', false);
        $this->assertSame('Updated Name', $user->fresh()->full_name);
        $this->assertDatabaseHas('common_auditlog', ['action' => 'auth.password_change', 'entity_id' => $user->id]);
    }

    public function test_reset_is_one_time_and_keeps_account_existence_private(): void
    {
        config(['firmflow.auth.reset_requests_per_hour' => 1]);
        $firm = Firm::create(['name' => 'Example Firm']);
        $user = $this->createUser($firm);

        $reset = '/api/v1/auth/password_reset/';
        $answer = $this->postJson($reset, ['email' => $user->email])->assertOk()->json();
        $this->assertSame($answer, $this->postJson($reset, ['email' => 'unknown@example.test'])->assertOk()->json());
        $this->assertSame($answer, $this->postJson($reset, ['email' => $user->email])->assertOk()->json());

        $transport = Mail::getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);
        $this->assertCount(1, $transport->messages());
        preg_match('~https?://[^\s]+~', $transport->messages()[0]->getOriginalMessage()->getTextBody(), $link);
        parse_str(parse_url($link[0], PHP_URL_QUERY), $payload);
        $payload['new_password'] = self::NEW_PASSWORD;

        $this->postJson($reset.'confirm/', $payload)->assertOk();
        $this->postJson($reset.'confirm/', $payload)->assertBadRequest();
        $this->login(password: self::NEW_PASSWORD)->assertOk();
    }

    public function test_sessions_end_after_absolute_expiry_and_other_devices_are_revocable(): void
    {
        $firm = Firm::create(['name' => 'Example Firm']);
        $user = $this->createUser($firm);
        $this->login()->assertOk();
        DB::table('sessions')->insert([
            'id' => 'other-device', 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->timestamp,
        ]);

        $this->postJson('/api/v1/auth/logout_others/')->assertOk()->assertJsonPath('sessions_ended', 1);
        $this->assertDatabaseMissing('sessions', ['id' => 'other-device']);
        $this->getJson('/api/v1/auth/me/')->assertOk();
        $this->travel(12)->hours();
        $this->getJson('/api/v1/auth/me/')->assertForbidden();
    }

    public function test_blade_sign_in_has_a_csrf_form_and_legacy_hashes_verify(): void
    {
        $this->withoutVite();
        $this->get('/login')->assertOk()->assertSee('Sign in')->assertSee('name="_token"', false);
        $passwords = app(AccountPasswords::class);
        $this->assertTrue($passwords->matches(self::CURRENT, 'pbkdf2_sha256$870000$FirmflowParity23$ZxNmqkRG+zv7mZttaOWstg9oUM3XB8LgnIFR153zOyo='));
        $this->assertTrue($passwords->matches(self::CURRENT, 'pbkdf2_sha1$870000$FirmflowParity23$+qW7jOBxZwtG+Jb0hGaKw0z7X4Q='));
        $this->assertContains('This password is too common.', $passwords->errors('password123', 'agent@example.test'));
    }

    public function test_profile_password_form_requires_confirmation_and_preserves_the_current_session(): void
    {
        $this->withoutVite();
        $user = $this->createUser(Firm::create(['name' => 'Example Firm']));
        $this->login()->assertOk();
        $this->get('/profile')->assertOk()->assertSee('Repeat new password')->assertSee('Signed-in devices');

        $password = ['current_password' => self::CURRENT, 'new_password' => self::NEW_PASSWORD];
        $this->post('/profile/password', $password)->assertRedirect('/profile')->assertSessionHasErrors('new_password');
        $this->assertTrue(app(AccountPasswords::class)->matches(self::CURRENT, $user->fresh()->password));

        $this->post('/profile/password', $password + ['password_confirmation' => self::NEW_PASSWORD])
            ->assertRedirect('/profile')->assertSessionHas('status', 'Password changed. You are signed out on your other devices.');
        $this->get('/profile')->assertOk()->assertSee('Password changed.');
        $this->assertTrue(app(AccountPasswords::class)->matches(self::NEW_PASSWORD, $user->fresh()->password));
    }

    public function test_api_csrf_bootstrap_and_legacy_header_require_the_right_origin_or_token(): void
    {
        $this->app->detectEnvironment(fn () => 'local');
        $user = $this->createUser(Firm::create(['name' => 'Example Firm']));
        $login = '/api/v1/auth/login/';
        $credentials = ['email' => $user->email, 'password' => self::CURRENT];

        $this->postJson($login, $credentials, ['Origin' => 'https://outside.example', 'Sec-Fetch-Site' => 'cross-site'])
            ->assertForbidden()->assertJsonPath('detail', 'CSRF Failed: CSRF token missing or incorrect.');

        $result = $this->postJson($login, $credentials)->assertOk();
        $this->postJson('/api/v1/auth/logout/')->assertForbidden();
        $this->postJson('/api/v1/auth/logout/', [], ['X-CSRFToken' => $result->json('csrf_token')])->assertOk();
        $this->getJson('/api/v1/auth/me/')->assertForbidden();
    }

    private function createUser(Firm $firm, bool $temporary = false): User
    {
        $user = $firm->users()->make(['email' => 'agent@example.test', 'full_name' => 'Anita Rao']);
        $user->forceFill(['password' => self::LEGACY, 'must_change_password' => $temporary])->save();

        return $user->fresh();
    }

    private function login(string $email = 'agent@example.test', string $password = self::CURRENT)
    {
        Auth::forgetGuards();

        return $this->postJson('/api/v1/auth/login/', ['email' => $email, 'password' => $password]);
    }
}
