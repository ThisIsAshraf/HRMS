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

class SprintDRecruitmentAppraisalsTrainingExpensesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_interviews_offers_appraisal_cycles_training_courses_and_multi_item_expenses(): void
    {
        /** @var User $admin */
        $admin = User::where('email', 'admin@noorstaffing.com')->firstOrFail();
        /** @var LegalEntity $usEntity */
        $usEntity = LegalEntity::where('code', 'LE-US-01')->firstOrFail();
        $usBranch = Branch::where('legal_entity_id', $usEntity->id)->firstOrFail();

        $dept = Department::create([
            'legal_entity_id' => $usEntity->id,
            'code' => 'ENG-SPRINTD',
            'name' => 'Core Systems',
            'status' => 'active',
        ]);

        $pos = JobPosition::create([
            'legal_entity_id' => $usEntity->id,
            'department_id' => $dept->id,
            'code' => 'STAFF-ENG',
            'title' => 'Staff Systems Engineer',
        ]);

        // 1. Recruitment: Opening -> Application -> Interview -> Offer -> Hire
        $this->actingAs($admin)->post('/recruitment/openings', [
            'legal_entity_id' => $usEntity->id,
            'branch_id' => $usBranch->id,
            'department_id' => $dept->id,
            'job_position_id' => $pos->id,
            'requisition_code' => 'REQ-D-01',
            'title' => 'Staff Systems Engineer',
            'headcount_requested' => 1,
            'description' => 'Distributed HRMS systems.',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $openingId = (int) DB::table('job_openings')->orderByDesc('id')->value('id');

        $this->actingAs($admin)->post('/recruitment/applications', [
            'job_opening_id' => $openingId,
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'primary_email' => 'ada@example.com',
            'source' => 'Referral',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $appId = (int) DB::table('applications')->orderByDesc('id')->value('id');

        $this->actingAs($admin)->post('/recruitment/interviews', [
            'application_id' => $appId,
            'round_name' => 'Systems Design',
            'interview_mode' => 'video',
            'scheduled_start_utc' => '2026-12-20 15:00:00',
            'scheduled_end_utc' => '2026-12-20 16:00:00',
            'timezone' => 'UTC',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->actingAs($admin)->post('/recruitment/offers', [
            'application_id' => $appId,
            'offered_gross_salary' => 140000,
            'proposed_joining_date' => '2027-01-15',
            'offer_expiry_date' => '2026-12-30',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $offerUuid = (string) DB::table('job_offers')->orderByDesc('id')->value('uuid');
        $this->actingAs($admin)->post("/recruitment/offers/{$offerUuid}/hire", [
            'employee_number' => 'US-ADA-01',
            'branch_id' => $usBranch->id,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $empId = (int) DB::table('employments')->where('employee_number', 'US-ADA-01')->value('id');

        // 2. Performance Appraisal Cycle & Rating
        $this->actingAs($admin)->post('/talent-expenses/review-cycles', [
            'name' => '2026 Year-End Review',
            'period_start_date' => '2026-01-01',
            'period_end_date' => '2026-12-31',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $reviewUuid = (string) DB::table('performance_reviews')->where('employment_id', $empId)->value('uuid');
        $this->actingAs($admin)->post("/talent-expenses/reviews/{$reviewUuid}/rate", [
            'self_rating' => 4.7,
            'manager_rating' => 4.9,
        ])->assertSessionHasNoErrors()->assertRedirect();

        // 3. Training Course, Session & Enrollment
        $this->actingAs($admin)->post('/talent-expenses/courses', [
            'code' => 'SEC-2026',
            'title' => 'Enterprise Security & SOC2',
            'duration_hours' => 3.5,
            'is_mandatory' => true,
            'start_utc' => '2026-12-22 10:00:00',
            'end_utc' => '2026-12-22 13:30:00',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $sessionId = (int) DB::table('training_sessions')->orderByDesc('id')->value('id');
        $this->actingAs($admin)->post('/talent-expenses/enrollments', [
            'training_session_id' => $sessionId,
            'employment_id' => $empId,
        ])->assertSessionHasNoErrors()->assertRedirect();

        // 4. Multi-Item Expense Claim & Finance Approval
        $catId = (int) DB::table('expense_categories')->value('id');
        $this->actingAs($admin)->post('/talent-expenses/claims', [
            'employment_id' => $empId,
            'title' => 'Tech Summit Travel',
            'expense_category_id' => $catId,
            'expense_date' => '2026-12-10',
            'description' => 'Airfare',
            'claimed_amount' => 450.00,
            'second_description' => 'Hotel',
            'second_amount' => 300.00,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $claimUuid = (string) DB::table('expense_claims')->where('employment_id', $empId)->value('uuid');
        $this->actingAs($admin)->post("/talent-expenses/claims/{$claimUuid}/approve")
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertDatabaseHas('expense_claims', [
            'uuid' => $claimUuid,
            'total_claimed_amount' => 750.00,
            'status' => 'finance_approved',
        ]);
    }
}
