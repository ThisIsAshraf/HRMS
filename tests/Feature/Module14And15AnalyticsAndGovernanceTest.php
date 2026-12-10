<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Identity\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Module14And15AnalyticsAndGovernanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_module14_analytics_custom_reports_and_module15_governance_policies_backups(): void
    {
        /** @var User $admin */
        $admin = User::where('email', 'admin@noorstaffing.com')->firstOrFail();

        // Module 14: Analytics & Custom Report Builder + CSV Export
        $this->actingAs($admin)->get('/reports?dataset=employees')->assertOk();
        $this->actingAs($admin)->get('/reports/export/employees')->assertOk();

        $this->actingAs($admin)->post('/reports/templates', [
            'name' => 'Executive Global Headcount Report',
            'base_dataset' => 'employees',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseHas('saved_reports', [
            'name' => 'Executive Global Headcount Report',
        ]);

        // Module 15: Retention Policy, Country Privacy Control, Notification Rule & Backup Snapshot
        $countryId = (int) DB::table('countries')->value('id');

        $this->actingAs($admin)->post('/administration/retention-policies', [
            'country_id' => $countryId,
            'data_category' => 'payroll_and_tax_records',
            'retention_months' => 84,
            'action_on_expiry' => 'archive',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->actingAs($admin)->post('/administration/privacy-controls', [
            'country_id' => $countryId,
            'regulation_name' => 'GDPR & Local Privacy Law',
            'data_residency_region' => 'eu-central-1',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->actingAs($admin)->post('/administration/notification-rules', [
            'event_code' => 'document_expiry',
            'channel' => 'in_app_email',
            'lead_days' => 45,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->actingAs($admin)->post('/administration/backups', [
            'backup_label' => 'DAILY-ENCRYPTED-SNAPSHOT-2026',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseHas('system_backup_snapshots', [
            'backup_label' => 'DAILY-ENCRYPTED-SNAPSHOT-2026',
            'status' => 'verified',
        ]);

        $this->actingAs($admin)->get('/administration/audit')->assertOk();
    }
}
