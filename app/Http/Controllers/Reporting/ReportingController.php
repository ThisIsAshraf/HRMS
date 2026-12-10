<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reporting;

use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Identity\Models\User;
use App\Domains\Reporting\Services\ReportingService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportingController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
        private readonly ReportingService $reportingService,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'reports.view');

        $allowedEntityIds = $this->scopeService->allowedLegalEntityIds($user);

        $dataset = (string) $request->query('dataset', 'employees');
        if (! in_array($dataset, ['employees', 'payroll_summary', 'leave_balances', 'documents_expiry'], true)) {
            $dataset = 'employees';
        }

        $headcountByCountry = DB::table('employments')
            ->join('legal_entities', 'legal_entities.id', '=', 'employments.legal_entity_id')
            ->join('countries', 'countries.id', '=', 'legal_entities.country_id')
            ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
            ->whereNull('employments.deleted_at')
            ->select([
                'countries.name as country_name',
                'legal_entities.code as entity_code',
                DB::raw('COUNT(employments.id) as headcount'),
            ])
            ->groupBy('countries.name', 'legal_entities.code')
            ->get();

        $departmentBreakdown = DB::table('employee_assignments')
            ->join('departments', 'departments.id', '=', 'employee_assignments.department_id')
            ->join('employments', 'employments.id', '=', 'employee_assignments.employment_id')
            ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
            ->where('employee_assignments.is_primary', true)
            ->whereNull('employee_assignments.effective_to')
            ->select([
                'departments.name as department_name',
                DB::raw('COUNT(employee_assignments.id) as staff_count'),
            ])
            ->groupBy('departments.name')
            ->get();

        $demographics = DB::table('persons')
            ->join('employments', 'employments.person_id', '=', 'persons.id')
            ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
            ->select([
                DB::raw("COALESCE(persons.gender_code, 'unspecified') as gender"),
                DB::raw('COUNT(persons.id) as total'),
            ])
            ->groupBy('persons.gender_code')
            ->get();

        $recruitmentAnalytics = DB::table('applications')
            ->join('application_stages', 'application_stages.id', '=', 'applications.current_stage_id')
            ->select([
                'application_stages.name as stage_name',
                DB::raw('COUNT(applications.id) as candidate_count'),
            ])
            ->groupBy('application_stages.name')
            ->get();

        $turnoverSummary = [
            'active_count' => DB::table('employments')
                ->join('employment_statuses', 'employment_statuses.id', '=', 'employments.employment_status_id')
                ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
                ->whereIn('employment_statuses.code', ['active', 'probation'])
                ->count(),
            'separated_count' => DB::table('employments')
                ->join('employment_statuses', 'employment_statuses.id', '=', 'employments.employment_status_id')
                ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
                ->whereIn('employment_statuses.code', ['terminated', 'resigned'])
                ->count(),
        ];

        return Inertia::render('Reporting/Index', [
            'activeDataset' => $dataset,
            'rows' => $this->reportingService->runDataset($user, $dataset),
            'savedReports' => DB::table('saved_reports')->orderByDesc('id')->get(),
            'headcountByCountry' => $headcountByCountry,
            'departmentBreakdown' => $departmentBreakdown,
            'demographics' => $demographics,
            'recruitmentAnalytics' => $recruitmentAnalytics,
            'turnoverSummary' => $turnoverSummary,
        ]);
    }

    public function export(Request $request, string $dataset): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'reports.view');

        return $this->reportingService->exportCsv($user, $dataset);
    }

    public function storeTemplate(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'reports.view');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'base_dataset' => ['required', 'in:employees,payroll_summary,leave_balances,documents_expiry'],
        ]);

        $this->reportingService->saveReportTemplate($user, $validated['name'], $validated['base_dataset'], ['*']);

        return redirect()->back()->with('success', 'Custom report definition saved.');
    }
}
