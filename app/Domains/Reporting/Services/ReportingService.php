<?php

declare(strict_types=1);

namespace App\Domains\Reporting\Services;

use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Administration\Services\SecurityAuditService;
use App\Domains\Administration\Services\SystemSettingsService;
use App\Domains\Identity\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportingService
{
    public const DATASETS = [
        'employees' => 'Employee Master & Demographics',
        'tenure_milestones' => 'Tenure, Anniversaries & Project Duration',
        'profile_completeness' => 'HR Profile Completeness & Data Audit',
        'span_of_control' => 'Manager Span of Control & Hierarchy',
        'attrition_retention' => 'Attrition, Separations & Rehire Eligibility',
        'compensation_progression' => 'Initial vs. Current Salary & Promotion Growth',
        'promotion_raise_events' => 'Promotions (With / Without Raise) & Salary Revision Ledger',
        'payroll_summary' => 'Payroll & Statutory Expenses',
        'leave_balances' => 'Leave Balances & Entitlements',
        'absences' => 'Leave & Absence History',
        'attendance' => 'Attendance, Late & Overtime',
        'recruitment' => 'Recruitment Pipeline & Offers',
        'performance' => 'Performance Appraisals & PIPs',
        'training' => 'Training & Certifications',
        'expenses' => 'Expenses & Reimbursements',
        'documents_expiry' => 'Document & Visa Expiry',
    ];

    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
        private readonly SecurityAuditService $securityAudit,
        private readonly SystemSettingsService $settingsService,
        private readonly WorkforceAnalyticsService $analyticsService,
        private readonly CompensationProgressionService $compensationService,
    ) {}

    /**
     * @param  array<int, string>|null  $selectedColumns
     * @param  array<string, string>  $filters
     * @return array<int, array<string, mixed>>
     */
    public function runDataset(
        User $user,
        string $dataset,
        ?int $filterEntityId = null,
        string $search = '',
        ?array $selectedColumns = null,
        array $filters = [],
    ): array {
        $isManagerOnly = $this->scopeService->isManagerOnly($user);
        $managedIds = $isManagerOnly ? $this->scopeService->managedEmploymentIds($user) : [];
        $allowedEntityIds = $isManagerOnly ? null : $this->scopeService->allowedLegalEntityIds($user);
        if ($filterEntityId !== null && $filterEntityId > 0) {
            $allowedEntityIds = $allowedEntityIds === null
                ? [$filterEntityId]
                : array_values(array_intersect($allowedEntityIds, [$filterEntityId]));
        }

        $genderMap = $this->analyticsService->genderLabelMap();
        $today = CarbonImmutable::now('UTC')->startOfDay();

        $rows = match ($dataset) {
            'employees' => DB::table('employments')
                ->join('persons', 'persons.id', '=', 'employments.person_id')
                ->join('legal_entities', 'legal_entities.id', '=', 'employments.legal_entity_id')
                ->leftJoin('companies', 'companies.id', '=', 'legal_entities.company_id')
                ->join('countries', 'countries.id', '=', 'legal_entities.country_id')
                ->join('employment_statuses', 'employment_statuses.id', '=', 'employments.employment_status_id')
                ->leftJoin('employee_assignments as ea', static function ($join): void {
                    $join->on('ea.employment_id', '=', 'employments.id')
                        ->where('ea.is_primary', '=', true)
                        ->whereNull('ea.effective_to');
                })
                ->leftJoin('branches', 'branches.id', '=', 'ea.branch_id')
                ->leftJoin('departments', 'departments.id', '=', 'ea.department_id')
                ->leftJoin('job_positions', 'job_positions.id', '=', 'ea.job_position_id')
                ->when($isManagerOnly, fn ($q) => $q->whereIn('employments.id', $managedIds !== [] ? $managedIds : [0]))
                ->when(! $isManagerOnly && $allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
                ->whereNull('employments.deleted_at')
                ->select([
                    'employments.employee_number',
                    'persons.first_name',
                    'persons.last_name',
                    'persons.gender_code as gender',
                    'persons.date_of_birth',
                    'companies.name as company',
                    'legal_entities.code as legal_entity',
                    'countries.name as country',
                    'branches.name as branch',
                    'departments.name as department',
                    'job_positions.title as job_title',
                    'employment_statuses.name as status',
                    'employments.hire_date',
                    'employments.work_timezone',
                ])
                ->orderBy('employments.id')
                ->get()
                ->map(function ($row) use ($genderMap, $today): array {
                    $arr = (array) $row;
                    $arr['gender'] = $this->analyticsService->formatGenderLabel($arr['gender'] ?? null, $genderMap);
                    $hireStr = substr((string) ($arr['hire_date'] ?? ''), 0, 10);
                    $arr['hire_date'] = $hireStr;
                    $arr['date_of_birth'] = ! empty($arr['date_of_birth']) ? substr((string) $arr['date_of_birth'], 0, 10) : '';
                    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $hireStr) === 1) {
                        $h = CarbonImmutable::createFromFormat('Y-m-d', $hireStr, 'UTC')->startOfDay();
                        if ($h->lte($today)) {
                            $diff = $h->diff($today);
                            $arr['tenure'] = $diff->y > 0 ? "{$diff->y}y {$diff->m}m" : "{$diff->m}m {$diff->d}d";
                        } else {
                            $arr['tenure'] = 'Future Hire';
                        }
                    } else {
                        $arr['tenure'] = '—';
                    }

                    return $arr;
                })
                ->all(),

            'tenure_milestones' => array_map(static function (array $r): array {
                unset($r['employment_uuid']);

                return $r;
            }, $this->analyticsService->buildTenureDataset($user, $filterEntityId)),

            'profile_completeness' => $this->analyticsService->buildProfileCompletenessDataset($user, $filterEntityId),

            'span_of_control' => $this->analyticsService->buildSpanOfControlDataset($user, $filterEntityId),

            'attrition_retention' => $this->analyticsService->buildAttritionDataset($user, $filterEntityId),

            'compensation_progression' => $this->compensationService->buildProgressionDataset($user, $filterEntityId),

            'promotion_raise_events' => $this->compensationService->buildEventsDataset($user, $filterEntityId),

            'payroll_summary' => DB::table('payroll_runs')
                ->join('legal_entities', 'legal_entities.id', '=', 'payroll_runs.legal_entity_id')
                ->join('payroll_periods', 'payroll_periods.id', '=', 'payroll_runs.payroll_period_id')
                ->join('currencies', 'currencies.id', '=', 'payroll_runs.currency_id')
                ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('payroll_runs.legal_entity_id', $allowedEntityIds))
                ->select([
                    'payroll_runs.run_number',
                    'legal_entities.code as legal_entity',
                    'payroll_periods.name as period',
                    'currencies.code as currency',
                    'payroll_runs.total_gross_amount',
                    'payroll_runs.total_deductions_amount',
                    'payroll_runs.total_net_amount',
                    'payroll_runs.total_employer_cost_amount',
                    'payroll_runs.status',
                ])
                ->orderByDesc('payroll_runs.id')
                ->get()
                ->map(static fn ($row): array => (array) $row)
                ->all(),

            'leave_balances' => DB::table('leave_entitlements')
                ->join('employments', 'employments.id', '=', 'leave_entitlements.employment_id')
                ->join('persons', 'persons.id', '=', 'employments.person_id')
                ->join('legal_entities', 'legal_entities.id', '=', 'employments.legal_entity_id')
                ->join('leave_types', 'leave_types.id', '=', 'leave_entitlements.leave_type_id')
                ->when($isManagerOnly, fn ($q) => $q->whereIn('employments.id', $managedIds !== [] ? $managedIds : [0]))
                ->when(! $isManagerOnly && $allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
                ->whereNull('employments.deleted_at')
                ->select([
                    'employments.employee_number',
                    'persons.first_name',
                    'persons.last_name',
                    'legal_entities.code as legal_entity',
                    'leave_types.name as leave_type',
                    'leave_entitlements.leave_year',
                    'leave_entitlements.entitled_days',
                    'leave_entitlements.carried_forward_days',
                    'leave_entitlements.used_days',
                    'leave_entitlements.available_balance_days',
                ])
                ->orderBy('employments.employee_number')
                ->get()
                ->map(static fn ($row): array => (array) $row)
                ->all(),

            'absences' => DB::table('leave_requests')
                ->join('employments', 'employments.id', '=', 'leave_requests.employment_id')
                ->join('persons', 'persons.id', '=', 'employments.person_id')
                ->join('legal_entities', 'legal_entities.id', '=', 'employments.legal_entity_id')
                ->join('leave_types', 'leave_types.id', '=', 'leave_requests.leave_type_id')
                ->when($isManagerOnly, fn ($q) => $q->whereIn('employments.id', $managedIds !== [] ? $managedIds : [0]))
                ->when(! $isManagerOnly && $allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
                ->whereNull('employments.deleted_at')
                ->select([
                    'employments.employee_number',
                    'persons.first_name',
                    'persons.last_name',
                    'legal_entities.code as legal_entity',
                    'leave_types.name as leave_type',
                    'leave_requests.start_date',
                    'leave_requests.end_date',
                    'leave_requests.total_days',
                    'leave_requests.status',
                ])
                ->orderByDesc('leave_requests.id')
                ->get()
                ->map(static fn ($row): array => (array) $row)
                ->all(),

            'attendance' => DB::table('attendance_records')
                ->join('employments', 'employments.id', '=', 'attendance_records.employment_id')
                ->join('persons', 'persons.id', '=', 'employments.person_id')
                ->join('legal_entities', 'legal_entities.id', '=', 'employments.legal_entity_id')
                ->when($isManagerOnly, fn ($q) => $q->whereIn('employments.id', $managedIds !== [] ? $managedIds : [0]))
                ->when(! $isManagerOnly && $allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
                ->whereNull('employments.deleted_at')
                ->select([
                    'employments.employee_number',
                    'persons.first_name',
                    'persons.last_name',
                    'legal_entities.code as legal_entity',
                    'attendance_records.work_date',
                    'attendance_records.status',
                    'attendance_records.worked_minutes',
                    'attendance_records.late_minutes',
                    'attendance_records.overtime_minutes',
                ])
                ->orderByDesc('attendance_records.work_date')
                ->get()
                ->map(static fn ($row): array => (array) $row)
                ->all(),

            'recruitment' => DB::table('applications')
                ->join('candidates', 'candidates.id', '=', 'applications.candidate_id')
                ->join('job_openings', 'job_openings.id', '=', 'applications.job_opening_id')
                ->join('job_requisitions', 'job_requisitions.id', '=', 'job_openings.job_requisition_id')
                ->join('legal_entities', 'legal_entities.id', '=', 'job_requisitions.legal_entity_id')
                ->join('application_stages', 'application_stages.id', '=', 'applications.current_stage_id')
                ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('job_requisitions.legal_entity_id', $allowedEntityIds))
                ->select([
                    'legal_entities.code as legal_entity',
                    'job_openings.title as opening',
                    'candidates.first_name',
                    'candidates.last_name',
                    'candidates.primary_email',
                    'application_stages.name as stage',
                    'applications.status',
                ])
                ->orderByDesc('applications.id')
                ->get()
                ->map(static fn ($row): array => (array) $row)
                ->all(),

            'performance' => DB::table('performance_reviews')
                ->join('review_cycles', 'review_cycles.id', '=', 'performance_reviews.review_cycle_id')
                ->join('employments', 'employments.id', '=', 'performance_reviews.employment_id')
                ->join('persons', 'persons.id', '=', 'employments.person_id')
                ->join('legal_entities', 'legal_entities.id', '=', 'employments.legal_entity_id')
                ->when($isManagerOnly, fn ($q) => $q->whereIn('employments.id', $managedIds !== [] ? $managedIds : [0]))
                ->when(! $isManagerOnly && $allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
                ->whereNull('employments.deleted_at')
                ->select([
                    'employments.employee_number',
                    'persons.first_name',
                    'persons.last_name',
                    'legal_entities.code as legal_entity',
                    'review_cycles.name as cycle',
                    'performance_reviews.self_rating',
                    'performance_reviews.manager_rating',
                    'performance_reviews.final_rating',
                    'performance_reviews.status',
                ])
                ->orderByDesc('performance_reviews.id')
                ->get()
                ->map(static fn ($row): array => (array) $row)
                ->all(),

            'training' => DB::table('employee_certifications')
                ->join('employments', 'employments.id', '=', 'employee_certifications.employment_id')
                ->join('persons', 'persons.id', '=', 'employments.person_id')
                ->join('legal_entities', 'legal_entities.id', '=', 'employments.legal_entity_id')
                ->when($isManagerOnly, fn ($q) => $q->whereIn('employments.id', $managedIds !== [] ? $managedIds : [0]))
                ->when(! $isManagerOnly && $allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
                ->whereNull('employments.deleted_at')
                ->select([
                    'employments.employee_number',
                    'persons.first_name',
                    'persons.last_name',
                    'legal_entities.code as legal_entity',
                    'employee_certifications.certification_name',
                    'employee_certifications.issuing_authority',
                    'employee_certifications.issued_date',
                    'employee_certifications.expiry_date',
                ])
                ->orderByDesc('employee_certifications.id')
                ->get()
                ->map(static fn ($row): array => (array) $row)
                ->all(),

            'expenses' => DB::table('expense_claims')
                ->join('employments', 'employments.id', '=', 'expense_claims.employment_id')
                ->join('persons', 'persons.id', '=', 'employments.person_id')
                ->join('legal_entities', 'legal_entities.id', '=', 'employments.legal_entity_id')
                ->join('currencies', 'currencies.id', '=', 'expense_claims.currency_id')
                ->when($isManagerOnly, fn ($q) => $q->whereIn('employments.id', $managedIds !== [] ? $managedIds : [0]))
                ->when(! $isManagerOnly && $allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
                ->whereNull('employments.deleted_at')
                ->select([
                    'expense_claims.claim_number',
                    'employments.employee_number',
                    'persons.first_name',
                    'legal_entities.code as legal_entity',
                    'expense_claims.title',
                    'currencies.code as currency',
                    'expense_claims.total_claimed_amount',
                    'expense_claims.total_approved_amount',
                    'expense_claims.status',
                ])
                ->orderByDesc('expense_claims.id')
                ->get()
                ->map(static fn ($row): array => (array) $row)
                ->all(),

            'documents_expiry' => DB::table('employee_documents')
                ->join('employments', 'employments.id', '=', 'employee_documents.employment_id')
                ->join('persons', 'persons.id', '=', 'employments.person_id')
                ->join('legal_entities', 'legal_entities.id', '=', 'employments.legal_entity_id')
                ->join('document_types', 'document_types.id', '=', 'employee_documents.document_type_id')
                ->when($isManagerOnly, fn ($q) => $q->whereIn('employments.id', $managedIds !== [] ? $managedIds : [0]))
                ->when(! $isManagerOnly && $allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
                ->whereNull('employments.deleted_at')
                ->whereNotNull('employee_documents.expiry_date')
                ->whereNull('employee_documents.deleted_at')
                ->select([
                    'employments.employee_number',
                    'persons.first_name',
                    'persons.last_name',
                    'legal_entities.code as legal_entity',
                    'document_types.name as document_type',
                    'employee_documents.title',
                    'employee_documents.expiry_date',
                ])
                ->orderBy('employee_documents.expiry_date')
                ->get()
                ->map(static function ($row) use ($today): array {
                    $arr = (array) $row;
                    $exp = substr((string) ($arr['expiry_date'] ?? ''), 0, 10);
                    $arr['expiry_date'] = $exp;
                    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $exp) === 1) {
                        $days = (int) $today->diffInDays(CarbonImmutable::createFromFormat('Y-m-d', $exp, 'UTC'), false);
                        $arr['days_until_expiry'] = $days;
                        $arr['urgency'] = match (true) {
                            $days < 0 => 'Expired',
                            $days <= 30 => 'Critical (<=30d)',
                            $days <= 60 => 'Warning (31–60d)',
                            $days <= 90 => 'Upcoming (61–90d)',
                            default => 'Valid (>90d)',
                        };
                    }

                    return $arr;
                })
                ->all(),

            default => throw new InvalidArgumentException("Unsupported report dataset: {$dataset}"),
        };

        $branchFilter = strtolower(trim((string) ($filters['branch'] ?? '')));
        $deptFilter = strtolower(trim((string) ($filters['department'] ?? '')));
        $jobTitleFilter = strtolower(trim((string) ($filters['job_title'] ?? '')));
        $genderFilter = strtolower(trim((string) ($filters['gender'] ?? '')));
        $statusFilter = strtolower(trim((string) ($filters['status'] ?? '')));
        $dateFrom = trim((string) ($filters['date_from'] ?? ''));
        $dateTo = trim((string) ($filters['date_to'] ?? ''));

        if ($branchFilter !== '' || $deptFilter !== '' || $jobTitleFilter !== '' || $genderFilter !== '' || $statusFilter !== '' || $dateFrom !== '' || $dateTo !== '') {
            $rows = array_values(array_filter($rows, static function (array $row) use ($branchFilter, $deptFilter, $jobTitleFilter, $genderFilter, $statusFilter, $dateFrom, $dateTo): bool {
                if ($branchFilter !== '' && array_key_exists('branch', $row)) {
                    $branchVal = strtolower(trim((string) ($row['branch'] ?? '')));
                    if ($branchVal === '' || (! str_contains($branchVal, $branchFilter) && ! str_contains($branchFilter, $branchVal))) {
                        return false;
                    }
                }
                if ($deptFilter !== '' && array_key_exists('department', $row)) {
                    $deptVal = strtolower(trim((string) ($row['department'] ?? '')));
                    if ($deptVal === '' || ! str_contains($deptVal, $deptFilter)) {
                        return false;
                    }
                }
                if ($jobTitleFilter !== '' && array_key_exists('job_title', $row)) {
                    $titleVal = strtolower(trim((string) ($row['job_title'] ?? '')));
                    if ($titleVal === '' || ! str_contains($titleVal, $jobTitleFilter)) {
                        return false;
                    }
                }
                if ($genderFilter !== '' && array_key_exists('gender', $row)) {
                    $gVal = strtolower(trim((string) ($row['gender'] ?? '')));
                    if ($gVal !== $genderFilter) {
                        return false;
                    }
                }
                if ($statusFilter !== '' && array_key_exists('status', $row)) {
                    $statusVal = strtolower(trim((string) ($row['status'] ?? '')));
                    if ($statusVal !== $statusFilter && ! str_contains($statusVal, $statusFilter)) {
                        return false;
                    }
                }
                if ($dateFrom !== '' || $dateTo !== '') {
                    foreach ($row as $v) {
                        if (is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}/', $v) === 1) {
                            $d = substr($v, 0, 10);
                            if ($dateFrom !== '' && $d < $dateFrom) {
                                return false;
                            }
                            if ($dateTo !== '' && $d > $dateTo) {
                                return false;
                            }
                            break;
                        }
                    }
                }

                return true;
            }));
        }

        $needle = strtolower(trim($search));
        if ($needle !== '') {
            $rows = array_values(array_filter($rows, static function (array $row) use ($needle): bool {
                foreach ($row as $v) {
                    if ($v !== null && str_contains(strtolower((string) $v), $needle)) {
                        return true;
                    }
                }

                return false;
            }));
        }

        if ($selectedColumns !== null && $selectedColumns !== [] && $selectedColumns !== ['*']) {
            $rows = array_map(static function (array $row) use ($selectedColumns): array {
                $filtered = [];
                foreach ($selectedColumns as $col) {
                    if (array_key_exists($col, $row)) {
                        $filtered[$col] = $row[$col];
                    }
                }

                return $filtered !== [] ? $filtered : $row;
            }, $rows);
        }

        return $rows;
    }

    private function reportPrefix(): string
    {
        $prefix = strtoupper(trim((string) ($this->settingsService->allSettings()['org_prefix'] ?? 'NSG')));

        return $prefix !== '' ? $prefix : 'NSG';
    }

    private function formatExportCell(mixed $val): string
    {
        if ($val === null) {
            return '';
        }
        $str = (string) $val;
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $str) === 1) {
            return $this->settingsService->formatDate($str);
        }

        return $str;
    }

    /**
     * @param  array<int, string>|null  $selectedColumns
     * @param  array<string, string>  $filters
     */
    public function exportCsv(
        User $user,
        string $dataset,
        ?int $filterEntityId = null,
        string $search = '',
        ?array $selectedColumns = null,
        array $filters = [],
    ): StreamedResponse {
        $rows = $this->runDataset($user, $dataset, $filterEntityId, $search, $selectedColumns, $filters);

        $this->securityAudit->recordSensitiveDataAccess($user->id, null, "report_{$dataset}", null, 'export_csv');
        $filename = sprintf('%s-RPT-%s-%s.csv', $this->reportPrefix(), $dataset, now('UTC')->format('Ymd-His'));

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            if ($rows !== []) {
                fputcsv($out, array_keys($rows[0]));
                foreach ($rows as $row) {
                    fputcsv($out, array_map(fn ($v): string => $this->formatExportCell($v), $row));
                }
            } else {
                fputcsv($out, ['message']);
                fputcsv($out, ['No records found in authorized scope']);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Export Excel SpreadsheetML (.xls) compatible natively with Microsoft Excel & LibreOffice.
     *
     * @param  array<int, string>|null  $selectedColumns
     * @param  array<string, string>  $filters
     */
    public function exportExcel(
        User $user,
        string $dataset,
        ?int $filterEntityId = null,
        string $search = '',
        ?array $selectedColumns = null,
        array $filters = [],
    ): StreamedResponse {
        $rows = $this->runDataset($user, $dataset, $filterEntityId, $search, $selectedColumns, $filters);

        $this->securityAudit->recordSensitiveDataAccess($user->id, null, "report_{$dataset}", null, 'export_excel');
        $filename = sprintf('%s-RPT-%s-%s.xls', $this->reportPrefix(), $dataset, now('UTC')->format('Ymd-His'));

        return response()->streamDownload(function () use ($rows, $dataset): void {
            echo "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
            echo "<?mso-application progid=\"Excel.Sheet\"?>\n";
            echo "<Workbook xmlns=\"urn:schemas-microsoft-com:office:spreadsheet\" xmlns:ss=\"urn:schemas-microsoft-com:office:spreadsheet\">\n";
            echo "<Worksheet ss:Name=\"".htmlspecialchars(substr($dataset, 0, 30))."\"><Table>\n";

            if ($rows !== []) {
                echo "<Row>";
                foreach (array_keys($rows[0]) as $col) {
                    echo "<Cell><Data ss:Type=\"String\">".htmlspecialchars((string) $col)."</Data></Cell>";
                }
                echo "</Row>\n";

                foreach ($rows as $row) {
                    echo "<Row>";
                    foreach ($row as $val) {
                        $str = $this->formatExportCell($val);
                        $type = is_numeric($val) && ! is_string($val) ? 'Number' : 'String';
                        echo "<Cell><Data ss:Type=\"{$type}\">".htmlspecialchars($str)."</Data></Cell>";
                    }
                    echo "</Row>\n";
                }
            } else {
                echo "<Row><Cell><Data ss:Type=\"String\">No records found</Data></Cell></Row>\n";
            }

            echo "</Table></Worksheet></Workbook>";
        }, $filename, ['Content-Type' => 'application/vnd.ms-excel; charset=UTF-8']);
    }

    /**
     * @param  array<int, string>  $columns
     * @param  array<string, mixed>  $filters
     * @param  array<string, mixed>  $sorting
     */
    public function saveReportTemplate(
        User $user,
        string $name,
        string $dataset,
        array $columns,
        ?int $legalEntityId = null,
        array $filters = [],
        array $sorting = [],
    ): string {
        $uuid = (string) Str::uuid();
        DB::table('saved_reports')->insert([
            'uuid' => $uuid,
            'created_by_user_id' => $user->id,
            'legal_entity_id' => $legalEntityId,
            'name' => $name,
            'base_dataset' => $dataset,
            'selected_columns' => json_encode($columns),
            'filters' => $filters !== [] ? json_encode($filters) : null,
            'sorting' => $sorting !== [] ? json_encode($sorting) : null,
            'is_shared' => true,
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        return $uuid;
    }
}
