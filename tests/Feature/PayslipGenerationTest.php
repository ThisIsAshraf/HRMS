<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\EmployeeCore\Models\Employment;
use App\Domains\Identity\Models\Person;
use App\Domains\Identity\Models\User;
use App\Domains\Organization\Models\LegalEntity;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class PayslipGenerationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_admin_can_generate_monthly_payslips_and_download_pdf(): void
    {
        $admin = User::where('email', 'admin@noorstaffing.com')->firstOrFail();

        $entity = LegalEntity::first();
        if ($entity === null) {
            $orgGroupId = (int) (DB::table('organization_groups')->value('id') ?: DB::table('organization_groups')->insertGetId([
                'uuid' => (string) Str::uuid(),
                'code' => 'NSG',
                'name' => 'Noor Staffing Group',
                'status' => 'active',
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]));

            $countryId = (int) DB::table('countries')->value('id');
            $currencyId = (int) DB::table('currencies')->value('id');

            $entity = LegalEntity::create([
                'organization_group_id' => $orgGroupId,
                'code' => 'LE-NSG-TEST',
                'legal_name' => 'Noor Staffing Group Test LLC',
                'country_id' => $countryId,
                'base_currency_id' => $currencyId,
                'timezone' => 'UTC',
                'is_active' => true,
            ]);
        }

        $person = Person::create([
            'first_name' => 'Test',
            'last_name' => 'Employee',
        ]);

        $empTypeId = (int) DB::table('employment_types')->value('id');
        $empStatusId = (int) DB::table('employment_statuses')->value('id');

        $employment = Employment::create([
            'person_id' => $person->id,
            'legal_entity_id' => $entity->id,
            'employee_number' => 'NSG-EMP-99001',
            'employment_type_id' => $empTypeId,
            'employment_status_id' => $empStatusId,
            'hire_date' => '2026-01-01',
            'employment_start_date' => '2026-01-01',
            'work_timezone' => 'UTC',
        ]);

        $response = $this->actingAs($admin)->post('/payroll/payslips/generate', [
            'target_mode' => 'single',
            'employment_id' => $employment->id,
            'month_label' => 'Dec-26',
            'check_date' => '2026-11-28',
            'rate_label' => 'Per Month',
            'gross_amount' => 4500,
            'deductions_amount' => 250,
            'send_email_immediately' => false,
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $payslip = DB::table('payslips')->where('employment_id', $employment->id)->first();
        $this->assertNotNull($payslip);
        $this->assertNotEmpty($payslip->uuid);

        $pdfResponse = $this->actingAs($admin)->get("/payroll/payslips/{$payslip->uuid}/pdf");
        $pdfResponse->assertOk();
    }
}
