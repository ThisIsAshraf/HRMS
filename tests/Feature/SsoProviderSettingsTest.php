<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Identity\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SsoProviderSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_admin_can_save_google_allowed_domains_longer_than_255_characters(): void
    {
        /** @var User $admin */
        $admin = User::where('email', 'admin@noorstaffing.com')->firstOrFail();

        $domains = [];
        for ($i = 1; $i <= 60; $i++) {
            $domains[] = sprintf('workspace-%02d.examplecorp.com', $i);
        }
        $allowedDomains = implode(', ', $domains);
        $this->assertGreaterThan(255, strlen($allowedDomains));

        $response = $this->actingAs($admin)->post('/administration/settings/sso', [
            'provider_key' => 'google',
            'display_name' => 'Google Workspace SSO',
            'client_id' => 'google-client-long-domains',
            'client_secret' => 'google-secret-long-domains',
            'issuer_or_tenant_url' => $allowedDomains,
        ]);

        $response->assertSessionHasNoErrors();
        $response->assertRedirect();
        $this->assertSame(
            $allowedDomains,
            (string) DB::table('sso_providers')->where('provider_key', 'google')->value('issuer_or_tenant_url')
        );
    }
}
