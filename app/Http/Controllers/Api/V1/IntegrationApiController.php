<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domains\Administration\Services\SystemSettingsService;
use App\Domains\Attendance\Services\AttendanceManagementService;
use App\Domains\EmployeeCore\Models\Employment;
use App\Domains\Leave\Services\LeaveManagementService;
use App\Http\Controllers\Controller;
use App\Services\IntegrationWebhookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class IntegrationApiController extends Controller
{
    public function __construct(
        private readonly SystemSettingsService $settingsService,
        private readonly AttendanceManagementService $attendanceService,
        private readonly LeaveManagementService $leaveService,
        private readonly IntegrationWebhookService $webhooks,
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

    public function employees(Request $request): JsonResponse
    {
        $allowedEntities = $request->attributes->get('api_allowed_entity_ids');
        $perPage = $this->resolvePerPage($request);
        $search = trim((string) $request->query('search', ''));

        $query = DB::table('employments')
            ->join('persons', 'persons.id', '=', 'employments.person_id')
            ->join('legal_entities', 'legal_entities.id', '=', 'employments.legal_entity_id')
            ->leftJoin('branches', 'branches.id', '=', 'employments.branch_id')
            ->leftJoin('departments', 'departments.id', '=', 'employments.department_id')
            ->leftJoin('job_positions', 'job_positions.id', '=', 'employments.job_position_id')
            ->when(Schema::hasColumn('employments', 'deleted_at'), fn ($q) => $q->whereNull('employments.deleted_at'))
            ->when(is_array($allowedEntities), fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntities))
            ->when($request->filled('entity_id'), fn ($q) => $q->where('employments.legal_entity_id', (int) $request->query('entity_id')))
            ->when($request->filled('branch_id'), fn ($q) => $q->where('employments.branch_id', (int) $request->query('branch_id')))
            ->when($request->filled('status'), fn ($q) => $q->where('employments.status', (string) $request->query('status')))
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
                'employments.status',
                'employments.hire_date',
                'employments.work_timezone',
                'employments.legal_entity_id',
                'legal_entities.code as legal_entity_code',
                'employments.branch_id',
                'branches.code as branch_code',
                'branches.name as branch_name',
                'employments.department_id',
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
            ->leftJoin('branches', 'branches.id', '=', 'employments.branch_id')
            ->leftJoin('departments', 'departments.id', '=', 'employments.department_id')
            ->leftJoin('job_positions', 'job_positions.id', '=', 'employments.job_position_id')
            ->when(Schema::hasColumn('employments', 'deleted_at'), fn ($q) => $q->whereNull('employments.deleted_at'))
            ->when(is_array($allowedEntities), fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntities))
            ->where('employments.uuid', $uuid)
            ->select([
                'employments.*',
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
                ? \Carbon\CarbonImmutable::parse((string) $validated['occurred_at_utc'], 'UTC')->toDateTimeString()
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
                    ? \Carbon\CarbonImmutable::parse((string) $item['occurred_at_utc'], 'UTC')->toDateTimeString()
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
                'currency_code' => ['nullable', 'string', 'max:10'],
                'expense_date' => ['nullable', 'date'],
                'notes' => ['nullable', 'string', 'max:1000'],
            ]);

            $employment = $this->resolveScopedEmployment($request, $validated['employee_number']);
            if ($employment === null) {
                return [404, ['error' => 'not_found', 'message' => 'Employee not found or outside entity scope.']];
            }

            $uuid = (string) Str::uuid();
            $seq = ((int) DB::table('expense_claims')->max('id')) + 1;
            $claimNumber = $this->settingsService->formatDocumentNumber('EXP', $seq);

            $payload = [
                'uuid' => $uuid,
                'employment_id' => $employment->id,
                'claim_number' => $claimNumber,
                'title' => $validated['title'],
                'total_claimed_amount' => round((float) $validated['amount'], 2),
                'currency_code' => strtoupper((string) ($validated['currency_code'] ?? 'USD')),
                'expense_date' => $validated['expense_date'] ?? now('UTC')->toDateString(),
                'notes' => $validated['notes'] ?? '',
                'status' => 'submitted',
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ];

            $columns = Schema::getColumnListing('expense_claims');
            $filtered = array_intersect_key($payload, array_flip($columns));
            $id = DB::table('expense_claims')->insertGetId($filtered);

            $this->webhooks->dispatch('expense.submitted', [
                'id' => $id,
                'uuid' => $uuid,
                'claim_number' => $claimNumber,
                'employee_number' => $employment->employee_number,
                'amount' => $payload['total_claimed_amount'],
                'currency_code' => $payload['currency_code'],
            ], (int) $employment->legal_entity_id);

            return [201, ['message' => 'Expense claim submitted.', 'data' => ['id' => $id, 'uuid' => $uuid, 'claim_number' => $claimNumber]]];
        });
    }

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
     * @param  \Illuminate\Contracts\Pagination\LengthAwarePaginator  $paginator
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
