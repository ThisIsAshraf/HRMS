<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Identity\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ReportingAndAuditComplianceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_reports_csv_export_and_audit_logs_rbac_enforcement(): void
    {
        /** @var User $admin */
        $admin = User::where('email', 'admin@noorstaffing.com')->firstOrFail();

        // Global admin exports CSV and records audit log
        $exportResponse = $this->actingAs($admin)->get('/reports/export/employees');
        $exportResponse->assertOk();
        $this->assertStringContainsString('text/csv', (string) $exportResponse->headers->get('Content-Type'));

        $this->assertDatabaseHas('data_access_logs', [
            'user_id' => $admin->id,
            'resource_type' => 'report_employees',
            'access_type' => 'export_csv',
        ]);

        // Global admin can view immutable audit logs
        $this->actingAs($admin)->get('/administration/audit')->assertOk();

        // Standard employee without audit.view is blocked (403)
        $empRoleId = (int) DB::table('roles')->where('code', 'employee')->value('id');
        $regularUser = User::create([
            'name' => 'Standard Employee',
            'email' => 'emp@noorstaffing.com',
            'password' => Hash::make('Secret@12345!'),
            'is_active' => true,
        ]);
        DB::table('user_roles')->insert(['user_id' => $regularUser->id, 'role_id' => $empRoleId]);

        $this->actingAs($regularUser)->get('/administration/audit')->assertForbidden();
    }
}
