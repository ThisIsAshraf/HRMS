<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\EmployeeCore\Services\EmployeeLifecycleService;
use App\Domains\Identity\Models\User;
use App\Domains\OnboardingOffboarding\Services\OnboardingOffboardingService;
use App\Domains\Organization\Models\Branch;
use App\Domains\Organization\Models\Department;
use App\Domains\Organization\Models\JobPosition;
use App\Domains\Organization\Models\LegalEntity;
use App\Domains\Recruitment\Services\RecruitmentService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RecruitmentOnboardingOffboardingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_candidate_hire_to_onboarding_checklist_and_offboarding_final_settlement(): void
    {
        /** @var User $admin */
        $admin = User::where('email', 'admin@noorstaffing.com')->firstOrFail();
        /** @var LegalEntity $phEntity */
        $phEntity = LegalEntity::where('code', 'LE-PH-01')->firstOrFail();
        $phBranch = Branch::where('legal_entity_id', $phEntity->id)->firstOrFail();

        $dept = Department::create(['legal_entity_id' => $phEntity->id, 'branch_id' => $phBranch->id, 'code' => 'CX-PH', 'name' => 'Customer Experience']);
        $pos = JobPosition::create(['legal_entity_id' => $phEntity->id, 'department_id' => $dept->id, 'code' => 'CX-LEAD', 'title' => 'CX Team Lead']);

        /** @var RecruitmentService $recruitService */
        $recruitService = app(RecruitmentService::class);

        $opening = $recruitService->createRequisitionAndOpening([
            'legal_entity_id' => $phEntity->id,
            'branch_id' => $phBranch->id,
            'department_id' => $dept->id,
            'job_position_id' => $pos->id,
            'requisition_code' => 'REQ-PH-2026-01',
            'title' => 'CX Team Lead - Manila',
            'description' => 'Lead Manila support squad',
        ], $admin->id);

        $application = $recruitService->submitApplication($opening, [
            'first_name' => 'Maria',
            'last_name' => 'Santos',
            'primary_email' => 'maria.santos@example.com',
            'source' => 'linkedin',
        ]);

        $recruitService->advanceStage($application, 'interview', $admin->id, 'Strong screening');
        $offer = $recruitService->extendOffer($application, $phEntity->base_currency_id, '65000.0000', '2026-05-01', '2026-04-20');

        // Convert accepted offer directly into an EmployeeCore Employment
        $employment = $recruitService->acceptOfferAndHire($offer, 'PH-2026-301', $phBranch->id, $admin->id);
        $this->assertEquals('PH-2026-301', $employment->employee_number);
        $this->assertDatabaseHas('candidates', [
            'primary_email' => 'maria.santos@example.com',
            'linked_person_id' => $employment->person_id,
        ]);

        // Create Onboarding Template & Launch Checklist
        $tmplId = DB::table('onboarding_templates')->insertGetId([
            'legal_entity_id' => $phEntity->id,
            'name' => 'Manila Standard Onboarding',
            'is_active' => true,
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);
        DB::table('onboarding_tasks')->insert([
            'onboarding_template_id' => $tmplId,
            'title' => 'Provision Laptop & Google Workspace',
            'responsible_role' => 'it',
            'due_days_offset' => 0,
            'sort_order' => 1,
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        /** @var OnboardingOffboardingService $ooService */
        $ooService = app(OnboardingOffboardingService::class);
        $onboarding = $ooService->startOnboarding($employment, $tmplId);
        $this->assertCount(1, $onboarding->tasks);

        $ooService->completeOnboardingTask($onboarding->tasks[0], 'MacBook issued');
        $this->assertEquals('completed', $onboarding->fresh()->status);

        // Process Termination + Exit Clearances + Final Settlement
        $resignReasonId = (int) DB::table('termination_reasons')->where('code', 'voluntary_resignation')->value('id');
        $termination = app(EmployeeLifecycleService::class)->terminateEmployment($employment, [
            'termination_reason_id' => $resignReasonId,
            'last_working_date' => '2026-11-30',
            'termination_effective_date' => '2026-11-30',
            'remarks' => 'Relocating',
        ], $admin->id);

        $offboarding = $ooService->startOffboardingWithClearances($employment, $termination);
        $this->assertCount(3, $offboarding->clearances);

        foreach ($offboarding->clearances as $clearance) {
            $ooService->clearExitItem($clearance, $admin->id, 'Cleared');
        }
        $this->assertEquals('cleared', $offboarding->fresh()->status);

        $settlement = $ooService->computeFinalSettlement($offboarding, $phEntity->base_currency_id, '32500.0000', '12000.0000', '0.0000', '2500.0000');
        $this->assertEquals('42000.0000', $settlement->net_settlement_amount);
    }
}
