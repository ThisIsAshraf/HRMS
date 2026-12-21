<?php

declare(strict_types=1);

namespace App\Domains\Reporting\Services;

use App\Domains\Administration\Services\SystemSettingsService;
use App\Domains\Identity\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CompensationProgressionService
{
    public function __construct(
        private readonly WorkforceAnalyticsService $analyticsService,
        private readonly SystemSettingsService $settingsService,
    ) {}

    /**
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
     * Resolve base reporting currency and currency-to-base FX map from Site Settings (+ DB fallback).
     *
     * @return array{base_currency:string,rates:array<string,float>}
     */
    public function fxConfiguration(): array
    {
        $cfg = $this->settingsService->allSettings();
        $baseCurrency = strtoupper(trim((string) ($cfg['base_reporting_currency'] ?? 'USD'))) ?: 'USD';

        $rates = [];
        $decoded = json_decode((string) ($cfg['exchange_rates'] ?? '{}'), true);
        if (is_array($decoded)) {
            foreach ($decoded as $code => $rate) {
                $k = strtoupper(trim((string) $code));
                $v = (float) $rate;
                if ($k !== '' && $v > 0) {
                    $rates[$k] = $v;
                }
            }
        }

        if (! isset($rates['USD'])) {
            $rates['USD'] = 1.0;
        }
        if (! isset($rates[$baseCurrency])) {
            $rates[$baseCurrency] = 1.0;
        }

        // Optional fallback from exchange_rates table for currencies missing in Site Settings JSON
        if (Schema::hasTable('exchange_rates') && Schema::hasTable('currencies')) {
            $baseId = (int) (DB::table('currencies')->where('code', $baseCurrency)->value('id') ?? 0);
            if ($baseId > 0) {
                $dbRates = DB::table('exchange_rates as er')
                    ->join('currencies as fc', 'fc.id', '=', 'er.from_currency_id')
                    ->join('currencies as tc', 'tc.id', '=', 'er.to_currency_id')
                    ->where('er.from_currency_id', $baseId)
                    ->orderByDesc('er.effective_date')
                    ->get(['tc.code as to_code', 'er.rate']);

                foreach ($dbRates as $r) {
                    $k = strtoupper(trim((string) $r->to_code));
                    if ($k !== '' && ! isset($rates[$k]) && (float) $r->rate > 0) {
                        $rates[$k] = (float) $r->rate * $rates[$baseCurrency];
                    }
                }
            }
        }

        return [
            'base_currency' => $baseCurrency,
            'rates' => $rates,
        ];
    }

    /**
     * Convert a local currency amount into the configured base reporting currency.
     *
     * @param  array{base_currency:string,rates:array<string,float>}  $fx
     * @return array{amount:float,converted:bool}
     */
    public function convertToBase(float $amount, string $currencyCode, array $fx): array
    {
        $from = strtoupper(trim($currencyCode));
        $base = $fx['base_currency'];

        if ($amount == 0.0 || $from === '' || $from === $base) {
            return ['amount' => round($amount, 2), 'converted' => true];
        }

        $fromRate = $fx['rates'][$from] ?? null;
        $baseRate = $fx['rates'][$base] ?? 1.0;

        if ($fromRate !== null && $fromRate > 0 && $baseRate > 0) {
            return [
                'amount' => round(($amount / $fromRate) * $baseRate, 2),
                'converted' => true,
            ];
        }

        return ['amount' => round($amount, 2), 'converted' => false];
    }

    /**
     * Build complete Phase 2 analytics bundle:
     *  - progressionRows (Initial vs Current salary, promotions with/without raise, raise %)
     *  - eventRows (Chronological ledger of promotions & salary revisions)
     *  - fxSummary (FX-normalized payroll cost by Country/Entity, Dept, Title & Gender Pay Equity)
     *
     * @return array<string, mixed>
     */
    public function buildAll(User $user, ?int $filterEntityId = null): array
    {
        $scope = $this->analyticsService->resolveScope($user, $filterEntityId);
        $genderMap = $this->analyticsService->genderLabelMap();
        $fx = $this->fxConfiguration();
        $prefix = strtoupper(trim((string) ($this->settingsService->allSettings()['org_prefix'] ?? 'NSG'))) ?: 'NSG';

        $employees = $this->applyEmploymentScope(
            DB::table('employments')
                ->join('persons', 'persons.id', '=', 'employments.person_id')
                ->join('legal_entities', 'legal_entities.id', '=', 'employments.legal_entity_id')
                ->join('countries', 'countries.id', '=', 'legal_entities.country_id')
                ->join('currencies as entity_cur', 'entity_cur.id', '=', 'legal_entities.base_currency_id')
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
                'employments.id as employment_id',
                'employments.uuid as employment_uuid',
                'employments.employee_number',
                'employments.hire_date',
                'persons.first_name',
                'persons.last_name',
                'persons.gender_code',
                'legal_entities.id as legal_entity_id',
                'legal_entities.code as legal_entity',
                'legal_entities.legal_name',
                'countries.name as country',
                'entity_cur.code as entity_currency',
                'branches.name as branch',
                'departments.name as department',
                'job_positions.title as current_job_title',
                'employment_statuses.code as status_code',
                'employment_statuses.name as status',
            ])
            ->orderBy('employments.employee_number')
            ->get();

        $empIds = $employees->pluck('employment_id')->map(static fn ($v): int => (int) $v)->all();

        // Load compensations grouped by employment_id
        $compsByEmp = [];
        if ($empIds !== [] && Schema::hasTable('employee_compensations')) {
            $compRows = DB::table('employee_compensations as ec')
                ->leftJoin('currencies as cur', 'cur.id', '=', 'ec.currency_id')
                ->whereIn('ec.employment_id', $empIds)
                ->select([
                    'ec.id',
                    'ec.employment_id',
                    'ec.basic_salary_amount',
                    'ec.gross_salary_amount',
                    'ec.effective_from',
                    'ec.effective_to',
                    'ec.status',
                    'cur.code as currency_code',
                ])
                ->orderBy('ec.effective_from')
                ->orderBy('ec.id')
                ->get();

            foreach ($compRows as $c) {
                $compsByEmp[(int) $c->employment_id][] = $c;
            }
        }

        // Load explicit salary_revision_history grouped by employment_id
        $revisionsByEmp = [];
        if ($empIds !== [] && Schema::hasTable('salary_revision_history')) {
            $revRows = DB::table('salary_revision_history')
                ->whereIn('employment_id', $empIds)
                ->orderBy('effective_date')
                ->orderBy('id')
                ->get();

            foreach ($revRows as $rv) {
                $revisionsByEmp[(int) $rv->employment_id][] = $rv;
            }
        }

        // Load job position titles map
        $positionTitles = Schema::hasTable('job_positions')
            ? DB::table('job_positions')->pluck('title', 'id')->all()
            : [];

        // Load explicit employee_promotions grouped by employment_id
        $promosByEmp = [];
        if ($empIds !== [] && Schema::hasTable('employee_promotions')) {
            $promoRows = DB::table('employee_promotions')
                ->whereIn('employment_id', $empIds)
                ->whereIn('status', ['approved', 'applied'])
                ->orderBy('effective_date')
                ->orderBy('id')
                ->get();

            foreach ($promoRows as $p) {
                $promosByEmp[(int) $p->employment_id][] = $p;
            }
        }

        // Load all primary assignments to capture initial job title & position-change promotions
        $assignmentsByEmp = [];
        if ($empIds !== [] && Schema::hasTable('employee_assignments')) {
            $assignRows = DB::table('employee_assignments')
                ->whereIn('employment_id', $empIds)
                ->where('is_primary', true)
                ->orderBy('effective_from')
                ->orderBy('id')
                ->get([
                    'id',
                    'employment_id',
                    'job_position_id',
                    'effective_from',
                    'change_reason',
                ]);

            foreach ($assignRows as $a) {
                $assignmentsByEmp[(int) $a->employment_id][] = $a;
            }
        }

        $progressionRows = [];
        $allEvents = [];

        $fxByEntity = [];
        $fxByDept = [];
        $fxByTitle = [];
        $fxByGender = [];
        $totalMonthlyBase = 0.0;
        $activeCompCount = 0;
        $unconvertedCurrencies = [];

        $kpiPromotionsTotal = 0;
        $kpiPromotionsWithRaise = 0;
        $kpiPromotionsWithoutRaise = 0;
        $kpiMeritRaises = 0;
        $raisePercentages = [];

        foreach ($employees as $emp) {
            $eid = (int) $emp->employment_id;
            $genderLabel = $this->analyticsService->formatGenderLabel($emp->gender_code, $genderMap);
            $comps = $compsByEmp[$eid] ?? [];
            $assignments = $assignmentsByEmp[$eid] ?? [];

            $initialTitle = $assignments !== []
                ? (string) ($positionTitles[(int) ($assignments[0]->job_position_id ?? 0)] ?? ($emp->current_job_title ?? '—'))
                : (string) ($emp->current_job_title ?? '—');
            $currentTitle = (string) ($emp->current_job_title ?? $initialTitle);

            // 1. Build unified salary revisions list (explicit history + derived sequential comp diffs)
            $explicitRevs = $revisionsByEmp[$eid] ?? [];
            $coveredNewCompIds = [];
            $salaryRevisions = [];

            foreach ($explicitRevs as $rv) {
                $coveredNewCompIds[(int) $rv->new_compensation_id] = true;
                $prevAmt = $rv->previous_gross_amount !== null ? (float) $rv->previous_gross_amount : null;
                $newAmt = (float) $rv->new_gross_amount;
                $pct = $rv->increment_percentage !== null
                    ? (float) $rv->increment_percentage
                    : ($prevAmt !== null && $prevAmt > 0 ? round((($newAmt - $prevAmt) / $prevAmt) * 100, 2) : null);

                // Ignore pure initial salary entries in "revisions" unless previous_gross_amount exists
                if ($prevAmt === null) {
                    continue;
                }

                $salaryRevisions[] = [
                    'date' => substr((string) $rv->effective_date, 0, 10),
                    'prev_gross' => $prevAmt,
                    'new_gross' => $newAmt,
                    'diff' => round($newAmt - $prevAmt, 2),
                    'pct' => $pct !== null ? round($pct, 2) : 0.0,
                    'reason' => trim((string) $rv->revision_reason) ?: 'Salary Revision',
                    'matched' => false,
                ];
            }

            // Backfill derived revisions from sequential employee_compensations rows not in salary_revision_history
            if (count($comps) > 1) {
                for ($i = 1; $i < count($comps); $i++) {
                    $prevC = $comps[$i - 1];
                    $currC = $comps[$i];
                    if (isset($coveredNewCompIds[(int) $currC->id])) {
                        continue;
                    }
                    $prevAmt = (float) $prevC->gross_salary_amount;
                    $newAmt = (float) $currC->gross_salary_amount;
                    $pct = $prevAmt > 0 ? round((($newAmt - $prevAmt) / $prevAmt) * 100, 2) : 0.0;

                    $salaryRevisions[] = [
                        'date' => substr((string) $currC->effective_from, 0, 10),
                        'prev_gross' => $prevAmt,
                        'new_gross' => $newAmt,
                        'diff' => round($newAmt - $prevAmt, 2),
                        'pct' => $pct,
                        'reason' => $newAmt > $prevAmt ? 'Salary Raise' : ($newAmt < $prevAmt ? 'Salary Adjustment' : 'Structure Update'),
                        'matched' => false,
                    ];
                }
            }

            usort($salaryRevisions, static fn (array $a, array $b): int => strcmp($a['date'], $b['date']));

            // 2. Build unified promotion list (explicit employee_promotions + position-change assignments with promotion reason)
            $promotions = [];
            $promoDedup = [];

            foreach ($promosByEmp[$eid] ?? [] as $p) {
                $pDate = substr((string) $p->effective_date, 0, 10);
                $toPosId = (int) $p->to_job_position_id;
                $dedupKey = "{$pDate}|{$toPosId}";
                $promoDedup[$dedupKey] = true;

                $promotions[] = [
                    'date' => $pDate,
                    'from_title' => (string) ($positionTitles[(int) ($p->from_job_position_id ?? 0)] ?? '—'),
                    'to_title' => (string) ($positionTitles[$toPosId] ?? '—'),
                    'reason' => trim((string) ($p->justification ?? '')) ?: 'Promotion',
                ];
            }

            if (count($assignments) > 1) {
                for ($i = 1; $i < count($assignments); $i++) {
                    $prevA = $assignments[$i - 1];
                    $currA = $assignments[$i];
                    $aDate = substr((string) $currA->effective_from, 0, 10);
                    $toPosId = (int) ($currA->job_position_id ?? 0);
                    $fromPosId = (int) ($prevA->job_position_id ?? 0);
                    $reasonStr = trim((string) ($currA->change_reason ?? ''));

                    $isPromoByReason = str_contains(strtolower($reasonStr), 'promot');
                    $isTitleUpgrade = $toPosId > 0 && $fromPosId > 0 && $toPosId !== $fromPosId && $isPromoByReason;

                    if (! $isPromoByReason && ! $isTitleUpgrade) {
                        continue;
                    }

                    $dedupKey = "{$aDate}|{$toPosId}";
                    if (isset($promoDedup[$dedupKey])) {
                        continue;
                    }
                    $promoDedup[$dedupKey] = true;

                    $promotions[] = [
                        'date' => $aDate,
                        'from_title' => (string) ($positionTitles[$fromPosId] ?? '—'),
                        'to_title' => (string) ($positionTitles[$toPosId] ?? '—'),
                        'reason' => $reasonStr !== '' ? $reasonStr : 'Promotion',
                    ];
                }
            }

            usort($promotions, static fn (array $a, array $b): int => strcmp($a['date'], $b['date']));

            // 3. Initial & Current Compensation
            $initialComp = null;
            foreach ($comps as $c) {
                if ((float) $c->gross_salary_amount > 0 || (float) $c->basic_salary_amount > 0) {
                    $initialComp = $c;
                    break;
                }
            }
            $initialComp = $initialComp ?? ($comps[0] ?? null);
            $activeComp = null;
            foreach (array_reverse($comps) as $c) {
                if ((string) $c->status === 'active') {
                    $activeComp = $c;
                    break;
                }
            }
            $currentComp = $activeComp ?? ($comps !== [] ? $comps[count($comps) - 1] : null);

            $currencyCode = strtoupper(trim((string) ($currentComp->currency_code ?? $initialComp->currency_code ?? $emp->entity_currency ?? 'USD')));
            $initialBasic = $initialComp !== null ? (float) $initialComp->basic_salary_amount : null;
            $initialGross = $initialComp !== null ? (float) $initialComp->gross_salary_amount : null;
            $initialSalaryDate = $initialComp !== null ? substr((string) $initialComp->effective_from, 0, 10) : '';

            $currentBasic = $currentComp !== null ? (float) $currentComp->basic_salary_amount : null;
            $currentGross = $currentComp !== null ? (float) $currentComp->gross_salary_amount : null;
            $currentSalaryDate = $currentComp !== null ? substr((string) $currentComp->effective_from, 0, 10) : '';

            $totalRaiseAmt = ($initialGross !== null && $currentGross !== null)
                ? round($currentGross - $initialGross, 2)
                : null;
            $totalRaisePct = ($initialGross !== null && $initialGross > 0 && $currentGross !== null)
                ? round((($currentGross - $initialGross) / $initialGross) * 100, 2)
                : null;

            // 4. Match Promotions against Salary Revisions (±14 days window)
            $empPromosWithRaise = 0;
            $empPromosWithoutRaise = 0;
            $empMeritRaises = 0;
            $lastPromoDate = '';
            $lastPromoSummary = 'None';
            $lastRaiseDate = '';
            $lastRaisePct = null;

            foreach ($promotions as $promo) {
                $pCarbon = preg_match('/^\d{4}-\d{2}-\d{2}$/', $promo['date']) === 1
                    ? CarbonImmutable::createFromFormat('Y-m-d', $promo['date'], 'UTC')
                    : null;

                $matchedIdx = null;
                $bestDayDiff = 999;

                foreach ($salaryRevisions as $idx => $rev) {
                    if ($rev['matched'] || $pCarbon === null || preg_match('/^\d{4}-\d{2}-\d{2}$/', $rev['date']) !== 1) {
                        continue;
                    }
                    $rCarbon = CarbonImmutable::createFromFormat('Y-m-d', $rev['date'], 'UTC');
                    $dayDiff = (int) abs($pCarbon->diffInDays($rCarbon, false));
                    $window = str_contains(strtolower($rev['reason']), 'promot') ? 30 : 14;
                    if ($dayDiff <= $window && $dayDiff < $bestDayDiff) {
                        $bestDayDiff = $dayDiff;
                        $matchedIdx = $idx;
                    }
                }

                $kpiPromotionsTotal++;
                $lastPromoDate = $promo['date'];

                if ($matchedIdx !== null) {
                    $salaryRevisions[$matchedIdx]['matched'] = true;
                    $rev = $salaryRevisions[$matchedIdx];
                    $hasRaise = $rev['diff'] > 0;

                    if ($hasRaise) {
                        $empPromosWithRaise++;
                        $kpiPromotionsWithRaise++;
                        $raisePercentages[] = $rev['pct'];
                        $eventType = 'Promotion With Raise';
                        $lastPromoSummary = sprintf('With Raise (+%.2f%%)', $rev['pct']);
                        $lastRaiseDate = $rev['date'];
                        $lastRaisePct = $rev['pct'];
                    } else {
                        $empPromosWithoutRaise++;
                        $kpiPromotionsWithoutRaise++;
                        $eventType = 'Promotion Without Raise';
                        $lastPromoSummary = 'Without Raise (0%)';
                    }

                    $allEvents[] = [
                        'employment_uuid' => (string) $emp->employment_uuid,
                        'employee_number' => (string) $emp->employee_number,
                        'first_name' => (string) $emp->first_name,
                        'last_name' => (string) ($emp->last_name ?? ''),
                        'gender' => $genderLabel,
                        'country' => (string) $emp->country,
                        'legal_entity' => (string) $emp->legal_entity,
                        'branch' => (string) ($emp->branch ?? ''),
                        'department' => (string) ($emp->department ?? ''),
                        'job_title' => $promo['to_title'],
                        'status' => (string) $emp->status,
                        'event_date' => $promo['date'],
                        'event_type' => $eventType,
                        'previous_title' => $promo['from_title'],
                        'new_title' => $promo['to_title'],
                        'currency' => $currencyCode,
                        'previous_gross' => number_format($rev['prev_gross'], 2, '.', ''),
                        'new_gross' => number_format($rev['new_gross'], 2, '.', ''),
                        'raise_amount' => number_format($rev['diff'], 2, '.', ''),
                        'raise_pct' => sprintf('%+.2f%%', $rev['pct']),
                        'raise_pct_num' => $rev['pct'],
                        'reason' => $promo['reason'] !== 'Promotion' ? $promo['reason'] : $rev['reason'],
                    ];
                } else {
                    $empPromosWithoutRaise++;
                    $kpiPromotionsWithoutRaise++;
                    $lastPromoSummary = 'Without Raise (0%)';

                    // Find salary active on promotion date for context
                    $salaryAtPromo = $this->findGrossAtDate($comps, $promo['date']);

                    $allEvents[] = [
                        'employment_uuid' => (string) $emp->employment_uuid,
                        'employee_number' => (string) $emp->employee_number,
                        'first_name' => (string) $emp->first_name,
                        'last_name' => (string) ($emp->last_name ?? ''),
                        'gender' => $genderLabel,
                        'country' => (string) $emp->country,
                        'legal_entity' => (string) $emp->legal_entity,
                        'branch' => (string) ($emp->branch ?? ''),
                        'department' => (string) ($emp->department ?? ''),
                        'job_title' => $promo['to_title'],
                        'status' => (string) $emp->status,
                        'event_date' => $promo['date'],
                        'event_type' => 'Promotion Without Raise',
                        'previous_title' => $promo['from_title'],
                        'new_title' => $promo['to_title'],
                        'currency' => $currencyCode,
                        'previous_gross' => $salaryAtPromo !== null ? number_format($salaryAtPromo, 2, '.', '') : '—',
                        'new_gross' => $salaryAtPromo !== null ? number_format($salaryAtPromo, 2, '.', '') : '—',
                        'raise_amount' => '0.00',
                        'raise_pct' => '0.00%',
                        'raise_pct_num' => 0.0,
                        'reason' => $promo['reason'],
                    ];
                }
            }

            // 5. Remaining unmatched salary revisions (Merit Raise / Salary Adjustment)
            foreach ($salaryRevisions as $rev) {
                if ($rev['matched']) {
                    continue;
                }
                if ($rev['diff'] > 0) {
                    $empMeritRaises++;
                    $kpiMeritRaises++;
                    $raisePercentages[] = $rev['pct'];
                    $eventType = 'Salary Raise (No Promotion)';
                    if ($lastRaiseDate === '' || $rev['date'] >= $lastRaiseDate) {
                        $lastRaiseDate = $rev['date'];
                        $lastRaisePct = $rev['pct'];
                    }
                } elseif ($rev['diff'] < 0) {
                    $eventType = 'Salary Adjustment (Decrease)';
                } else {
                    $eventType = 'Compensation Structure Update';
                }

                $allEvents[] = [
                    'employment_uuid' => (string) $emp->employment_uuid,
                    'employee_number' => (string) $emp->employee_number,
                    'first_name' => (string) $emp->first_name,
                    'last_name' => (string) ($emp->last_name ?? ''),
                    'gender' => $genderLabel,
                    'country' => (string) $emp->country,
                    'legal_entity' => (string) $emp->legal_entity,
                    'branch' => (string) ($emp->branch ?? ''),
                    'department' => (string) ($emp->department ?? ''),
                    'job_title' => $currentTitle,
                    'status' => (string) $emp->status,
                    'event_date' => $rev['date'],
                    'event_type' => $eventType,
                    'previous_title' => $currentTitle,
                    'new_title' => $currentTitle,
                    'currency' => $currencyCode,
                    'previous_gross' => number_format($rev['prev_gross'], 2, '.', ''),
                    'new_gross' => number_format($rev['new_gross'], 2, '.', ''),
                    'raise_amount' => number_format($rev['diff'], 2, '.', ''),
                    'raise_pct' => sprintf('%+.2f%%', $rev['pct']),
                    'raise_pct_num' => $rev['pct'],
                    'reason' => $rev['reason'],
                ];
            }

            // 6. FX-Normalized Active Monthly Payroll Aggregation (active & probation staff with active comp)
            $currentGrossBase = null;
            if ($currentGross !== null) {
                $conv = $this->convertToBase($currentGross, $currencyCode, $fx);
                $currentGrossBase = $conv['amount'];
                if (! $conv['converted']) {
                    $unconvertedCurrencies[$currencyCode] = true;
                }

                if ($activeComp !== null && in_array((string) $emp->status_code, ['active', 'probation'], true)) {
                    $activeCompCount++;
                    $totalMonthlyBase += $currentGrossBase;

                    $entKey = (string) $emp->legal_entity;
                    if (! isset($fxByEntity[$entKey])) {
                        $fxByEntity[$entKey] = [
                            'entity_code' => $entKey,
                            'legal_name' => (string) $emp->legal_name,
                            'country' => (string) $emp->country,
                            'local_currency' => $currencyCode,
                            'staff_count' => 0,
                            'local_monthly_total' => 0.0,
                            'base_monthly_total' => 0.0,
                        ];
                    }
                    $fxByEntity[$entKey]['staff_count']++;
                    $fxByEntity[$entKey]['local_monthly_total'] += $currentGross;
                    $fxByEntity[$entKey]['base_monthly_total'] += $currentGrossBase;

                    $deptKey = trim((string) ($emp->department ?? '')) ?: 'Unassigned Department';
                    if (! isset($fxByDept[$deptKey])) {
                        $fxByDept[$deptKey] = ['department' => $deptKey, 'staff_count' => 0, 'base_monthly_total' => 0.0];
                    }
                    $fxByDept[$deptKey]['staff_count']++;
                    $fxByDept[$deptKey]['base_monthly_total'] += $currentGrossBase;

                    $titleKey = trim($currentTitle) !== '' && $currentTitle !== '—' ? $currentTitle : 'Unassigned Title';
                    if (! isset($fxByTitle[$titleKey])) {
                        $fxByTitle[$titleKey] = ['job_title' => $titleKey, 'staff_count' => 0, 'base_monthly_total' => 0.0];
                    }
                    $fxByTitle[$titleKey]['staff_count']++;
                    $fxByTitle[$titleKey]['base_monthly_total'] += $currentGrossBase;

                    if (! isset($fxByGender[$genderLabel])) {
                        $fxByGender[$genderLabel] = ['gender' => $genderLabel, 'staff_count' => 0, 'base_monthly_total' => 0.0, 'salaries' => []];
                    }
                    $fxByGender[$genderLabel]['staff_count']++;
                    $fxByGender[$genderLabel]['base_monthly_total'] += $currentGrossBase;
                    $fxByGender[$genderLabel]['salaries'][] = $currentGrossBase;
                }
            }

            $progressionRows[] = [
                'employment_uuid' => (string) $emp->employment_uuid,
                'employee_number' => (string) $emp->employee_number,
                'first_name' => (string) $emp->first_name,
                'last_name' => (string) ($emp->last_name ?? ''),
                'gender' => $genderLabel,
                'country' => (string) $emp->country,
                'legal_entity' => (string) $emp->legal_entity,
                'branch' => (string) ($emp->branch ?? ''),
                'department' => (string) ($emp->department ?? ''),
                'initial_job_title' => $initialTitle,
                'job_title' => $currentTitle,
                'status' => (string) $emp->status,
                'hire_date' => substr((string) ($emp->hire_date ?? ''), 0, 10),
                'currency' => $currencyCode,
                'initial_salary_date' => $initialSalaryDate,
                'initial_basic' => $initialBasic !== null ? number_format($initialBasic, 2, '.', '') : '',
                'initial_gross' => $initialGross !== null ? number_format($initialGross, 2, '.', '') : '',
                'current_salary_date' => $currentSalaryDate,
                'current_basic' => $currentBasic !== null ? number_format($currentBasic, 2, '.', '') : '',
                'current_gross' => $currentGross !== null ? number_format($currentGross, 2, '.', '') : '',
                'current_gross_base' => $currentGrossBase !== null ? number_format($currentGrossBase, 2, '.', '') : '',
                'total_raise_amount' => $totalRaiseAmt !== null ? number_format($totalRaiseAmt, 2, '.', '') : '',
                'total_raise_pct' => $totalRaisePct !== null ? sprintf('%+.2f%%', $totalRaisePct) : '—',
                'total_raise_pct_num' => $totalRaisePct,
                'promotions_total' => $empPromosWithRaise + $empPromosWithoutRaise,
                'promotions_with_raise' => $empPromosWithRaise,
                'promotions_without_raise' => $empPromosWithoutRaise,
                'merit_raises_count' => $empMeritRaises,
                'last_promotion_date' => $lastPromoDate,
                'last_promotion_type' => $lastPromoSummary,
                'last_raise_date' => $lastRaiseDate,
                'last_raise_pct' => $lastRaisePct !== null ? sprintf('%+.2f%%', $lastRaisePct) : '—',
            ];
        }

        // Sort events newest first & assign org-prefixed reference numbers
        usort($allEvents, static fn (array $a, array $b): int => strcmp($b['event_date'], $a['event_date']));
        $seq = 1;
        foreach ($allEvents as &$ev) {
            $yr = substr($ev['event_date'], 0, 4) ?: now('UTC')->format('Y');
            $ev['event_ref'] = sprintf('%s-PRG-%s-%04d', $prefix, $yr, $seq++);
        }
        unset($ev);

        // Finalize FX breakdown arrays with averages and medians
        $byEntityList = array_values(array_map(static function (array $r): array {
            $r['local_monthly_total'] = round($r['local_monthly_total'], 2);
            $r['base_monthly_total'] = round($r['base_monthly_total'], 2);
            $r['base_annual_total'] = round($r['base_monthly_total'] * 12, 2);
            $r['avg_base_monthly'] = $r['staff_count'] > 0 ? round($r['base_monthly_total'] / $r['staff_count'], 2) : 0.0;

            return $r;
        }, $fxByEntity));
        usort($byEntityList, static fn (array $a, array $b): int => $b['base_monthly_total'] <=> $a['base_monthly_total']);

        $byDeptList = array_values(array_map(static function (array $r): array {
            $r['base_monthly_total'] = round($r['base_monthly_total'], 2);
            $r['base_annual_total'] = round($r['base_monthly_total'] * 12, 2);
            $r['avg_base_monthly'] = $r['staff_count'] > 0 ? round($r['base_monthly_total'] / $r['staff_count'], 2) : 0.0;

            return $r;
        }, $fxByDept));
        usort($byDeptList, static fn (array $a, array $b): int => $b['base_monthly_total'] <=> $a['base_monthly_total']);

        $byTitleList = array_values(array_map(static function (array $r): array {
            $r['base_monthly_total'] = round($r['base_monthly_total'], 2);
            $r['avg_base_monthly'] = $r['staff_count'] > 0 ? round($r['base_monthly_total'] / $r['staff_count'], 2) : 0.0;

            return $r;
        }, $fxByTitle));
        usort($byTitleList, static fn (array $a, array $b): int => $b['base_monthly_total'] <=> $a['base_monthly_total']);

        $byGenderList = array_values(array_map(static function (array $r): array {
            $salaries = $r['salaries'];
            sort($salaries);
            $cnt = count($salaries);
            $median = 0.0;
            if ($cnt > 0) {
                $mid = intdiv($cnt, 2);
                $median = $cnt % 2 === 0 ? ($salaries[$mid - 1] + $salaries[$mid]) / 2 : $salaries[$mid];
            }

            return [
                'gender' => $r['gender'],
                'staff_count' => $r['staff_count'],
                'base_monthly_total' => round($r['base_monthly_total'], 2),
                'avg_base_monthly' => $r['staff_count'] > 0 ? round($r['base_monthly_total'] / $r['staff_count'], 2) : 0.0,
                'median_base_monthly' => round($median, 2),
            ];
        }, $fxByGender));
        usort($byGenderList, static fn (array $a, array $b): int => $b['staff_count'] <=> $a['staff_count']);

        $avgRaisePct = $raisePercentages !== []
            ? round(array_sum($raisePercentages) / count($raisePercentages), 2)
            : 0.0;

        return [
            'progressionRows' => $progressionRows,
            'eventRows' => $allEvents,
            'fxSummary' => [
                'base_currency' => $fx['base_currency'],
                'rates_used' => $fx['rates'],
                'unconverted_currencies' => array_keys($unconvertedCurrencies),
                'active_compensated_staff' => $activeCompCount,
                'total_monthly_base' => round($totalMonthlyBase, 2),
                'total_annual_base' => round($totalMonthlyBase * 12, 2),
                'avg_monthly_base' => $activeCompCount > 0 ? round($totalMonthlyBase / $activeCompCount, 2) : 0.0,
                'by_entity' => $byEntityList,
                'by_department' => $byDeptList,
                'by_title' => $byTitleList,
                'by_gender' => $byGenderList,
            ],
            'stats' => [
                'employees_with_salary' => count(array_filter($progressionRows, static fn (array $r): bool => $r['current_gross'] !== '')),
                'promotions_total' => $kpiPromotionsTotal,
                'promotions_with_raise' => $kpiPromotionsWithRaise,
                'promotions_without_raise' => $kpiPromotionsWithoutRaise,
                'merit_raises_total' => $kpiMeritRaises,
                'avg_raise_pct' => $avgRaisePct,
            ],
        ];
    }

    /**
     * Export-ready rows for ReportingService dataset: compensation_progression.
     *
     * @return array<int, array<string, mixed>>
     */
    public function buildProgressionDataset(User $user, ?int $filterEntityId = null): array
    {
        $all = $this->buildAll($user, $filterEntityId);

        return array_map(static function (array $r): array {
            unset($r['employment_uuid'], $r['total_raise_pct_num']);

            return $r;
        }, $all['progressionRows']);
    }

    /**
     * Export-ready rows for ReportingService dataset: promotion_raise_events.
     *
     * @return array<int, array<string, mixed>>
     */
    public function buildEventsDataset(User $user, ?int $filterEntityId = null): array
    {
        $all = $this->buildAll($user, $filterEntityId);

        return array_map(static function (array $r): array {
            $ordered = [
                'event_ref' => $r['event_ref'] ?? '',
                'event_date' => $r['event_date'],
                'event_type' => $r['event_type'],
                'employee_number' => $r['employee_number'],
                'first_name' => $r['first_name'],
                'last_name' => $r['last_name'],
                'gender' => $r['gender'],
                'country' => $r['country'],
                'legal_entity' => $r['legal_entity'],
                'department' => $r['department'],
                'previous_title' => $r['previous_title'],
                'new_title' => $r['new_title'],
                'currency' => $r['currency'],
                'previous_gross' => $r['previous_gross'],
                'new_gross' => $r['new_gross'],
                'raise_amount' => $r['raise_amount'],
                'raise_pct' => $r['raise_pct'],
                'reason' => $r['reason'],
                'status' => $r['status'],
            ];

            return $ordered;
        }, $all['eventRows']);
    }

    /**
     * @param  array<int, object>  $comps
     */
    private function findGrossAtDate(array $comps, string $dateStr): ?float
    {
        if ($comps === []) {
            return null;
        }
        $found = null;
        foreach ($comps as $c) {
            $eff = substr((string) ($c->effective_from ?? ''), 0, 10);
            if ($eff !== '' && $eff <= $dateStr) {
                $found = (float) $c->gross_salary_amount;
            }
        }

        return $found ?? (float) $comps[0]->gross_salary_amount;
    }
}
