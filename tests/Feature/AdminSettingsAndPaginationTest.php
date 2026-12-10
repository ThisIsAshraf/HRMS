<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Identity\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminSettingsAndPaginationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_admin_can_configure_branding_pages_pagination_smtp_api_sso_and_backup_restore(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        /** @var User $admin */
        $admin = User::where('email', 'admin@noorstaffing.com')->firstOrFail();

        $this->actingAs($admin)->get('/administration/settings')->assertOk();

        // 1. Branding & Theme
        $this->actingAs($admin)->post('/administration/settings/branding', [
            'site_title' => 'Acme Global HRMS',
            'site_subtitle' => 'People Operations Cloud',
            'footer_text' => 'Acme Corp 2026',
            'primary_color' => '#2563eb',
            'sidebar_color' => '#1e293b',
            'accent_color' => '#38bdf8',
            'ess_banner_text' => 'Open enrollment closes Friday!',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseHas('system_settings', [
            'key' => 'site_title',
            'value' => 'Acme Global HRMS',
        ]);

        // 2. Modules & Pagination
        $this->actingAs($admin)->post('/administration/settings/modules', [
            'per_page' => 25,
            'date_format' => 'd/m/Y',
            'default_timezone' => 'Asia/Dhaka',
            'module_organization' => '1',
            'module_employees' => '1',
            'module_leave_attendance' => '1',
            'module_payroll' => '1',
            'module_recruitment' => '1',
            'module_talent_expenses' => '1',
            'module_reports' => '1',
            'module_ess' => '1',
            'label_organization' => 'Companies & Branches',
            'label_employees' => 'Staff Directory',
            'label_leave_attendance' => 'Time Off & Shifts',
            'label_payroll' => 'Global Payroll',
            'label_recruitment' => 'Talent & Hiring',
            'label_talent_expenses' => 'Performance & Claims',
            'label_reports' => 'Executive BI',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseHas('system_settings', ['key' => 'per_page', 'value' => '25']);

        // 3. SMTP & Test Email
        $this->actingAs($admin)->post('/administration/settings/smtp', [
            'smtp_host' => 'smtp.sendgrid.net',
            'smtp_port' => 587,
            'smtp_encryption' => 'tls',
            'smtp_username' => 'apikey',
            'smtp_password' => 'sg-secret-token',
            'smtp_from_address' => 'hr@acme.com',
            'smtp_from_name' => 'Acme HR',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->actingAs($admin)->post('/administration/settings/smtp/test', [
            'test_recipient' => 'ceo@acme.com',
        ])->assertSessionHasNoErrors()->assertRedirect();

        // 4. API Client & SSO Provider
        $this->actingAs($admin)->post('/administration/settings/api-clients', [
            'name' => 'NetSuite Connector',
            'scopes' => 'payroll:export,employees:read',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $apiUuid = (string) DB::table('api_clients')->where('name', 'NetSuite Connector')->value('uuid');
        $this->actingAs($admin)->delete("/administration/settings/api-clients/{$apiUuid}")
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->actingAs($admin)->post('/administration/settings/sso', [
            'provider_key' => 'azure',
            'display_name' => 'Microsoft Entra ID',
            'client_id' => 'azure-client-123',
            'client_secret' => 'azure-secret-456',
            'issuer_or_tenant_url' => 'https://login.microsoftonline.com/tenant',
        ])->assertSessionHasNoErrors()->assertRedirect();

        // 5. Backup & One-Click Restore
        $this->actingAs($admin)->post('/administration/settings/backups', [
            'backup_label' => 'PRE-RELEASE-BACKUP',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $bkUuid = (string) DB::table('system_backup_snapshots')->where('backup_label', 'PRE-RELEASE-BACKUP')->value('uuid');
        $this->actingAs($admin)->get("/administration/settings/backups/{$bkUuid}/download")->assertOk();
        $this->actingAs($admin)->post("/administration/settings/backups/{$bkUuid}/restore")
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertDatabaseHas('system_backup_snapshots', [
            'uuid' => $bkUuid,
            'status' => 'restored',
        ]);
    }
}
