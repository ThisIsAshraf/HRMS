<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\EmployeeCore\Models\Employment;
use App\Domains\EmployeeCore\Services\EmployeeLifecycleService;
use App\Domains\Identity\Models\User;
use App\Domains\Organization\Models\Branch;
use App\Domains\Organization\Models\Department;
use App\Domains\Organization\Models\JobPosition;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EmployeeLifecycleAndMobilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_single_person_can_hold_multiple_country_employments_and_effective_dated_promotions(): void
    {
        /** @var User $admin */
        $admin = User::where('email', 'admin@noorstaffing.com')->firstOrFail();

        $bdEntity = DB::table('legal_entities')->where('code', 'LE-BD-01')->first();
        $usEntity = DB::table('legal_entities')->where('code', 'LE-US-01')->first();
        $bdBranch = Branch::where('legal_entity_id', $bdEntity->id)->firstOrFail();
        $usBranch = Branch::where('legal_entity_id', $usEntity->id)->firstOrFail();

        $bdDept = Department::create([
            'legal_entity_id' => $bdEntity->id,
            'branch_id' => $bdBranch->id,
            'code' => 'ENG-BD',
            'name' => 'Software Engineering',
            'status' => 'active',
        ]);

        $bdJuniorPos = JobPosition::create([
            'legal_entity_id' => $bdEntity->id,
            'department_id' => $bdDept->id,
            'code' => 'SWE-1',
            'title' => 'Software Engineer',
            'headcount_limit' => 5,
            'status' => 'active',
        ]);

        $bdSeniorPos = JobPosition::create([
            'legal_entity_id' => $bdEntity->id,
            'department_id' => $bdDept->id,
            'code' => 'SWE-2',
            'title' => 'Senior Software Engineer',
            'headcount_limit' => 3,
            'status' => 'active',
        ]);

        $usDept = Department::create([
            'legal_entity_id' => $usEntity->id,
            'branch_id' => $usBranch->id,
            'code' => 'DEL-US',
            'name' => 'US Client Delivery',
            'status' => 'active',
        ]);

        $usPos = JobPosition::create([
            'legal_entity_id' => $usEntity->id,
            'department_id' => $usDept->id,
            'code' => 'LEAD-US',
            'title' => 'Technical Delivery Lead',
            'headcount_limit' => 2,
            'status' => 'active',
        ]);

        $fullTimeTypeId = (int) DB::table('employment_types')->where('code', 'full_time')->value('id');
        $nidTypeId = (int) DB::table('identifier_types')->where('code', 'nid_bd')->value('id');

        /** @var EmployeeLifecycleService $service */
        $service = app(EmployeeLifecycleService::class);

        // 1. Hire Person into Bangladesh Legal Entity with 90-day probation
        $bdEmployment = $service->hireEmployee([
            'first_name' => 'Tanvir',
            'last_name' => 'Ahmed',
            'work_email' => 'tanvir.ahmed@noorstaffing.com',
            'identifier_type_id' => $nidTypeId,
            'identifier_value' => '1995123456789',
            'legal_entity_id' => $bdEntity->id,
            'employee_number' => 'BD-2026-101',
            'employment_type_id' => $fullTimeTypeId,
            'hire_date' => '2026-01-01',
            'probation_days' => 90,
            'branch_id' => $bdBranch->id,
            'department_id' => $bdDept->id,
            'job_position_id' => $bdJuniorPos->id,
        ], $admin->id);

        $this->assertDatabaseHas('employments', [
            'id' => $bdEmployment->id,
            'employee_number' => 'BD-2026-101',
            'work_timezone' => 'Asia/Dhaka',
        ]);

        // 2. Confirm probation & apply effective-dated promotion
        $service->confirmProbation($bdEmployment, '2026-04-01', $admin->id, 'Strong performance');
        $service->changeAssignment($bdEmployment, [
            'branch_id' => $bdBranch->id,
            'department_id' => $bdDept->id,
            'job_position_id' => $bdSeniorPos->id,
            'effective_from' => '2026-07-01',
            'change_reason' => 'promotion',
        ], $admin->id);

        $this->assertEquals(2, $bdEmployment->assignments()->count());
        $this->assertDatabaseHas('employee_assignments', [
            'employment_id' => $bdEmployment->id,
            'job_position_id' => $bdJuniorPos->id,
            'effective_to' => '2026-06-30',
        ]);
        $this->assertDatabaseHas('employee_assignments', [
            'employment_id' => $bdEmployment->id,
            'job_position_id' => $bdSeniorPos->id,
            'effective_to' => null,
        ]);

        // 3. Assign the SAME global Person to a USA Legal Entity Employment (intercompany mobility)
        $usEmployment = $service->hireEmployee([
            'person_id' => $bdEmployment->person_id,
            'legal_entity_id' => $usEntity->id,
            'employee_number' => 'US-2026-501',
            'employment_type_id' => $fullTimeTypeId,
            'hire_date' => '2026-10-01',
            'probation_days' => 0,
            'branch_id' => $usBranch->id,
            'department_id' => $usDept->id,
            'job_position_id' => $usPos->id,
        ], $admin->id);

        $this->assertEquals($bdEmployment->person_id, $usEmployment->person_id);
        $this->assertEquals(2, Employment::where('person_id', $bdEmployment->person_id)->count());

        // 4. Verify Employee 360° HTTP endpoint renders cleanly
        $this->actingAs($admin)
            ->get("/employees/{$usEmployment->uuid}")
            ->assertOk();
    }
}
