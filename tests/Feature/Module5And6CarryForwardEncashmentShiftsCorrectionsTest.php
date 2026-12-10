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

class Module5And6CarryForwardEncashmentShiftsCorrectionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_module5_carry_forward_encashment_and_module6_shift_assignments_attendance_corrections(): void
    {
        /** @var User $admin */
        $admin = User::where('email', 'admin@noorstaffing.com')->firstOrFail();
        /** @var LegalEntity $usEntity */
        $usEntity = LegalEntity::where('code', 'LE-US-01')->firstOrFail();
        $usBranch = Branch::where('legal_entity_id', $usEntity->id)->firstOrFail();

        $dept = Department::create([
            'legal_entity_id' => $usEntity->id,
            'code' => 'SUP-US',
            'name' => 'Customer Engineering',
            'status' => 'active',
        ]);

        $pos = JobPosition::create([
            'legal_entity_id' => $usEntity->id,
            'department_id' => $dept->id,
            'code' => 'CE-US',
            'title' => 'Customer Engineer',
        ]);

        $ftId = (int) DB::table('employment_types')->where('code', 'full_time')->value('id');
        /** @var EmployeeLifecycleService $empService */
        $empService = app(EmployeeLifecycleService::class);

        $emp = $empService->hireEmployee([
            'first_name' => 'Maya',
            'last_name' => 'Lin',
            'legal_entity_id' => $usEntity->id,
            'employee_number' => 'US-CE-01',
            'employment_type_id' => $ftId,
            'hire_date' => '2026-01-01',
            'branch_id' => $usBranch->id,
            'department_id' => $dept->id,
            'job_position_id' => $pos->id,
        ], $admin->id);

        $annualTypeId = (int) DB::table('leave_types')->where('code', 'annual')->value('id');

        // Module 5: Allocate 20 days -> Carry forward 4 days to 2027 -> Encash 2 days
        $this->actingAs($admin)->post('/leave-attendance/policies', [
            'legal_entity_id' => $usEntity->id,
            'leave_type_id' => $annualTypeId,
            'code' => 'US-AL-2026',
            'name' => 'US Annual Leave 2026',
            'annual_entitlement_days' => 20,
            'allow_carry_forward' => true,
            'max_carry_forward_days' => 5,
            'leave_year' => 2026,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->actingAs($admin)->post('/leave-attendance/carry-forward', [
            'employment_id' => $emp->id,
            'leave_type_id' => $annualTypeId,
            'from_year' => 2026,
            'to_year' => 2027,
            'days' => 4,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->actingAs($admin)->post('/leave-attendance/encashments', [
            'employment_id' => $emp->id,
            'leave_type_id' => $annualTypeId,
            'leave_year' => 2026,
            'days' => 2,
            'payout_amount' => 800,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseHas('leave_entitlements', [
            'employment_id' => $emp->id,
            'leave_year' => 2026,
            'available_balance_days' => 14.0,
        ]);
        $this->assertDatabaseHas('leave_entitlements', [
            'employment_id' => $emp->id,
            'leave_year' => 2027,
            'carried_forward_days' => 4.0,
        ]);

        // Module 6: Create Shift -> Assign Shift -> Submit & Approve Attendance Correction
        $this->actingAs($admin)->post('/leave-attendance/shifts', [
            'legal_entity_id' => $usEntity->id,
            'code' => 'US-EST-9TO6',
            'name' => 'US Eastern Standard',
            'start_time' => '09:00:00',
            'end_time' => '18:00:00',
            'grace_late_minutes' => 15,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $shiftId = (int) DB::table('shifts')->where('code', 'US-EST-9TO6')->value('id');
        $this->actingAs($admin)->post('/leave-attendance/shift-assignments', [
            'employment_id' => $emp->id,
            'shift_id' => $shiftId,
            'effective_from' => '2026-01-01',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->actingAs($admin)->post('/leave-attendance/corrections', [
            'employment_id' => $emp->id,
            'work_date' => '2026-12-10',
            'requested_clock_in_utc' => '2026-12-10 14:00:00',
            'requested_clock_out_utc' => '2026-12-10 23:00:00',
            'reason' => 'VPN outage during morning punch',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $corrUuid = (string) DB::table('attendance_corrections')->where('employment_id', $emp->id)->value('uuid');
        $this->actingAs($admin)->post("/leave-attendance/corrections/{$corrUuid}/decide", [
            'decision' => 'approved',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseHas('attendance_records', [
            'employment_id' => $emp->id,
            'worked_minutes' => 480,
            'status' => 'present',
        ]);
    }
}
