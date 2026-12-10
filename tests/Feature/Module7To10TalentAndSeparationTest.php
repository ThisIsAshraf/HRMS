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
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Module7To10TalentAndSeparationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_modules_7_to_10_cvs_equipment_pips_dev_plans_skills_resignations_exit_interviews(): void
    {
        Storage::fake('local');

        /** @var User $admin */
        $admin = User::where('email', 'admin@noorstaffing.com')->firstOrFail();
        /** @var LegalEntity $usEntity */
        $usEntity = LegalEntity::where('code', 'LE-US-01')->firstOrFail();
        $usBranch = Branch::where('legal_entity_id', $usEntity->id)->firstOrFail();

        $dept = Department::create([
            'legal_entity_id' => $usEntity->id,
            'code' => 'PLAT-US',
            'name' => 'Core Platform',
            'status' => 'active',
        ]);

        $pos = JobPosition::create([
            'legal_entity_id' => $usEntity->id,
            'department_id' => $dept->id,
            'code' => 'DIST-US',
            'title' => 'Distinguished Engineer',
        ]);

        // Module 7: Candidate CV Upload + Equipment Assignment
        $candId = DB::table('candidates')->insertGetId([
            'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'first_name' => 'Elena',
            'last_name' => 'Vance',
            'primary_email' => 'elena.vance@example.com',
            'source' => 'referral',
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        $cv = UploadedFile::fake()->create('elena_vance_cv.pdf', 250, 'application/pdf');
        $this->actingAs($admin)->post("/recruitment/candidates/{$candId}/cv", [
            'cv' => $cv,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseHas('candidate_documents', [
            'candidate_id' => $candId,
            'document_type' => 'cv',
        ]);

        $ftId = (int) DB::table('employment_types')->where('code', 'full_time')->value('id');
        /** @var EmployeeLifecycleService $empService */
        $empService = app(EmployeeLifecycleService::class);
        $emp = $empService->hireEmployee([
            'first_name' => 'Elena',
            'last_name' => 'Vance',
            'legal_entity_id' => $usEntity->id,
            'employee_number' => 'US-DIST-01',
            'employment_type_id' => $ftId,
            'hire_date' => '2026-02-01',
            'branch_id' => $usBranch->id,
            'department_id' => $dept->id,
            'job_position_id' => $pos->id,
        ], $admin->id);

        $this->actingAs($admin)->post('/recruitment/equipment', [
            'employment_id' => $emp->id,
            'item_type' => 'laptop',
            'asset_tag_or_identifier' => 'MBP-M4-2026-88',
            'assigned_date' => '2026-02-01',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseHas('onboarding_equipment_assignments', [
            'employment_id' => $emp->id,
            'asset_tag_or_identifier' => 'MBP-M4-2026-88',
        ]);

        // Module 8: PIP & Employee Development Plan
        $this->actingAs($admin)->post('/talent-expenses/pips', [
            'employment_id' => $emp->id,
            'title' => 'Q2 Delivery Velocity PIP',
            'improvement_areas' => 'Sprint estimation accuracy',
            'success_criteria' => '95% sprint commitment completion over 60 days',
            'start_date' => '2026-04-01',
            'end_date' => '2026-05-31',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->actingAs($admin)->post('/talent-expenses/development-plans', [
            'employment_id' => $emp->id,
            'target_role_or_skill' => 'Principal Systems Architect',
            'action_plan' => 'Lead multi-region failover architecture review',
            'target_date' => '2026-12-01',
        ])->assertSessionHasNoErrors()->assertRedirect();

        // Module 9: Skills Matrix
        $this->actingAs($admin)->post('/talent-expenses/skills', [
            'employment_id' => $emp->id,
            'skill_code' => 'K8S',
            'skill_name' => 'Kubernetes & Service Mesh',
            'category' => 'Cloud Infrastructure',
            'proficiency_level' => 5,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseHas('employee_skills', [
            'employment_id' => $emp->id,
            'proficiency_level' => 5,
        ]);

        // Module 10: Resignation Request -> Acceptance -> Exit Interview
        $this->actingAs($admin)->post('/recruitment/resignations', [
            'employment_id' => $emp->id,
            'resignation_date' => '2026-10-01',
            'proposed_last_working_date' => '2026-10-31',
            'reason' => 'Relocating abroad',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $resUuid = (string) DB::table('resignation_requests')->where('employment_id', $emp->id)->value('uuid');
        $this->actingAs($admin)->post("/recruitment/resignations/{$resUuid}/accept")
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $reasonId = (int) DB::table('termination_reasons')->value('id');
        $term = $empService->terminateEmployment($emp, [
            'termination_reason_id' => $reasonId,
            'last_working_date' => '2026-10-31',
            'termination_effective_date' => '2026-10-31',
            'is_eligible_for_rehire' => true,
        ], $admin->id);

        /** @var OnboardingOffboardingService $offService */
        $offService = app(OnboardingOffboardingService::class);
        $offboarding = $offService->startOffboardingWithClearances($emp, $term);

        $this->actingAs($admin)->post("/recruitment/offboardings/{$offboarding->uuid}/exit-interview", [
            'interview_date' => '2026-10-28',
            'summary_notes' => 'Positive engineering culture; relocation driven exit.',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseHas('exit_interviews', [
            'employee_offboarding_id' => $offboarding->id,
        ]);
    }
}
