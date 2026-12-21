<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Administration\Services\SystemSettingsService;
use App\Domains\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class EnterpriseSsoTest extends TestCase
{
    use RefreshDatabase;

    private function seedProvider(string $key, string $clientId, string $secret, ?string $issuerOrTenant): void
    {
        DB::table('sso_providers')->updateOrInsert(
            ['provider_key' => $key],
            [
                'uuid' => (string) Str::uuid(),
                'display_name' => $key === 'google' ? 'Google Workspace SSO' : 'Microsoft 365 / Entra ID',
                'client_id' => $clientId,
                'encrypted_client_secret' => encrypt($secret),
                'issuer_or_tenant_url' => $issuerOrTenant,
                'is_active' => true,
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]
        );
    }

    public function test_google_workspace_redirect_includes_domain_hint_and_state(): void
    {
        $this->seedProvider('google', 'google-client-123', 'google-secret-xyz', 'noorstaffing.com');

        $response = $this->get('/auth/sso/google/redirect');

        $response->assertRedirect();
        $location = (string) $response->headers->get('Location');
        $this->assertStringContainsString('https://accounts.google.com/o/oauth2/v2/auth', $location);
        $this->assertStringContainsString('client_id=google-client-123', $location);
        $this->assertStringContainsString('hd=noorstaffing.com', $location);
        $this->assertNotEmpty(session('sso_state_google'));
    }

    public function test_google_workspace_callback_auto_provisions_and_logs_in_active_domain_user(): void
    {
        $this->seedProvider('google', 'google-client-123', 'google-secret-xyz', 'noorstaffing.com');
        app(SystemSettingsService::class)->upsertMany('sso', [
            'sso_auto_provision' => '1',
            'sso_default_role_code' => 'employee',
        ]);

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'fake-google-token',
                'refresh_token' => 'fake-google-refresh',
            ], 200),
            'https://openidconnect.googleapis.com/v1/userinfo' => Http::response([
                'sub' => 'google-sub-999',
                'email' => 'new.staff@noorstaffing.com',
                'email_verified' => true,
                'name' => 'New Workspace Staff',
                'hd' => 'noorstaffing.com',
            ], 200),
        ]);

        $response = $this->withSession(['sso_state_google' => 'valid-state-123'])
            ->get('/auth/sso/google/callback?code=auth-code-1&state=valid-state-123');

        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', [
            'email' => 'new.staff@noorstaffing.com',
            'is_active' => 1,
        ]);
    }

    public function test_google_workspace_blocks_unauthorized_personal_gmail_domain(): void
    {
        $this->seedProvider('google', 'google-client-123', 'google-secret-xyz', 'noorstaffing.com');

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'fake-token'], 200),
            'https://openidconnect.googleapis.com/v1/userinfo' => Http::response([
                'sub' => 'gmail-sub-111',
                'email' => 'outsider@gmail.com',
                'email_verified' => true,
                'name' => 'Personal Gmail User',
            ], 200),
        ]);

        $response = $this->withSession(['sso_state_google' => 'valid-state-456'])
            ->get('/auth/sso/google/callback?code=auth-code-2&state=valid-state-456');

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('error');
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'outsider@gmail.com']);
    }

    public function test_microsoft_entra_single_tenant_redirect_and_callback_provisions_user(): void
    {
        $tenantId = '11111111-2222-3333-4444-555555555555';
        $this->seedProvider('microsoft', 'ms-client-123', 'ms-secret-xyz', $tenantId);
        app(SystemSettingsService::class)->upsertMany('sso', [
            'sso_auto_provision' => '1',
            'sso_default_role_code' => 'employee',
        ]);

        $redirect = $this->get('/auth/sso/microsoft/redirect');
        $redirect->assertRedirect();
        $this->assertStringContainsString(
            "https://login.microsoftonline.com/{$tenantId}/oauth2/v2.0/authorize",
            (string) $redirect->headers->get('Location')
        );

        Http::fake([
            "https://login.microsoftonline.com/{$tenantId}/oauth2/v2.0/token" => Http::response([
                'access_token' => 'fake-ms-token',
            ], 200),
            'https://graph.microsoft.com/v1.0/me' => Http::response([
                'id' => 'ms-oid-777',
                'displayName' => 'M365 Corporate User',
                'mail' => 'm365.user@noorstaffing.com',
            ], 200),
        ]);

        $callback = $this->withSession(['sso_state_microsoft' => 'ms-state-789'])
            ->get('/auth/sso/microsoft/callback?code=ms-code-1&state=ms-state-789');

        $callback->assertRedirect(route('dashboard'));
        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', [
            'email' => 'm365.user@noorstaffing.com',
            'is_active' => 1,
        ]);
    }

    public function test_disabled_hrms_user_cannot_login_via_sso(): void
    {
        $this->seedProvider('google', 'google-client-123', 'google-secret-xyz', 'noorstaffing.com');

        User::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Disabled Staff',
            'email' => 'disabled.staff@noorstaffing.com',
            'password' => bcrypt('secret'),
            'is_active' => false,
        ]);

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'fake-token'], 200),
            'https://openidconnect.googleapis.com/v1/userinfo' => Http::response([
                'sub' => 'google-sub-disabled',
                'email' => 'disabled.staff@noorstaffing.com',
                'email_verified' => true,
                'name' => 'Disabled Staff',
                'hd' => 'noorstaffing.com',
            ], 200),
        ]);

        $response = $this->withSession(['sso_state_google' => 'state-dis'])
            ->get('/auth/sso/google/callback?code=code-dis&state=state-dis');

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('error');
        $this->assertGuest();
    }

    public function test_invalid_oauth_state_is_rejected(): void
    {
        $this->seedProvider('google', 'google-client-123', 'google-secret-xyz', 'noorstaffing.com');

        $response = $this->withSession(['sso_state_google' => 'expected-state'])
            ->get('/auth/sso/google/callback?code=abc&state=tampered-state');

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('error');
        $this->assertGuest();
    }
}
