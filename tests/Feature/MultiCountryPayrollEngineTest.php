<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Compensation\Models\EmployeeCompensation;
use App\Domains\Compensation\Models\SalaryStructure;
use App\Domains\EmployeeCore\Services\EmployeeLifecycleService;
use App\Domains\Identity\Models\User;
use App\Domains\Organization\Models\Branch;
use App\Domains\Organization\Models\Department;
use App\Domains\Organization\Models\JobPosition;
use App\Domains\Organization\Models\LegalEntity;
use App\Domains\Payroll\Models\PayrollPeriod;
use App\Domains\Payroll\Services\PayrollProcessingService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MultiCountryPayrollEngineTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_usa_and_bangladesh_payroll_runs_compute_isolated_statutory_taxes_and_publish_payslips(): void
    {
        /** @var User $admin */
        $admin = User::where('email', 'admin@noorstaffing.com')->firstOrFail();

        /** @var LegalEntity $usEntity */
        $usEntity = LegalEntity::where('code', 'LE-US-01')->firstOrFail();
        /** @var LegalEntity $bdEntity */
        $bdEntity = LegalEntity::where('code', 'LE-BD-01')->firstOrFail();

        $usBranch = Branch::where('legal_entity_id', $usEntity->id)->firstOrFail();
        $bdBranch = Branch::where('legal_entity_id', $bdEntity->id)->firstOrFail();

        $usDept = Department::create(['legal_entity_id' => $usEntity->id, 'branch_id' => $usBranch->id, 'code' => 'US-OPS', 'name' => 'US Ops']);
        $usPos = JobPosition::create(['legal_entity_id' => $usEntity->id, 'department_id' => $usDept->id, 'code' => 'US-DIR', 'title' => 'Director']);

        $bdDept = Department::create(['legal_entity_id' => $bdEntity->id, 'branch_id' => $bdBranch->id, 'code' => 'BD-ENG', 'name' => 'BD Eng']);
        $bdPos = JobPosition::create(['legal_entity_id' => $bdEntity->id, 'department_id' => $bdDept->id, 'code' => 'BD-LEAD', 'title' => 'Tech Lead']);

        $ftId = (int) DB::table('employment_types')->where('code', 'full_time')->value('id');
        $monthlyFreqId = (int) DB::table('pay_frequencies')->where('code', 'monthly')->value('id');

        /** @var EmployeeLifecycleService $empService */
        $empService = app(EmployeeLifecycleService::class);

        // 1. USA Employee ($10,000/month USD)
        $usEmp = $empService->hireEmployee([
            'first_name' => 'John',
            'last_name' => 'Doe',
            'legal_entity_id' => $usEntity->id,
            'employee_number' => 'US-PAY-01',
            'employment_type_id' => $ftId,
            'hire_date' => '2026-01-01',
            'branch_id' => $usBranch->id,
            'department_id' => $usDept->id,
            'job_position_id' => $usPos->id,
        ], $admin->id);

        $usStruct = SalaryStructure::create([
            'legal_entity_id' => $usEntity->id,
            'pay_frequency_id' => $monthlyFreqId,
            'currency_id' => $usEntity->base_currency_id,
            'code' => 'US-STD',
            'name' => 'US Monthly',
        ]);

        EmployeeCompensation::create([
            'employment_id' => $usEmp->id,
            'legal_entity_id' => $usEntity->id,
            'salary_structure_id' => $usStruct->id,
            'pay_frequency_id' => $monthlyFreqId,
            'currency_id' => $usEntity->base_currency_id,
            'basic_salary_amount' => '10000.0000',
            'gross_salary_amount' => '10000.0000',
            'effective_from' => '2026-01-01',
            'status' => 'active',
        ]);

        // 2. Bangladesh Employee (BDT 100,000/month: 60k Basic + 40k Allowances)
        $bdEmp = $empService->hireEmployee([
            'first_name' => 'Farhana',
            'last_name' => 'Islam',
            'legal_entity_id' => $bdEntity->id,
            'employee_number' => 'BD-PAY-01',
            'employment_type_id' => $ftId,
            'hire_date' => '2026-01-01',
            'branch_id' => $bdBranch->id,
            'department_id' => $bdDept->id,
            'job_position_id' => $bdPos->id,
        ], $admin->id);

        $bdStruct = SalaryStructure::create([
            'legal_entity_id' => $bdEntity->id,
            'pay_frequency_id' => $monthlyFreqId,
            'currency_id' => $bdEntity->base_currency_id,
            'code' => 'BD-STD',
            'name' => 'BD Monthly',
        ]);

        EmployeeCompensation::create([
            'employment_id' => $bdEmp->id,
            'legal_entity_id' => $bdEntity->id,
            'salary_structure_id' => $bdStruct->id,
            'pay_frequency_id' => $monthlyFreqId,
            'currency_id' => $bdEntity->base_currency_id,
            'basic_salary_amount' => '60000.0000',
            'gross_salary_amount' => '100000.0000',
            'effective_from' => '2026-01-01',
            'status' => 'active',
        ]);

        /** @var PayrollProcessingService $payrollService */
        $payrollService = app(PayrollProcessingService::class);

        // Execute USA Payroll Run
        $usPeriod = PayrollPeriod::create([
            'legal_entity_id' => $usEntity->id,
            'pay_frequency_id' => $monthlyFreqId,
            'code' => '2026-12-US',
            'name' => 'Dec 2026 US',
            'period_start_date' => '2026-12-01',
            'period_end_date' => '2026-12-31',
            'pay_date' => '2026-12-31',
        ]);
        $usRun = $payrollService->createAndCalculateRun($usEntity, $usPeriod, $admin->id);
        $this->assertEquals('10000.0000', $usRun->total_gross_amount);
        // US FICA 7.65% ($765) + Fed Tax ($120,000 - $15,000 = $105,000 * 22% / 12 = $1,925) => $2,690 deductions => $7,310 net
        $this->assertEquals('2690.0000', $usRun->total_deductions_amount);
        $this->assertEquals('7310.0000', $usRun->total_net_amount);

        // Execute Bangladesh Payroll Run
        $bdPeriod = PayrollPeriod::create([
            'legal_entity_id' => $bdEntity->id,
            'pay_frequency_id' => $monthlyFreqId,
            'code' => '2026-12-BD',
            'name' => 'Dec 2026 BD',
            'period_start_date' => '2026-12-01',
            'period_end_date' => '2026-12-31',
            'pay_date' => '2026-12-31',
        ]);
        $bdRun = $payrollService->createAndCalculateRun($bdEntity, $bdPeriod, $admin->id);
        $this->assertEquals('100000.0000', $bdRun->total_gross_amount);
        // BD PF 10% of 60k (6,000) + NBR Tax ((1,200,000 - 350,000) * 10% / 12 = 7,083.3333) => 13,083.3333 deductions
        $this->assertEquals('13083.3333', $bdRun->total_deductions_amount);

        // Finalize BD run & verify published payslip snapshot
        $payrollService->approveAndFinalizeRun($bdRun, $admin->id);
        $this->assertDatabaseHas('payslips', [
            'employment_id' => $bdEmp->id,
            'is_published' => true,
        ]);
    }
}
