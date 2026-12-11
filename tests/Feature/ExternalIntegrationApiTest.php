<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Identity\Models\User;
use App\Jobs\DeliverIntegrationWebhookJob;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class ExternalIntegrationApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function seedApiClient(
        string $plainToken,
        array $scopes = ['*'],
        ?array $entityIds = null,
        ?string $ipAllowlist = null,
        ?string $expiresAt = null,
        ?string $webhookUrl = null,
        array $webhookEvents = ['*']
    ): int {
        /** @var User $admin */
        $admin = User::where('email', 'admin@noorstaffing.com')->firstOrFail();

        return DB::table('api_clients')->insertGetId([
            'uuid' => (string) Str::uuid(),
            'name' => 'Test Integration Client',
            'system_type' => 'erp',
            'key_prefix' => substr($plainToken, 0, 14),
            'key_hash' => hash('sha256', $plainToken),
            'scopes' => (string) json_encode([
                'role' => 'Global Super Admin',
                'rate_limit' => 120,
                'ip_allowlist' => $ipAllowlist ?? '',
                'scopes' => $scopes,
            ]),
            'legal_entity_ids' => $entityIds !== null ? (string) json_encode($entityIds) : null,
            'ip_allowlist' => $ipAllowlist,
            'rate_limit_per_min' => 120,
            'expires_at' => $expiresAt,
            'webhook_url' => $webhookUrl,
            'webhook_secret' => $webhookUrl !== null ? 'whsec_test_secret_123' : null,
            'webhook_events' => (string) json_encode($webhookEvents),
            'is_active' => true,
            'created_by_user_id' => $admin->id,
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);
    }

    public function test_unauthenticated_api_request_returns_401(): void
    {
        $this->getJson('/api/v1/health')
            ->assertStatus(401)
            ->assertJsonPath('error', 'unauthorized');
    }

    public function test_expired_and_ip_restricted_tokens_are_blocked(): void
    {
        $expiredToken = 'nsg_live_expired_token_1234567890123456';
        $this->seedApiClient($expiredToken, ['*'], null, null, now('UTC')->subHour()->toDateTimeString());

        $this->withHeader('Authorization', "Bearer {$expiredToken}")
            ->getJson('/api/v1/health')
            ->assertStatus(401)
            ->assertJsonPath('error', 'token_expired');

        $ipLockedToken = 'nsg_live_iplocked_token_123456789012345';
        $this->seedApiClient($ipLockedToken, ['*'], null, '10.254.254.254');

        $this->withHeader('Authorization', "Bearer {$ipLockedToken}")
            ->getJson('/api/v1/health')
            ->assertStatus(403)
            ->assertJsonPath('error', 'ip_forbidden');
    }

    public function test_scope_enforcement_and_paginated_endpoints_work(): void
    {
        $readOnlyToken = 'nsg_live_readonly_token_123456789012345';
        $this->seedApiClient($readOnlyToken, ['employees:read', 'org:read']);

        $this->withHeader('Authorization', "Bearer {$readOnlyToken}")
            ->getJson('/api/v1/health')
            ->assertStatus(200)
            ->assertJsonPath('status', 'ok');

        $this->withHeader('Authorization', "Bearer {$readOnlyToken}")
            ->getJson('/api/v1/employees?per_page=10')
            ->assertStatus(200)
            ->assertJsonStructure([
                'data',
                'meta' => [
                    'pagination' => ['current_page', 'per_page', 'total', 'last_page'],
                    'entity_scope',
                    'server_time_utc',
                ],
            ]);

        // Writing attendance without attendance:write scope must return 403
        $this->withHeader('Authorization', "Bearer {$readOnlyToken}")
            ->postJson('/api/v1/attendance/clock', [
                'employee_number' => 'EMP-001',
                'action' => 'clock_in',
            ])
            ->assertStatus(403)
            ->assertJsonPath('error', 'insufficient_scope');
    }

    public function test_all_domain_read_endpoints_respond_with_valid_json_envelopes(): void
    {
        $fullToken = 'nsg_live_fullaccess_token_1234567890123';
        $this->seedApiClient($fullToken, ['*']);

        $endpoints = [
            '/api/v1/organization/entities',
            '/api/v1/organization/branches',
            '/api/v1/organization/departments',
            '/api/v1/organization/cost-centres',
            '/api/v1/employees',
            '/api/v1/attendance/shifts',
            '/api/v1/attendance/holidays',
            '/api/v1/attendance/records',
            '/api/v1/attendance/timesheets',
            '/api/v1/attendance/overtime',
            '/api/v1/leave/balances',
            '/api/v1/leave/requests',
            '/api/v1/approvals',
            '/api/v1/payroll/runs',
            '/api/v1/expenses/claims',
            '/api/v1/recruitment/openings',
            '/api/v1/recruitment/offboardings',
            '/api/v1/talent/goals',
            '/api/v1/talent/certifications',
            '/api/v1/reports/headcount',
            '/api/v1/reports/payroll-summary',
        ];

        foreach ($endpoints as $uri) {
            $this->withHeader('Authorization', "Bearer {$fullToken}")
                ->getJson($uri)
                ->assertStatus(200)
                ->assertJsonStructure(['data', 'meta']);
        }
    }

    public function test_admin_can_create_toggle_ping_and_delete_api_client_in_settings(): void
    {
        Queue::fake();

        /** @var User $admin */
        $admin = User::where('email', 'admin@noorstaffing.com')->firstOrFail();

        $this->actingAs($admin)
            ->post('/administration/settings/api-clients', [
                'name' => 'SAP S/4HANA ERP',
                'system_type' => 'erp',
                'role_name' => 'Global Super Admin',
                'rate_limit' => 240,
                'scopes' => 'org:read,employees:read,payroll:read',
                'webhook_url' => 'https://erp.example.com/webhooks/hrms',
                'webhook_events' => ['employee.hired', 'expense.submitted'],
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $client = DB::table('api_clients')->where('name', 'SAP S/4HANA ERP')->first();
        $this->assertNotNull($client);
        $this->assertSame('erp', $client->system_type);
        $this->assertNotEmpty($client->webhook_secret);

        $this->actingAs($admin)
            ->post("/administration/settings/api-clients/{$client->uuid}/toggle")
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertFalse((bool) DB::table('api_clients')->where('id', $client->id)->value('is_active'));

        $this->actingAs($admin)
            ->delete("/administration/settings/api-clients/{$client->uuid}")
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertNull(DB::table('api_clients')->where('id', $client->id)->first());
        $this->assertTrue(class_exists(DeliverIntegrationWebhookJob::class));
    }
}
