<?php

declare(strict_types=1);

namespace App\Http\Controllers\LeaveAttendance;

use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Attendance\Services\AttendanceManagementService;
use App\Domains\EmployeeCore\Models\Employment;
use App\Domains\Identity\Models\User;
use App\Domains\Leave\Models\LeavePolicy;
use App\Domains\Leave\Models\LeavePolicyVersion;
use App\Domains\Leave\Models\LeaveRequest;
use App\Domains\Leave\Services\LeaveManagementService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

class LeaveAndAttendanceController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
        private readonly LeaveManagementService $leaveService,
        private readonly AttendanceManagementService $attendanceService,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $allowedEntityIds = $this->scopeService->allowedLegalEntityIds($user);

        $employments = DB::table('employments')
            ->join('persons', 'persons.id', '=', 'employments.person_id')
            ->join('legal_entities', 'legal_entities.id', '=', 'employments.legal_entity_id')
            ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
            ->whereNull('employments.deleted_at')
            ->select([
                'employments.id',
                'employments.uuid',
                'employments.employee_number',
                'employments.work_timezone',
                'persons.first_name',
                'persons.last_name',
                'legal_entities.id as legal_entity_id',
                'legal_entities.code as legal_entity_code',
            ])
            ->get();

        $leaveRequests = DB::table('leave_requests')
            ->join('employments', 'employments.id', '=', 'leave_requests.employment_id')
            ->join('persons', 'persons.id', '=', 'employments.person_id')
            ->join('leave_types', 'leave_types.id', '=', 'leave_requests.leave_type_id')
            ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
            ->select([
                'leave_requests.*',
                'employments.employee_number',
                'persons.first_name',
                'persons.last_name',
                'leave_types.name as leave_type_name',
            ])
            ->orderByDesc('leave_requests.id')
            ->limit(25)
            ->get();

        $entitlements = DB::table('leave_entitlements')
            ->join('employments', 'employments.id', '=', 'leave_entitlements.employment_id')
            ->join('persons', 'persons.id', '=', 'employments.person_id')
            ->join('leave_types', 'leave_types.id', '=', 'leave_entitlements.leave_type_id')
            ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
            ->select([
                'leave_entitlements.*',
                'employments.employee_number',
                'persons.first_name',
                'persons.last_name',
                'leave_types.name as leave_type_name',
            ])
            ->orderByDesc('leave_entitlements.id')
            ->limit(30)
            ->get();

        $attendanceRecords = DB::table('attendance_records')
            ->join('employments', 'employments.id', '=', 'attendance_records.employment_id')
            ->join('persons', 'persons.id', '=', 'employments.person_id')
            ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
            ->select([
                'attendance_records.*',
                'employments.employee_number',
                'persons.first_name',
                'persons.last_name',
            ])
            ->orderByDesc('attendance_records.work_date')
            ->limit(25)
            ->get();

        $holidays = DB::table('public_holidays')
            ->join('holiday_calendars', 'holiday_calendars.id', '=', 'public_holidays.holiday_calendar_id')
            ->join('legal_entities', 'legal_entities.id', '=', 'holiday_calendars.legal_entity_id')
            ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('holiday_calendars.legal_entity_id', $allowedEntityIds))
            ->select([
                'public_holidays.id',
                'public_holidays.holiday_date',
                'public_holidays.name',
                'public_holidays.holiday_type',
                'legal_entities.code as legal_entity_code',
                'holiday_calendars.weekend_days',
            ])
            ->orderBy('public_holidays.holiday_date')
            ->get();

        $shifts = DB::table('shifts')
            ->join('legal_entities', 'legal_entities.id', '=', 'shifts.legal_entity_id')
            ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('shifts.legal_entity_id', $allowedEntityIds))
            ->select(['shifts.*', 'legal_entities.code as legal_entity_code'])
            ->orderBy('shifts.id')
            ->get();

        $overtimeRequests = DB::table('overtime_requests')
            ->join('employments', 'employments.id', '=', 'overtime_requests.employment_id')
            ->join('persons', 'persons.id', '=', 'employments.person_id')
            ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
            ->select([
                'overtime_requests.*',
                'employments.employee_number',
                'persons.first_name',
                'persons.last_name',
            ])
            ->orderByDesc('overtime_requests.id')
            ->limit(20)
            ->get();

        return Inertia::render('LeaveAttendance/Index', [
            'legalEntities' => DB::table('legal_entities')
                ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('id', $allowedEntityIds))
                ->select(['id', 'code', 'legal_name'])
                ->get(),
            'employments' => $employments,
            'leaveTypes' => DB::table('leave_types')->where('is_active', true)->select(['id', 'code', 'name'])->get(),
            'leavePolicies' => DB::table('leave_policies')
                ->join('leave_types', 'leave_types.id', '=', 'leave_policies.leave_type_id')
                ->join('legal_entities', 'legal_entities.id', '=', 'leave_policies.legal_entity_id')
                ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('leave_policies.legal_entity_id', $allowedEntityIds))
                ->select(['leave_policies.*', 'leave_types.name as leave_type_name', 'legal_entities.code as legal_entity_code'])
                ->get(),
            'entitlements' => $entitlements,
            'leaveRequests' => $leaveRequests,
            'attendanceRecords' => $attendanceRecords,
            'holidays' => $holidays,
            'shifts' => $shifts,
            'overtimeRequests' => $overtimeRequests,
        ]);
    }

    public function storeHoliday(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'legal_entity_id' => ['required', 'integer', 'exists:legal_entities,id'],
            'calendar_year' => ['required', 'integer', 'min:2020', 'max:2100'],
            'weekend_days' => ['required', 'string', 'max:40'],
            'holiday_date' => ['required', 'date'],
            'name' => ['required', 'string', 'max:150'],
            'holiday_type' => ['required', 'in:national,religious,company'],
        ]);

        $entityId = (int) $validated['legal_entity_id'];
        $this->scopeService->authorizePermission($user, 'leave.policy.manage', $entityId);

        $entity = DB::table('legal_entities')->where('id', $entityId)->first();
        $year = (int) $validated['calendar_year'];

        $calendarId = (int) (DB::table('holiday_calendars')
            ->where('legal_entity_id', $entityId)
            ->where('calendar_year', $year)
            ->value('id') ?? 0);

        if ($calendarId === 0) {
            $calendarId = DB::table('holiday_calendars')->insertGetId([
                'country_id' => $entity !== null ? $entity->country_id : 1,
                'legal_entity_id' => $entityId,
                'calendar_year' => $year,
                'name' => ($entity !== null ? $entity->code : 'ENTITY')." {$year} Calendar",
                'weekend_days' => $validated['weekend_days'],
                'is_active' => true,
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]);
        }

        DB::table('public_holidays')->insert([
            'holiday_calendar_id' => $calendarId,
            'holiday_date' => $validated['holiday_date'],
            'name' => $validated['name'],
            'holiday_type' => $validated['holiday_type'],
            'is_half_day' => false,
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', 'Holiday calendar and public holiday saved.');
    }

    public function storeShift(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'legal_entity_id' => ['required', 'integer', 'exists:legal_entities,id'],
            'code' => ['required', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:120'],
            'start_time' => ['required', 'string'],
            'end_time' => ['required', 'string'],
            'grace_late_minutes' => ['nullable', 'integer', 'min:0', 'max:120'],
        ]);

        $entityId = (int) $validated['legal_entity_id'];
        $this->scopeService->authorizePermission($user, 'leave.policy.manage', $entityId);

        DB::table('shifts')->insert([
            'legal_entity_id' => $entityId,
            'code' => $validated['code'],
            'name' => $validated['name'],
            'start_time' => $validated['start_time'],
            'end_time' => $validated['end_time'],
            'break_duration_minutes' => 60,
            'grace_late_minutes' => (int) ($validated['grace_late_minutes'] ?? 15),
            'grace_early_minutes' => 0,
            'is_overnight' => false,
            'is_active' => true,
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', 'Work shift created.');
    }

    public function storeOvertime(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'employment_id' => ['required', 'integer', 'exists:employments,id'],
            'overtime_date' => ['required', 'date'],
            'requested_hours' => ['required', 'numeric', 'min:0.5', 'max:24'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $employment = Employment::findOrFail((int) $validated['employment_id']);
        $this->scopeService->authorizeLegalEntity($user, $employment->legal_entity_id, 'submit_overtime');

        DB::table('overtime_requests')->insert([
            'uuid' => (string) Str::uuid(),
            'employment_id' => $employment->id,
            'overtime_date' => $validated['overtime_date'],
            'requested_hours' => $validated['requested_hours'],
            'reason' => $validated['reason'] ?? null,
            'status' => 'pending',
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', 'Overtime request submitted.');
    }

    public function decideOvertime(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $ot = DB::table('overtime_requests')->where('uuid', $uuid)->first();
        abort_if($ot === null, 404);

        $employment = Employment::findOrFail((int) $ot->employment_id);
        $this->scopeService->authorizePermission($user, 'attendance.approve', $employment->legal_entity_id);

        $validated = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
        ]);

        DB::table('overtime_requests')->where('id', $ot->id)->update([
            'status' => $validated['decision'],
            'approved_hours' => $validated['decision'] === 'approved' ? $ot->requested_hours : 0,
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', "Overtime request {$validated['decision']}.");
    }

    public function storePolicyAndAllocate(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'legal_entity_id' => ['required', 'integer', 'exists:legal_entities,id'],
            'leave_type_id' => ['required', 'integer', 'exists:leave_types,id'],
            'code' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:150'],
            'annual_entitlement_days' => ['required', 'numeric', 'min:0', 'max:365'],
            'allow_carry_forward' => ['boolean'],
            'max_carry_forward_days' => ['nullable', 'numeric', 'min:0'],
            'leave_year' => ['required', 'integer', 'min:2020', 'max:2100'],
        ]);

        $this->scopeService->authorizePermission($user, 'leave.policy.manage', (int) $validated['legal_entity_id']);

        DB::transaction(function () use ($validated, $user): void {
            $policy = LeavePolicy::create([
                'legal_entity_id' => (int) $validated['legal_entity_id'],
                'leave_type_id' => (int) $validated['leave_type_id'],
                'code' => $validated['code'],
                'name' => $validated['name'],
                'is_active' => true,
            ]);

            $version = LeavePolicyVersion::create([
                'leave_policy_id' => $policy->id,
                'version_number' => 1,
                'annual_entitlement_days' => $validated['annual_entitlement_days'],
                'accrual_frequency' => 'upfront_yearly',
                'allow_carry_forward' => (bool) ($validated['allow_carry_forward'] ?? false),
                'max_carry_forward_days' => $validated['max_carry_forward_days'] ?? 0,
                'effective_from' => "{$validated['leave_year']}-01-01",
            ]);

            $employments = Employment::where('legal_entity_id', (int) $validated['legal_entity_id'])->get();
            foreach ($employments as $emp) {
                $this->leaveService->allocateAnnualEntitlement($emp, $version, (int) $validated['leave_year'], 0.0, $user->id);
            }
        });

        return redirect()->back()->with('success', 'Leave policy published and annual balances allocated.');
    }

    public function submitLeave(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'employment_id' => ['required', 'integer', 'exists:employments,id'],
            'leave_type_id' => ['required', 'integer', 'exists:leave_types,id'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date'],
            'day_portion' => ['in:full_day,first_half,second_half'],
            'reason' => ['nullable', 'string'],
        ]);

        $employment = Employment::findOrFail((int) $validated['employment_id']);
        $this->scopeService->authorizeLegalEntity($user, $employment->legal_entity_id, 'submit_leave');

        try {
            $this->leaveService->submitLeaveRequest($employment, $validated, $user->id);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['start_date' => $e->getMessage()]);
        }

        return redirect()->back()->with('success', 'Leave request submitted.');
    }

    public function decideLeave(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $leaveRequest = LeaveRequest::with('employment')->where('uuid', $uuid)->firstOrFail();

        /** @var Employment $employment */
        $employment = $leaveRequest->employment;
        $this->scopeService->authorizePermission($user, 'leave.approve', $employment->legal_entity_id);

        $validated = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'comments' => ['nullable', 'string'],
        ]);

        $this->leaveService->decideLeaveRequest($leaveRequest, $validated['decision'], $user->id, $validated['comments'] ?? null);

        return redirect()->back()->with('success', "Leave request {$validated['decision']}.");
    }

    public function clockPunch(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'employment_id' => ['required', 'integer', 'exists:employments,id'],
            'action' => ['required', 'in:clock_in,clock_out'],
        ]);

        $employment = Employment::findOrFail((int) $validated['employment_id']);
        $this->scopeService->authorizeLegalEntity($user, $employment->legal_entity_id, 'clock_punch');

        $nowUtc = now('UTC')->toDateTimeString();
        if ($validated['action'] === 'clock_in') {
            $this->attendanceService->clockIn($employment, $nowUtc, 'web_portal');
        } else {
            $this->attendanceService->clockOut($employment, $nowUtc);
        }

        return redirect()->back()->with('success', "Attendance {$validated['action']} recorded in UTC & {$employment->work_timezone}.");
    }
}
