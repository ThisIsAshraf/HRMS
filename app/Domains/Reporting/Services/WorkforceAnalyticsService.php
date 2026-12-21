<?php

declare(strict_types=1);

namespace App\Domains\Reporting\Services;

use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Identity\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class WorkforceAnalyticsService
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
    ) {}

    /**
     * Resolve user scope constraints consistently across all workforce analytics.
     *
     * @return array{is_manager_only:bool,managed_ids:array<int,int>,allowed_entity_ids:array<int,int>|null}
     */
    public function resolveScope(User $user, ?int $filterEntityId = null): array
    {
        $isManagerOnly = $this->scopeService->isManagerOnly($user);
        $managedIds = $isManagerOnly ? $this->scopeService->managedEmploymentIds($user) : [];
        $allowedEntityIds = $isManagerOnly ? null : $this->scopeService->allowedLegalEntityIds($user);

        if ($filterEntityId !== null && $filterEntityId > 0) {
            $allowedEntityIds = $allowedEntityIds === null
                ? [$filterEntityId]
                : array_values(array_intersect($allowedEntityIds, [$filterEntityId]));
        }

        return [
            'is_manager_only' => $isManagerOnly,
            'managed_ids' => $managedIds,
            'allowed_entity_ids' => $allowedEntityIds,
        ];
    }

    /**
     * Apply scoped entity/manager and soft-delete filters on employments queries.
     *
     * @param  array{is_manager_only:bool,managed_ids:array<int,int>,allowed_entity_ids:array<int,int>|null}  $scope
     */
    private function applyEmploymentScope(Builder $query, array $scope): Builder
    {
        return $query
            ->whereNull('employments.deleted_at')
            ->when(
                $scope['is_manager_only'],
                static fn (Builder $q): Builder => $q->whereIn(
                    'employments.id',
                    $scope['managed_ids'] !== [] ? $scope['managed_ids'] : [0]
                )
            )
            ->when(
                ! $scope['is_manager_only'] && $scope['allowed_entity_ids'] !== null,
                static fn (Builder $q): Builder => $q->whereIn(
                    'employments.legal_entity_id',
                    $scope['allowed_entity_ids'] !== [] ? $scope['allowed_entity_ids'] : [0]
                )
            );
    }

    /**
     * Map gender codes to admin-configured display labels.
     *
     * @return array<string, string>
     */
    public function genderLabelMap(): array
    {
        $map = [];
        if (Schema::hasTable('gender_options')) {
            foreach (DB::table('gender_options')->get(['code', 'name']) as $row) {
                $map[strtolower(trim((string) $row->code))] = (string) $row->name;
            }
        }

        return $map;
    }

    public function formatGenderLabel(?string $code, array $labelMap = []): string
    {
        $clean = trim((string) ($code ?? ''));
        if ($clean === '') {
            return 'Unspecified';
        }
        $lower = strtolower($clean);
        if (isset($labelMap[$lower])) {
            return $labelMap[$lower];
        }

        return Str::headline(str_replace('_', ' ', $clean));
    }

    /**
     * Build all executive workforce breakdowns (Country, Legal Entity, Dept, Job Title, Gender, KPIs).
     *
     * @return array<string, mixed>
     */
    public function buildExecutiveSummary(User $user, ?int $filterEntityId = null): array
    {
        $scope = $this->resolveScope($user, $filterEntityId);
        $genderMap = $this->genderLabelMap();

        // 1. Country-Wise Rollup
        $countrySummary = $this->applyEmploymentScope(
            DB::table('employments')
                ->join('legal_entities', 'legal_entities.id', '=', 'employments.legal_entity_id')
                ->join('countries', 'countries.id', '=', 'legal_entities.country_id'),
            $scope
        )
            ->select([
                'countries.iso2 as country_iso2',
                'countries.name as country_name',
                DB::raw('COUNT(DISTINCT employments.id) as headcount'),
                DB::raw('COUNT(DISTINCT legal_entities.id) as entity_count'),
            ])
            ->groupBy('countries.iso2', 'countries.name')
            ->orderByDesc('headcount')
            ->orderBy('countries.name')
            ->get()
            ->map(static fn ($r): array => (array) $r)
            ->all();

        // 2. Country + Legal Entity Rollup
        $headcountByCountry = $this->applyEmploymentScope(
            DB::table('employments')
                ->join('legal_entities', 'legal_entities.id', '=', 'employments.legal_entity_id')
                ->join('countries', 'countries.id', '=', 'legal_entities.country_id'),
            $scope
        )
            ->select([
                'countries.name as country_name',
                'legal_entities.id as entity_id',
                'legal_entities.code as entity_code',
                'legal_entities.legal_name',
                DB::raw('COUNT(DISTINCT employments.id) as headcount'),
            ])
            ->groupBy('countries.name', 'legal_entities.id', 'legal_entities.code', 'legal_entities.legal_name')
            ->orderByDesc('headcount')
            ->orderBy('countries.name')
            ->get()
            ->map(static fn ($r): array => (array) $r)
            ->all();

        // 3. Department-Wise Rollup (ONLY_FULL_GROUP_BY safe)
        $rawDepartments = $this->applyEmploymentScope(
            DB::table('employments')
                ->leftJoin('employee_assignments as ea', static function ($join): void {
                    $join->on('ea.employment_id', '=', 'employments.id')
                        ->where('ea.is_primary', '=', true)
                        ->whereNull('ea.effective_to');
                })
                ->leftJoin('departments', 'departments.id', '=', 'ea.department_id'),
            $scope
        )
            ->select([
                'departments.code as department_code',
                'departments.name as department_name',
                DB::raw('COUNT(DISTINCT employments.id) as staff_count'),
            ])
            ->groupBy('departments.code', 'departments.name')
            ->get();

        $deptBuckets = [];
        foreach ($rawDepartments as $row) {
            $name = trim((string) ($row->department_name ?? '')) ?: 'Unassigned Department';
            $code = trim((string) ($row->department_code ?? '')) ?: 'UNASSIGNED';
            $key = strtolower($name) . '|' . strtolower($code);
            if (! isset($deptBuckets[$key])) {
                $deptBuckets[$key] = [
                    'department_code' => $code,
                    'department_name' => $name,
                    'staff_count' => 0,
                ];
            }
            $deptBuckets[$key]['staff_count'] += (int) $row->staff_count;
        }
        $departmentBreakdown = array_values($deptBuckets);
        usort($departmentBreakdown, static fn (array $a, array $b): int => ($b['staff_count'] <=> $a['staff_count']) ?: strcmp($a['department_name'], $b['department_name']));

        // 4. Job Title / Role-Wise Rollup (ONLY_FULL_GROUP_BY safe)
        $rawTitles = $this->applyEmploymentScope(
            DB::table('employments')
                ->leftJoin('employee_assignments as ea', static function ($join): void {
                    $join->on('ea.employment_id', '=', 'employments.id')
                        ->where('ea.is_primary', '=', true)
                        ->whereNull('ea.effective_to');
                })
                ->leftJoin('job_positions', 'job_positions.id', '=', 'ea.job_position_id'),
            $scope
        )
            ->select([
                'job_positions.title as job_title',
                DB::raw('COUNT(DISTINCT employments.id) as staff_count'),
            ])
            ->groupBy('job_positions.title')
            ->get();

        $titleBuckets = [];
        foreach ($rawTitles as $row) {
            $title = trim((string) ($row->job_title ?? '')) ?: 'Unassigned Title';
            $key = strtolower($title);
            if (! isset($titleBuckets[$key])) {
                $titleBuckets[$key] = [
                    'job_title' => $title,
                    'staff_count' => 0,
                ];
            }
            $titleBuckets[$key]['staff_count'] += (int) $row->staff_count;
        }
        $jobTitleBreakdown = array_values($titleBuckets);
        usort($jobTitleBreakdown, static fn (array $a, array $b): int => ($b['staff_count'] <=> $a['staff_count']) ?: strcmp($a['job_title'], $b['job_title']));

        // 5. Gender-Wise Rollup (ONLY_FULL_GROUP_BY safe + mapped to gender_options labels)
        $rawDemographics = $this->applyEmploymentScope(
            DB::table('employments')
                ->join('persons', 'persons.id', '=', 'employments.person_id'),
            $scope
        )
            ->select([
                'persons.gender_code',
                DB::raw('COUNT(DISTINCT employments.id) as total'),
            ])
            ->groupBy('persons.gender_code')
            ->get();

        $genderBuckets = [];
        foreach ($rawDemographics as $row) {
            $cleanCode = strtolower(trim((string) ($row->gender_code ?? '')));
            $code = $cleanCode !== '' ? $cleanCode : 'unspecified';
            $label = $code === 'unspecified' ? 'Unspecified' : $this->formatGenderLabel($code, $genderMap);

            if (! isset($genderBuckets[$label])) {
                $genderBuckets[$label] = [
                    'gender_code' => $code,
                    'gender' => $label,
                    'total' => 0,
                ];
            }
            $genderBuckets[$label]['total'] += (int) $row->total;
        }
        $demographics = array_values($genderBuckets);
        usort($demographics, static fn (array $a, array $b): int => ($b['total'] <=> $a['total']) ?: strcmp($a['gender'], $b['gender']));

        // 6. Accurate Workforce KPIs (excluding soft-deleted employments)
        $statusCounts = $this->applyEmploymentScope(
            DB::table('employments')
                ->join('employment_statuses', 'employment_statuses.id', '=', 'employments.employment_status_id'),
            $scope
        )
            ->select(['employment_statuses.code', DB::raw('COUNT(DISTINCT employments.id) as total')])
            ->groupBy('employment_statuses.code')
            ->pluck('total', 'code')
            ->all();

        $totalWorkforce = (int) array_sum(array_map('intval', $statusCounts));
        $activeCount = (int) ($statusCounts['active'] ?? 0);
        $probationCount = (int) ($statusCounts['probation'] ?? 0);
        $separatedCount = (int) ($statusCounts['terminated'] ?? 0) + (int) ($statusCounts['resigned'] ?? 0);

        $monthlyPayrollTotal = (float) $this->applyEmploymentScope(
            DB::table('employee_compensations')
                ->join('employments', 'employments.id', '=', 'employee_compensations.employment_id'),
            $scope
        )
            ->where('employee_compensations.status', 'active')
            ->sum('employee_compensations.gross_salary_amount');

        // 7. Tenure & Milestones Summary
        $tenureRows = $this->buildTenureDataset($user, $filterEntityId);
        $bandOrder = ['< 1 Year', '1–3 Years', '3–5 Years', '5+ Years', 'Future Hire'];
        $bandCounts = array_fill_keys($bandOrder, 0);
        foreach ($tenureRows as $tr) {
            $b = (string) ($tr['tenure_band'] ?? '< 1 Year');
            $bandCounts[$b] = ($bandCounts[$b] ?? 0) + 1;
        }
        $tenureBands = [];
        foreach ($bandOrder as $band) {
            if ($band === 'Future Hire' && $bandCounts[$band] === 0) {
                continue;
            }
            $tenureBands[] = [
                'band' => $band,
                'count' => (int) $bandCounts[$band],
            ];
        }

        // 8. Profile Completeness Audit Summary
        $completenessRows = $this->buildProfileCompletenessDataset($user, $filterEntityId);
        $completenessSummary = [
            'total_audited' => count($completenessRows),
            'complete_profiles' => 0,
            'missing_dob' => 0,
            'missing_gender' => 0,
            'missing_bank' => 0,
            'missing_identifier' => 0,
            'missing_emergency' => 0,
            'missing_manager' => 0,
        ];
        foreach ($completenessRows as $cr) {
            if ((int) ($cr['missing_count'] ?? 0) === 0) {
                $completenessSummary['complete_profiles']++;
            }
            if (($cr['has_dob'] ?? 'No') === 'No') {
                $completenessSummary['missing_dob']++;
            }
            if (($cr['has_gender'] ?? 'No') === 'No') {
                $completenessSummary['missing_gender']++;
            }
            if (($cr['has_bank_account'] ?? 'No') === 'No') {
                $completenessSummary['missing_bank']++;
            }
            if (($cr['has_gov_id'] ?? 'No') === 'No') {
                $completenessSummary['missing_identifier']++;
            }
            if (($cr['has_emergency_contact'] ?? 'No') === 'No') {
                $completenessSummary['missing_emergency']++;
            }
            if (($cr['has_manager'] ?? 'No') === 'No') {
                $completenessSummary['missing_manager']++;
            }
        }

        // 9. Upcoming Expiry & Probation Radar (next 30 / 60 days)
        $expiryRadar = $this->buildExpiryRadar($scope);

        return [
            'countrySummary' => $countrySummary,
            'headcountByCountry' => $headcountByCountry,
            'departmentBreakdown' => $departmentBreakdown,
            'jobTitleBreakdown' => $jobTitleBreakdown,
            'demographics' => $demographics,
            'tenureBands' => $tenureBands,
            'tenureRows' => $tenureRows,
            'completenessSummary' => $completenessSummary,
            'expiryRadar' => $expiryRadar,
            'kpis' => [
                'total_workforce' => $totalWorkforce,
                'active_count' => $activeCount,
                'probation_count' => $probationCount,
                'separated_count' => $separatedCount,
                'monthly_payroll_total' => number_format($monthlyPayrollTotal, 2),
                'monthly_payroll_raw' => $monthlyPayrollTotal,
            ],
        ];
    }

    /**
     * Tenure, Work Anniversaries & Customer/Project Duration dataset.
     *
     * @return array<int, array<string, mixed>>
     */
    public function buildTenureDataset(User $user, ?int $filterEntityId = null): array
    {
        $scope = $this->resolveScope($user, $filterEntityId);
        $genderMap = $this->genderLabelMap();
        $today = CarbonImmutable::now('UTC')->startOfDay();

        $rows = $this->applyEmploymentScope(
            DB::table('employments')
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
                ->leftJoin('job_positions', 'job_positions.id', '=', 'ea.job_position_id'),
            $scope
        )
            ->select([
                'employments.id',
                'employments.uuid',
                'employments.employee_number',
                'employments.hire_date',
                'employments.employment_end_date',
                'persons.first_name',
                'persons.last_name',
                'persons.gender_code',
                'persons.date_of_birth',
                'companies.name as company_name',
                'legal_entities.code as legal_entity',
                'countries.name as country',
                'branches.name as branch',
                'departments.name as department',
                'job_positions.title as job_title',
                'employment_statuses.code as status_code',
                'employment_statuses.name as status',
            ])
            ->orderBy('employments.hire_date')
            ->get();

        $projectMap = [];
        if (Schema::hasTable('employee_project_assignments') && Schema::hasTable('projects')) {
            $empIds = $rows->pluck('id')->all();
            if ($empIds !== []) {
                $projRows = DB::table('employee_project_assignments as epa')
                    ->join('projects as p', 'p.id', '=', 'epa.project_id')
                    ->whereIn('epa.employment_id', $empIds)
                    ->orderByRaw('CASE WHEN epa.effective_to IS NULL THEN 0 ELSE 1 END')
                    ->orderByDesc('epa.effective_from')
                    ->get([
                        'epa.employment_id',
                        'p.name as project_name',
                        'epa.role_name',
                        'epa.effective_from',
                        'epa.effective_to',
                    ]);

                foreach ($projRows as $pr) {
                    $eid = (int) $pr->employment_id;
                    if (! isset($projectMap[$eid])) {
                        $projectMap[$eid] = $pr;
                    }
                }
            }
        }

        $out = [];
        foreach ($rows as $row) {
            $hireStr = substr((string) ($row->hire_date ?? ''), 0, 10);
            $endStr = ! empty($row->employment_end_date) ? substr((string) $row->employment_end_date, 0, 10) : null;
            $refEnd = $endStr !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $endStr) === 1
                ? CarbonImmutable::createFromFormat('Y-m-d', $endStr, 'UTC')
                : $today;

            $tenure = $this->calculateDuration($hireStr, $refEnd);
            $anniversary = $this->calculateNextOccurrence($hireStr, $today, true);
            $dobStr = ! empty($row->date_of_birth) ? substr((string) $row->date_of_birth, 0, 10) : null;
            $birthday = $dobStr !== null ? $this->calculateNextOccurrence($dobStr, $today, false) : null;

            $proj = $projectMap[(int) $row->id] ?? null;
            $projStart = $proj !== null && ! empty($proj->effective_from) ? substr((string) $proj->effective_from, 0, 10) : null;
            $projEnd = $proj !== null && ! empty($proj->effective_to) ? substr((string) $proj->effective_to, 0, 10) : null;
            $projRefEnd = $projEnd !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $projEnd) === 1
                ? CarbonImmutable::createFromFormat('Y-m-d', $projEnd, 'UTC')
                : $today;
            $projDur = $projStart !== null ? $this->calculateDuration($projStart, $projRefEnd) : null;

            $out[] = [
                'employment_uuid' => (string) $row->uuid,
                'employee_number' => (string) $row->employee_number,
                'first_name' => (string) $row->first_name,
                'last_name' => (string) ($row->last_name ?? ''),
                'gender' => $this->formatGenderLabel($row->gender_code, $genderMap),
                'company' => (string) ($row->company_name ?? $row->legal_entity),
                'legal_entity' => (string) $row->legal_entity,
                'country' => (string) $row->country,
                'branch' => (string) ($row->branch ?? ''),
                'department' => (string) ($row->department ?? ''),
                'job_title' => (string) ($row->job_title ?? ''),
                'status' => (string) $row->status,
                'hire_date' => $hireStr,
                'completed_years' => $tenure['years'],
                'completed_months' => $tenure['months'],
                'tenure_display' => $tenure['display'],
                'tenure_band' => $tenure['band'],
                'next_anniversary_date' => $anniversary['next_date'] ?? '',
                'upcoming_anniversary_year' => $anniversary['milestone_year'] ?? null,
                'days_until_anniversary' => $anniversary['days_until'] ?? null,
                'date_of_birth' => $dobStr ?? '',
                'next_birthday_date' => $birthday['next_date'] ?? '',
                'days_until_birthday' => $birthday['days_until'] ?? null,
                'customer_or_project' => $proj !== null ? (string) $proj->project_name : (string) ($row->company_name ?? ''),
                'project_start_date' => $projStart ?? '',
                'project_tenure' => $projDur !== null ? $projDur['display'] : '—',
            ];
        }

        return $out;
    }

    /**
     * Profile Completeness & Compliance Audit dataset.
     *
     * @return array<int, array<string, mixed>>
     */
    public function buildProfileCompletenessDataset(User $user, ?int $filterEntityId = null): array
    {
        $scope = $this->resolveScope($user, $filterEntityId);

        $rows = $this->applyEmploymentScope(
            DB::table('employments')
                ->join('persons', 'persons.id', '=', 'employments.person_id')
                ->join('legal_entities', 'legal_entities.id', '=', 'employments.legal_entity_id')
                ->join('countries', 'countries.id', '=', 'legal_entities.country_id')
                ->join('employment_statuses', 'employment_statuses.id', '=', 'employments.employment_status_id')
                ->leftJoin('employee_assignments as ea', static function ($join): void {
                    $join->on('ea.employment_id', '=', 'employments.id')
                        ->where('ea.is_primary', '=', true)
                        ->whereNull('ea.effective_to');
                })
                ->leftJoin('branches', 'branches.id', '=', 'ea.branch_id')
                ->leftJoin('departments', 'departments.id', '=', 'ea.department_id')
                ->leftJoin('job_positions', 'job_positions.id', '=', 'ea.job_position_id'),
            $scope
        )
            ->whereIn('employment_statuses.code', ['active', 'probation'])
            ->select([
                'employments.id as employment_id',
                'employments.person_id',
                'employments.employee_number',
                'persons.first_name',
                'persons.last_name',
                'persons.date_of_birth',
                'persons.gender_code',
                'legal_entities.code as legal_entity',
                'countries.name as country',
                'branches.name as branch',
                'departments.name as department',
                'job_positions.title as job_title',
                'employment_statuses.name as status',
                'ea.id as assignment_id',
            ])
            ->orderBy('employments.employee_number')
            ->get();

        $empIds = $rows->pluck('employment_id')->all();
        $personIds = $rows->pluck('person_id')->all();
        $assignmentIds = $rows->pluck('assignment_id')->filter()->all();

        $bankEmpSet = $empIds !== [] && Schema::hasTable('employee_bank_accounts')
            ? array_flip(DB::table('employee_bank_accounts')->whereIn('employment_id', $empIds)->whereNull('deleted_at')->distinct()->pluck('employment_id')->all())
            : [];
        $idPersonSet = $personIds !== [] && Schema::hasTable('person_identifiers')
            ? array_flip(DB::table('person_identifiers')->whereIn('person_id', $personIds)->distinct()->pluck('person_id')->all())
            : [];
        $ecPersonSet = $personIds !== [] && Schema::hasTable('emergency_contacts')
            ? array_flip(DB::table('emergency_contacts')->whereIn('person_id', $personIds)->distinct()->pluck('person_id')->all())
            : [];
        $mgrAssignSet = $assignmentIds !== [] && Schema::hasTable('assignment_managers')
            ? array_flip(DB::table('assignment_managers')->whereIn('employee_assignment_id', $assignmentIds)->whereNull('effective_to')->distinct()->pluck('employee_assignment_id')->all())
            : [];

        $out = [];
        foreach ($rows as $row) {
            $hasDob = ! empty($row->date_of_birth);
            $hasGender = trim((string) ($row->gender_code ?? '')) !== '';
            $hasBank = isset($bankEmpSet[(int) $row->employment_id]);
            $hasGovId = isset($idPersonSet[(int) $row->person_id]);
            $hasEc = isset($ecPersonSet[(int) $row->person_id]);
            $hasMgr = $row->assignment_id !== null && isset($mgrAssignSet[(int) $row->assignment_id]);

            $missing = [];
            if (! $hasDob) {
                $missing[] = 'DOB';
            }
            if (! $hasGender) {
                $missing[] = 'Gender';
            }
            if (! $hasBank) {
                $missing[] = 'Bank';
            }
            if (! $hasGovId) {
                $missing[] = 'Gov/Tax ID';
            }
            if (! $hasEc) {
                $missing[] = 'Emergency Contact';
            }
            if (! $hasMgr) {
                $missing[] = 'Manager';
            }

            $score = (int) round(((6 - count($missing)) / 6) * 100);

            $out[] = [
                'employee_number' => (string) $row->employee_number,
                'first_name' => (string) $row->first_name,
                'last_name' => (string) ($row->last_name ?? ''),
                'legal_entity' => (string) $row->legal_entity,
                'country' => (string) $row->country,
                'branch' => (string) ($row->branch ?? ''),
                'department' => (string) ($row->department ?? ''),
                'job_title' => (string) ($row->job_title ?? ''),
                'status' => (string) $row->status,
                'has_dob' => $hasDob ? 'Yes' : 'No',
                'has_gender' => $hasGender ? 'Yes' : 'No',
                'has_bank_account' => $hasBank ? 'Yes' : 'No',
                'has_gov_id' => $hasGovId ? 'Yes' : 'No',
                'has_emergency_contact' => $hasEc ? 'Yes' : 'No',
                'has_manager' => $hasMgr ? 'Yes' : 'No',
                'completeness_pct' => "{$score}%",
                'missing_count' => count($missing),
                'missing_fields' => $missing !== [] ? implode(', ', $missing) : 'Complete',
            ];
        }

        usort($out, static fn (array $a, array $b): int => $b['missing_count'] <=> $a['missing_count']);

        return $out;
    }

    /**
     * Manager Span of Control dataset.
     *
     * @return array<int, array<string, mixed>>
     */
    public function buildSpanOfControlDataset(User $user, ?int $filterEntityId = null): array
    {
        $scope = $this->resolveScope($user, $filterEntityId);

        $counts = DB::table('assignment_managers as am')
            ->join('employee_assignments as ea', 'ea.id', '=', 'am.employee_assignment_id')
            ->join('employments as report_emp', 'report_emp.id', '=', 'ea.employment_id')
            ->whereNull('am.effective_to')
            ->whereNull('ea.effective_to')
            ->whereNull('report_emp.deleted_at')
            ->select([
                'am.manager_employment_id',
                DB::raw('COUNT(DISTINCT report_emp.id) as direct_reports'),
            ])
            ->groupBy('am.manager_employment_id')
            ->pluck('direct_reports', 'manager_employment_id')
            ->all();

        $mgrIds = array_map('intval', array_keys($counts));
        if ($mgrIds === []) {
            return [];
        }

        $managers = $this->applyEmploymentScope(
            DB::table('employments')
                ->join('persons', 'persons.id', '=', 'employments.person_id')
                ->join('legal_entities', 'legal_entities.id', '=', 'employments.legal_entity_id')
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
                ->whereIn('employments.id', $mgrIds),
            $scope
        )
            ->select([
                'employments.id',
                'employments.employee_number',
                'persons.first_name',
                'persons.last_name',
                'legal_entities.code as legal_entity',
                'countries.name as country',
                'branches.name as branch',
                'departments.name as department',
                'job_positions.title as job_title',
                'employment_statuses.name as status',
            ])
            ->get();

        $out = [];
        foreach ($managers as $m) {
            $out[] = [
                'employee_number' => (string) $m->employee_number,
                'first_name' => (string) $m->first_name,
                'last_name' => (string) ($m->last_name ?? ''),
                'legal_entity' => (string) $m->legal_entity,
                'country' => (string) $m->country,
                'branch' => (string) ($m->branch ?? ''),
                'department' => (string) ($m->department ?? ''),
                'job_title' => (string) ($m->job_title ?? ''),
                'direct_reports' => (int) ($counts[$m->id] ?? 0),
                'status' => (string) $m->status,
            ];
        }

        usort($out, static fn (array $a, array $b): int => $b['direct_reports'] <=> $a['direct_reports']);

        return $out;
    }

    /**
     * Attrition, Separations & Rehire Eligibility dataset.
     *
     * @return array<int, array<string, mixed>>
     */
    public function buildAttritionDataset(User $user, ?int $filterEntityId = null): array
    {
        if (! Schema::hasTable('employee_terminations')) {
            return [];
        }

        $scope = $this->resolveScope($user, $filterEntityId);

        $rows = $this->applyEmploymentScope(
            DB::table('employee_terminations as et')
                ->join('employments', 'employments.id', '=', 'et.employment_id')
                ->join('persons', 'persons.id', '=', 'employments.person_id')
                ->join('legal_entities', 'legal_entities.id', '=', 'employments.legal_entity_id')
                ->join('countries', 'countries.id', '=', 'legal_entities.country_id')
                ->leftJoin('termination_reasons as tr', 'tr.id', '=', 'et.termination_reason_id')
                ->leftJoin('employee_assignments as ea', static function ($join): void {
                    $join->on('ea.employment_id', '=', 'employments.id')
                        ->where('ea.is_primary', '=', true);
                })
                ->leftJoin('departments', 'departments.id', '=', 'ea.department_id')
                ->leftJoin('job_positions', 'job_positions.id', '=', 'ea.job_position_id'),
            $scope
        )
            ->select([
                'et.id',
                'employments.employee_number',
                'persons.first_name',
                'persons.last_name',
                'legal_entities.code as legal_entity',
                'countries.name as country',
                'departments.name as department',
                'job_positions.title as job_title',
                'employments.hire_date',
                'et.last_working_date',
                'et.termination_effective_date',
                'tr.name as termination_reason',
                'et.is_eligible_for_rehire',
                'et.status',
            ])
            ->orderByDesc('et.termination_effective_date')
            ->get()
            ->unique('id');

        $out = [];
        foreach ($rows as $row) {
            $hireStr = substr((string) ($row->hire_date ?? ''), 0, 10);
            $exitStr = substr((string) ($row->termination_effective_date ?? ''), 0, 10);
            $refEnd = preg_match('/^\d{4}-\d{2}-\d{2}$/', $exitStr) === 1
                ? CarbonImmutable::createFromFormat('Y-m-d', $exitStr, 'UTC')
                : CarbonImmutable::now('UTC')->startOfDay();
            $tenure = $this->calculateDuration($hireStr, $refEnd);

            $out[] = [
                'employee_number' => (string) $row->employee_number,
                'first_name' => (string) $row->first_name,
                'last_name' => (string) ($row->last_name ?? ''),
                'legal_entity' => (string) $row->legal_entity,
                'country' => (string) $row->country,
                'department' => (string) ($row->department ?? ''),
                'job_title' => (string) ($row->job_title ?? ''),
                'hire_date' => $hireStr,
                'last_working_date' => substr((string) ($row->last_working_date ?? ''), 0, 10),
                'termination_effective_date' => $exitStr,
                'tenure_at_exit' => $tenure['display'],
                'termination_reason' => (string) ($row->termination_reason ?? 'Unspecified'),
                'rehire_eligible' => (bool) $row->is_eligible_for_rehire ? 'Yes' : 'No',
                'status' => (string) $row->status,
            ];
        }

        return $out;
    }

    /**
     * Upcoming Probation, Contract & Document Expiry Radar (next 30 / 60 days).
     *
     * @param  array{is_manager_only:bool,managed_ids:array<int,int>,allowed_entity_ids:array<int,int>|null}  $scope
     * @return array<string, int>
     */
    private function buildExpiryRadar(array $scope): array
    {
        $todayStr = CarbonImmutable::now('UTC')->toDateString();
        $in30Str = CarbonImmutable::now('UTC')->addDays(30)->toDateString();
        $in60Str = CarbonImmutable::now('UTC')->addDays(60)->toDateString();

        $docsExpired = 0;
        $docsNext60 = 0;
        if (Schema::hasTable('employee_documents')) {
            $docsExpired = (int) $this->applyEmploymentScope(
                DB::table('employee_documents')->join('employments', 'employments.id', '=', 'employee_documents.employment_id'),
                $scope
            )
                ->whereNull('employee_documents.deleted_at')
                ->whereNotNull('employee_documents.expiry_date')
                ->where('employee_documents.expiry_date', '<', $todayStr)
                ->count();

            $docsNext60 = (int) $this->applyEmploymentScope(
                DB::table('employee_documents')->join('employments', 'employments.id', '=', 'employee_documents.employment_id'),
                $scope
            )
                ->whereNull('employee_documents.deleted_at')
                ->whereNotNull('employee_documents.expiry_date')
                ->whereBetween('employee_documents.expiry_date', [$todayStr, $in60Str])
                ->count();
        }

        $contractsNext60 = 0;
        if (Schema::hasTable('employment_contracts')) {
            $contractsNext60 = (int) $this->applyEmploymentScope(
                DB::table('employment_contracts')->join('employments', 'employments.id', '=', 'employment_contracts.employment_id'),
                $scope
            )
                ->where('employment_contracts.status', 'active')
                ->whereNotNull('employment_contracts.end_date')
                ->whereBetween('employment_contracts.end_date', [$todayStr, $in60Str])
                ->count();
        }

        $probationsNext30 = 0;
        if (Schema::hasTable('probation_periods')) {
            $endCol = Schema::hasColumn('probation_periods', 'initial_end_date')
                ? 'initial_end_date'
                : (Schema::hasColumn('probation_periods', 'end_date') ? 'end_date' : null);

            if ($endCol !== null) {
                $q = $this->applyEmploymentScope(
                    DB::table('probation_periods')->join('employments', 'employments.id', '=', 'probation_periods.employment_id'),
                    $scope
                )
                    ->whereNotNull("probation_periods.{$endCol}")
                    ->where("probation_periods.{$endCol}", '<=', $in30Str);

                if (Schema::hasColumn('probation_periods', 'outcome')) {
                    $q->where('probation_periods.outcome', 'pending');
                }
                $probationsNext30 = (int) $q->count();
            }
        }

        return [
            'documents_expired' => $docsExpired,
            'documents_expiring_60d' => $docsNext60,
            'contracts_expiring_60d' => $contractsNext60,
            'probations_due_30d' => $probationsNext30,
        ];
    }

    /**
     * Calculate exact calendar years/months and tenure band.
     *
     * @return array{years:int,months:int,display:string,band:string}
     */
    private function calculateDuration(string $startDateStr, CarbonImmutable $endDate): array
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDateStr) !== 1) {
            return ['years' => 0, 'months' => 0, 'display' => '—', 'band' => '< 1 Year'];
        }

        $start = CarbonImmutable::createFromFormat('Y-m-d', $startDateStr, 'UTC')->startOfDay();
        if ($start->gt($endDate)) {
            return ['years' => 0, 'months' => 0, 'display' => 'Future Start', 'band' => 'Future Hire'];
        }

        $diff = $start->diff($endDate);
        $years = (int) $diff->y;
        $months = (int) $diff->m;

        $band = match (true) {
            $years < 1 => '< 1 Year',
            $years < 3 => '1–3 Years',
            $years < 5 => '3–5 Years',
            default => '5+ Years',
        };

        $display = $years > 0
            ? "{$years}y {$months}m"
            : ($months > 0 ? "{$months}m {$diff->d}d" : "{$diff->d}d");

        return [
            'years' => $years,
            'months' => $months,
            'display' => $display,
            'band' => $band,
        ];
    }

    /**
     * Calculate next calendar anniversary or birthday (safe for Feb 29).
     *
     * @return array{next_date:string,days_until:int,milestone_year:int}|null
     */
    private function calculateNextOccurrence(string $originDateStr, CarbonImmutable $today, bool $requireFutureOrAnniversaryYear): ?array
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $originDateStr, $m) !== 1) {
            return null;
        }

        $origYear = (int) $m[1];
        $month = (int) $m[2];
        $day = (int) $m[3];

        $year = max($today->year, $requireFutureOrAnniversaryYear ? $origYear + 1 : $today->year);
        $candidate = $this->safeCalendarDate($year, $month, $day);

        if ($candidate->lt($today)) {
            $year++;
            $candidate = $this->safeCalendarDate($year, $month, $day);
        }

        return [
            'next_date' => $candidate->toDateString(),
            'days_until' => (int) $today->diffInDays($candidate, false),
            'milestone_year' => max(1, $year - $origYear),
        ];
    }

    private function safeCalendarDate(int $year, int $month, int $day): CarbonImmutable
    {
        $first = CarbonImmutable::create($year, $month, 1, 0, 0, 0, 'UTC');
        $safeDay = min($day, $first->daysInMonth);

        return CarbonImmutable::create($year, $month, $safeDay, 0, 0, 0, 'UTC');
    }
}
