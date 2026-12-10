<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\EmployeeCore\Services\EmployeeLifecycleService;
use App\Domains\Expenses\Services\ExpenseManagementService;
use App\Domains\Identity\Models\User;
use App\Domains\Organization\Models\Branch;
use App\Domains\Organization\Models\Department;
use App\Domains\Organization\Models\JobPosition;
use App\Domains\Organization\Models\LegalEntity;
use App\Domains\Performance\Services\PerformanceManagementService;
use App\Domains\Training\Services\TrainingManagementService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

class PerformanceTrainingAndExpensesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_performance_kpis_training_certifications_and_expense_reimbursement_flow(): void
    {
        /** @var User $admin */
        $admin = User::where('email', 'admin@noorstaffing.com')->firstOrFail();
        /** @var LegalEntity $inEntity */
        $inEntity = LegalEntity::where('code', 'LE-IN-01')->firstOrFail();
        $inBranch = Branch::where('legal_entity_id', $inEntity->id)->firstOrFail();

        $dept = Department::create(['legal_entity_id' => $inEntity->id, 'branch_id' => $inBranch->id, 'code' => 'CLOUD-IN', 'name' => 'Cloud Ops']);
        $pos = JobPosition::create(['legal_entity_id' => $inEntity->id, 'department_id' => $dept->id, 'code' => 'SRE-IN', 'title' => 'Site Reliability Engineer']);
        $ftId = (int) DB::table('employment_types')->where('code', 'full_time')->value('id');

        $employment = app(EmployeeLifecycleService::class)->hireEmployee([
            'first_name' => 'Arjun',
            'last_name' => 'Nair',
            'legal_entity_id' => $inEntity->id,
            'employee_number' => 'IN-2026-401',
            'employment_type_id' => $ftId,
            'hire_date' => '2026-01-15',
            'branch_id' => $inBranch->id,
            'department_id' => $dept->id,
            'job_position_id' => $pos->id,
        ], $admin->id);

        // 1. Performance Cycle + Goal + Review
        /** @var PerformanceManagementService $perfService */
        $perfService = app(PerformanceManagementService::class);
        $orgGroupId = (int) DB::table('organization_groups')->value('id');
        $cycle = $perfService->createCycle($orgGroupId, 'FY 2026 Annual Appraisal', '2026-01-01', '2026-12-31');
        $goal = $perfService->assignGoal($employment->id, $cycle->id, 'Zero P1 Outages', '40.00', '2026-12-15');
        $goal = $perfService->updateGoalProgress($goal, 100, $admin->id, 'Achieved 100% uptime');
        $this->assertEquals('completed', $goal->status);

        $tmplId = DB::table('review_templates')->insertGetId(['name' => 'Standard Engineering Review', 'is_active' => true, 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
        $review = $perfService->submitReviewRatings($cycle->id, $employment->id, $tmplId, null, '4.50', '4.80', '4.70');
        $this->assertEquals('4.70', $review->final_rating);

        // 2. Training Session + Assessment + Certification
        /** @var TrainingManagementService $trainService */
        $trainService = app(TrainingManagementService::class);
        $session = $trainService->createCourseAndSession('SEC', 'Information Security', 'ISO-27001', 'ISO 27001 & GDPR Compliance', '4.00', '2026-03-01', '2026-03-01', true);
        $trainService->enrollAndComplete($session, $employment->id, '98.00');
        $cert = $trainService->recordCertification($employment->id, 'AWS Solutions Architect', 'Amazon Web Services', 'AWS-SAA-9988', '2026-02-01', '2029-02-01');
        $this->assertDatabaseHas('employee_certifications', ['id' => $cert->id, 'credential_number' => 'AWS-SAA-9988']);

        // 3. Expense Policy + Claim + Reimbursement
        $travelCatId = (int) DB::table('expense_categories')->where('code', 'travel')->value('id');
        DB::table('expense_policies')->insert([
            'legal_entity_id' => $inEntity->id,
            'expense_category_id' => $travelCatId,
            'currency_id' => $inEntity->base_currency_id,
            'max_claim_amount' => '25000.0000',
            'is_active' => true,
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        /** @var ExpenseManagementService $expService */
        $expService = app(ExpenseManagementService::class);
        $claim = $expService->submitClaim($employment, $inEntity->base_currency_id, 'Bengaluru Client Visit', [
            ['expense_category_id' => $travelCatId, 'expense_date' => '2026-04-10', 'description' => 'Flight & Cab', 'claimed_amount' => '18500.0000'],
        ], $admin->id);

        $reimb = $expService->approveAndQueueReimbursement($claim, $admin->id, 'with_payroll');
        $this->assertEquals('18500.0000', $reimb->amount);

        // Exceeding policy ceiling throws InvalidArgumentException
        $this->expectException(InvalidArgumentException::class);
        $expService->submitClaim($employment, $inEntity->base_currency_id, 'Over-limit Flight', [
            ['expense_category_id' => $travelCatId, 'expense_date' => '2026-04-12', 'description' => 'Business Class', 'claimed_amount' => '45000.0000'],
        ], $admin->id);
    }
}
