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

class SprintCHolidaysShiftsAndPayslipsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_holidays_shifts_overtime_payroll_adjustments_batches_and_printable_payslip(): void
    {
        /** @var User $admin */
        $admin = User::where('email', 'admin@noorstaffing.com')->firstOrFail();
        /** @var LegalEntity $bdEntity */
        $bdEntity = LegalEntity::where('code', 'LE-BD-01')->firstOrFail();
        $bdBranch = Branch::where('legal_entity_id', $bdEntity->id)->firstOrFail();

        $dept = Department::create([
            'legal_entity_id' => $bdEntity->id,
            'code' => 'OPS-BD',
            'name' => 'Dhaka Operations',
            'status' => 'active',
        ]);

        $pos = JobPosition::create([
            'legal_entity_id' => $bdEntity->id,
            'department_id' => $dept->id,
            'code' => 'LEAD-BD',
            'title' => 'Operations Lead',
        ]);

        $ftId = (int) DB::table('employment_types')->where('code', 'full_time')->value('id');
        /** @var EmployeeLifecycleService $empService */
        $empService = app(EmployeeLifecycleService::class);

        $emp = $empService->hireEmployee([
            'first_name' => 'Nadia',
            'last_name' => 'Islam',
            'legal_entity_id' => $bdEntity->id,
            'employee_number' => 'BD-OPS-01',
            'employment_type_id' => $ftId,
            'hire_date' => '2026-01-01',
            'branch_id' => $bdBranch->id,
            'department_id' => $dept->id,
            'job_position_id' => $pos->id,
        ], $admin->id);

        // 1. Holiday calendar, Shift & Overtime
        $this->actingAs($admin)->post('/leave-attendance/holidays', [
            'legal_entity_id' => $bdEntity->id,
            'calendar_year' => 2026,
            'weekend_days' => 'friday,saturday',
            'holiday_date' => '2026-12-16',
            'name' => 'Victory Day',
            'holiday_type' => 'national',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->actingAs($admin)->post('/leave-attendance/shifts', [
            'legal_entity_id' => $bdEntity->id,
            'code' => 'BD-DAY',
            'name' => 'Dhaka Regular Shift',
            'start_time' => '09:00:00',
            'end_time' => '18:00:00',
            'grace_late_minutes' => 15,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->actingAs($admin)->post('/leave-attendance/overtime', [
            'employment_id' => $emp->id,
            'overtime_date' => '2026-12-10',
            'requested_hours' => 3.0,
            'reason' => 'Month-end closing',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $otUuid = (string) DB::table('overtime_requests')->where('employment_id', $emp->id)->value('uuid');
        $this->actingAs($admin)->post("/leave-attendance/overtime/{$otUuid}/decide", [
            'decision' => 'approved',
        ])->assertSessionHasNoErrors()->assertRedirect();

        // 2. Compensation, Payroll Run, Finalize -> Payment Batch & Printable Payslip
        $this->actingAs($admin)->post('/payroll/compensations', [
            'employment_id' => $emp->id,
            'basic_salary_amount' => 60000,
            'gross_salary_amount' => 100000,
            'effective_from' => '2026-01-01',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->actingAs($admin)->post('/payroll/runs', [
            'legal_entity_id' => $bdEntity->id,
            'code' => '2026-12-BD',
            'name' => 'December 2026 BD',
            'period_start_date' => '2026-12-01',
            'period_end_date' => '2026-12-31',
            'pay_date' => '2026-12-31',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $runUuid = (string) DB::table('payroll_runs')->where('legal_entity_id', $bdEntity->id)->value('uuid');
        $this->actingAs($admin)->post("/payroll/runs/{$runUuid}/approve")
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertDatabaseHas('payroll_payment_batches', ['status' => 'initiated']);
        $payslipUuid = (string) DB::table('payslips')->where('employment_id', $emp->id)->value('uuid');
        $this->actingAs($admin)->get("/payroll/payslips/{$payslipUuid}")->assertOk();
    }
}
