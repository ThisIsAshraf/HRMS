<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\EmployeeCore\Services\EmployeeLifecycleService;
use App\Domains\Identity\Models\User;
use App\Domains\Organization\Models\Branch;
use App\Domains\Organization\Models\CostCentre;
use App\Domains\Organization\Models\Department;
use App\Domains\Organization\Models\JobPosition;
use App\Domains\Organization\Models\LegalEntity;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Module11And12OrgProjectsAndEssPortalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_module11_project_assignments_and_module12_ess_portal_announcements_and_requests(): void
    {
        /** @var User $admin */
        $admin = User::where('email', 'admin@noorstaffing.com')->firstOrFail();
        /** @var LegalEntity $ukEntity */
        $ukEntity = LegalEntity::where('code', 'LE-GB-01')->first() ?? LegalEntity::firstOrFail();
        $ukBranch = Branch::where('legal_entity_id', $ukEntity->id)->firstOrFail();

        $dept = Department::create([
            'legal_entity_id' => $ukEntity->id,
            'code' => 'CONS-UK',
            'name' => 'UK Advisory',
            'status' => 'active',
        ]);

        $pos = JobPosition::create([
            'legal_entity_id' => $ukEntity->id,
            'department_id' => $dept->id,
            'code' => 'ARCH-UK',
            'title' => 'Enterprise Architect',
        ]);

        $cc = CostCentre::create([
            'legal_entity_id' => $ukEntity->id,
            'code' => 'CC-UK-900',
            'name' => 'Client Delivery UK',
            'status' => 'active',
        ]);

        $ftId = (int) DB::table('employment_types')->where('code', 'full_time')->value('id');
        /** @var EmployeeLifecycleService $empService */
        $empService = app(EmployeeLifecycleService::class);

        $emp = $empService->hireEmployee([
            'first_name' => 'Arthur',
            'last_name' => 'Pendragon',
            'legal_entity_id' => $ukEntity->id,
            'employee_number' => 'UK-ARC-01',
            'employment_type_id' => $ftId,
            'hire_date' => '2026-02-01',
            'branch_id' => $ukBranch->id,
            'department_id' => $dept->id,
            'job_position_id' => $pos->id,
        ], $admin->id);

        // Module 11: Create Project & Assign Employee
        $this->actingAs($admin)->post('/organization/projects', [
            'legal_entity_id' => $ukEntity->id,
            'cost_centre_id' => $cc->id,
            'code' => 'PRJ-LON-01',
            'name' => 'London FinTech Transformation',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $projectId = (int) DB::table('projects')->where('code', 'PRJ-LON-01')->value('id');

        $this->actingAs($admin)->post('/organization/projects/assign', [
            'project_id' => $projectId,
            'employment_id' => $emp->id,
            'role_name' => 'Solution Architect',
            'allocation_percentage' => 80,
            'effective_from' => '2026-02-01',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseHas('employee_project_assignments', [
            'project_id' => $projectId,
            'employment_id' => $emp->id,
            'allocation_percentage' => 80,
        ]);

        // Module 12: ESS Announcements & Bank Update Request Approval
        $this->actingAs($admin)->post('/ess/announcements', [
            'legal_entity_id' => $ukEntity->id,
            'title' => 'UK Bank Holiday Schedule 2026',
            'body' => 'Please review updated statutory holidays in the ESS calendar.',
            'priority' => 'important',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->actingAs($admin)->post('/ess/requests', [
            'employment_id' => $emp->id,
            'category' => 'bank_update',
            'subject' => 'Update Barclays Sort Code & Account',
            'details' => 'Sort Code 20-00-00, Account 12345678',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $reqUuid = (string) DB::table('hr_service_requests')->where('employment_id', $emp->id)->value('uuid');
        $this->actingAs($admin)->post("/ess/requests/{$reqUuid}/resolve", [
            'status' => 'approved',
            'resolution_notes' => 'Verified and applied to payroll.',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseHas('hr_service_requests', ['uuid' => $reqUuid, 'status' => 'approved']);
        $this->actingAs($admin)->get('/ess')->assertOk();
    }
}
