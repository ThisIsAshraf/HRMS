<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Attendance\Models\Shift;
use App\Domains\Attendance\Services\AttendanceManagementService;
use App\Domains\EmployeeCore\Services\EmployeeLifecycleService;
use App\Domains\Identity\Models\User;
use App\Domains\Leave\Models\LeavePolicy;
use App\Domains\Leave\Models\LeavePolicyVersion;
use App\Domains\Leave\Services\LeaveManagementService;
use App\Domains\Organization\Models\Branch;
use App\Domains\Organization\Models\Department;
use App\Domains\Organization\Models\JobPosition;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LeaveAndAttendanceLedgerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_bangladesh_weekend_holiday_exclusion_and_double_entry_leave_ledger(): void
    {
        /** @var User $admin */
        $admin = User::where('email', 'admin@noorstaffing.com')->firstOrFail();
        $bdEntity = DB::table('legal_entities')->where('code', 'LE-BD-01')->first();
        $bdBranch = Branch::where('legal_entity_id', $bdEntity->id)->firstOrFail();

        $dept = Department::create(['legal_entity_id' => $bdEntity->id, 'branch_id' => $bdBranch->id, 'code' => 'HR-BD', 'name' => 'People Ops']);
        $pos = JobPosition::create(['legal_entity_id' => $bdEntity->id, 'department_id' => $dept->id, 'code' => 'HR-SPEC', 'title' => 'HR Specialist']);
        $ftId = (int) DB::table('employment_types')->where('code', 'full_time')->value('id');

        $employment = app(EmployeeLifecycleService::class)->hireEmployee([
            'first_name' => 'Nusrat',
            'last_name' => 'Jahan',
            'legal_entity_id' => $bdEntity->id,
            'employee_number' => 'BD-2026-205',
            'employment_type_id' => $ftId,
            'hire_date' => '2026-01-01',
            'branch_id' => $bdBranch->id,
            'department_id' => $dept->id,
            'job_position_id' => $pos->id,
        ], $admin->id);

        // Configure Bangladesh Friday-Saturday weekend calendar + Eid holiday on 2026-03-22 (Sunday)
        $calId = DB::table('holiday_calendars')->insertGetId([
            'country_id' => $bdEntity->country_id,
            'legal_entity_id' => $bdEntity->id,
            'calendar_year' => 2026,
            'name' => 'Bangladesh Corporate Calendar 2026',
            'weekend_days' => json_encode(['friday', 'saturday']),
            'is_active' => true,
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        DB::table('public_holidays')->insert([
            'holiday_calendar_id' => $calId,
            'holiday_date' => '2026-03-22',
            'name' => 'Public Holiday',
            'holiday_type' => 'public',
            'is_half_day' => false,
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        $annualTypeId = (int) DB::table('leave_types')->where('code', 'annual')->value('id');
        $policy = LeavePolicy::create([
            'legal_entity_id' => $bdEntity->id,
            'leave_type_id' => $annualTypeId,
            'code' => 'BD-ANNUAL-2026',
            'name' => 'BD Annual Leave Policy',
            'is_active' => true,
        ]);
        $version = LeavePolicyVersion::create([
            'leave_policy_id' => $policy->id,
            'version_number' => 1,
            'annual_entitlement_days' => 20.00,
            'accrual_frequency' => 'upfront_yearly',
            'effective_from' => '2026-01-01',
        ]);

        /** @var LeaveManagementService $leaveService */
        $leaveService = app(LeaveManagementService::class);
        $entitlement = $leaveService->allocateAnnualEntitlement($employment, $version, 2026, 2.00, $admin->id);
        $this->assertEquals(22.00, (float) $entitlement->available_balance_days);

        // Request 2026-03-19 (Thu) to 2026-03-23 (Mon): Fri 20, Sat 21 (weekends) & Sun 22 (holiday) excluded -> 2 working days
        $req = $leaveService->submitLeaveRequest($employment, [
            'leave_type_id' => $annualTypeId,
            'start_date' => '2026-03-19',
            'end_date' => '2026-03-23',
            'day_portion' => 'full_day',
            'reason' => 'Family trip',
        ], $admin->id);

        $this->assertEquals(2.00, (float) $req->total_days);
        $this->assertEquals(20.00, (float) $entitlement->fresh()->available_balance_days);
        $this->assertEquals(2.00, (float) $entitlement->fresh()->pending_days);

        // Approve leave -> ledger posts debit_leave_taken (-2.00)
        $leaveService->decideLeaveRequest($req, 'approved', $admin->id, 'Approved');
        $this->assertEquals(2.00, (float) $entitlement->fresh()->used_days);
        $this->assertEquals(0.00, (float) $entitlement->fresh()->pending_days);
        $this->assertDatabaseHas('leave_transactions', [
            'leave_entitlement_id' => $entitlement->id,
            'transaction_type' => 'debit_leave_taken',
            'days_delta' => -2.00,
        ]);

        // Test UTC Attendance punch in Dhaka (+06:00)
        Shift::create([
            'legal_entity_id' => $bdEntity->id,
            'code' => 'DAC-DAY',
            'name' => 'Dhaka Day Shift',
            'start_time' => '09:00:00',
            'end_time' => '18:00:00',
            'break_duration_minutes' => 60,
            'grace_late_minutes' => 15,
            'grace_early_minutes' => 15,
        ]);

        /** @var AttendanceManagementService $attService */
        $attService = app(AttendanceManagementService::class);
        // 03:30 UTC == 09:30 Asia/Dhaka -> 30 mins late (> 15 min grace)
        $attService->clockIn($employment, '2026-03-25 03:30:00');
        // 13:00 UTC == 19:00 Asia/Dhaka -> 60 mins overtime past 18:00
        $record = $attService->clockOut($employment, '2026-03-25 13:00:00');

        $this->assertEquals(30, $record->late_minutes);
        $this->assertEquals(60, $record->overtime_minutes);
        $this->assertEquals(510, $record->worked_minutes);
    }
}
