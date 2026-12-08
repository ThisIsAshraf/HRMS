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

        return Inertia::render('LeaveAttendance/Index', [
            'employments' => $employments,
            'leaveTypes' => DB::table('leave_types')->where('is_active', true)->select(['id', 'code', 'name'])->get(),
            'leavePolicies' => DB::table('leave_policies')
                ->join('leave_types', 'leave_types.id', '=', 'leave_policies.leave_type_id')
                ->join('legal_entities', 'legal_entities.id', '=', 'leave_policies.legal_entity_id')
                ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('leave_policies.legal_entity_id', $allowedEntityIds))
                ->select(['leave_policies.*', 'leave_types.name as leave_type_name', 'legal_entities.code as legal_entity_code'])
                ->get(),
            'leaveRequests' => $leaveRequests,
            'attendanceRecords' => $attendanceRecords,
        ]);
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
