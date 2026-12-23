<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Identity\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class PasswordLoginPolicyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_login_page_includes_password_login_enabled_by_default(): void
    {
        $response = $this->get('/login');

        $response->assertOk();
        $response->assertSee('passwordLoginEnabled', false);
        $this->assertStringContainsString('"passwordLoginEnabled":true', html_entity_decode($response->getContent()));
    }

    public function test_password_login_succeeds_when_enabled(): void
    {
        $response = $this->post('/login', [
            'email' => 'admin@noorstaffing.com',
            'password' => 'Admin@12345!',
        ]);

        $response->assertRedirect('/dashboard');
        $this->assertAuthenticated();
    }

    public function test_login_page_hides_password_login_when_disabled(): void
    {
        config(['auth.password_login_enabled' => false]);

        $response = $this->get('/login');

        $response->assertOk();
        $this->assertStringContainsString('"passwordLoginEnabled":false', html_entity_decode($response->getContent()));
    }

    public function test_web_password_login_is_rejected_when_disabled(): void
    {
        config(['auth.password_login_enabled' => false]);

        $response = $this->from('/login')->post('/login', [
            'email' => 'admin@noorstaffing.com',
            'password' => 'Admin@12345!',
        ]);

        $response->assertRedirect('/login');
        $response->assertSessionHas('error', 'Password sign-in is disabled. Use your organization SSO.');
        $this->assertGuest();
    }

    public function test_mobile_password_login_is_rejected_when_disabled(): void
    {
        config(['auth.password_login_enabled' => false]);
        $token = 'nsg_live_mobile_login_token_123456789012';
        $this->seedApiClient($token);

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/auth/mobile-login', [
                'email' => 'admin@noorstaffing.com',
                'password' => 'Admin@12345!',
            ]);

        $response->assertForbidden();
        $response->assertJsonPath('error', 'password_login_disabled');
    }

    public function test_sso_only_user_cannot_sign_in_with_password(): void
    {
        $user = $this->makePasswordUser('sso.only@noorstaffing.com', 'Secret@12345!');
        $this->setSigninMode($user, 'sso_only');

        $response = $this->from('/login')->post('/login', [
            'email' => $user->email,
            'password' => 'Secret@12345!',
        ]);

        $response->assertRedirect('/login');
        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_sso_only_user_cannot_use_mobile_password_login(): void
    {
        $user = $this->makePasswordUser('sso.mobile@noorstaffing.com', 'Secret@12345!');
        $this->setSigninMode($user, 'sso_only');
        $token = 'nsg_live_mobile_sso_only_token_1234567890';
        $this->seedApiClient($token);

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/auth/mobile-login', [
                'email' => $user->email,
                'password' => 'Secret@12345!',
            ]);

        $response->assertForbidden();
        $response->assertJsonPath('error', 'sso_only');
    }

    public function test_password_login_does_not_provision_missing_accounts(): void
    {
        $email = 'unprovisioned.staff@noorstaffing.com';
        $this->seedEmployeeWithoutUserAccount($email);

        $response = $this->from('/login')->post('/login', [
            'email' => $email,
            'password' => '123456',
        ]);

        $response->assertRedirect('/login');
        $response->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => $email]);
    }

    public function test_deleted_seed_admin_is_not_restored_by_password_login(): void
    {
        /** @var User $admin */
        $admin = User::where('email', 'admin@noorstaffing.com')->firstOrFail();
        $admin->delete();

        $response = $this->from('/login')->post('/login', [
            'email' => 'admin@noorstaffing.com',
            'password' => 'Admin@12345!',
        ]);

        $response->assertRedirect('/login');
        $response->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertSoftDeleted('users', ['id' => $admin->id]);
        $this->assertNull(User::where('email', 'admin@noorstaffing.com')->first());
    }

    public function test_password_only_user_cannot_complete_sso_login(): void
    {
        $user = $this->makePasswordUser('password.only@noorstaffing.com', 'Secret@12345!');
        $this->setSigninMode($user, 'password_only');

        DB::table('sso_providers')->updateOrInsert(
            ['provider_key' => 'google'],
            [
                'uuid' => (string) Str::uuid(),
                'display_name' => 'Google Workspace SSO',
                'client_id' => 'google-client-123',
                'encrypted_client_secret' => encrypt('google-secret-xyz'),
                'issuer_or_tenant_url' => 'noorstaffing.com',
                'is_active' => true,
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]
        );

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'fake-google-token',
            ], 200),
            'https://openidconnect.googleapis.com/v1/userinfo' => Http::response([
                'sub' => 'google-sub-password-only',
                'email' => $user->email,
                'email_verified' => true,
                'name' => 'Password Only User',
                'hd' => 'noorstaffing.com',
            ], 200),
        ]);

        $response = $this->withSession(['sso_state_google' => 'valid-state-password-only'])
            ->get('/auth/sso/google/callback?code=auth-code-po&state=valid-state-password-only');

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('error');
        $this->assertGuest();
    }

    private function makePasswordUser(string $email, string $password): User
    {
        return User::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Policy Test User',
            'email' => $email,
            'password' => Hash::make($password),
            'timezone' => 'UTC',
            'is_active' => true,
        ]);
    }

    private function setSigninMode(User $user, string $mode): void
    {
        DB::table('system_settings')->updateOrInsert(
            ['group' => 'user_auth', 'key' => "user_{$user->id}_signin"],
            [
                'value' => $mode,
                'value_type' => 'string',
                'is_encrypted' => false,
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]
        );
    }

    private function seedEmployeeWithoutUserAccount(string $email): void
    {
        $now = now('UTC');
        $personId = DB::table('persons')->insertGetId([
            'uuid' => (string) Str::uuid(),
            'first_name' => 'Unprovisioned',
            'last_name' => 'Staff',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $contactTypeId = (int) DB::table('contact_types')->where('code', 'work_email')->value('id');
        DB::table('person_contact_details')->insert([
            'person_id' => $personId,
            'contact_type_id' => $contactTypeId,
            'value' => $email,
            'is_primary' => true,
            'is_verified' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('employments')->insert([
            'uuid' => (string) Str::uuid(),
            'person_id' => $personId,
            'legal_entity_id' => (int) DB::table('legal_entities')->value('id'),
            'employee_number' => 'EMP-NOPROV-001',
            'employment_type_id' => (int) DB::table('employment_types')->where('code', 'full_time')->value('id'),
            'employment_status_id' => (int) DB::table('employment_statuses')->where('code', 'active')->value('id'),
            'hire_date' => '2026-01-01',
            'employment_start_date' => '2026-01-01',
            'work_timezone' => 'UTC',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function seedApiClient(string $plainToken): void
    {
        /** @var User $admin */
        $admin = User::where('email', 'admin@noorstaffing.com')->firstOrFail();

        DB::table('api_clients')->insert([
            'uuid' => (string) Str::uuid(),
            'name' => 'Mobile Login Test Client',
            'system_type' => 'erp',
            'key_prefix' => substr($plainToken, 0, 14),
            'key_hash' => hash('sha256', $plainToken),
            'scopes' => (string) json_encode([
                'role' => 'Global Super Admin',
                'rate_limit' => 120,
                'ip_allowlist' => '',
                'scopes' => ['employees:read'],
            ]),
            'legal_entity_ids' => null,
            'ip_allowlist' => null,
            'rate_limit_per_min' => 120,
            'expires_at' => null,
            'webhook_url' => null,
            'webhook_secret' => null,
            'webhook_events' => (string) json_encode(['*']),
            'is_active' => true,
            'created_by_user_id' => $admin->id,
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);
    }
}
