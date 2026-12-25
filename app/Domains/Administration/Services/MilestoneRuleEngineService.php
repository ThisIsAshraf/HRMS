<?php

declare(strict_types=1);

namespace App\Domains\Administration\Services;

use App\Domains\Identity\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class MilestoneRuleEngineService
{
    public const TRIGGER_TYPES = [
        'hire_date_months',
        'hire_date_days',
        'probation_table',
        'annual_hire_date',
        'annual_dob',
        'contracts_table',
    ];

    public const DELIVERY_MODES = ['digest', 'standalone', 'both', 'dashboard_only'];

    public const STATUS_SCOPES = ['all_active', 'probation_only', 'active_only'];

    public const COLOR_THEMES = ['amber', 'orange', 'emerald', 'sky', 'rose', 'violet', 'slate'];

    public const CATEGORIES = ['probation', 'anniversary', 'birthday', 'contract'];

    public function __construct(
        private readonly SystemSettingsService $settingsService,
        private readonly ScopeAuthorizationService $scopeService,
    ) {}

    /**
     * @return array{stripe:string,bg:string,color:string,border:string}
     */
    public static function themePalette(string $theme): array
    {
        return match ($theme) {
            'orange' => ['stripe' => '#ea580c', 'bg' => '#fff7ed', 'color' => '#9a3412', 'border' => '#fed7aa'],
            'amber' => ['stripe' => '#d97706', 'bg' => '#fffbeb', 'color' => '#92400e', 'border' => '#fde68a'],
            'emerald' => ['stripe' => '#059669', 'bg' => '#ecfdf5', 'color' => '#065f46', 'border' => '#a7f3d0'],
            'sky' => ['stripe' => '#0284c7', 'bg' => '#eff6ff', 'color' => '#1e40af', 'border' => '#bfdbfe'],
            'rose' => ['stripe' => '#dc2626', 'bg' => '#fef2f2', 'color' => '#991b1b', 'border' => '#fecaca'],
            'violet' => ['stripe' => '#7c3aed', 'bg' => '#f5f3ff', 'color' => '#5b21b6', 'border' => '#ddd6fe'],
            default => ['stripe' => '#475569', 'bg' => '#f8fafc', 'color' => '#1e293b', 'border' => '#cbd5e1'],
        };
    }

    /**
     * @param  array<string, mixed>  $allSettings
     * @return array<int, array<string, mixed>>
     */
    public function defaultRules(array $allSettings = []): array
    {
        $baseLead = max(1, min(90, (int) ($allSettings['milestone_lead_days'] ?? 14)));
        $probEnabled = ($allSettings['milestone_probation_email_enabled'] ?? '1') === '1';
        $annivEnabled = ($allSettings['milestone_anniversary_email_enabled'] ?? '1') === '1';
        $bdayEnabled = ($allSettings['milestone_birthday_email_enabled'] ?? '1') === '1';
        $ctrEnabled = ($allSettings['milestone_contract_email_enabled'] ?? '1') === '1';

        return [
            [
                'code' => 'probation_3m',
                'title' => '3-Month Probation Completions',
                'badge_label' => '3-Month Probation Completing',
                'category' => 'probation',
                'trigger_type' => 'hire_date_months',
                'offset_value' => 3,
                'lead_days' => $baseLead,
                'overdue_days' => 5,
                'status_scope' => 'all_active',
                'legal_entity_code' => '',
                'respect_probation_table' => true,
                'skip_if_confirmed' => true,
                'color_theme' => 'orange',
                'delivery_mode' => 'digest',
                'custom_subject_prefix' => '',
                'custom_recipients' => '',
                'is_enabled' => $probEnabled,
            ],
            [
                'code' => 'probation_6m',
                'title' => '6-Month Probation Completions',
                'badge_label' => '6-Month Probation Completing',
                'category' => 'probation',
                'trigger_type' => 'hire_date_months',
                'offset_value' => 6,
                'lead_days' => max($baseLead, 21),
                'overdue_days' => 5,
                'status_scope' => 'all_active',
                'legal_entity_code' => '',
                'respect_probation_table' => true,
                'skip_if_confirmed' => true,
                'color_theme' => 'amber',
                'delivery_mode' => 'digest',
                'custom_subject_prefix' => '',
                'custom_recipients' => '',
                'is_enabled' => $probEnabled,
            ],
            [
                'code' => 'probation_db',
                'title' => 'Scheduled & Extended Probation Reviews',
                'badge_label' => 'Probation Confirmation Due',
                'category' => 'probation',
                'trigger_type' => 'probation_table',
                'offset_value' => 0,
                'lead_days' => max($baseLead, 21),
                'overdue_days' => 14,
                'status_scope' => 'all_active',
                'legal_entity_code' => '',
                'respect_probation_table' => true,
                'skip_if_confirmed' => true,
                'color_theme' => 'amber',
                'delivery_mode' => 'digest',
                'custom_subject_prefix' => '',
                'custom_recipients' => '',
                'is_enabled' => $probEnabled,
            ],
            [
                'code' => 'work_anniversary',
                'title' => 'Upcoming Work Anniversaries',
                'badge_label' => 'Work Anniversary',
                'category' => 'anniversary',
                'trigger_type' => 'annual_hire_date',
                'offset_value' => 1,
                'lead_days' => $baseLead,
                'overdue_days' => 0,
                'status_scope' => 'all_active',
                'legal_entity_code' => '',
                'respect_probation_table' => false,
                'skip_if_confirmed' => false,
                'color_theme' => 'emerald',
                'delivery_mode' => 'digest',
                'custom_subject_prefix' => '',
                'custom_recipients' => '',
                'is_enabled' => $annivEnabled,
            ],
            [
                'code' => 'birthday',
                'title' => 'Upcoming Birthdays',
                'badge_label' => 'Upcoming Birthday',
                'category' => 'birthday',
                'trigger_type' => 'annual_dob',
                'offset_value' => 0,
                'lead_days' => $baseLead,
                'overdue_days' => 0,
                'status_scope' => 'all_active',
                'legal_entity_code' => '',
                'respect_probation_table' => false,
                'skip_if_confirmed' => false,
                'color_theme' => 'sky',
                'delivery_mode' => 'digest',
                'custom_subject_prefix' => '',
                'custom_recipients' => '',
                'is_enabled' => $bdayEnabled,
            ],
            [
                'code' => 'contract_expiry',
                'title' => 'Contracts Expiring Soon',
                'badge_label' => 'Contract Ending',
                'category' => 'contract',
                'trigger_type' => 'contracts_table',
                'offset_value' => 0,
                'lead_days' => max($baseLead, 30),
                'overdue_days' => 7,
                'status_scope' => 'all_active',
                'legal_entity_code' => '',
                'respect_probation_table' => false,
                'skip_if_confirmed' => false,
                'color_theme' => 'rose',
                'delivery_mode' => 'digest',
                'custom_subject_prefix' => '',
                'custom_recipients' => '',
                'is_enabled' => $ctrEnabled,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>|null  $allSettings
     * @return array<int, array<string, mixed>>
     */
    public function allRules(?array $allSettings = null): array
    {
        $cfg = $allSettings ?? $this->settingsService->allSettings();
        $raw = isset($cfg['milestone_rules_json']) ? trim((string) $cfg['milestone_rules_json']) : '';

        if ($raw === '') {
            return $this->defaultRules($cfg);
        }

        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            return $this->defaultRules($cfg);
        }

        $normalized = [];
        $seenCodes = [];
        foreach ($decoded as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $clean = $this->normalizeRule($entry);
            if (isset($seenCodes[$clean['code']])) {
                continue;
            }
            $seenCodes[$clean['code']] = true;
            $normalized[] = $clean;
        }

        return $normalized;
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    public function normalizeRule(array $raw): array
    {
        $trigger = (string) ($raw['trigger_type'] ?? 'hire_date_months');
        if (! in_array($trigger, self::TRIGGER_TYPES, true)) {
            $trigger = 'hire_date_months';
        }

        $defaultCat = match ($trigger) {
            'annual_hire_date' => 'anniversary',
            'annual_dob' => 'birthday',
            'contracts_table' => 'contract',
            default => 'probation',
        };

        $category = (string) ($raw['category'] ?? $defaultCat);
        if (! in_array($category, self::CATEGORIES, true)) {
            $category = $defaultCat;
        }

        $delivery = (string) ($raw['delivery_mode'] ?? 'digest');
        if (! in_array($delivery, self::DELIVERY_MODES, true)) {
            $delivery = 'digest';
        }

        $statusScope = (string) ($raw['status_scope'] ?? 'all_active');
        if (! in_array($statusScope, self::STATUS_SCOPES, true)) {
            $statusScope = 'all_active';
        }

        $theme = (string) ($raw['color_theme'] ?? 'amber');
        if (! in_array($theme, self::COLOR_THEMES, true)) {
            $theme = 'amber';
        }

        $offset = max(0, min(1200, (int) ($raw['offset_value'] ?? ($trigger === 'hire_date_months' ? 3 : 90))));
        if (in_array($trigger, ['hire_date_months', 'hire_date_days'], true) && $offset < 1) {
            $offset = $trigger === 'hire_date_months' ? 3 : 30;
        }

        $title = trim((string) ($raw['title'] ?? ''));
        if ($title === '') {
            $title = $trigger === 'hire_date_months'
                ? "{$offset}-Month Milestone Alert"
                : ($trigger === 'hire_date_days' ? "{$offset}-Day Milestone Alert" : 'Custom HR Milestone Rule');
        }

        $rawCode = strtolower(trim((string) ($raw['code'] ?? '')));
        $code = preg_replace('/[^a-z0-9_-]/', '_', $rawCode) ?: '';
        $code = trim($code, '_');
        if ($code === '') {
            $code = Str::slug($title, '_') . '_' . Str::lower(Str::random(4));
        }

        $badge = trim((string) ($raw['badge_label'] ?? ''));
        if ($badge === '') {
            $badge = $title;
        }

        return [
            'code' => substr($code, 0, 48),
            'title' => substr($title, 0, 120),
            'badge_label' => substr($badge, 0, 100),
            'category' => $category,
            'trigger_type' => $trigger,
            'offset_value' => $offset,
            'lead_days' => max(1, min(120, (int) ($raw['lead_days'] ?? 14))),
            'overdue_days' => max(0, min(60, (int) ($raw['overdue_days'] ?? 5))),
            'status_scope' => $statusScope,
            'legal_entity_code' => strtoupper(trim((string) ($raw['legal_entity_code'] ?? ''))),
            'respect_probation_table' => (bool) ($raw['respect_probation_table'] ?? false),
            'skip_if_confirmed' => (bool) ($raw['skip_if_confirmed'] ?? true),
            'color_theme' => $theme,
            'delivery_mode' => $delivery,
            'custom_subject_prefix' => substr(trim((string) ($raw['custom_subject_prefix'] ?? '')), 0, 120),
            'custom_recipients' => substr(trim((string) ($raw['custom_recipients'] ?? '')), 0, 1000),
            'is_enabled' => (bool) ($raw['is_enabled'] ?? true),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rules
     */
    public function saveRules(array $rules): void
    {
        $cleanList = [];
        $seen = [];
        foreach ($rules as $r) {
            if (! is_array($r)) {
                continue;
            }
            $norm = $this->normalizeRule($r);
            if (isset($seen[$norm['code']])) {
                continue;
            }
            $seen[$norm['code']] = true;
            $cleanList[] = $norm;
        }

        $hasActiveCat = static function (string $cat) use ($cleanList): string {
            foreach ($cleanList as $r) {
                if ($r['is_enabled'] && $r['category'] === $cat && $r['delivery_mode'] !== 'dashboard_only') {
                    return '1';
                }
            }

            return '0';
        };

        $this->settingsService->upsertMany('milestones', [
            'milestone_rules_json' => (string) json_encode(array_values($cleanList)),
            'milestone_probation_email_enabled' => $hasActiveCat('probation'),
            'milestone_anniversary_email_enabled' => $hasActiveCat('anniversary'),
            'milestone_birthday_email_enabled' => $hasActiveCat('birthday'),
            'milestone_contract_email_enabled' => $hasActiveCat('contract'),
        ]);
    }

    /**
     * @param  array<string, mixed>  $ruleInput
     * @return array<string, mixed>
     */
    public function upsertRule(array $ruleInput): array
    {
        $rules = $this->allRules();
        $clean = $this->normalizeRule($ruleInput);
        $updated = false;

        foreach ($rules as $idx => $existing) {
            if ($existing['code'] === $clean['code']) {
                $rules[$idx] = $clean;
                $updated = true;
                break;
            }
        }

        if (! $updated) {
            $rules[] = $clean;
        }

        $this->saveRules($rules);

        return $clean;
    }

    public function deleteRule(string $code): bool
    {
        $rules = $this->allRules();
        $filtered = array_values(array_filter(
            $rules,
            static fn (array $r): bool => $r['code'] !== trim($code)
        ));

        if (count($filtered) === count($rules)) {
            return false;
        }

        $this->saveRules($filtered);

        return true;
    }

    public function toggleRule(string $code): ?array
    {
        $rules = $this->allRules();
        $target = null;

        foreach ($rules as $idx => $r) {
            if ($r['code'] === trim($code)) {
                $rules[$idx]['is_enabled'] = ! $r['is_enabled'];
                $target = $rules[$idx];
                break;
            }
        }

        if ($target !== null) {
            $this->saveRules($rules);
        }

        return $target;
    }

    public function resetToDefaults(): void
    {
        $cfg = $this->settingsService->allSettings();
        unset($cfg['milestone_rules_json']);
        $this->saveRules($this->defaultRules($cfg));
    }

    /**
     * @return array<int, array{code:string,country:string}>
     */
    public function availableEntities(): array
    {
        if (! Schema::hasTable('legal_entities')) {
            return [];
        }

        $query = DB::table('legal_entities')->whereNull('legal_entities.deleted_at');
        if (Schema::hasTable('countries')) {
            $query->leftJoin('countries', 'countries.id', '=', 'legal_entities.country_id')
                ->select(['legal_entities.code', 'countries.name as country']);
        } else {
            $query->select(['legal_entities.code', DB::raw("'' as country")]);
        }

        return $query->orderBy('legal_entities.code')
            ->get()
            ->map(static fn ($r): array => [
                'code' => (string) $r->code,
                'country' => (string) ($r->country ?? ''),
            ])
            ->values()
            ->all();
    }

    /**
     * Collect milestone events across all active (or all) independent rules.
     *
     * @return array{
     *     lead_days:int,
     *     counts:array<string,int>,
     *     rule_counts:array<string,int>,
     *     items:array<int,array<string,mixed>>
     * }
     */
    public function collectItems(?User $user = null, ?int $leadDaysOverride = null, bool $onlyEnabled = true): array
    {
        $cfg = $this->settingsService->allSettings();
        $allRules = $this->allRules($cfg);
        $rules = $onlyEnabled
            ? array_values(array_filter($allRules, static fn (array $r): bool => (bool) $r['is_enabled']))
            : $allRules;

        $defaultLead = max(1, min(90, (int) ($cfg['milestone_lead_days'] ?? 14)));
        $maxLead = $leadDaysOverride !== null ? max(1, min(120, $leadDaysOverride)) : $defaultLead;
        foreach ($rules as $r) {
            if ($leadDaysOverride === null) {
                $maxLead = max($maxLead, (int) $r['lead_days']);
            }
        }

        $counts = ['anniversary' => 0, 'birthday' => 0, 'probation' => 0, 'contract' => 0, 'total' => 0];
        $ruleCounts = [];
        foreach ($allRules as $r) {
            $ruleCounts[$r['code']] = 0;
        }

        if ($rules === []) {
            return ['lead_days' => $maxLead, 'counts' => $counts, 'rule_counts' => $ruleCounts, 'items' => []];
        }

        $today = CarbonImmutable::now('UTC')->startOfDay();
        $isManagerOnly = $user !== null && $this->scopeService->isManagerOnly($user);
        $managedIds = $isManagerOnly && $user !== null ? $this->scopeService->managedEmploymentIds($user) : [];
        $allowedEntityIds = ($user !== null && ! $isManagerOnly) ? $this->scopeService->allowedLegalEntityIds($user) : null;

        $employees = DB::table('employments')
            ->join('persons', 'persons.id', '=', 'employments.person_id')
            ->join('legal_entities', 'legal_entities.id', '=', 'employments.legal_entity_id')
            ->join('countries', 'countries.id', '=', 'legal_entities.country_id')
            ->join('employment_statuses', 'employment_statuses.id', '=', 'employments.employment_status_id')
            ->leftJoin('employee_assignments as ea', static function ($join): void {
                $join->on('ea.employment_id', '=', 'employments.id')
                    ->where('ea.is_primary', '=', true)
                    ->whereNull('ea.effective_to');
            })
            ->leftJoin('departments', 'departments.id', '=', 'ea.department_id')
            ->leftJoin('job_positions', 'job_positions.id', '=', 'ea.job_position_id')
            ->whereNull('employments.deleted_at')
            ->whereIn('employment_statuses.code', ['active', 'probation'])
            ->when($isManagerOnly, fn ($q) => $q->whereIn('employments.id', $managedIds !== [] ? $managedIds : [0]))
            ->when(! $isManagerOnly && $allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds !== [] ? $allowedEntityIds : [0]))
            ->select([
                'employments.id',
                'employments.uuid',
                'employments.legal_entity_id',
                'employments.employee_number',
                'employments.hire_date',
                'employments.employment_start_date',
                'employment_statuses.code as status_code',
                'persons.first_name',
                'persons.last_name',
                'persons.date_of_birth',
                'legal_entities.code as legal_entity',
                'countries.name as country',
                'departments.name as department',
                'job_positions.title as job_title',
            ])
            ->get();

        $empById = [];
        foreach ($employees as $emp) {
            $eid = (int) $emp->id;
            if (! isset($empById[$eid])) {
                $empById[$eid] = $emp;
            }
        }
        $empIds = array_keys($empById);

        if ($empIds === []) {
            return ['lead_days' => $maxLead, 'counts' => $counts, 'rule_counts' => $ruleCounts, 'items' => []];
        }

        // Preload probation_periods rows once
        $probationsByEmp = [];
        if (Schema::hasTable('probation_periods')) {
            $probCols = Schema::getColumnListing('probation_periods');
            $pRows = DB::table('probation_periods')
                ->whereIn('employment_id', $empIds)
                ->orderByDesc('id')
                ->get();

            foreach ($pRows as $pr) {
                $eid = (int) $pr->employment_id;
                $outcome = in_array('outcome', $probCols, true) ? strtolower(trim((string) ($pr->outcome ?? 'pending'))) : 'pending';
                $confirmedDate = in_array('confirmed_date', $probCols, true) ? trim((string) ($pr->confirmed_date ?? '')) : '';
                $isConfirmed = $confirmedDate !== '' || ($outcome !== '' && $outcome !== 'pending');

                $extStr = in_array('extended_end_date', $probCols, true) ? substr((string) ($pr->extended_end_date ?? ''), 0, 10) : '';
                $initCol = in_array('initial_end_date', $probCols, true) ? 'initial_end_date' : (in_array('end_date', $probCols, true) ? 'end_date' : null);
                $initStr = $initCol !== null ? substr((string) ($pr->{$initCol} ?? ''), 0, 10) : '';

                $effectiveEnd = preg_match('/^\d{4}-\d{2}-\d{2}$/', $extStr) === 1
                    ? $extStr
                    : (preg_match('/^\d{4}-\d{2}-\d{2}$/', $initStr) === 1 ? $initStr : '');

                $probationsByEmp[$eid][] = [
                    'id' => (int) $pr->id,
                    'is_confirmed' => $isConfirmed,
                    'is_extended' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $extStr) === 1,
                    'effective_end' => $effectiveEnd,
                ];
            }
        }

        // Preload active contracts with end_date once
        $contractsList = [];
        if (Schema::hasTable('employment_contracts')) {
            $contractsList = DB::table('employment_contracts')
                ->whereIn('employment_id', $empIds)
                ->where('status', 'active')
                ->whereNotNull('end_date')
                ->get(['id', 'employment_id', 'contract_number', 'end_date'])
                ->all();
        }

        $items = [];
        $seenProbationDates = [];

        foreach ($rules as $rule) {
            $ruleLead = $leadDaysOverride !== null ? max(1, min(120, $leadDaysOverride)) : (int) $rule['lead_days'];
            $ruleOverdue = (int) $rule['overdue_days'];
            $trigger = (string) $rule['trigger_type'];
            $rCode = (string) $rule['code'];

            if (in_array($trigger, ['hire_date_months', 'hire_date_days', 'annual_hire_date', 'annual_dob'], true)) {
                foreach ($empById as $eid => $emp) {
                    if (! $this->matchesScope($emp, $rule)) {
                        continue;
                    }

                    if ($trigger === 'annual_hire_date') {
                        $baseStr = substr((string) ($emp->hire_date ?: ($emp->employment_start_date ?? '')), 0, 10);
                        $occ = $this->nextAnnualOccurrence($baseStr, $today, true);
                        if ($occ === null || $occ['days_until'] < 0 || $occ['days_until'] > $ruleLead) {
                            continue;
                        }
                        $detail = MilestoneDigestEmailBuilder::formatOrdinal($occ['years']) . ' ' . $rule['badge_label'];
                        $items[] = $this->buildItem($emp, $rule, "{$rCode}-{$eid}-{$occ['date']}", $occ['date'], $occ['days_until'], $detail);
                        $counts[$rule['category']]++;
                        $ruleCounts[$rCode] = ($ruleCounts[$rCode] ?? 0) + 1;
                    } elseif ($trigger === 'annual_dob') {
                        $dobStr = substr((string) ($emp->date_of_birth ?? ''), 0, 10);
                        $occ = $this->nextAnnualOccurrence($dobStr, $today, false);
                        if ($occ === null || $occ['days_until'] < 0 || $occ['days_until'] > $ruleLead) {
                            continue;
                        }
                        $detail = $occ['days_until'] === 0 ? 'Birthday Today' : $rule['badge_label'];
                        $items[] = $this->buildItem($emp, $rule, "{$rCode}-{$eid}-{$occ['date']}", $occ['date'], $occ['days_until'], $detail);
                        $counts[$rule['category']]++;
                        $ruleCounts[$rCode] = ($ruleCounts[$rCode] ?? 0) + 1;
                    } else {
                        // hire_date_months or hire_date_days (e.g., 3-Month Probation, 6-Month Probation, 90-Day Review)
                        $hireStr = substr((string) ($emp->hire_date ?: ($emp->employment_start_date ?? '')), 0, 10);
                        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $hireStr) !== 1) {
                            continue;
                        }

                        $empProbRows = $probationsByEmp[$eid] ?? [];
                        if ($rule['skip_if_confirmed'] && $this->hasConfirmedProbation($empProbRows)) {
                            continue;
                        }

                        $hireDate = CarbonImmutable::createFromFormat('Y-m-d', $hireStr, 'UTC')->startOfDay();
                        $target = $trigger === 'hire_date_months'
                            ? $hireDate->addMonthsNoOverflow((int) $rule['offset_value'])
                            : $hireDate->addDays((int) $rule['offset_value']);

                        if ($rule['respect_probation_table'] && $empProbRows !== []) {
                            $pendingEnd = $this->firstPendingProbationEnd($empProbRows);
                            if ($pendingEnd !== null) {
                                $pendingCarbon = CarbonImmutable::createFromFormat('Y-m-d', $pendingEnd, 'UTC')->startOfDay();
                                if (abs($target->diffInDays($pendingCarbon, false)) > 12) {
                                    continue;
                                }
                                $target = $pendingCarbon;
                            }
                        }

                        $targetStr = $target->toDateString();
                        $days = (int) $today->diffInDays($target, false);
                        if ($days < -$ruleOverdue || $days > $ruleLead) {
                            continue;
                        }

                        if ($rule['category'] === 'probation') {
                            $dedupKey = "{$eid}|{$targetStr}";
                            if (isset($seenProbationDates[$dedupKey])) {
                                continue;
                            }
                            $seenProbationDates[$dedupKey] = true;
                        }

                        $detail = $days < 0
                            ? "{$rule['badge_label']} (Overdue)"
                            : ($days === 0 ? "{$rule['badge_label']} (Today)" : $rule['badge_label']);

                        $items[] = $this->buildItem($emp, $rule, "{$rCode}-{$eid}-{$targetStr}", $targetStr, $days, $detail);
                        $counts[$rule['category']]++;
                        $ruleCounts[$rCode] = ($ruleCounts[$rCode] ?? 0) + 1;
                    }
                }
            } elseif ($trigger === 'probation_table') {
                foreach ($probationsByEmp as $eid => $pRows) {
                    $emp = $empById[$eid] ?? null;
                    if ($emp === null || ! $this->matchesScope($emp, $rule)) {
                        continue;
                    }
                    foreach ($pRows as $pr) {
                        if ($pr['is_confirmed'] || $pr['effective_end'] === '') {
                            continue;
                        }
                        $dueStr = $pr['effective_end'];
                        $dedupKey = "{$eid}|{$dueStr}";
                        if (isset($seenProbationDates[$dedupKey])) {
                            continue;
                        }

                        $dueCarbon = CarbonImmutable::createFromFormat('Y-m-d', $dueStr, 'UTC')->startOfDay();
                        $days = (int) $today->diffInDays($dueCarbon, false);
                        if ($days < -$ruleOverdue || $days > $ruleLead) {
                            continue;
                        }

                        $seenProbationDates[$dedupKey] = true;
                        $baseLabel = $pr['is_extended'] ? 'Extended Probation Ending' : $rule['badge_label'];
                        $detail = $days < 0 ? "{$baseLabel} (Overdue)" : $baseLabel;

                        $items[] = $this->buildItem($emp, $rule, "{$rCode}-{$pr['id']}-{$dueStr}", $dueStr, $days, $detail);
                        $counts[$rule['category']]++;
                        $ruleCounts[$rCode] = ($ruleCounts[$rCode] ?? 0) + 1;
                    }
                }
            } elseif ($trigger === 'contracts_table') {
                foreach ($contractsList as $c) {
                    $emp = $empById[(int) $c->employment_id] ?? null;
                    if ($emp === null || ! $this->matchesScope($emp, $rule)) {
                        continue;
                    }
                    $endStr = substr((string) $c->end_date, 0, 10);
                    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $endStr) !== 1) {
                        continue;
                    }
                    $endCarbon = CarbonImmutable::createFromFormat('Y-m-d', $endStr, 'UTC')->startOfDay();
                    $days = (int) $today->diffInDays($endCarbon, false);
                    if ($days < -$ruleOverdue || $days > $ruleLead) {
                        continue;
                    }
                    $cNum = trim((string) ($c->contract_number ?? ''));
                    $detail = $cNum !== '' ? "Contract {$cNum} — {$rule['badge_label']}" : $rule['badge_label'];

                    $items[] = $this->buildItem($emp, $rule, "{$rCode}-{$c->id}-{$endStr}", $endStr, $days, $detail);
                    $counts[$rule['category']]++;
                    $ruleCounts[$rCode] = ($ruleCounts[$rCode] ?? 0) + 1;
                }
            }
        }

        usort($items, static fn (array $a, array $b): int => ($a['days_until'] <=> $b['days_until']) ?: strcmp($a['employee_name'], $b['employee_name']));
        $counts['total'] = count($items);

        return [
            'lead_days' => $maxLead,
            'counts' => $counts,
            'rule_counts' => $ruleCounts,
            'items' => $items,
        ];
    }

    /**
     * @param  array<string, mixed>  $rule
     */
    private function matchesScope(object $emp, array $rule): bool
    {
        $entityFilter = (string) ($rule['legal_entity_code'] ?? '');
        if ($entityFilter !== '' && strtoupper((string) $emp->legal_entity) !== $entityFilter) {
            return false;
        }

        $statusScope = (string) ($rule['status_scope'] ?? 'all_active');
        if ($statusScope === 'probation_only' && (string) $emp->status_code !== 'probation') {
            return false;
        }
        if ($statusScope === 'active_only' && (string) $emp->status_code !== 'active') {
            return false;
        }

        return true;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function hasConfirmedProbation(array $rows): bool
    {
        foreach ($rows as $r) {
            if (! empty($r['is_confirmed'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function firstPendingProbationEnd(array $rows): ?string
    {
        foreach ($rows as $r) {
            if (empty($r['is_confirmed']) && ! empty($r['effective_end'])) {
                return (string) $r['effective_end'];
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return array<string, mixed>
     */
    private function buildItem(object $emp, array $rule, string $idKey, string $dateStr, int $daysUntil, string $detail): array
    {
        $fullName = trim(((string) $emp->first_name) . ' ' . ((string) ($emp->last_name ?? '')));
        $catLabel = match ($rule['category']) {
            'anniversary' => 'Work Anniversary',
            'birthday' => 'Birthday',
            'contract' => 'Contract Expiry',
            default => 'Probation Review',
        };

        return [
            'id_key' => $idKey,
            'category' => (string) $rule['category'],
            'category_label' => $catLabel,
            'rule_code' => (string) $rule['code'],
            'rule_title' => (string) $rule['title'],
            'color_theme' => (string) $rule['color_theme'],
            'delivery_mode' => (string) $rule['delivery_mode'],
            'employment_uuid' => (string) $emp->uuid,
            'employee_number' => (string) $emp->employee_number,
            'employee_name' => $fullName,
            'legal_entity' => (string) $emp->legal_entity,
            'country' => (string) $emp->country,
            'department' => (string) ($emp->department ?? '-'),
            'job_title' => (string) ($emp->job_title ?? '-'),
            'event_date' => $dateStr,
            'event_date_formatted' => $this->settingsService->formatDate($dateStr, (int) $emp->legal_entity_id),
            'days_until' => $daysUntil,
            'milestone_detail' => $detail,
        ];
    }

    /**
     * @return array{date:string,days_until:int,years:int}|null
     */
    private function nextAnnualOccurrence(string $originDateStr, CarbonImmutable $today, bool $requireAtLeastOneYear): ?array
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $originDateStr, $m) !== 1) {
            return null;
        }

        $origYear = (int) $m[1];
        $month = (int) $m[2];
        $day = (int) $m[3];

        $year = max($today->year, $requireAtLeastOneYear ? $origYear + 1 : $today->year);
        $candidate = $this->safeCalendarDate($year, $month, $day);

        if ($candidate->lt($today)) {
            $year++;
            $candidate = $this->safeCalendarDate($year, $month, $day);
        }

        return [
            'date' => $candidate->toDateString(),
            'days_until' => (int) $today->diffInDays($candidate, false),
            'years' => max(1, $year - $origYear),
        ];
    }

    private function safeCalendarDate(int $year, int $month, int $day): CarbonImmutable
    {
        $first = CarbonImmutable::create($year, $month, 1, 0, 0, 0, 'UTC');
        $safeDay = min($day, $first->daysInMonth);

        return CarbonImmutable::create($year, $month, $safeDay, 0, 0, 0, 'UTC');
    }
}
