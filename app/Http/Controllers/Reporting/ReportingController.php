<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reporting;

use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Administration\Services\SystemSettingsService;
use App\Domains\Identity\Models\User;
use App\Domains\Reporting\Services\ReportingService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportingController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
        private readonly ReportingService $reportingService,
        private readonly SystemSettingsService $settingsService,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'reports.view');

        $isManagerOnly = $this->scopeService->isManagerOnly($user);
        $managedIds = $isManagerOnly ? $this->scopeService->managedEmploymentIds($user) : [];
        $allowedEntityIds = $isManagerOnly ? null : $this->scopeService->allowedLegalEntityIds($user);

        $dataset = (string) $request->query('dataset', 'employees');
        if (! array_key_exists($dataset, ReportingService::DATASETS)) {
            $dataset = 'employees';
        }

        $filterEntityId = $request->query('legal_entity_id') ? (int) $request->query('legal_entity_id') : null;
        $branchFilter = (string) $request->query('branch', '');
        $deptFilter = (string) $request->query('department', '');
        $statusFilter = (string) $request->query('status', '');
        $dateFrom = (string) $request->query('date_from', '');
        $dateTo = (string) $request->query('date_to', '');
        $search = (string) $request->query('search', '');
        $colsParam = (string) $request->query('columns', '');
        $selectedColumns = $colsParam !== '' ? array_values(array_filter(explode(',', $colsParam))) : null;

        $granularFilters = [
            'branch' => $branchFilter,
            'department' => $deptFilter,
            'status' => $statusFilter,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
        ];

        $allUnfiltered = $this->reportingService->runDataset($user, $dataset, $filterEntityId, '', null);
        $defaultDatasetColumns = [
            'employees' => ['employee_number', 'first_name', 'last_name', 'gender', 'legal_entity', 'country', 'branch', 'department', 'status', 'hire_date', 'work_timezone'],
            'payroll_summary' => ['run_number', 'legal_entity', 'period', 'currency', 'total_gross_amount', 'total_deductions_amount', 'total_net_amount', 'total_employer_cost_amount', 'status'],
            'leave_balances' => ['employee_number', 'first_name', 'last_name', 'legal_entity', 'leave_type', 'leave_year', 'entitled_days', 'carried_forward_days', 'used_days', 'available_balance_days'],
            'absences' => ['employee_number', 'first_name', 'last_name', 'legal_entity', 'leave_type', 'start_date', 'end_date', 'total_days', 'status'],
            'attendance' => ['employee_number', 'first_name', 'last_name', 'legal_entity', 'work_date', 'status', 'worked_minutes', 'late_minutes', 'overtime_minutes'],
            'recruitment' => ['legal_entity', 'opening', 'first_name', 'last_name', 'primary_email', 'stage', 'status'],
            'performance' => ['employee_number', 'first_name', 'last_name', 'legal_entity', 'cycle', 'self_rating', 'manager_rating', 'final_rating', 'status'],
            'training' => ['employee_number', 'first_name', 'last_name', 'legal_entity', 'certification_name', 'issuing_authority', 'issued_date', 'expiry_date'],
            'expenses' => ['claim_number', 'employee_number', 'first_name', 'legal_entity', 'title', 'currency', 'total_claimed_amount', 'total_approved_amount', 'status'],
            'documents_expiry' => ['employee_number', 'first_name', 'last_name', 'legal_entity', 'document_type', 'title', 'expiry_date'],
        ];
        $availableColumns = $allUnfiltered !== []
            ? array_keys($allUnfiltered[0])
            : ($defaultDatasetColumns[$dataset] ?? ['id', 'code', 'name', 'status']);

        $filteredRows = $this->reportingService->runDataset($user, $dataset, $filterEntityId, $search, $selectedColumns, $granularFilters);

        $requestedPerPage = (int) $request->query('per_page', $this->settingsService->perPage());
        $perPage = max(5, min(100, $requestedPerPage));
        $page = max(1, (int) $request->query('page', 1));
        $total = count($filteredRows);
        $slice = array_slice($filteredRows, ($page - 1) * $perPage, $perPage);
        $paginator = new LengthAwarePaginator($slice, $total, $perPage, $page, [
            'path' => $request->url(),
            'query' => $request->query(),
        ]);

        $headcountByCountry = DB::table('employments')
            ->join('legal_entities', 'legal_entities.id', '=', 'employments.legal_entity_id')
            ->join('countries', 'countries.id', '=', 'legal_entities.country_id')
            ->when($isManagerOnly, fn ($q) => $q->whereIn('employments.id', $managedIds !== [] ? $managedIds : [0]))
            ->when(! $isManagerOnly && $allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
            ->whereNull('employments.deleted_at')
            ->select(['countries.name as country_name', 'legal_entities.code as entity_code', 'legal_entities.legal_name', DB::raw('COUNT(employments.id) as headcount')])
            ->groupBy('countries.name', 'legal_entities.code', 'legal_entities.legal_name')
            ->get();

        $departmentBreakdown = DB::table('employee_assignments')
            ->join('departments', 'departments.id', '=', 'employee_assignments.department_id')
            ->join('employments', 'employments.id', '=', 'employee_assignments.employment_id')
            ->when($isManagerOnly, fn ($q) => $q->whereIn('employments.id', $managedIds !== [] ? $managedIds : [0]))
            ->when(! $isManagerOnly && $allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
            ->where('employee_assignments.is_primary', true)
            ->whereNull('employee_assignments.effective_to')
            ->select(['departments.code as department_code', 'departments.name as department_name', DB::raw('COUNT(employee_assignments.id) as staff_count')])
            ->groupBy('departments.code', 'departments.name')
            ->get();

        $demographics = DB::table('persons')
            ->join('employments', 'employments.person_id', '=', 'persons.id')
            ->when($isManagerOnly, fn ($q) => $q->whereIn('employments.id', $managedIds !== [] ? $managedIds : [0]))
            ->when(! $isManagerOnly && $allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
            ->select([DB::raw("COALESCE(persons.gender_code, 'unspecified') as gender"), DB::raw('COUNT(persons.id) as total')])
            ->groupBy('persons.gender_code')
            ->get();

        $recruitmentAnalytics = DB::table('applications')
            ->join('application_stages', 'application_stages.id', '=', 'applications.current_stage_id')
            ->select(['application_stages.name as stage_name', DB::raw('COUNT(applications.id) as candidate_count')])
            ->groupBy('application_stages.name')
            ->get();

        $activeCount = DB::table('employments')
            ->join('employment_statuses', 'employment_statuses.id', '=', 'employments.employment_status_id')
            ->when($isManagerOnly, fn ($q) => $q->whereIn('employments.id', $managedIds !== [] ? $managedIds : [0]))
            ->when(! $isManagerOnly && $allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
            ->where('employment_statuses.code', 'active')
            ->count();

        $probationCount = DB::table('employments')
            ->join('employment_statuses', 'employment_statuses.id', '=', 'employments.employment_status_id')
            ->when($isManagerOnly, fn ($q) => $q->whereIn('employments.id', $managedIds !== [] ? $managedIds : [0]))
            ->when(! $isManagerOnly && $allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
            ->where('employment_statuses.code', 'probation')
            ->count();

        $separatedCount = DB::table('employments')
            ->join('employment_statuses', 'employment_statuses.id', '=', 'employments.employment_status_id')
            ->when($isManagerOnly, fn ($q) => $q->whereIn('employments.id', $managedIds !== [] ? $managedIds : [0]))
            ->when(! $isManagerOnly && $allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
            ->whereIn('employment_statuses.code', ['terminated', 'resigned'])
            ->count();

        $monthlyPayrollTotal = (float) DB::table('employee_compensations')
            ->join('employments', 'employments.id', '=', 'employee_compensations.employment_id')
            ->when($isManagerOnly, fn ($q) => $q->whereIn('employments.id', $managedIds !== [] ? $managedIds : [0]))
            ->when(! $isManagerOnly && $allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
            ->where('employee_compensations.status', 'active')
            ->sum('employee_compensations.gross_salary_amount');

        $savedReports = DB::table('saved_reports')
            ->where(function ($q) use ($user, $allowedEntityIds): void {
                $q->where('created_by_user_id', $user->id)
                    ->orWhere(function ($shared) use ($allowedEntityIds): void {
                        $shared->where('is_shared', true);
                        if ($allowedEntityIds !== null) {
                            $shared->where(function ($entityScope) use ($allowedEntityIds): void {
                                $entityScope->whereNull('legal_entity_id')
                                    ->orWhereIn('legal_entity_id', $allowedEntityIds);
                            });
                        }
                    });
            })
            ->orderByDesc('id')
            ->get();

        $cfg = $this->settingsService->allSettings();

        return Inertia::render('Reporting/Index', [
            'activeDataset' => $dataset,
            'datasetsMap' => ReportingService::DATASETS,
            'availableColumns' => $availableColumns,
            'selectedColumns' => $selectedColumns ?? $availableColumns,
            'perPage' => $perPage,
            'baseCurrency' => (string) ($cfg['base_reporting_currency'] ?? 'USD'),
            'compensationNote' => $monthlyPayrollTotal <= 0 ? 'Unconverted / pending compensation records' : 'Active compensation sum (pre-FX)',
            'filters' => [
                'legal_entity_id' => $filterEntityId ?? '',
                'branch' => $branchFilter,
                'department' => $deptFilter,
                'status' => $statusFilter,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'search' => $search,
            ],
            'legalEntities' => DB::table('legal_entities')
                ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('id', $allowedEntityIds))
                ->select(['id', 'code', 'legal_name'])
                ->get(),
            'branches' => DB::table('branches')
                ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('legal_entity_id', $allowedEntityIds))
                ->whereNull('deleted_at')
                ->select(['id', 'code', 'name'])
                ->get(),
            'departments' => DB::table('departments')
                ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('legal_entity_id', $allowedEntityIds))
                ->whereNull('deleted_at')
                ->select(['id', 'code', 'name'])
                ->get(),
            'paginatedRows' => $paginator,
            'savedReports' => $savedReports,
            'headcountByCountry' => $headcountByCountry,
            'departmentBreakdown' => $departmentBreakdown,
            'demographics' => $demographics,
            'recruitmentAnalytics' => $recruitmentAnalytics,
            'kpis' => [
                'total_workforce' => $activeCount + $probationCount + $separatedCount,
                'active_count' => $activeCount,
                'probation_count' => $probationCount,
                'separated_count' => $separatedCount,
                'monthly_payroll_total' => number_format($monthlyPayrollTotal, 2),
            ],
        ]);
    }

    public function export(Request $request, string $dataset): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'reports.view');

        $filterEntityId = $request->query('legal_entity_id') ? (int) $request->query('legal_entity_id') : null;
        $search = (string) $request->query('search', '');
        $colsParam = (string) $request->query('columns', '');
        $selectedColumns = $colsParam !== '' ? array_values(array_filter(explode(',', $colsParam))) : null;
        $filters = [
            'branch' => (string) $request->query('branch', ''),
            'department' => (string) $request->query('department', ''),
            'status' => (string) $request->query('status', ''),
            'date_from' => (string) $request->query('date_from', ''),
            'date_to' => (string) $request->query('date_to', ''),
        ];

        return $this->reportingService->exportCsv($user, $dataset, $filterEntityId, $search, $selectedColumns, $filters);
    }

    public function exportExcel(Request $request, string $dataset): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'reports.view');

        $filterEntityId = $request->query('legal_entity_id') ? (int) $request->query('legal_entity_id') : null;
        $search = (string) $request->query('search', '');
        $colsParam = (string) $request->query('columns', '');
        $selectedColumns = $colsParam !== '' ? array_values(array_filter(explode(',', $colsParam))) : null;
        $filters = [
            'branch' => (string) $request->query('branch', ''),
            'department' => (string) $request->query('department', ''),
            'status' => (string) $request->query('status', ''),
            'date_from' => (string) $request->query('date_from', ''),
            'date_to' => (string) $request->query('date_to', ''),
        ];

        return $this->reportingService->exportExcel($user, $dataset, $filterEntityId, $search, $selectedColumns, $filters);
    }

    public function storeTemplate(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'reports.view');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'base_dataset' => ['required', 'string'],
            'selected_columns' => ['nullable', 'array'],
            'legal_entity_id' => ['nullable', 'integer'],
            'filters' => ['nullable', 'array'],
            'sorting' => ['nullable', 'array'],
        ]);

        $legalEntityId = isset($validated['legal_entity_id']) ? (int) $validated['legal_entity_id'] : null;
        if ($legalEntityId !== null && $legalEntityId > 0) {
            $this->scopeService->authorizeLegalEntity($user, $legalEntityId, 'report_template_save');
        }

        $this->reportingService->saveReportTemplate(
            $user,
            $validated['name'],
            $validated['base_dataset'],
            $validated['selected_columns'] ?? ['*'],
            $legalEntityId > 0 ? $legalEntityId : null,
            $validated['filters'] ?? [],
            $validated['sorting'] ?? [],
        );

        return redirect()->back()->with('success', 'Custom report definition saved.');
    }

    public function deleteTemplate(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'reports.view');

        $template = DB::table('saved_reports')->where('id', $id)->first();
        if ($template === null) {
            return redirect()->back()->with('error', 'Saved report template not found.');
        }

        $isOwner = (int) $template->created_by_user_id === (int) $user->id;
        $hasGlobal = $this->scopeService->hasGlobalScope($user);
        $entityAllowed = $template->legal_entity_id === null
            || $this->scopeService->canAccessLegalEntity($user, (int) $template->legal_entity_id);

        if (! $isOwner && ! ($hasGlobal && $entityAllowed)) {
            abort(403, 'You are not authorized to delete this saved report template.');
        }

        DB::table('saved_reports')->where('id', $id)->delete();

        return redirect()->back()->with('success', 'Saved report template deleted.');
    }
}
