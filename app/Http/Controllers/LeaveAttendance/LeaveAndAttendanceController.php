<?php

declare(strict_types=1);

namespace App\Http\Controllers\LeaveAttendance;

use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Administration\Services\SystemSettingsService;
use App\Domains\Attendance\Models\AttendanceRecord;
use App\Domains\Attendance\Services\AttendanceManagementService;
use App\Domains\EmployeeCore\Models\Employment;
use App\Domains\Identity\Models\User;
use App\Domains\Leave\Models\LeaveEntitlement;
use App\Domains\Leave\Models\LeavePolicy;
use App\Domains\Leave\Models\LeavePolicyVersion;
use App\Domains\Leave\Models\LeaveRequest;
use App\Domains\Leave\Services\LeaveManagementService;
use App\Domains\Organization\Models\LegalEntity;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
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
        private readonly SystemSettingsService $settingsService,
        private readonly LeaveManagementService $leaveService,
        private readonly AttendanceManagementService $attendanceService,
    ) {}

    public function index(Request $request): Response|\Illuminate\Http\RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $cfg = $this->settingsService->allSettings();
        if (($cfg['module_leave_attendance'] ?? '1') !== '1' && ! $this->scopeService->hasGlobalScope($user)) {
            return redirect()->route('ess.index')->with('error', 'Leave & Attendance module is currently disabled.');
        }

        $roleCodes = $user->roles()->pluck('code')->all();
        $portalRoles = [
            'global_super_admin',
            'global_hr_admin',
            'regional_hr_manager',
            'country_hr_manager',
            'branch_hr_manager',
            'payroll_admin',
            'finance_officer',
            'it_admin',
            'auditor',
            'department_manager',
            'reporting_manager',
        ];
        if (array_intersect($roleCodes, $portalRoles) === []) {
            return redirect()->route('ess.index');
        }

        $isManagerOnly = $this->scopeService->isManagerOnly($user);
        $managedIds = $isManagerOnly ? $this->scopeService->managedEmploymentIds($user) : [];
        $allowedEntityIds = $isManagerOnly ? null : $this->scopeService->allowedLegalEntityIds($user);

        $employments = DB::table('employments')
            ->join('persons', 'persons.id', '=', 'employments.person_id')
            ->join('legal_entities', 'legal_entities.id', '=', 'employments.legal_entity_id')
            ->when($isManagerOnly, fn ($q) => $q->whereIn('employments.id', $managedIds !== [] ? $managedIds : [0]))
            ->when(! $isManagerOnly && $allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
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
            ->when($isManagerOnly, fn ($q) => $q->whereIn('employments.id', $managedIds !== [] ? $managedIds : [0]))
            ->when(! $isManagerOnly && $allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
            ->select([
                'leave_requests.*',
                'employments.employee_number',
                'persons.first_name',
                'persons.last_name',
                'leave_types.name as leave_type_name',
            ])
            ->orderByDesc('leave_requests.id')
            ->paginate($this->settingsService->perPage(), ['*'], 'leave_page')
            ->withQueryString();

        $teamAvailability = DB::table('leave_requests')
            ->join('employments', 'employments.id', '=', 'leave_requests.employment_id')
            ->join('persons', 'persons.id', '=', 'employments.person_id')
            ->join('leave_types', 'leave_types.id', '=', 'leave_requests.leave_type_id')
            ->join('legal_entities', 'legal_entities.id', '=', 'employments.legal_entity_id')
            ->when($isManagerOnly, fn ($q) => $q->whereIn('employments.id', $managedIds !== [] ? $managedIds : [0]))
            ->when(! $isManagerOnly && $allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
            ->where('leave_requests.status', 'approved')
            ->select([
                'leave_requests.id',
                'leave_requests.start_date',
                'leave_requests.end_date',
                'leave_requests.total_days',
                'employments.employee_number',
                'persons.first_name',
                'persons.last_name',
                'leave_types.name as leave_type_name',
                'legal_entities.code as legal_entity_code',
            ])
            ->orderBy('leave_requests.start_date')
            ->limit(25)
            ->get();

        $entitlements = DB::table('leave_entitlements')
            ->join('employments', 'employments.id', '=', 'leave_entitlements.employment_id')
            ->join('persons', 'persons.id', '=', 'employments.person_id')
            ->join('leave_types', 'leave_types.id', '=', 'leave_entitlements.leave_type_id')
            ->when($isManagerOnly, fn ($q) => $q->whereIn('employments.id', $managedIds !== [] ? $managedIds : [0]))
            ->when(! $isManagerOnly && $allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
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

        $encashments = DB::table('leave_encashments')
            ->join('employments', 'employments.id', '=', 'leave_encashments.employment_id')
            ->join('persons', 'persons.id', '=', 'employments.person_id')
            ->join('leave_types', 'leave_types.id', '=', 'leave_encashments.leave_type_id')
            ->join('currencies', 'currencies.id', '=', 'leave_encashments.currency_id')
            ->when($isManagerOnly, fn ($q) => $q->whereIn('employments.id', $managedIds !== [] ? $managedIds : [0]))
            ->when(! $isManagerOnly && $allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
            ->select([
                'leave_encashments.*',
                'employments.employee_number',
                'persons.first_name',
                'leave_types.name as leave_type_name',
                'currencies.code as currency_code',
            ])
            ->orderByDesc('leave_encashments.id')
            ->get();

        $attendanceRecords = DB::table('attendance_records')
            ->join('employments', 'employments.id', '=', 'attendance_records.employment_id')
            ->join('persons', 'persons.id', '=', 'employments.person_id')
            ->when($isManagerOnly, fn ($q) => $q->whereIn('employments.id', $managedIds !== [] ? $managedIds : [0]))
            ->when(! $isManagerOnly && $allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
            ->select([
                'attendance_records.*',
                'employments.employee_number',
                'persons.first_name',
                'persons.last_name',
            ])
            ->orderByDesc('attendance_records.work_date')
            ->limit(25)
            ->get();

        $corrections = DB::table('attendance_corrections')
            ->join('employments', 'employments.id', '=', 'attendance_corrections.employment_id')
            ->join('persons', 'persons.id', '=', 'employments.person_id')
            ->when($isManagerOnly, fn ($q) => $q->whereIn('employments.id', $managedIds !== [] ? $managedIds : [0]))
            ->when(! $isManagerOnly && $allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
            ->select([
                'attendance_corrections.*',
                'employments.employee_number',
                'persons.first_name',
                'persons.last_name',
            ])
            ->orderByDesc('attendance_corrections.id')
            ->limit(20)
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

        $shiftAssignments = DB::table('shift_assignments')
            ->join('employments', 'employments.id', '=', 'shift_assignments.employment_id')
            ->join('persons', 'persons.id', '=', 'employments.person_id')
            ->join('shifts', 'shifts.id', '=', 'shift_assignments.shift_id')
            ->when($isManagerOnly, fn ($q) => $q->whereIn('employments.id', $managedIds !== [] ? $managedIds : [0]))
            ->when(! $isManagerOnly && $allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
            ->select([
                'shift_assignments.id',
                'shift_assignments.effective_from',
                'employments.employee_number',
                'persons.first_name',
                'shifts.name as shift_name',
                'shifts.start_time',
                'shifts.end_time',
            ])
            ->orderByDesc('shift_assignments.id')
            ->limit(20)
            ->get();

        $overtimeRequests = DB::table('overtime_requests')
            ->join('employments', 'employments.id', '=', 'overtime_requests.employment_id')
            ->join('persons', 'persons.id', '=', 'employments.person_id')
            ->when($isManagerOnly, fn ($q) => $q->whereIn('employments.id', $managedIds !== [] ? $managedIds : [0]))
            ->when(! $isManagerOnly && $allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
            ->select([
                'overtime_requests.*',
                'employments.employee_number',
                'persons.first_name',
                'persons.last_name',
            ])
            ->orderByDesc('overtime_requests.id')
            ->limit(20)
            ->get();

                $timesheets = DB::table('timesheets')
            ->join('employments', 'employments.id', '=', 'timesheets.employment_id')
            ->join('persons', 'persons.id', '=', 'employments.person_id')
            ->when($isManagerOnly, fn ($q) => $q->whereIn('employments.id', $managedIds !== [] ? $managedIds : [0]))
            ->when(! $isManagerOnly && $allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
            ->select([
                'timesheets.*',
                'employments.employee_number',
                'persons.first_name',
                'persons.last_name',
            ])
            ->orderByDesc('timesheets.id')
            ->paginate($this->settingsService->perPage(), ['*'], 'timesheets_page')
            ->withQueryString();

        return Inertia::render('LeaveAttendance/Index', [
            'timesheets' => $timesheets,
            'legalEntities' => DB::table('legal_entities')
                ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('id', $allowedEntityIds))
                ->select(['id', 'code', 'legal_name'])
                ->get(),
            'employments' => $employments,
            'leaveTypes' => DB::table('leave_types')->where('is_active', true)->select(['id', 'code', 'name'])->get(),
            'entitlements' => $entitlements,
            'encashments' => $encashments,
            'leaveRequests' => $leaveRequests,
            'teamAvailability' => $teamAvailability,
            'attendanceRecords' => $attendanceRecords,
            'corrections' => $corrections,
            'holidays' => $holidays,
            'shifts' => $shifts,
            'shiftAssignments' => $shiftAssignments,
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
            'weekend_days' => ['required', 'string', 'max:80'],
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
            $daysArray = array_values(array_filter(array_map('trim', explode(',', strtolower($validated['weekend_days'])))));
            $calendarId = DB::table('holiday_calendars')->insertGetId([
                'country_id' => $entity !== null ? $entity->country_id : 1,
                'legal_entity_id' => $entityId,
                'calendar_year' => $year,
                'name' => ($entity !== null ? $entity->code : 'ENTITY')." {$year} Calendar",
                'weekend_days' => (string) json_encode($daysArray),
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
            'grace_early_minutes' => 15,
            'is_overnight' => false,
            'is_active' => true,
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', 'Work shift created.');
    }

    public function assignShift(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'employment_id' => ['required', 'integer', 'exists:employments,id'],
            'shift_id' => ['required', 'integer', 'exists:shifts,id'],
            'effective_from' => ['required', 'date'],
        ]);

        $this->scopeService->authorizePermission($user, 'leave.policy.manage');
        $employment = Employment::findOrFail((int) $validated['employment_id']);
        $this->scopeService->authorizeLegalEntity($user, $employment->legal_entity_id, 'leave.policy.manage');

        DB::table('shift_assignments')->insert([
            'employment_id' => $employment->id,
            'shift_id' => (int) $validated['shift_id'],
            'effective_from' => $validated['effective_from'],
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', 'Shift schedule assigned to employee.');
    }

    public function storeCorrection(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'employment_id' => ['required', 'integer', 'exists:employments,id'],
            'work_date' => ['required', 'date'],
            'requested_clock_in_utc' => ['required', 'date'],
            'requested_clock_out_utc' => ['required', 'date', 'after:requested_clock_in_utc'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $this->scopeService->authorizePermission($user, 'attendance_correction');
        $employment = Employment::findOrFail((int) $validated['employment_id']);
        $this->scopeService->authorizeLegalEntity($user, $employment->legal_entity_id, 'attendance_correction');

        $recordId = DB::table('attendance_records')
            ->where('employment_id', $employment->id)
            ->whereDate('work_date', $validated['work_date'])
            ->value('id');

        DB::table('attendance_corrections')->insert([
            'uuid' => (string) Str::uuid(),
            'employment_id' => $employment->id,
            'attendance_record_id' => $recordId,
            'work_date' => $validated['work_date'],
            'requested_clock_in_utc' => $validated['requested_clock_in_utc'],
            'requested_clock_out_utc' => $validated['requested_clock_out_utc'],
            'reason' => $validated['reason'],
            'status' => 'pending',
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', 'Attendance correction request submitted.');
    }

    public function decideCorrection(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'attendance.approve');
        $corr = DB::table('attendance_corrections')->where('uuid', $uuid)->first();
        abort_if($corr === null, 404);

        $employment = Employment::findOrFail((int) $corr->employment_id);
        $this->scopeService->authorizeLegalEntity($user, $employment->legal_entity_id, 'attendance.approve');

        $validated = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'comments' => ['nullable', 'string'],
        ]);

        DB::transaction(function () use ($corr, $employment, $validated, $user): void {
            DB::table('attendance_corrections')->where('id', $corr->id)->update([
                'status' => $validated['decision'],
                'updated_at' => now('UTC'),
            ]);

            DB::table('attendance_correction_approvals')->insert([
                'attendance_correction_id' => $corr->id,
                'approver_user_id' => $user->id,
                'decision' => $validated['decision'],
                'comments' => $validated['comments'] ?? null,
                'decided_at' => now('UTC'),
            ]);

            if ($validated['decision'] === 'approved' && $corr->requested_clock_in_utc !== null && $corr->requested_clock_out_utc !== null) {
                $inUtc = CarbonImmutable::parse((string) $corr->requested_clock_in_utc, 'UTC');
                $outUtc = CarbonImmutable::parse((string) $corr->requested_clock_out_utc, 'UTC');
                $worked = max(0, (int) $inUtc->diffInMinutes($outUtc) - 60);
                $sourceId = (int) DB::table('attendance_sources')->where('code', 'manual_entry')->value('id');

                AttendanceRecord::updateOrCreate(
                    ['employment_id' => $employment->id, 'work_date' => substr((string) $corr->work_date, 0, 10)],
                    [
                        'attendance_source_id' => $sourceId,
                        'clock_in_at_utc' => $inUtc,
                        'clock_out_at_utc' => $outUtc,
                        'work_timezone' => $employment->work_timezone,
                        'worked_minutes' => $worked,
                        'late_minutes' => 0,
                        'early_departure_minutes' => 0,
                        'status' => 'present',
                    ]
                );
            }
        });

        return redirect()->back()->with('success', "Attendance correction {$validated['decision']}.");
    }

    public function carryForwardLeave(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'employment_id' => ['required', 'integer', 'exists:employments,id'],
            'leave_type_id' => ['required', 'integer', 'exists:leave_types,id'],
            'from_year' => ['required', 'integer', 'min:2020'],
            'to_year' => ['required', 'integer', 'gt:from_year'],
            'days' => ['required', 'numeric', 'min:0.5'],
        ]);

        $this->scopeService->authorizePermission($user, 'leave.policy.manage');
        $employment = Employment::findOrFail((int) $validated['employment_id']);
        $this->scopeService->authorizeLegalEntity($user, $employment->legal_entity_id, 'leave.policy.manage');

        /** @var LeaveEntitlement $source */
        $source = LeaveEntitlement::where('employment_id', $employment->id)
            ->where('leave_type_id', (int) $validated['leave_type_id'])
            ->where('leave_year', (int) $validated['from_year'])
            ->firstOrFail();

        $days = round((float) $validated['days'], 2);
        if ((float) $source->available_balance_days < $days) {
            throw ValidationException::withMessages(['days' => 'Insufficient available balance to carry forward.']);
        }

        DB::transaction(function () use ($source, $employment, $validated, $days, $user): void {
            $source->update([
                'available_balance_days' => round((float) $source->available_balance_days - $days, 2),
            ]);

            $target = LeaveEntitlement::firstOrCreate(
                [
                    'employment_id' => $employment->id,
                    'leave_type_id' => (int) $validated['leave_type_id'],
                    'leave_year' => (int) $validated['to_year'],
                ],
                [
                    'leave_policy_version_id' => $source->leave_policy_version_id,
                    'entitled_days' => 0,
                    'carried_forward_days' => 0,
                    'accrued_days' => 0,
                    'used_days' => 0,
                    'pending_days' => 0,
                    'encashed_days' => 0,
                    'available_balance_days' => 0,
                ]
            );

            $newBalance = round((float) $target->available_balance_days + $days, 2);
            $target->update([
                'carried_forward_days' => round((float) $target->carried_forward_days + $days, 2),
                'available_balance_days' => $newBalance,
            ]);

            DB::table('leave_carry_forward')->insert([
                'employment_id' => $employment->id,
                'leave_type_id' => (int) $validated['leave_type_id'],
                'from_year' => (int) $validated['from_year'],
                'to_year' => (int) $validated['to_year'],
                'carried_days' => $days,
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]);

            DB::table('leave_transactions')->insert([
                'uuid' => (string) Str::uuid(),
                'leave_entitlement_id' => $target->id,
                'transaction_type' => 'carry_forward',
                'days_delta' => $days,
                'balance_after' => $newBalance,
                'remarks' => "Carried forward from {$validated['from_year']}",
                'created_by_user_id' => $user->id,
                'occurred_at' => now('UTC'),
            ]);
        });

        return redirect()->back()->with('success', "Carried forward {$days} leave days to {$validated['to_year']}.");
    }

    public function encashLeave(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'employment_id' => ['required', 'integer', 'exists:employments,id'],
            'leave_type_id' => ['required', 'integer', 'exists:leave_types,id'],
            'leave_year' => ['required', 'integer', 'min:2020'],
            'days' => ['required', 'numeric', 'min:0.5'],
            'payout_amount' => ['required', 'numeric', 'min:1'],
        ]);

        $this->scopeService->authorizePermission($user, 'leave.policy.manage');
        $employment = Employment::findOrFail((int) $validated['employment_id']);
        $this->scopeService->authorizeLegalEntity($user, $employment->legal_entity_id, 'leave.policy.manage');

        /** @var LegalEntity $entity */
        $entity = LegalEntity::findOrFail($employment->legal_entity_id);

        /** @var LeaveEntitlement $entitlement */
        $entitlement = LeaveEntitlement::where('employment_id', $employment->id)
            ->where('leave_type_id', (int) $validated['leave_type_id'])
            ->where('leave_year', (int) $validated['leave_year'])
            ->firstOrFail();

        $days = round((float) $validated['days'], 2);
        if ((float) $entitlement->available_balance_days < $days) {
            throw ValidationException::withMessages(['days' => 'Insufficient available balance for encashment.']);
        }

        DB::transaction(function () use ($entitlement, $employment, $entity, $validated, $days, $user): void {
            $newBalance = round((float) $entitlement->available_balance_days - $days, 2);
            $entitlement->update([
                'encashed_days' => round((float) $entitlement->encashed_days + $days, 2),
                'available_balance_days' => $newBalance,
            ]);

            DB::table('leave_encashments')->insert([
                'uuid' => (string) Str::uuid(),
                'employment_id' => $employment->id,
                'leave_type_id' => (int) $validated['leave_type_id'],
                'leave_year' => (int) $validated['leave_year'],
                'encashed_days' => $days,
                'currency_id' => $entity->base_currency_id,
                'payout_amount' => $validated['payout_amount'],
                'status' => 'approved',
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]);

            DB::table('leave_transactions')->insert([
                'uuid' => (string) Str::uuid(),
                'leave_entitlement_id' => $entitlement->id,
                'transaction_type' => 'encashment',
                'days_delta' => -$days,
                'balance_after' => $newBalance,
                'remarks' => 'Approved leave encashment payout',
                'created_by_user_id' => $user->id,
                'occurred_at' => now('UTC'),
            ]);
        });

        return redirect()->back()->with('success', "Leave encashment of {$days} days approved.");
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

        $this->scopeService->authorizePermission($user, 'submit_overtime');
        $employment = Employment::findOrFail((int) $validated['employment_id']);
        $this->scopeService->authorizeLegalEntity($user, $employment->legal_entity_id, 'submit_overtime');

        DB::table('overtime_requests')->insert([
            'uuid' => (string) Str::uuid(),
            'employment_id' => $employment->id,
            'overtime_date' => $validated['overtime_date'],
            'requested_hours' => $validated['requested_hours'],
            'reason' => $validated['reason'] ?? 'Overtime work',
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
        $this->scopeService->authorizePermission($user, 'attendance.approve');
        $ot = DB::table('overtime_requests')->where('uuid', $uuid)->first();
        abort_if($ot === null, 404);

        $employment = Employment::findOrFail((int) $ot->employment_id);
        $this->scopeService->authorizeLegalEntity($user, $employment->legal_entity_id, 'attendance.approve');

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

        $cfg = $this->settingsService->allSettings();
        if (($cfg['module_leave_attendance'] ?? '1') !== '1' && ! $this->scopeService->hasGlobalScope($user)) {
            abort(403, 'Leave & Attendance module is currently disabled.');
        }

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

    public function storeTimesheet(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validate([
            'employment_id' => ['required', 'integer', 'exists:employments,id'],
            'period_start_date' => ['required', 'date'],
            'period_end_date' => ['required', 'date', 'after_or_equal:period_start_date'],
            'total_regular_hours' => ['required', 'numeric', 'min:0'],
            'total_overtime_hours' => ['nullable', 'numeric', 'min:0'],
        ]);

        $employment = Employment::findOrFail((int) $validated['employment_id']);
        $this->scopeService->authorizeLegalEntity($user, $employment->legal_entity_id, 'submit_timesheet');

        DB::table('timesheets')->insert([
            'uuid' => (string) Str::uuid(),
            'employment_id' => $employment->id,
            'period_start_date' => $validated['period_start_date'],
            'period_end_date' => $validated['period_end_date'],
            'total_regular_hours' => $validated['total_regular_hours'],
            'total_overtime_hours' => $validated['total_overtime_hours'] ?? 0,
            'status' => 'submitted',
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', 'Timesheet submitted for approval.');
    }

    public function approveTimesheet(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'attendance.approve');

        DB::table('timesheets')->where('uuid', $uuid)->update([
            'status' => 'approved',
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', 'Timesheet approved.');
    }

    public function destroyShift(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'leave.policy.manage');
        DB::table('shifts')->where('id', $id)->delete();
        return redirect()->back()->with('success', 'Shift deleted.');
    }

    public function destroyHoliday(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'leave.policy.manage');
        DB::table('public_holidays')->where('id', $id)->delete();
        return redirect()->back()->with('success', 'Public holiday deleted.');
    }
}