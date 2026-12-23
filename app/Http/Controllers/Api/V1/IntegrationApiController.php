<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domains\Administration\Services\SystemSettingsService;
use App\Domains\Attendance\Services\AttendanceManagementService;
use App\Domains\EmployeeCore\Models\Employment;
use App\Domains\EmployeeCore\Services\EmployeeLifecycleService;
use App\Domains\Expenses\Models\ExpenseClaim;
use App\Domains\Expenses\Services\ExpenseManagementService;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Services\SignInPolicyService;
use App\Domains\Leave\Models\LeaveRequest;
use App\Domains\Leave\Services\LeaveManagementService;
use App\Domains\Organization\Models\LegalEntity;
use App\Domains\Recruitment\Models\JobOpening;
use App\Domains\Recruitment\Services\RecruitmentService;
use App\Domains\Workflow\Models\WorkflowInstance;
use App\Domains\Workflow\Services\WorkflowEngineService;
use App\Http\Controllers\Controller;
use App\Services\IntegrationWebhookService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class IntegrationApiController extends Controller
{
    public function __construct(
        private readonly SystemSettingsService $settingsService,
        private readonly AttendanceManagementService $attendanceService,
        private readonly LeaveManagementService $leaveService,
        private readonly EmployeeLifecycleService $lifecycleService,
        private readonly ExpenseManagementService $expenseService,
        private readonly RecruitmentService $recruitmentService,
        private readonly WorkflowEngineService $workflowEngine,
        private readonly IntegrationWebhookService $webhooks,
        private readonly SignInPolicyService $signInPolicy,
    ) {}

    public function health(Request $request): JsonResponse
    {
        $allowedEntities = $request->attributes->get('api_allowed_entity_ids');

        return response()->json([
            'status' => 'ok',
            'api_version' => 'v1',
            'system_type' => (string) $request->attributes->get('api_system_type', 'universal'),
            'client_name' => (string) $request->attributes->get('api_client_name', ''),
            'scopes' => $request->attributes->get('api_scopes', []),
            'entity_scope' => $allowedEntities === null ? 'all_entities' : $allowedEntities,
            'server_time_utc' => now('UTC')->toIso8601String(),
        ]);
    }

    // --- MOBILE APP USER AUTH & /ME ---

    public function mobileLogin(Request $request): JsonResponse
    {
        if (! $this->signInPolicy->isPasswordLoginEnabled()) {
            return response()->json([
                'error' => 'password_login_disabled',
                'message' => 'Password sign-in is disabled. Use your organization SSO.',
            ], 403);
        }

        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        /** @var User|null $user */
        $user = User::where('email', $validated['email'])->where('is_active', true)->first();
        if ($user === null || ! Hash::check($validated['password'], (string) $user->password)) {
            return response()->json(['error' => 'invalid_credentials', 'message' => 'Invalid email or password.'], 401);
        }

        if (! $this->signInPolicy->userAllowsPasswordLogin($user)) {
            return response()->json([
                'error' => 'sso_only',
                'message' => 'This account must sign in with SSO.',
            ], 403);
        }

        $employment = DB::table('employments')
            ->join('persons', 'persons.id', '=', 'employments.person_id')
            ->join('legal_entities', 'legal_entities.id', '=', 'employments.legal_entity_id')
            ->where('persons.user_id', $user->id)
            ->whereNull('employments.deleted_at')
            ->select([
                'employments.id',
                'employments.uuid',
                'employments.employee_number',
                'employments.legal_entity_id',
                'legal_entities.code as legal_entity_code',
                'persons.first_name',
                'persons.last_name',
            ])
            ->first();

        return response()->json([
            'data' => [
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                ],
                'employment' => $employment,
            ],
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $email = trim((string) $request->query('email', ''));
        $empNum = trim((string) $request->query('employee_number', ''));

        if ($email === '' && $empNum === '') {
            return response()->json(['error' => 'validation_error', 'message' => 'Provide email or employee_number query parameter.'], 422);
        }

        $allowedEntities = $request->attributes->get('api_allowed_entity_ids');

        $emp = DB::table('employments')
            ->join('persons', 'persons.id', '=', 'employments.person_id')
            ->join('legal_entities', 'legal_entities.id', '=', 'employments.legal_entity_id')
            ->leftJoin('branches', 'branches.id', '=', 'employments.branch_id')
            ->leftJoin('departments', 'departments.id', '=', 'employments.department_id')
            ->leftJoin('job_positions', 'job_positions.id', '=', 'employments.job_position_id')
            ->whereNull('employments.deleted_at')
            ->when(is_array($allowedEntities), fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntities))
            ->when($empNum !== '', fn ($q) => $q->where('employments.employee_number', $empNum))
            ->when($empNum === '' && $email !== '', fn ($q) => $q->where('persons.work_email', $email))
            ->select([
                'employments.id',
                'employments.uuid',
                'employments.employee_number',
                'employments.hire_date',
                'employments.work_timezone',
                'legal_entities.code as legal_entity_code',
                'legal_entities.legal_name as legal_entity_name',
                'branches.name as branch_name',
                'departments.name as department_name',
                'job_positions.title as position_title',
                'persons.first_name',
                'persons.last_name',
                'persons.work_email',
            ])
            ->first();

        if ($emp === null) {
            return response()->json(['error' => 'not_found', 'message' => 'Employee profile not found or outside entity scope.'], 404);
        }

        $balances = DB::table('leave_entitlements')
            ->join('leave_types', 'leave_types.id', '=', 'leave_entitlements.leave_type_id')
            ->where('leave_entitlements.employment_id', $emp->id)
            ->where('leave_entitlements.leave_year', (int) now('UTC')->format('Y'))
            ->select(['leave_types.code', 'leave_types.name', 'leave_entitlements.entitled_days', 'leave_entitlements.used_days', 'leave_entitlements.available_balance_days'])
            ->get();

        return response()->json([
            'data' => [
                'profile' => $emp,
                'leave_balances' => $balances,
            ],
        ]);
    }

    // --- ORGANIZATION (ERP, POS, Inventory, BI) ---

    public function entities(Request $request): JsonResponse
    {
        $allowedEntities = $request->attributes->get('api_allowed_entity_ids');
        $perPage = $this->resolvePerPage($request);

        $query = DB::table('legal_entities')
            ->leftJoin('countries', 'countries.id', '=', 'legal_entities.country_id')
            ->leftJoin('currencies', 'currencies.id', '=', 'legal_entities.base_currency_id')
            ->when(is_array($allowedEntities), fn ($q) => $q->whereIn('legal_entities.id', $allowedEntities))
            ->select([
                'legal_entities.id',
                'legal_entities.code',
                'legal_entities.legal_name',
                'legal_entities.timezone',
                'countries.iso2 as country_iso2',
                'countries.name as country_name',
                'currencies.code as currency_code',
            ])
            ->orderBy('legal_entities.id');

        return $this->paginatedResponse($request, $query->paginate($perPage));
    }

    public function branches(Request $request): JsonResponse
    {
        $allowedEntities = $request->attributes->get('api_allowed_entity_ids');
        $perPage = $this->resolvePerPage($request);

        $query = DB::table('branches')
            ->join('legal_entities', 'legal_entities.id', '=', 'branches.legal_entity_id')
            ->when(Schema::hasColumn('branches', 'deleted_at'), fn ($q) => $q->whereNull('branches.deleted_at'))
            ->when(is_array($allowedEntities), fn ($q) => $q->whereIn('branches.legal_entity_id', $allowedEntities))
            ->when($request->filled('entity_id'), fn ($q) => $q->where('branches.legal_entity_id', (int) $request->query('entity_id')))
            ->select([
                'branches.id',
                'branches.code',
                'branches.name',
                'branches.timezone',
                'branches.legal_entity_id',
                'legal_entities.code as legal_entity_code',
            ])
            ->orderBy('branches.id');

        return $this->paginatedResponse($request, $query->paginate($perPage));
    }

    public function departments(Request $request): JsonResponse
    {
        $allowedEntities = $request->attributes->get('api_allowed_entity_ids');
        $perPage = $this->resolvePerPage($request);

        $query = DB::table('departments')
            ->join('legal_entities', 'legal_entities.id', '=', 'departments.legal_entity_id')
            ->when(Schema::hasColumn('departments', 'deleted_at'), fn ($q) => $q->whereNull('departments.deleted_at'))
            ->when(is_array($allowedEntities), fn ($q) => $q->whereIn('departments.legal_entity_id', $allowedEntities))
            ->when($request->filled('entity_id'), fn ($q) => $q->where('departments.legal_entity_id', (int) $request->query('entity_id')))
            ->select([
                'departments.id',
                'departments.code',
                'departments.name',
                'departments.legal_entity_id',
                'legal_entities.code as legal_entity_code',
            ])
            ->orderBy('departments.id');

        return $this->paginatedResponse($request, $query->paginate($perPage));
    }

    public function costCentres(Request $request): JsonResponse
    {
        if (! Schema::hasTable('cost_centres')) {
            return response()->json(['data' => [], 'meta' => ['pagination' => null]]);
        }

        $allowedEntities = $request->attributes->get('api_allowed_entity_ids');
        $perPage = $this->resolvePerPage($request);

        $query = DB::table('cost_centres')
            ->when(is_array($allowedEntities) && Schema::hasColumn('cost_centres', 'legal_entity_id'), fn ($q) => $q->whereIn('legal_entity_id', $allowedEntities))
            ->orderBy('id');

        return $this->paginatedResponse($request, $query->paginate($perPage));
    }

    // --- EMPLOYEES (READ + CREATE + UPDATE + TERMINATE) ---

    public function employees(Request $request): JsonResponse
    {
        $allowedEntities = $request->attributes->get('api_allowed_entity_ids');
        $perPage = $this->resolvePerPage($request);
        $search = trim((string) $request->query('search', ''));

        $query = DB::table('employments')
            ->join('persons', 'persons.id', '=', 'employments.person_id')
            ->join('legal_entities', 'legal_entities.id', '=', 'employments.legal_entity_id')
            ->leftJoin('employee_assignments as ea', static function ($join): void {
                $join->on('ea.employment_id', '=', 'employments.id')
                    ->where('ea.is_primary', '=', true)
                    ->whereNull('ea.effective_to');
            })
            ->leftJoin('branches', 'branches.id', '=', 'ea.branch_id')
            ->leftJoin('departments', 'departments.id', '=', 'ea.department_id')
            ->leftJoin('job_positions', 'job_positions.id', '=', 'ea.job_position_id')
            ->leftJoin('employment_statuses', 'employment_statuses.id', '=', 'employments.employment_status_id')
            ->when(Schema::hasColumn('employments', 'deleted_at'), fn ($q) => $q->whereNull('employments.deleted_at'))
            ->when(is_array($allowedEntities), fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntities))
            ->when($request->filled('entity_id'), fn ($q) => $q->where('employments.legal_entity_id', (int) $request->query('entity_id')))
            ->when($request->filled('branch_id'), fn ($q) => $q->where('ea.branch_id', (int) $request->query('branch_id')))
            ->when($request->filled('status'), fn ($q) => $q->where('employment_statuses.code', (string) $request->query('status')))
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($sub) use ($search): void {
                    $sub->where('employments.employee_number', 'like', "%{$search}%")
                        ->orWhere('persons.first_name', 'like', "%{$search}%")
                        ->orWhere('persons.last_name', 'like', "%{$search}%")
                        ->orWhere('persons.work_email', 'like', "%{$search}%");
                });
            })
            ->select([
                'employments.id',
                'employments.uuid',
                'employments.employee_number',
                'employment_statuses.code as status',
                'employments.hire_date',
                'employments.work_timezone',
                'employments.legal_entity_id',
                'legal_entities.code as legal_entity_code',
                'ea.branch_id',
                'branches.code as branch_code',
                'branches.name as branch_name',
                'ea.department_id',
                'departments.code as department_code',
                'departments.name as department_name',
                'job_positions.title as position_title',
                'persons.first_name',
                'persons.last_name',
                'persons.preferred_name',
                'persons.work_email',
                'persons.mobile_phone',
            ])
            ->orderBy('employments.id');

        return $this->paginatedResponse($request, $query->paginate($perPage));
    }

    public function employeeShow(Request $request, string $uuid): JsonResponse
    {
        $allowedEntities = $request->attributes->get('api_allowed_entity_ids');

        $emp = DB::table('employments')
            ->join('persons', 'persons.id', '=', 'employments.person_id')
            ->join('legal_entities', 'legal_entities.id', '=', 'employments.legal_entity_id')
            ->leftJoin('employee_assignments as ea', static function ($join): void {
                $join->on('ea.employment_id', '=', 'employments.id')
                    ->where('ea.is_primary', '=', true)
                    ->whereNull('ea.effective_to');
            })
            ->leftJoin('branches', 'branches.id', '=', 'ea.branch_id')
            ->leftJoin('departments', 'departments.id', '=', 'ea.department_id')
            ->leftJoin('job_positions', 'job_positions.id', '=', 'ea.job_position_id')
            ->leftJoin('employment_statuses', 'employment_statuses.id', '=', 'employments.employment_status_id')
            ->when(Schema::hasColumn('employments', 'deleted_at'), fn ($q) => $q->whereNull('employments.deleted_at'))
            ->when(is_array($allowedEntities), fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntities))
            ->where('employments.uuid', $uuid)
            ->select([
                'employments.*',
                'employment_statuses.code as status_code',
                'legal_entities.code as legal_entity_code',
                'legal_entities.legal_name as legal_entity_name',
                'branches.code as branch_code',
                'branches.name as branch_name',
                'departments.code as department_code',
                'departments.name as department_name',
                'job_positions.title as position_title',
                'persons.first_name',
                'persons.last_name',
                'persons.preferred_name',
                'persons.work_email',
                'persons.mobile_phone',
            ])
            ->first();

        if ($emp === null) {
            return response()->json(['error' => 'not_found', 'message' => 'Employee not found or outside entity scope.'], 404);
        }

        return response()->json(['data' => $emp]);
    }

    public function employeeStore(Request $request): JsonResponse
    {
        return $this->runIdempotent($request, function () use ($request): array {
            $validated = $request->validate([
                'first_name' => ['required', 'string', 'max:100'],
                'last_name' => ['nullable', 'string', 'max:100'],
                'work_email' => ['nullable', 'email', 'max:255'],
                'legal_entity_code' => ['required', 'string', 'max:50'],
                'branch_code' => ['required', 'string', 'max:50'],
                'department_code' => ['required', 'string', 'max:50'],
                'position_code' => ['required', 'string', 'max:50'],
                'employee_number' => ['required', 'string', 'max:50'],
                'hire_date' => ['nullable', 'date'],
                'employment_type_code' => ['nullable', 'string', 'max:40'],
            ]);

            $entity = DB::table('legal_entities')->where('code', $validated['legal_entity_code'])->first();
            if ($entity === null) {
                return [422, ['error' => 'invalid_entity', 'message' => 'Unknown legal_entity_code.']];
            }

            $allowedEntities = $request->attributes->get('api_allowed_entity_ids');
            if (is_array($allowedEntities) && ! in_array((int) $entity->id, $allowedEntities, true)) {
                return [403, ['error' => 'entity_forbidden', 'message' => 'API client is not authorized for this legal entity.']];
            }

            $branch = DB::table('branches')->where('legal_entity_id', $entity->id)->where('code', $validated['branch_code'])->first();
            $dept = DB::table('departments')->where('legal_entity_id', $entity->id)->where('code', $validated['department_code'])->first();
            $pos = DB::table('job_positions')->where('legal_entity_id', $entity->id)->where('code', $validated['position_code'])->first();

            if ($branch === null || $dept === null || $pos === null) {
                return [422, ['error' => 'invalid_org_unit', 'message' => 'Invalid branch_code, department_code, or position_code for entity.']];
            }

            $empTypeId = (int) (DB::table('employment_types')->where('code', $validated['employment_type_code'] ?? 'full_time')->value('id')
                ?? DB::table('employment_types')->value('id') ?? 1);
            $actorUserId = (int) (DB::table('users')->where('is_active', true)->value('id') ?? 1);

            $employment = $this->lifecycleService->hireEmployee([
                'first_name' => $validated['first_name'],
                'last_name' => $validated['last_name'] ?? null,
                'work_email' => $validated['work_email'] ?? null,
                'legal_entity_id' => (int) $entity->id,
                'employee_number' => $validated['employee_number'],
                'employment_type_id' => $empTypeId,
                'hire_date' => $validated['hire_date'] ?? now('UTC')->toDateString(),
                'branch_id' => (int) $branch->id,
                'department_id' => (int) $dept->id,
                'job_position_id' => (int) $pos->id,
            ], $actorUserId);

            $this->webhooks->dispatch('employee.hired', [
                'uuid' => $employment->uuid,
                'employee_number' => $employment->employee_number,
                'legal_entity_code' => $entity->code,
                'first_name' => $validated['first_name'],
                'last_name' => $validated['last_name'] ?? null,
            ], (int) $entity->id);

            return [201, ['message' => 'Employee onboarded via API.', 'data' => ['uuid' => $employment->uuid, 'employee_number' => $employment->employee_number]]];
        });
    }

    public function employeeUpdate(Request $request, string $uuid): JsonResponse
    {
        $allowedEntities = $request->attributes->get('api_allowed_entity_ids');
        $employment = Employment::where('uuid', $uuid)
            ->when(is_array($allowedEntities), fn ($q) => $q->whereIn('legal_entity_id', $allowedEntities))
            ->first();

        if ($employment === null) {
            return response()->json(['error' => 'not_found', 'message' => 'Employee not found or outside entity scope.'], 404);
        }

        $validated = $request->validate([
            'preferred_name' => ['nullable', 'string', 'max:100'],
            'work_email' => ['nullable', 'email', 'max:255'],
            'mobile_phone' => ['nullable', 'string', 'max:50'],
            'status_code' => ['nullable', 'string', 'exists:employment_statuses,code'],
        ]);

        $personUpdates = array_filter([
            'preferred_name' => $validated['preferred_name'] ?? null,
            'work_email' => $validated['work_email'] ?? null,
            'mobile_phone' => $validated['mobile_phone'] ?? null,
        ], static fn ($v) => $v !== null);

        if ($personUpdates !== []) {
            $personUpdates['updated_at'] = now('UTC');
            DB::table('persons')->where('id', $employment->person_id)->update($personUpdates);
        }

        if (! empty($validated['status_code'])) {
            $statusId = (int) DB::table('employment_statuses')->where('code', $validated['status_code'])->value('id');
            $employment->update(['employment_status_id' => $statusId]);
        }

        $this->webhooks->dispatch('employee.updated', [
            'uuid' => $employment->uuid,
            'employee_number' => $employment->employee_number,
            'updated_fields' => array_keys($validated),
        ], (int) $employment->legal_entity_id);

        return response()->json(['message' => 'Employee updated.', 'data' => ['uuid' => $employment->uuid, 'employee_number' => $employment->employee_number]]);
    }

    public function employeeTerminate(Request $request, string $uuid): JsonResponse
    {
        $allowedEntities = $request->attributes->get('api_allowed_entity_ids');
        $employment = Employment::where('uuid', $uuid)
            ->when(is_array($allowedEntities), fn ($q) => $q->whereIn('legal_entity_id', $allowedEntities))
            ->first();

        if ($employment === null) {
            return response()->json(['error' => 'not_found', 'message' => 'Employee not found or outside entity scope.'], 404);
        }

        $validated = $request->validate([
            'last_working_date' => ['required', 'date'],
            'remarks' => ['nullable', 'string', 'max:500'],
        ]);

        $reasonId = (int) (DB::table('termination_reasons')->value('id') ?? 1);
        $actorUserId = (int) (DB::table('users')->where('is_active', true)->value('id') ?? 1);

        $this->lifecycleService->terminateEmployment($employment, [
            'termination_reason_id' => $reasonId,
            'last_working_date' => $validated['last_working_date'],
            'termination_effective_date' => $validated['last_working_date'],
            'is_eligible_for_rehire' => true,
            'remarks' => $validated['remarks'] ?? 'Terminated via API',
        ], $actorUserId);

        $this->webhooks->dispatch('employee.terminated', [
            'uuid' => $employment->uuid,
            'employee_number' => $employment->employee_number,
            'last_working_date' => $validated['last_working_date'],
        ], (int) $employment->legal_entity_id);

        return response()->json(['message' => 'Employee terminated.', 'data' => ['uuid' => $employment->uuid, 'employee_number' => $employment->employee_number]]);
    }

    // --- ATTENDANCE, SHIFTS, HOLIDAYS, TIMESHEETS & OVERTIME ---

    public function shifts(Request $request): JsonResponse
    {
        $allowedEntities = $request->attributes->get('api_allowed_entity_ids');
        $perPage = $this->resolvePerPage($request);

        $query = DB::table('shifts')
            ->join('legal_entities', 'legal_entities.id', '=', 'shifts.legal_entity_id')
            ->when(is_array($allowedEntities), fn ($q) => $q->whereIn('shifts.legal_entity_id', $allowedEntities))
            ->select(['shifts.*', 'legal_entities.code as legal_entity_code'])
            ->orderBy('shifts.id');

        return $this->paginatedResponse($request, $query->paginate($perPage));
    }

    public function holidays(Request $request): JsonResponse
    {
        $allowedEntities = $request->attributes->get('api_allowed_entity_ids');
        $perPage = $this->resolvePerPage($request);

        $query = DB::table('public_holidays')
            ->join('holiday_calendars', 'holiday_calendars.id', '=', 'public_holidays.holiday_calendar_id')
            ->join('legal_entities', 'legal_entities.id', '=', 'holiday_calendars.legal_entity_id')
            ->when(is_array($allowedEntities), fn ($q) => $q->whereIn('holiday_calendars.legal_entity_id', $allowedEntities))
            ->when($request->filled('year'), fn ($q) => $q->where('holiday_calendars.calendar_year', (int) $request->query('year')))
            ->select([
                'public_holidays.id',
                'public_holidays.holiday_date',
                'public_holidays.name',
                'public_holidays.holiday_type',
                'holiday_calendars.calendar_year',
                'holiday_calendars.weekend_days',
                'legal_entities.code as legal_entity_code',
            ])
            ->orderBy('public_holidays.holiday_date');

        return $this->paginatedResponse($request, $query->paginate($perPage));
    }

    public function attendanceRecords(Request $request): JsonResponse
    {
        $allowedEntities = $request->attributes->get('api_allowed_entity_ids');
        $perPage = $this->resolvePerPage($request);

        $query = DB::table('attendance_records')
            ->join('employments', 'employments.id', '=', 'attendance_records.employment_id')
            ->join('persons', 'persons.id', '=', 'employments.person_id')
            ->when(is_array($allowedEntities), fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntities))
            ->when($request->filled('employee_number'), fn ($q) => $q->where('employments.employee_number', (string) $request->query('employee_number')))
            ->when($request->filled('date_from'), fn ($q) => $q->whereDate('attendance_records.work_date', '>=', (string) $request->query('date_from')))
            ->when($request->filled('date_to'), fn ($q) => $q->whereDate('attendance_records.work_date', '<=', (string) $request->query('date_to')))
            ->select([
                'attendance_records.*',
                'employments.uuid as employment_uuid',
                'employments.employee_number',
                'persons.first_name',
                'persons.last_name',
            ])
            ->orderByDesc('attendance_records.work_date')
            ->orderByDesc('attendance_records.id');

        return $this->paginatedResponse($request, $query->paginate($perPage));
    }

    public function clockPunch(Request $request): JsonResponse
    {
        return $this->runIdempotent($request, function () use ($request): array {
            $validated = $request->validate([
                'employee_number' => ['required', 'string', 'max:80'],
                'action' => ['required', 'in:clock_in,clock_out'],
                'occurred_at_utc' => ['nullable', 'date'],
                'source' => ['nullable', 'string', 'max:60'],
            ]);

            $employment = $this->resolveScopedEmployment($request, $validated['employee_number']);
            if ($employment === null) {
                return [404, ['error' => 'not_found', 'message' => 'Employee not found or outside entity scope.']];
            }

            $tsUtc = ! empty($validated['occurred_at_utc'])
                ? CarbonImmutable::parse((string) $validated['occurred_at_utc'], 'UTC')->toDateTimeString()
                : now('UTC')->toDateTimeString();

            $source = (string) ($validated['source'] ?? $request->attributes->get('api_system_type', 'api_integration'));

            if ($validated['action'] === 'clock_in') {
                $record = $this->attendanceService->clockIn($employment, $tsUtc, $source);
            } else {
                $record = $this->attendanceService->clockOut($employment, $tsUtc);
            }

            $this->webhooks->dispatch('attendance.punched', [
                'employee_number' => $employment->employee_number,
                'employment_uuid' => $employment->uuid,
                'action' => $validated['action'],
                'occurred_at_utc' => $tsUtc,
                'source' => $source,
            ], (int) $employment->legal_entity_id);

            return [201, [
                'message' => 'Attendance punch recorded.',
                'data' => [
                    'employee_number' => $employment->employee_number,
                    'action' => $validated['action'],
                    'occurred_at_utc' => $tsUtc,
                    'work_timezone' => $employment->work_timezone,
                    'record' => $record,
                ],
            ]];
        });
    }

    public function bulkPunches(Request $request): JsonResponse
    {
        return $this->runIdempotent($request, function () use ($request): array {
            $validated = $request->validate([
                'punches' => ['required', 'array', 'min:1', 'max:200'],
                'punches.*.employee_number' => ['required', 'string', 'max:80'],
                'punches.*.action' => ['required', 'in:clock_in,clock_out'],
                'punches.*.occurred_at_utc' => ['nullable', 'date'],
                'punches.*.source' => ['nullable', 'string', 'max:60'],
            ]);

            $results = [];
            foreach ($validated['punches'] as $idx => $item) {
                $employment = $this->resolveScopedEmployment($request, $item['employee_number']);
                if ($employment === null) {
                    $results[] = ['index' => $idx, 'employee_number' => $item['employee_number'], 'ok' => false, 'error' => 'not_found_or_out_of_scope'];
                    continue;
                }

                $tsUtc = ! empty($item['occurred_at_utc'])
                    ? CarbonImmutable::parse((string) $item['occurred_at_utc'], 'UTC')->toDateTimeString()
                    : now('UTC')->toDateTimeString();
                $source = (string) ($item['source'] ?? 'pos_bulk');

                if ($item['action'] === 'clock_in') {
                    $this->attendanceService->clockIn($employment, $tsUtc, $source);
                } else {
                    $this->attendanceService->clockOut($employment, $tsUtc);
                }

                $results[] = ['index' => $idx, 'employee_number' => $employment->employee_number, 'action' => $item['action'], 'ok' => true];
            }

            return [200, ['data' => $results]];
        });
    }

    public function timesheets(Request $request): JsonResponse
    {
        $allowedEntities = $request->attributes->get('api_allowed_entity_ids');
        $perPage = $this->resolvePerPage($request);

        $query = DB::table('timesheets')
            ->join('employments', 'employments.id', '=', 'timesheets.employment_id')
            ->join('persons', 'persons.id', '=', 'employments.person_id')
            ->when(is_array($allowedEntities), fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntities))
            ->select(['timesheets.*', 'employments.employee_number', 'persons.first_name', 'persons.last_name'])
            ->orderByDesc('timesheets.id');

        return $this->paginatedResponse($request, $query->paginate($perPage));
    }

    public function createTimesheet(Request $request): JsonResponse
    {
        return $this->runIdempotent($request, function () use ($request): array {
            $validated = $request->validate([
                'employee_number' => ['required', 'string', 'max:80'],
                'period_start_date' => ['required', 'date'],
                'period_end_date' => ['required', 'date', 'after_or_equal:period_start_date'],
                'total_regular_hours' => ['required', 'numeric', 'min:0'],
                'total_overtime_hours' => ['nullable', 'numeric', 'min:0'],
            ]);

            $employment = $this->resolveScopedEmployment($request, $validated['employee_number']);
            if ($employment === null) {
                return [404, ['error' => 'not_found', 'message' => 'Employee not found or outside entity scope.']];
            }

            $uuid = (string) Str::uuid();
            DB::table('timesheets')->insert([
                'uuid' => $uuid,
                'employment_id' => $employment->id,
                'period_start_date' => $validated['period_start_date'],
                'period_end_date' => $validated['period_end_date'],
                'total_regular_hours' => $validated['total_regular_hours'],
                'total_overtime_hours' => $validated['total_overtime_hours'] ?? 0,
                'status' => 'submitted',
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]);

            return [201, ['message' => 'Timesheet submitted.', 'data' => ['uuid' => $uuid]]];
        });
    }

    public function overtimeRequests(Request $request): JsonResponse
    {
        $allowedEntities = $request->attributes->get('api_allowed_entity_ids');
        $perPage = $this->resolvePerPage($request);

        $query = DB::table('overtime_requests')
            ->join('employments', 'employments.id', '=', 'overtime_requests.employment_id')
            ->join('persons', 'persons.id', '=', 'employments.person_id')
            ->when(is_array($allowedEntities), fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntities))
            ->select(['overtime_requests.*', 'employments.employee_number', 'persons.first_name', 'persons.last_name'])
            ->orderByDesc('overtime_requests.id');

        return $this->paginatedResponse($request, $query->paginate($perPage));
    }

    public function createOvertimeRequest(Request $request): JsonResponse
    {
        return $this->runIdempotent($request, function () use ($request): array {
            $validated = $request->validate([
                'employee_number' => ['required', 'string', 'max:80'],
                'overtime_date' => ['required', 'date'],
                'requested_hours' => ['required', 'numeric', 'min:0.5', 'max:24'],
                'reason' => ['nullable', 'string', 'max:500'],
            ]);

            $employment = $this->resolveScopedEmployment($request, $validated['employee_number']);
            if ($employment === null) {
                return [404, ['error' => 'not_found', 'message' => 'Employee not found or outside entity scope.']];
            }

            $uuid = (string) Str::uuid();
            DB::table('overtime_requests')->insert([
                'uuid' => $uuid,
                'employment_id' => $employment->id,
                'overtime_date' => $validated['overtime_date'],
                'requested_hours' => $validated['requested_hours'],
                'reason' => $validated['reason'] ?? 'Overtime via API',
                'status' => 'pending',
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]);

            return [201, ['message' => 'Overtime request submitted.', 'data' => ['uuid' => $uuid]]];
        });
    }

    // --- LEAVE (READ, SUBMIT & APPROVE/REJECT) ---

    public function leaveBalances(Request $request): JsonResponse
    {
        $allowedEntities = $request->attributes->get('api_allowed_entity_ids');
        $perPage = $this->resolvePerPage($request);

        $query = DB::table('leave_entitlements')
            ->join('employments', 'employments.id', '=', 'leave_entitlements.employment_id')
            ->join('persons', 'persons.id', '=', 'employments.person_id')
            ->join('leave_types', 'leave_types.id', '=', 'leave_entitlements.leave_type_id')
            ->when(is_array($allowedEntities), fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntities))
            ->when($request->filled('employee_number'), fn ($q) => $q->where('employments.employee_number', (string) $request->query('employee_number')))
            ->when($request->filled('year'), fn ($q) => $q->where('leave_entitlements.leave_year', (int) $request->query('year')))
            ->select([
                'leave_entitlements.*',
                'employments.employee_number',
                'persons.first_name',
                'persons.last_name',
                'leave_types.code as leave_type_code',
                'leave_types.name as leave_type_name',
            ])
            ->orderByDesc('leave_entitlements.id');

        return $this->paginatedResponse($request, $query->paginate($perPage));
    }

    public function leaveRequests(Request $request): JsonResponse
    {
        $allowedEntities = $request->attributes->get('api_allowed_entity_ids');
        $perPage = $this->resolvePerPage($request);

        $query = DB::table('leave_requests')
            ->join('employments', 'employments.id', '=', 'leave_requests.employment_id')
            ->join('persons', 'persons.id', '=', 'employments.person_id')
            ->join('leave_types', 'leave_types.id', '=', 'leave_requests.leave_type_id')
            ->when(is_array($allowedEntities), fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntities))
            ->when($request->filled('status'), fn ($q) => $q->where('leave_requests.status', (string) $request->query('status')))
            ->select([
                'leave_requests.*',
                'employments.employee_number',
                'persons.first_name',
                'persons.last_name',
                'leave_types.code as leave_type_code',
                'leave_types.name as leave_type_name',
            ])
            ->orderByDesc('leave_requests.id');

        return $this->paginatedResponse($request, $query->paginate($perPage));
    }

    public function createLeaveRequest(Request $request): JsonResponse
    {
        return $this->runIdempotent($request, function () use ($request): array {
            $validated = $request->validate([
                'employee_number' => ['required', 'string', 'max:80'],
                'leave_type_code' => ['required', 'string', 'max:50'],
                'start_date' => ['required', 'date'],
                'end_date' => ['required', 'date', 'after_or_equal:start_date'],
                'day_portion' => ['nullable', 'in:full_day,first_half,second_half'],
                'reason' => ['nullable', 'string', 'max:500'],
            ]);

            $employment = $this->resolveScopedEmployment($request, $validated['employee_number']);
            if ($employment === null) {
                return [404, ['error' => 'not_found', 'message' => 'Employee not found or outside entity scope.']];
            }

            $leaveTypeId = DB::table('leave_types')
                ->whereRaw('LOWER(code) = ?', [strtolower($validated['leave_type_code'])])
                ->value('id');

            if ($leaveTypeId === null) {
                return [422, ['error' => 'invalid_leave_type', 'message' => 'Unknown leave_type_code.']];
            }

            $actorUserId = (int) (DB::table('users')->where('is_active', true)->value('id') ?? 1);
            $created = $this->leaveService->submitLeaveRequest($employment, [
                'leave_type_id' => (int) $leaveTypeId,
                'start_date' => $validated['start_date'],
                'end_date' => $validated['end_date'],
                'day_portion' => $validated['day_portion'] ?? 'full_day',
                'reason' => $validated['reason'] ?? 'Submitted via API',
            ], $actorUserId);

            return [201, ['message' => 'Leave request created.', 'data' => $created]];
        });
    }

    public function decideLeaveRequest(Request $request, string $uuid): JsonResponse
    {
        $allowedEntities = $request->attributes->get('api_allowed_entity_ids');
        $leaveRequest = LeaveRequest::with('employment')->where('uuid', $uuid)->first();

        if ($leaveRequest === null || ($leaveRequest->employment && is_array($allowedEntities) && ! in_array((int) $leaveRequest->employment->legal_entity_id, $allowedEntities, true))) {
            return response()->json(['error' => 'not_found', 'message' => 'Leave request not found or outside entity scope.'], 404);
        }

        $validated = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'comments' => ['nullable', 'string', 'max:500'],
        ]);

        $actorUserId = (int) (DB::table('users')->where('is_active', true)->value('id') ?? 1);
        $this->leaveService->decideLeaveRequest($leaveRequest, $validated['decision'], $actorUserId, $validated['comments'] ?? null);

        $this->webhooks->dispatch('leave.decided', [
            'uuid' => $leaveRequest->uuid,
            'decision' => $validated['decision'],
            'employee_number' => $leaveRequest->employment?->employee_number,
        ], $leaveRequest->employment ? (int) $leaveRequest->employment->legal_entity_id : null);

        return response()->json(['message' => "Leave request {$validated['decision']}.", 'data' => ['uuid' => $leaveRequest->uuid, 'status' => $validated['decision']]]);
    }

    // --- APPROVALS INBOX (MOBILE MANAGER APP) ---

    public function approvalsIndex(Request $request): JsonResponse
    {
        $allowedEntities = $request->attributes->get('api_allowed_entity_ids');
        $perPage = $this->resolvePerPage($request);

        $query = DB::table('workflow_instances')
            ->join('workflow_versions', 'workflow_versions.id', '=', 'workflow_instances.workflow_version_id')
            ->join('workflows', 'workflows.id', '=', 'workflow_versions.workflow_id')
            ->leftJoin('users as initiator', 'initiator.id', '=', 'workflow_instances.initiated_by_user_id')
            ->when(is_array($allowedEntities) && Schema::hasColumn('workflow_instances', 'legal_entity_id'), fn ($q) => $q->whereIn('workflow_instances.legal_entity_id', $allowedEntities))
            ->when($request->filled('status'), fn ($q) => $q->where('workflow_instances.status', (string) $request->query('status')))
            ->select([
                'workflow_instances.id',
                'workflow_instances.uuid',
                'workflow_instances.subject_type',
                'workflow_instances.subject_id',
                'workflow_instances.current_step_order',
                'workflow_instances.status',
                'workflow_instances.created_at',
                'workflows.name as workflow_name',
                'workflows.module',
                'initiator.name as initiator_name',
            ])
            ->orderByDesc('workflow_instances.id');

        return $this->paginatedResponse($request, $query->paginate($perPage));
    }

    public function actOnApproval(Request $request, string $uuid): JsonResponse
    {
        $instance = WorkflowInstance::where('uuid', $uuid)->first();
        if ($instance === null) {
            return response()->json(['error' => 'not_found', 'message' => 'Workflow instance not found.'], 404);
        }

        $validated = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'comments' => ['nullable', 'string', 'max:500'],
        ]);

        $actorUserId = (int) (DB::table('users')->where('is_active', true)->value('id') ?? 1);
        $this->workflowEngine->actOnStep($instance, $actorUserId, $validated['decision'], $validated['comments'] ?? null);

        return response()->json(['message' => "Approval step {$validated['decision']}.", 'data' => ['uuid' => $instance->uuid]]);
    }

    // --- PAYROLL (ERP / ACCOUNTING SYNC) ---

    public function payrollRuns(Request $request): JsonResponse
    {
        $allowedEntities = $request->attributes->get('api_allowed_entity_ids');
        $perPage = $this->resolvePerPage($request);

        $query = DB::table('payroll_runs')
            ->join('legal_entities', 'legal_entities.id', '=', 'payroll_runs.legal_entity_id')
            ->when(is_array($allowedEntities), fn ($q) => $q->whereIn('payroll_runs.legal_entity_id', $allowedEntities))
            ->when($request->filled('status'), fn ($q) => $q->where('payroll_runs.status', (string) $request->query('status')))
            ->select([
                'payroll_runs.*',
                'legal_entities.code as legal_entity_code',
                'legal_entities.legal_name as legal_entity_name',
            ])
            ->orderByDesc('payroll_runs.id');

        return $this->paginatedResponse($request, $query->paginate($perPage));
    }

    public function payrollRunPayslips(Request $request, string $uuid): JsonResponse
    {
        $allowedEntities = $request->attributes->get('api_allowed_entity_ids');
        $perPage = $this->resolvePerPage($request);

        $run = DB::table('payroll_runs')
            ->when(is_array($allowedEntities), fn ($q) => $q->whereIn('legal_entity_id', $allowedEntities))
            ->where('uuid', $uuid)
            ->first();

        if ($run === null) {
            return response()->json(['error' => 'not_found', 'message' => 'Payroll run not found or outside entity scope.'], 404);
        }

        $query = DB::table('payslips')
            ->join('employments', 'employments.id', '=', 'payslips.employment_id')
            ->join('persons', 'persons.id', '=', 'employments.person_id')
            ->where('payslips.payroll_run_id', $run->id)
            ->select([
                'payslips.*',
                'employments.employee_number',
                'persons.first_name',
                'persons.last_name',
                'persons.work_email',
            ])
            ->orderBy('payslips.id');

        return $this->paginatedResponse($request, $query->paginate($perPage));
    }

    // --- EXPENSES (READ, SUBMIT & APPROVE) ---

    public function expenseClaims(Request $request): JsonResponse
    {
        $allowedEntities = $request->attributes->get('api_allowed_entity_ids');
        $perPage = $this->resolvePerPage($request);

        $query = DB::table('expense_claims')
            ->join('employments', 'employments.id', '=', 'expense_claims.employment_id')
            ->join('persons', 'persons.id', '=', 'employments.person_id')
            ->when(is_array($allowedEntities), fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntities))
            ->when($request->filled('status'), fn ($q) => $q->where('expense_claims.status', (string) $request->query('status')))
            ->select([
                'expense_claims.*',
                'employments.employee_number',
                'persons.first_name',
                'persons.last_name',
            ])
            ->orderByDesc('expense_claims.id');

        return $this->paginatedResponse($request, $query->paginate($perPage));
    }

    public function createExpenseClaim(Request $request): JsonResponse
    {
        return $this->runIdempotent($request, function () use ($request): array {
            $validated = $request->validate([
                'employee_number' => ['required', 'string', 'max:80'],
                'title' => ['required', 'string', 'max:180'],
                'amount' => ['required', 'numeric', 'min:0.01'],
                'expense_date' => ['nullable', 'date'],
                'description' => ['nullable', 'string', 'max:1000'],
            ]);

            $employment = $this->resolveScopedEmployment($request, $validated['employee_number']);
            if ($employment === null) {
                return [404, ['error' => 'not_found', 'message' => 'Employee not found or outside entity scope.']];
            }

            /** @var LegalEntity $entity */
            $entity = LegalEntity::findOrFail($employment->legal_entity_id);
            $categoryId = (int) (DB::table('expense_categories')->where('is_active', true)->value('id') ?? 1);
            $actorUserId = (int) (DB::table('users')->where('is_active', true)->value('id') ?? 1);

            $claim = $this->expenseService->submitClaim(
                $employment,
                $entity->base_currency_id,
                $validated['title'],
                [[
                    'expense_category_id' => $categoryId,
                    'expense_date' => $validated['expense_date'] ?? now('UTC')->toDateString(),
                    'description' => $validated['description'] ?? $validated['title'],
                    'claimed_amount' => $validated['amount'],
                ]],
                $actorUserId
            );

            $this->webhooks->dispatch('expense.submitted', [
                'id' => $claim->id,
                'uuid' => $claim->uuid,
                'claim_number' => $claim->claim_number,
                'employee_number' => $employment->employee_number,
                'amount' => $claim->total_claimed_amount,
            ], (int) $employment->legal_entity_id);

            return [201, ['message' => 'Expense claim submitted.', 'data' => ['id' => $claim->id, 'uuid' => $claim->uuid, 'claim_number' => $claim->claim_number]]];
        });
    }

    public function decideExpenseClaim(Request $request, string $uuid): JsonResponse
    {
        $allowedEntities = $request->attributes->get('api_allowed_entity_ids');
        $claim = ExpenseClaim::with('employment')->where('uuid', $uuid)->first();

        if ($claim === null || ($claim->employment && is_array($allowedEntities) && ! in_array((int) $claim->employment->legal_entity_id, $allowedEntities, true))) {
            return response()->json(['error' => 'not_found', 'message' => 'Expense claim not found or outside entity scope.'], 404);
        }

        $validated = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
        ]);

        $actorUserId = (int) (DB::table('users')->where('is_active', true)->value('id') ?? 1);
        if ($validated['decision'] === 'approved') {
            $this->expenseService->approveAndQueueReimbursement($claim, $actorUserId, 'with_payroll');
        } else {
            $claim->update(['status' => 'rejected']);
        }

        $this->webhooks->dispatch('expense.decided', [
            'uuid' => $claim->uuid,
            'claim_number' => $claim->claim_number,
            'decision' => $validated['decision'],
        ], $claim->employment ? (int) $claim->employment->legal_entity_id : null);

        return response()->json(['message' => "Expense claim {$validated['decision']}.", 'data' => ['uuid' => $claim->uuid, 'status' => $validated['decision']]]);
    }

    // --- RECRUITMENT & OFFBOARDING (CAREERS PORTAL & INVENTORY/IT CLEARANCE) ---

    public function recruitmentOpenings(Request $request): JsonResponse
    {
        $allowedEntities = $request->attributes->get('api_allowed_entity_ids');
        $perPage = $this->resolvePerPage($request);

        $query = DB::table('job_openings')
            ->join('job_requisitions', 'job_requisitions.id', '=', 'job_openings.job_requisition_id')
            ->join('legal_entities', 'legal_entities.id', '=', 'job_requisitions.legal_entity_id')
            ->when(is_array($allowedEntities), fn ($q) => $q->whereIn('job_requisitions.legal_entity_id', $allowedEntities))
            ->select(['job_openings.*', 'job_requisitions.requisition_code', 'legal_entities.code as legal_entity_code'])
            ->orderByDesc('job_openings.id');

        return $this->paginatedResponse($request, $query->paginate($perPage));
    }

    public function submitRecruitmentApplication(Request $request): JsonResponse
    {
        return $this->runIdempotent($request, function () use ($request): array {
            $validated = $request->validate([
                'job_opening_id' => ['required', 'integer', 'exists:job_openings,id'],
                'first_name' => ['required', 'string', 'max:100'],
                'last_name' => ['nullable', 'string', 'max:100'],
                'primary_email' => ['required', 'email', 'max:191'],
                'source' => ['nullable', 'string', 'max:80'],
            ]);

            $opening = JobOpening::findOrFail((int) $validated['job_opening_id']);
            $application = $this->recruitmentService->submitApplication($opening, $validated);

            return [201, ['message' => 'Candidate application submitted.', 'data' => ['id' => $application->id, 'uuid' => $application->uuid]]];
        });
    }

    public function offboardings(Request $request): JsonResponse
    {
        $allowedEntities = $request->attributes->get('api_allowed_entity_ids');
        $perPage = $this->resolvePerPage($request);

        $query = DB::table('employee_offboarding')
            ->join('employments', 'employments.id', '=', 'employee_offboarding.employment_id')
            ->join('persons', 'persons.id', '=', 'employments.person_id')
            ->when(is_array($allowedEntities), fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntities))
            ->select([
                'employee_offboarding.*',
                'employments.employee_number',
                'persons.first_name',
                'persons.last_name',
            ])
            ->orderByDesc('employee_offboarding.id');

        return $this->paginatedResponse($request, $query->paginate($perPage));
    }

    // --- PERFORMANCE, CERTIFICATIONS & BI ANALYTICS REPORTS ---

    public function talentGoals(Request $request): JsonResponse
    {
        $allowedEntities = $request->attributes->get('api_allowed_entity_ids');
        $perPage = $this->resolvePerPage($request);

        $query = DB::table('performance_goals')
            ->join('employments', 'employments.id', '=', 'performance_goals.employment_id')
            ->join('persons', 'persons.id', '=', 'employments.person_id')
            ->when(is_array($allowedEntities), fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntities))
            ->select(['performance_goals.*', 'employments.employee_number', 'persons.first_name', 'persons.last_name'])
            ->orderByDesc('performance_goals.id');

        return $this->paginatedResponse($request, $query->paginate($perPage));
    }

    public function certifications(Request $request): JsonResponse
    {
        $allowedEntities = $request->attributes->get('api_allowed_entity_ids');
        $perPage = $this->resolvePerPage($request);

        $query = DB::table('employee_certifications')
            ->join('employments', 'employments.id', '=', 'employee_certifications.employment_id')
            ->join('persons', 'persons.id', '=', 'employments.person_id')
            ->when(is_array($allowedEntities), fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntities))
            ->select(['employee_certifications.*', 'employments.employee_number', 'persons.first_name', 'persons.last_name'])
            ->orderByDesc('employee_certifications.id');

        return $this->paginatedResponse($request, $query->paginate($perPage));
    }

    public function headcountReport(Request $request): JsonResponse
    {
        $allowedEntities = $request->attributes->get('api_allowed_entity_ids');

        $rows = DB::table('employments')
            ->join('legal_entities', 'legal_entities.id', '=', 'employments.legal_entity_id')
            ->join('employment_statuses', 'employment_statuses.id', '=', 'employments.employment_status_id')
            ->whereNull('employments.deleted_at')
            ->when(is_array($allowedEntities), fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntities))
            ->groupBy('legal_entities.code', 'legal_entities.legal_name', 'employment_statuses.code')
            ->select([
                'legal_entities.code as legal_entity_code',
                'legal_entities.legal_name',
                'employment_statuses.code as status',
                DB::raw('COUNT(*) as headcount'),
            ])
            ->get();

        return response()->json([
            'data' => $rows,
            'meta' => [
                'entity_scope' => $allowedEntities === null ? 'all_entities' : $allowedEntities,
                'server_time_utc' => now('UTC')->toIso8601String(),
            ],
        ]);
    }

    public function payrollSummaryReport(Request $request): JsonResponse
    {
        $allowedEntities = $request->attributes->get('api_allowed_entity_ids');

        $rows = DB::table('payroll_runs')
            ->join('legal_entities', 'legal_entities.id', '=', 'payroll_runs.legal_entity_id')
            ->when(is_array($allowedEntities), fn ($q) => $q->whereIn('payroll_runs.legal_entity_id', $allowedEntities))
            ->groupBy('legal_entities.code', 'payroll_runs.status')
            ->select([
                'legal_entities.code as legal_entity_code',
                'payroll_runs.status',
                DB::raw('COUNT(*) as run_count'),
            ])
            ->get();

        return response()->json([
            'data' => $rows,
            'meta' => [
                'entity_scope' => $allowedEntities === null ? 'all_entities' : $allowedEntities,
                'server_time_utc' => now('UTC')->toIso8601String(),
            ],
        ]);
    }

    // --- HELPERS ---

    private function resolvePerPage(Request $request): int
    {
        $requested = $request->query('per_page');
        if ($requested !== null && is_numeric($requested)) {
            return max(1, min(100, (int) $requested));
        }

        return $this->settingsService->perPage();
    }

    private function resolveScopedEmployment(Request $request, string $employeeNumber): ?Employment
    {
        $allowedEntities = $request->attributes->get('api_allowed_entity_ids');

        return Employment::where('employee_number', $employeeNumber)
            ->when(is_array($allowedEntities), fn ($q) => $q->whereIn('legal_entity_id', $allowedEntities))
            ->first();
    }

    /**
     * @param  \Illuminate\Contracts\Pagination\LengthAwarePaginator<int, mixed>  $paginator
     */
    private function paginatedResponse(Request $request, $paginator): JsonResponse
    {
        $allowedEntities = $request->attributes->get('api_allowed_entity_ids');

        return response()->json([
            'data' => $paginator->items(),
            'meta' => [
                'pagination' => [
                    'current_page' => $paginator->currentPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                    'last_page' => $paginator->lastPage(),
                    'from' => $paginator->firstItem(),
                    'to' => $paginator->lastItem(),
                ],
                'entity_scope' => $allowedEntities === null ? 'all_entities' : $allowedEntities,
                'server_time_utc' => now('UTC')->toIso8601String(),
            ],
        ]);
    }

    /**
     * @param  callable(): array{0: int, 1: array<string, mixed>}  $handler
     */
    private function runIdempotent(Request $request, callable $handler): JsonResponse
    {
        $key = trim((string) $request->header('Idempotency-Key', ''));
        $clientId = (int) $request->attributes->get('api_client_id', 0);

        if ($key !== '' && $clientId > 0 && Schema::hasTable('api_idempotency_keys')) {
            $requestHash = hash('sha256', $request->method().'|'.$request->path().'|'.$request->getContent());
            $existing = DB::table('api_idempotency_keys')
                ->where('api_client_id', $clientId)
                ->where('idempotency_key', $key)
                ->first();

            if ($existing !== null) {
                if (! hash_equals((string) $existing->request_hash, $requestHash)) {
                    return response()->json([
                        'error' => 'idempotency_conflict',
                        'message' => 'Idempotency-Key was already used with a different request payload.',
                    ], 409);
                }

                $decoded = json_decode((string) $existing->response_body, true);

                return response()->json(is_array($decoded) ? $decoded : [], (int) $existing->response_status)
                    ->header('X-Idempotent-Replay', 'true');
            }

            [$status, $payload] = $handler();
            $encoded = (string) json_encode($payload);

            DB::table('api_idempotency_keys')->insert([
                'api_client_id' => $clientId,
                'idempotency_key' => $key,
                'request_hash' => $requestHash,
                'response_status' => $status,
                'response_body' => $encoded,
                'created_at' => now('UTC'),
                'expires_at' => now('UTC')->addHours(24),
            ]);

            return response()->json($payload, $status);
        }

        [$status, $payload] = $handler();

        return response()->json($payload, $status);
    }
}
