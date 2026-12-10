<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Banking\Services\BankingManagementService;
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

class Employee360AndOrgHierarchyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_org_teams_cost_centres_and_employee_360_contracts_managers_split_payments(): void
    {
        /** @var User $admin */
        $admin = User::where('email', 'admin@noorstaffing.com')->firstOrFail();
        /** @var LegalEntity $usEntity */
        $usEntity = LegalEntity::where('code', 'LE-US-01')->firstOrFail();
        $usBranch = Branch::where('legal_entity_id', $usEntity->id)->firstOrFail();

        $this->actingAs($admin)->post('/organization/departments', [
            'legal_entity_id' => $usEntity->id,
            'code' => 'PLAT-US',
            'name' => 'Platform Engineering',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $dept = Department::where('code', 'PLAT-US')->firstOrFail();

        $this->actingAs($admin)->post('/organization/teams', [
            'department_id' => $dept->id,
            'code' => 'SQUAD-ALPHA',
            'name' => 'Alpha Infrastructure Squad',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->actingAs($admin)->post('/organization/cost-centres', [
            'legal_entity_id' => $usEntity->id,
            'code' => 'CC-US-101',
            'name' => 'Cloud Infrastructure CC',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $pos = JobPosition::create([
            'legal_entity_id' => $usEntity->id,
            'department_id' => $dept->id,
            'code' => 'VP-ENG',
            'title' => 'VP of Engineering',
        ]);

        $ftId = (int) DB::table('employment_types')->where('code', 'full_time')->value('id');
        /** @var EmployeeLifecycleService $empService */
        $empService = app(EmployeeLifecycleService::class);

        $managerEmp = $empService->hireEmployee([
            'first_name' => 'Sarah',
            'last_name' => 'Connor',
            'legal_entity_id' => $usEntity->id,
            'employee_number' => 'US-MGR-01',
            'employment_type_id' => $ftId,
            'hire_date' => '2026-01-01',
            'branch_id' => $usBranch->id,
            'department_id' => $dept->id,
            'job_position_id' => $pos->id,
        ], $admin->id);

        $emp = $empService->hireEmployee([
            'first_name' => 'Kyle',
            'last_name' => 'Reese',
            'legal_entity_id' => $usEntity->id,
            'employee_number' => 'US-EMP-02',
            'employment_type_id' => $ftId,
            'hire_date' => '2026-02-01',
            'branch_id' => $usBranch->id,
            'department_id' => $dept->id,
            'job_position_id' => $pos->id,
        ], $admin->id);

        $this->actingAs($admin)->post("/employees/{$emp->uuid}/emergency-contacts", [
            'full_name' => 'Elena Reese',
            'relationship' => 'Spouse',
            'phone' => '+12125550199',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->actingAs($admin)->post("/employees/{$emp->uuid}/dependents", [
            'full_name' => 'Leo Reese',
            'relationship' => 'Child',
            'is_beneficiary' => true,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->actingAs($admin)->post("/employees/{$emp->uuid}/contracts", [
            'contract_number' => 'CTR-US-2026-02',
            'contract_type' => 'permanent',
            'start_date' => '2026-02-01',
            'notice_period_days' => 30,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->actingAs($admin)->post("/employees/{$emp->uuid}/managers", [
            'manager_employment_id' => $managerEmp->id,
            'manager_type' => 'dotted_line',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $bankId = (int) DB::table('banks')->where('country_id', $usEntity->country_id)->value('id');
        if ($bankId === 0) {
            $bankId = DB::table('banks')->insertGetId([
                'country_id' => $usEntity->country_id,
                'code' => 'CHASE-US',
                'name' => 'JPMorgan Chase',
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]);
        }

        $acctTypeId = (int) DB::table('bank_account_types')->value('id');
        /** @var BankingManagementService $bankingService */
        $bankingService = app(BankingManagementService::class);
        $account = $bankingService->addBankAccount($emp, [
            'bank_id' => $bankId,
            'bank_account_type_id' => $acctTypeId, 'currency_id' => $usEntity->base_currency_id,
            'account_holder_name' => 'Kyle Reese',
            'account_number' => '9876543210',
            'country_routing_details' => ['aba_routing_number' => '021000021'],
            'is_primary' => true,
        ], $admin->id);

        $this->actingAs($admin)->post("/employees/{$emp->uuid}/split-payments", [
            'employee_bank_account_id' => $account->id,
            'split_type' => 'percentage',
            'split_value' => '100',
            'priority_order' => 1,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseHas('employment_contracts', ['contract_number' => 'CTR-US-2026-02']);
        $this->assertDatabaseHas('assignment_managers', ['manager_employment_id' => $managerEmp->id, 'reporting_type' => 'dotted_line']);
        $this->assertDatabaseHas('employee_payment_instructions', ['employee_bank_account_id' => $account->id]);

        $this->actingAs($admin)->get("/employees/{$emp->uuid}")->assertOk();
    }
}
