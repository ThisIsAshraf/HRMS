<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\EmployeeCore\Services\EmployeeLifecycleService;
use App\Domains\Identity\Models\User;
use App\Domains\Organization\Models\Branch;
use App\Domains\Organization\Models\Department;
use App\Domains\Organization\Models\JobPosition;
use App\Domains\Organization\Models\LegalEntity;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Module3And4And13PayrollBankHistoryExpensesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_module3_salary_revision_csv_export_and_module13_two_tier_expense_approvals(): void
    {
        /** @var User $admin */
        $admin = User::where('email', 'admin@noorstaffing.com')->firstOrFail();
        /** @var LegalEntity $usEntity */
        $usEntity = LegalEntity::where('code', 'LE-US-01')->firstOrFail();
        $usBranch = Branch::where('legal_entity_id', $usEntity->id)->firstOrFail();

        $dept = Department::create([
            'legal_entity_id' => $usEntity->id,
            'code' => 'FIN-US',
            'name' => 'Corporate Finance',
            'status' => 'active',
        ]);

        $pos = JobPosition::create([
            'legal_entity_id' => $usEntity->id,
            'department_id' => $dept->id,
            'code' => 'CTRL-US',
            'title' => 'Financial Controller',
        ]);

        $ftId = (int) DB::table('employment_types')->where('code', 'full_time')->value('id');
        /** @var EmployeeLifecycleService $empService */
        $empService = app(EmployeeLifecycleService::class);

        $emp = $empService->hireEmployee([
            'first_name' => 'Claire',
            'last_name' => 'Underwood',
            'legal_entity_id' => $usEntity->id,
            'employee_number' => 'US-FIN-01',
            'employment_type_id' => $ftId,
            'hire_date' => '2026-01-01',
            'branch_id' => $usBranch->id,
            'department_id' => $dept->id,
            'job_position_id' => $pos->id,
        ], $admin->id);

        // Module 3: Initial Salary -> Salary Revision -> Payroll Run -> CSV Export
        $this->actingAs($admin)->post('/payroll/compensations', [
            'employment_id' => $emp->id,
            'basic_salary_amount' => 7000,
            'gross_salary_amount' => 10000,
            'effective_from' => '2026-01-01',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->actingAs($admin)->post('/payroll/compensations', [
            'employment_id' => $emp->id,
            'basic_salary_amount' => 8000,
            'gross_salary_amount' => 11500,
            'effective_from' => '2026-07-01',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseHas('employee_compensations', [
            'employment_id' => $emp->id,
            'gross_salary_amount' => 10000,
            'status' => 'superseded',
        ]);
        $this->assertDatabaseHas('employee_compensations', [
            'employment_id' => $emp->id,
            'gross_salary_amount' => 11500,
            'status' => 'active',
        ]);

        $this->actingAs($admin)->post('/payroll/runs', [
            'legal_entity_id' => $usEntity->id,
            'code' => '2026-11-US',
            'name' => 'November 2026 US',
            'period_start_date' => '2026-11-01',
            'period_end_date' => '2026-11-30',
            'pay_date' => '2026-11-30',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $runUuid = (string) DB::table('payroll_runs')->where('legal_entity_id', $usEntity->id)->value('uuid');
        $this->actingAs($admin)->get("/payroll/runs/{$runUuid}/export")->assertOk();

        // Module 13: Two-tier Manager Approval -> Finance Approval
        $catId = (int) DB::table('expense_categories')->value('id');
        $this->actingAs($admin)->post('/talent-expenses/claims', [
            'employment_id' => $emp->id,
            'title' => 'Audit Conference Travel',
            'expense_category_id' => $catId,
            'expense_date' => '2026-11-10',
            'description' => 'Conference Registration',
            'claimed_amount' => 600,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $claimUuid = (string) DB::table('expense_claims')->where('employment_id', $emp->id)->value('uuid');
        $this->actingAs($admin)->post("/talent-expenses/claims/{$claimUuid}/manager-approve")
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertDatabaseHas('expense_claims', ['uuid' => $claimUuid, 'status' => 'manager_approved']);

        $this->actingAs($admin)->post("/talent-expenses/claims/{$claimUuid}/approve")
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertDatabaseHas('expense_claims', ['uuid' => $claimUuid, 'status' => 'finance_approved']);
    }
}
