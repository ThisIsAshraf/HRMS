<?php

declare(strict_types=1);

namespace App\Domains\Administration\Services;

use App\Domains\Identity\Models\User;
use App\Domains\Recruitment\Services\OnboardingIntakeAuthorizationService;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class CommandDashboardService
{
    public const THEME_PRESETS = ['maroon', 'slate', 'emerald', 'ocean', 'plum', 'custom'];

    public const DEFAULT_CHART_TABS = ['departments', 'entities', 'hiring_trend'];

    public const DEPT_DISPLAY_MODES = ['unified', 'entity_split'];

    public function __construct(
        private readonly SystemSettingsService $settingsService,
        private readonly ScopeAuthorizationService $scopeService,
    ) {}

    /**
     * @return array<string, array{
     *   hero_start:string,
     *   hero_via:string,
     *   hero_end:string,
     *   hero_text:string,
     *   hero_accent:string,
     *   chart_primary:string,
     *   chart_secondary:string
     * }>
     */
    public static function themePalettes(): array
    {
        return [
            'maroon' => [
                'hero_start' => '#650d1b',
                'hero_via' => '#7f1d1d',
                'hero_end' => '#0f172a',
                'hero_text' => '#ffffff',
                'hero_accent' => '#fbbf24',
                'chart_primary' => '#7f1d1d',
                'chart_secondary' => '#f43f5e',
            ],
            'slate' => [
                'hero_start' => '#0f172a',
                'hero_via' => '#1e293b',
                'hero_end' => '#020617',
                'hero_text' => '#ffffff',
                'hero_accent' => '#38bdf8',
                'chart_primary' => '#1e293b',
                'chart_secondary' => '#0284c7',
            ],
            'emerald' => [
                'hero_start' => '#022c22',
                'hero_via' => '#065f46',
                'hero_end' => '#0f172a',
                'hero_text' => '#ffffff',
                'hero_accent' => '#34d399',
                'chart_primary' => '#047857',
                'chart_secondary' => '#14b8a6',
            ],
            'ocean' => [
                'hero_start' => '#082f49',
                'hero_via' => '#1e3a8a',
                'hero_end' => '#0f172a',
                'hero_text' => '#ffffff',
                'hero_accent' => '#60a5fa',
                'chart_primary' => '#1d4ed8',
                'chart_secondary' => '#06b6d4',
            ],
            'plum' => [
                'hero_start' => '#3b0764',
                'hero_via' => '#581c87',
                'hero_end' => '#0f172a',
                'hero_text' => '#ffffff',
                'hero_accent' => '#f59e0b',
                'chart_primary' => '#6d28d9',
                'chart_secondary' => '#ec4899',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function defaultTexts(): array
    {
        return [
            'greeting_mode' => 'auto',
            'custom_greeting' => 'Welcome back',
            'scope_badge_global' => 'Global Multi-Country Scope',
            'scope_badge_entity' => 'Entity-Isolated Scope',
            'filter_label' => 'Interactive Scope Filter:',
            'all_entities_label' => 'All Authorized Entities',
            'charts_title' => 'Workforce Distribution & Hiring Velocity',
            'charts_subtitle' => 'Switch views interactively or click any legal entity to isolate metrics.',
            'donut_title' => 'Workforce Status Mix & Action Center',
            'donut_subtitle' => 'Hover any status slice to inspect composition, or jump straight into pending approvals.',
            'recent_hires_title' => 'Recent Hires & Workforce Directory',
            'entities_card_title' => 'Registered Legal Entities & Bulletins',
        ];
    }

    /**
     * @return list<array{code:string,label:string,timezone:string,is_active:bool}>
     */
    public static function defaultWorldClocks(): array
    {
        return [
            [
                'code' => 'new_york_usa',
                'label' => 'New York, USA',
                'timezone' => 'America/New_York',
                'is_active' => true,
            ],
            [
                'code' => 'dhaka_bd',
                'label' => 'Dhaka, BD',
                'timezone' => 'Asia/Dhaka',
                'is_active' => true,
            ],
            [
                'code' => 'utc_global',
                'label' => 'UTC Global',
                'timezone' => 'UTC',
                'is_active' => false,
            ],
        ];
    }

    /**
     * @return array<string, bool>
     */
    public static function defaultWidgetFlags(): array
    {
        return [
            'show_hero_banner' => true,
            'show_quick_actions' => true,
            'show_kpi_cards' => true,
            'show_visual_charts' => true,
            'show_status_donut_and_pulse' => true,
            'show_milestone_alerts' => true,
            'show_recent_hires' => true,
            'show_entities_and_bulletins' => true,
        ];
    }

    /**
     * @return list<array{code:string,label:string,description:string,href:string,accent:string,is_active:bool}>
     */
    public static function defaultQuickActions(): array
    {
        return [
            [
                'code' => 'hire_employee',
                'label' => 'Hire New Employee',
                'description' => 'Onboard employee & assign entity',
                'href' => '/employees/create',
                'accent' => 'emerald',
                'is_active' => true,
            ],
            [
                'code' => 'employee_directory',
                'label' => 'Employee 360° Directory',
                'description' => 'Profiles, docs, family & references',
                'href' => '/employees',
                'accent' => 'blue',
                'is_active' => true,
            ],
            [
                'code' => 'approvals_inbox',
                'label' => 'Unified Approvals Inbox',
                'description' => 'ESS, onboarding, leave & expenses',
                'href' => '/approvals',
                'accent' => 'amber',
                'is_active' => true,
            ],
            [
                'code' => 'offer_letters',
                'label' => 'Offer Letters & Packets',
                'description' => '4-page PDF, e-sign & intake links',
                'href' => '/recruitment',
                'accent' => 'rose',
                'is_active' => true,
            ],
            [
                'code' => 'payroll_console',
                'label' => 'Compensation & Payroll',
                'description' => 'Structures, runs & payslips',
                'href' => '/payroll',
                'accent' => 'violet',
                'is_active' => true,
            ],
            [
                'code' => 'org_hierarchy',
                'label' => 'Org Chart & Entities',
                'description' => 'Reporting lines & jurisdictions',
                'href' => '/org-chart',
                'accent' => 'slate',
                'is_active' => true,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function config(bool $includeTimezoneCatalog = false): array
    {
        $all = $this->settingsService->allSettings();
        $prefix = strtoupper(trim((string) ($all['org_prefix'] ?? 'NSG'))) ?: 'NSG';
        $prefix = preg_replace('/[^A-Z0-9]/', '', $prefix) ?: 'NSG';

        $theme = (string) ($all['dashboard_theme_preset'] ?? 'maroon');
        if (! in_array($theme, self::THEME_PRESETS, true)) {
            $theme = 'maroon';
        }

        $palettes = self::themePalettes();
        $basePalette = $palettes[$theme] ?? $palettes['maroon'];
        $colors = [
            'hero_start' => $this->sanitizeHex($all['dashboard_color_hero_start'] ?? null, $basePalette['hero_start']),
            'hero_via' => $this->sanitizeHex($all['dashboard_color_hero_via'] ?? null, $basePalette['hero_via']),
            'hero_end' => $this->sanitizeHex($all['dashboard_color_hero_end'] ?? null, $basePalette['hero_end']),
            'hero_text' => $this->sanitizeHex($all['dashboard_color_hero_text'] ?? null, $basePalette['hero_text']),
            'hero_accent' => $this->sanitizeHex($all['dashboard_color_hero_accent'] ?? null, $basePalette['hero_accent']),
            'chart_primary' => $this->sanitizeHex($all['dashboard_color_chart_primary'] ?? null, $basePalette['chart_primary']),
            'chart_secondary' => $this->sanitizeHex($all['dashboard_color_chart_secondary'] ?? null, $basePalette['chart_secondary']),
        ];

        $texts = self::defaultTexts();
        $rawTexts = (string) ($all['dashboard_texts_json'] ?? '');
        $decodedTexts = $rawTexts !== '' ? json_decode($rawTexts, true) : null;
        if (is_array($decodedTexts)) {
            foreach ($texts as $k => $defVal) {
                if (isset($decodedTexts[$k]) && is_string($decodedTexts[$k])) {
                    $clean = trim($decodedTexts[$k]);
                    if ($k === 'greeting_mode') {
                        $texts[$k] = in_array($clean, ['auto', 'custom', 'none'], true) ? $clean : 'auto';
                    } elseif ($clean !== '') {
                        $texts[$k] = mb_substr($clean, 0, 160);
                    }
                }
            }
        }

        $validTimezones = DateTimeZone::listIdentifiers();
        $fallbackTz = (string) ($all['default_timezone'] ?? 'America/New_York');
        if (! in_array($fallbackTz, $validTimezones, true)) {
            $fallbackTz = 'America/New_York';
        }
        $clockTz = trim((string) ($all['dashboard_clock_timezone'] ?? $fallbackTz));
        if (! in_array($clockTz, $validTimezones, true)) {
            $clockTz = $fallbackTz;
        }
        $clockLabel = trim((string) ($all['dashboard_clock_label'] ?? ''));
        if ($clockLabel === '') {
            $clockLabel = str_replace('_', ' ', basename($clockTz));
        }
        $clockFormat = in_array((string) ($all['dashboard_clock_format'] ?? '12h'), ['12h', '24h'], true)
            ? (string) ($all['dashboard_clock_format'] ?? '12h')
            : '12h';
        $allowClockSwitcher = ($all['dashboard_allow_clock_switcher'] ?? '1') === '1';

        $rawClocks = (string) ($all['dashboard_world_clocks_json'] ?? '');
        $decodedClocks = $rawClocks !== '' ? json_decode($rawClocks, true) : null;
        $worldClocks = $this->normalizeWorldClocks(
            is_array($decodedClocks) ? $decodedClocks : self::defaultWorldClocks(),
            $validTimezones,
        );
        $activeWorldClocks = array_values(array_filter(
            $worldClocks,
            static fn (array $c): bool => $c['is_active'],
        ));

        $defaultChart = (string) ($all['dashboard_default_chart_tab'] ?? 'departments');
        if (! in_array($defaultChart, self::DEFAULT_CHART_TABS, true)) {
            $defaultChart = 'departments';
        }

        $deptDisplayMode = (string) ($all['dashboard_dept_display_mode'] ?? 'unified');
        if (! in_array($deptDisplayMode, self::DEPT_DISPLAY_MODES, true)) {
            $deptDisplayMode = 'unified';
        }

        $trendMonths = in_array((int) ($all['dashboard_hiring_trend_months'] ?? 12), [6, 12], true)
            ? (int) ($all['dashboard_hiring_trend_months'] ?? 12)
            : 12;

        $widgetPerPage = max(4, min(50, (int) ($all['dashboard_widget_per_page'] ?? 8)));

        $rawWidgets = (string) ($all['dashboard_widgets_json'] ?? '');
        $decodedWidgets = $rawWidgets !== '' ? json_decode($rawWidgets, true) : null;
        $widgets = self::defaultWidgetFlags();
        if (is_array($decodedWidgets)) {
            foreach ($widgets as $k => $defaultVal) {
                if (array_key_exists($k, $decodedWidgets)) {
                    $widgets[$k] = (bool) $decodedWidgets[$k];
                }
            }
        }

        $rawActions = (string) ($all['dashboard_quick_actions_json'] ?? '');
        $decodedActions = $rawActions !== '' ? json_decode($rawActions, true) : null;
        $quickActions = $this->normalizeQuickActions(
            is_array($decodedActions) ? $decodedActions : self::defaultQuickActions(),
        );
        if ($quickActions === []) {
            $quickActions = self::defaultQuickActions();
        }

        $activeQuickActions = array_values(array_filter(
            $quickActions,
            static fn (array $a): bool => $a['is_active'],
        ));

        $result = [
            'org_prefix' => $prefix,
            'dashboard_ref' => "{$prefix}-CMD-01",
            'hero_title' => trim((string) ($all['dashboard_hero_title'] ?? '')) ?: 'Global Workforce & Command Center',
            'hero_subtitle' => trim((string) ($all['dashboard_hero_subtitle'] ?? '')) ?: 'Centralized multi-company, multi-country operations with strict legal-entity isolation.',
            'theme_preset' => $theme,
            'colors' => $colors,
            'theme_palettes' => $palettes,
            'texts' => $texts,
            'clock' => [
                'timezone' => $clockTz,
                'label' => $clockLabel,
                'format' => $clockFormat,
                'allow_switcher' => $allowClockSwitcher,
            ],
            'world_clocks' => $worldClocks,
            'active_world_clocks' => $activeWorldClocks,
            'default_chart_tab' => $defaultChart,
            'dept_display_mode' => $deptDisplayMode,
            'hiring_trend_months' => $trendMonths,
            'widget_per_page' => $widgetPerPage,
            'show_live_clock' => ($all['dashboard_show_live_clock'] ?? '1') === '1',
            'show_entity_filter' => ($all['dashboard_show_entity_filter'] ?? '1') === '1',
            'widgets' => $widgets,
            'quick_actions' => $quickActions,
            'active_quick_actions' => $activeQuickActions,
        ];

        if ($includeTimezoneCatalog) {
            $result['available_timezones'] = $validTimezones;
        }

        return $result;
    }

    /**
     * @param  array<int, mixed>  $rawList
     * @param  list<string>|null  $validTimezones
     * @return list<array{code:string,label:string,timezone:string,is_active:bool}>
     */
    public function normalizeWorldClocks(array $rawList, ?array $validTimezones = null): array
    {
        $valid = $validTimezones ?? DateTimeZone::listIdentifiers();
        $out = [];
        $seen = [];

        foreach ($rawList as $item) {
            if (! is_array($item)) {
                continue;
            }
            $tz = trim((string) ($item['timezone'] ?? ''));
            if ($tz === '' || ! in_array($tz, $valid, true)) {
                continue;
            }
            $label = trim((string) ($item['label'] ?? ''));
            if ($label === '') {
                $label = str_replace('_', ' ', basename($tz));
            }
            $rawCode = trim((string) ($item['code'] ?? ''));
            $code = Str::slug($rawCode !== '' ? $rawCode : "{$label}_{$tz}", '_');
            if ($code === '') {
                continue;
            }
            $code = substr($code, 0, 60);
            if (isset($seen[$code])) {
                continue;
            }
            $seen[$code] = true;

            $out[] = [
                'code' => $code,
                'label' => mb_substr($label, 0, 60),
                'timezone' => $tz,
                'is_active' => array_key_exists('is_active', $item) ? (bool) $item['is_active'] : true,
            ];
        }

        return $out;
    }

    /**
     * @param  array<int, mixed>  $rawList
     * @return list<array{code:string,label:string,description:string,href:string,accent:string,is_active:bool}>
     */
    public function normalizeQuickActions(array $rawList): array
    {
        $allowedAccents = ['emerald', 'blue', 'amber', 'rose', 'violet', 'slate'];
        $out = [];
        $seen = [];

        foreach ($rawList as $item) {
            if (! is_array($item)) {
                continue;
            }
            $label = trim((string) ($item['label'] ?? ''));
            $href = trim((string) ($item['href'] ?? ''));
            if ($label === '' || $href === '') {
                continue;
            }
            if (! str_starts_with($href, '/') && ! str_starts_with($href, 'http://') && ! str_starts_with($href, 'https://')) {
                $href = '/' . $href;
            }

            $rawCode = trim((string) ($item['code'] ?? ''));
            $code = Str::slug($rawCode !== '' ? $rawCode : $label, '_');
            if ($code === '') {
                continue;
            }
            $code = substr($code, 0, 60);
            if (isset($seen[$code])) {
                continue;
            }
            $seen[$code] = true;

            $accent = (string) ($item['accent'] ?? 'slate');
            if (! in_array($accent, $allowedAccents, true)) {
                $accent = 'slate';
            }

            $out[] = [
                'code' => $code,
                'label' => mb_substr($label, 0, 60),
                'description' => mb_substr(trim((string) ($item['description'] ?? '')), 0, 100),
                'href' => mb_substr($href, 0, 200),
                'accent' => $accent,
                'is_active' => array_key_exists('is_active', $item) ? (bool) $item['is_active'] : true,
            ];
        }

        return $out;
    }

    /**
     * @return array{
     *   legalEntities:list<array<string,mixed>>,
     *   metrics:array<string,int>,
     *   dashboardConfig:array<string,mixed>,
     *   analytics:array<string,mixed>
     * }
     */
    public function buildDashboardBundle(User $user): array
    {
        $allowedEntityIds = $this->scopeService->allowedLegalEntityIds($user);
        $nowUtc = CarbonImmutable::now('UTC');
        $todayStr = $nowUtc->toDateString();
        $ninetyDaysAgo = $nowUtc->subDays(90)->toDateString();
        $thirtyDaysAgo = $nowUtc->subDays(30)->toDateString();

        $entitiesQuery = DB::table('legal_entities')
            ->join('countries', 'countries.id', '=', 'legal_entities.country_id')
            ->join('currencies', 'currencies.id', '=', 'legal_entities.base_currency_id')
            ->select([
                'legal_entities.id',
                'legal_entities.uuid',
                'legal_entities.code',
                'legal_entities.legal_name',
                'legal_entities.timezone',
                'legal_entities.status',
                'countries.name as country_name',
                'countries.iso2 as country_iso2',
                'currencies.code as currency_code',
                'currencies.symbol as currency_symbol',
            ]);

        if ($allowedEntityIds !== null) {
            $entitiesQuery->whereIn('legal_entities.id', $allowedEntityIds !== [] ? $allowedEntityIds : [0]);
        }

        $rawEntities = $entitiesQuery->orderBy('legal_entities.id')->get();
        $scopedIds = $rawEntities->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        $entityFilter = $allowedEntityIds !== null ? ($scopedIds !== [] ? $scopedIds : [0]) : null;

        $branchCountsByEntity = DB::table('branches')
            ->when($entityFilter !== null, fn ($q) => $q->whereIn('legal_entity_id', $entityFilter))
            ->whereNull('deleted_at')
            ->select('legal_entity_id', DB::raw('COUNT(*) as cnt'))
            ->groupBy('legal_entity_id')
            ->pluck('cnt', 'legal_entity_id')
            ->all();

        // Active departments: HQ (company_type = 'parent') departments are shared across all entities
        $activeDepartments = Schema::hasTable('departments')
            ? DB::table('departments as d')
                ->join('legal_entities as le', 'le.id', '=', 'd.legal_entity_id')
                ->join('companies as c', 'c.id', '=', 'le.company_id')
                ->whereNull('d.deleted_at')
                ->when($entityFilter !== null, static function ($q) use ($entityFilter): void {
                    $q->where(static function ($sub) use ($entityFilter): void {
                        $sub->whereIn('d.legal_entity_id', $entityFilter)
                            ->orWhere('c.company_type', '=', 'parent');
                    });
                })
                ->get(['d.id', 'd.legal_entity_id', 'c.company_type'])
            : collect();

        $departmentsTotal = $activeDepartments->count();
        $hqDeptIds = $activeDepartments
            ->filter(static fn (object $d): bool => (string) $d->company_type === 'parent')
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $deptCountsByEntity = [];
        foreach ($rawEntities as $le) {
            $eid = (int) $le->id;
            $ownedIds = $activeDepartments
                ->filter(static fn (object $d): bool => (int) $d->legal_entity_id === $eid)
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->all();
            $deptCountsByEntity[$eid] = count(array_unique(array_merge($ownedIds, $hqDeptIds)));
        }

        $employmentRows = DB::table('employments as e')
            ->leftJoin('employment_statuses as es', 'es.id', '=', 'e.employment_status_id')
            ->when($entityFilter !== null, fn ($q) => $q->whereIn('e.legal_entity_id', $entityFilter))
            ->whereNull('e.deleted_at')
            ->get([
                'e.id',
                'e.legal_entity_id',
                'e.hire_date',
                'es.code as status_code',
                'es.name as status_name',
                'es.is_active_workforce',
            ]);

        $empCountsByEntity = [];
        $new90ByEntity = [];
        $new30Total = 0;
        $new90Total = 0;
        $statusBuckets = [];

        foreach ($employmentRows as $emp) {
            $eid = (int) $emp->legal_entity_id;
            $empCountsByEntity[$eid] = ($empCountsByEntity[$eid] ?? 0) + 1;

            $hireDate = $emp->hire_date ? substr((string) $emp->hire_date, 0, 10) : '';
            if ($hireDate !== '' && $hireDate >= $ninetyDaysAgo && $hireDate <= $todayStr) {
                $new90Total++;
                $new90ByEntity[$eid] = ($new90ByEntity[$eid] ?? 0) + 1;
            }
            if ($hireDate !== '' && $hireDate >= $thirtyDaysAgo && $hireDate <= $todayStr) {
                $new30Total++;
            }

            $sCode = (string) ($emp->status_code ?: 'active');
            $sName = (string) ($emp->status_name ?: ucfirst($sCode));
            if (! isset($statusBuckets[$sCode])) {
                $statusBuckets[$sCode] = [
                    'code' => $sCode,
                    'name' => $sName,
                    'is_active_workforce' => (bool) ($emp->is_active_workforce ?? true),
                    'total' => 0,
                    'by_entity' => [],
                ];
            }
            $statusBuckets[$sCode]['total']++;
            $statusBuckets[$sCode]['by_entity'][$eid] = ($statusBuckets[$sCode]['by_entity'][$eid] ?? 0) + 1;
        }

        $pendingActions = $this->collectOperationalPulse($user, $entityFilter, $todayStr);

        $legalEntities = [];
        foreach ($rawEntities as $le) {
            $eid = (int) $le->id;
            $legalEntities[] = [
                'id' => $eid,
                'uuid' => (string) $le->uuid,
                'code' => (string) $le->code,
                'legal_name' => (string) $le->legal_name,
                'timezone' => (string) $le->timezone,
                'status' => (string) $le->status,
                'country_name' => (string) $le->country_name,
                'country_iso2' => (string) $le->country_iso2,
                'currency_code' => (string) $le->currency_code,
                'currency_symbol' => (string) $le->currency_symbol,
                'employees_count' => (int) ($empCountsByEntity[$eid] ?? 0),
                'branches_count' => (int) ($branchCountsByEntity[$eid] ?? 0),
                'departments_count' => (int) ($deptCountsByEntity[$eid] ?? 0),
                'new_hires_90d' => (int) ($new90ByEntity[$eid] ?? 0),
            ];
        }

        // Duplicate-proof Department Distribution: deduplicate by employment_id and merge by (legal_entity_id, department_code)
        $deptRawRows = DB::table('employments as e')
            ->join('legal_entities as le', 'le.id', '=', 'e.legal_entity_id')
            ->leftJoin('employee_assignments as ea', static function ($join): void {
                $join->on('ea.employment_id', '=', 'e.id')
                    ->where('ea.is_primary', '=', true)
                    ->whereNull('ea.effective_to');
            })
            ->leftJoin('departments as d', 'd.id', '=', 'ea.department_id')
            ->when($entityFilter !== null, fn ($q) => $q->whereIn('e.legal_entity_id', $entityFilter))
            ->whereNull('e.deleted_at')
            ->orderBy('e.id')
            ->get([
                'e.id as employment_id',
                'e.legal_entity_id',
                'le.code as legal_entity_code',
                'd.id as department_id',
                'd.legal_entity_id as dept_owner_entity_id',
                'd.code as department_code',
                'd.name as department_name',
            ]);

        $deptBuckets = [];
        $seenEmploymentInDept = [];
        foreach ($deptRawRows as $r) {
            $empId = (int) $r->employment_id;
            if (isset($seenEmploymentInDept[$empId])) {
                continue;
            }
            $seenEmploymentInDept[$empId] = true;

            $eid = (int) $r->legal_entity_id;
            $deptCode = strtoupper(trim((string) ($r->department_code ?: 'UNASSIGNED')));
            $deptName = trim((string) ($r->department_name ?: 'Unassigned Department'));
            $bucketKey = $eid . '-' . $deptCode;

            if (! isset($deptBuckets[$bucketKey])) {
                $deptBuckets[$bucketKey] = [
                    'key' => $bucketKey,
                    'department_id' => $r->department_id !== null ? (int) $r->department_id : null,
                    'is_native_dept_id' => $r->dept_owner_entity_id !== null && (int) $r->dept_owner_entity_id === $eid,
                    'legal_entity_id' => $eid,
                    'legal_entity_code' => (string) $r->legal_entity_code,
                    'department_name' => $deptName,
                    'department_code' => $deptCode,
                    'employees_count' => 0,
                ];
            } elseif (! $deptBuckets[$bucketKey]['is_native_dept_id'] && $r->dept_owner_entity_id !== null && (int) $r->dept_owner_entity_id === $eid) {
                $deptBuckets[$bucketKey]['department_id'] = (int) $r->department_id;
                $deptBuckets[$bucketKey]['is_native_dept_id'] = true;
            }

            $deptBuckets[$bucketKey]['employees_count']++;
        }

        $departmentsBreakdown = array_values(array_map(static function (array $b): array {
            unset($b['is_native_dept_id']);

            return $b;
        }, $deptBuckets));

        usort($departmentsBreakdown, static function (array $a, array $b): int {
            return ($b['employees_count'] <=> $a['employees_count'])
                ?: strcmp($a['department_name'], $b['department_name'])
                ?: strcmp($a['legal_entity_code'], $b['legal_entity_code']);
        });

        $startMonth = $nowUtc->startOfMonth()->subMonths(11);
        $monthSeries = [];
        for ($i = 0; $i < 12; $i++) {
            $m = $startMonth->addMonths($i);
            $mKey = $m->format('Y-m');
            $monthSeries[$mKey] = [
                'month_key' => $mKey,
                'label' => $m->format('M y'),
                'full_label' => $m->format('F Y'),
                'total' => 0,
                'by_entity' => [],
            ];
        }
        foreach ($employmentRows as $emp) {
            if (! $emp->hire_date) {
                continue;
            }
            $mKey = substr((string) $emp->hire_date, 0, 7);
            if (isset($monthSeries[$mKey])) {
                $eid = (int) $emp->legal_entity_id;
                $monthSeries[$mKey]['total']++;
                $monthSeries[$mKey]['by_entity'][$eid] = ($monthSeries[$mKey]['by_entity'][$eid] ?? 0) + 1;
            }
        }

        $rawRecent = DB::table('employments as e')
            ->join('persons as p', 'p.id', '=', 'e.person_id')
            ->join('legal_entities as le', 'le.id', '=', 'e.legal_entity_id')
            ->join('countries as c', 'c.id', '=', 'le.country_id')
            ->leftJoin('employment_statuses as es', 'es.id', '=', 'e.employment_status_id')
            ->leftJoin('employee_assignments as ea', static function ($join): void {
                $join->on('ea.employment_id', '=', 'e.id')
                    ->where('ea.is_primary', '=', true)
                    ->whereNull('ea.effective_to');
            })
            ->leftJoin('departments as d', 'd.id', '=', 'ea.department_id')
            ->leftJoin('job_positions as jp', 'jp.id', '=', 'ea.job_position_id')
            ->when($entityFilter !== null, fn ($q) => $q->whereIn('e.legal_entity_id', $entityFilter))
            ->whereNull('e.deleted_at')
            ->orderByDesc('e.hire_date')
            ->orderByDesc('e.id')
            ->limit(90)
            ->get([
                'e.id',
                'e.uuid',
                'e.employee_number',
                'e.legal_entity_id',
                'e.hire_date',
                'p.first_name',
                'p.middle_name',
                'p.last_name',
                'le.code as legal_entity_code',
                'c.name as country_name',
                'd.name as department_name',
                'jp.title as position_title',
                'es.name as status_name',
            ]);

        $recentHires = [];
        $seenEmpIds = [];
        foreach ($rawRecent as $r) {
            $empId = (int) $r->id;
            if (isset($seenEmpIds[$empId])) {
                continue;
            }
            $seenEmpIds[$empId] = true;

            $fullName = trim(implode(' ', array_filter([
                trim((string) ($r->first_name ?? '')),
                trim((string) ($r->middle_name ?? '')),
                trim((string) ($r->last_name ?? '')),
            ])));

            $recentHires[] = [
                'id' => $empId,
                'uuid' => (string) $r->uuid,
                'employee_number' => (string) $r->employee_number,
                'full_name' => $fullName !== '' ? $fullName : 'Employee',
                'hire_date' => $r->hire_date ? substr((string) $r->hire_date, 0, 10) : null,
                'legal_entity_id' => (int) $r->legal_entity_id,
                'legal_entity_code' => (string) $r->legal_entity_code,
                'country_name' => (string) $r->country_name,
                'department_name' => (string) ($r->department_name ?: 'General'),
                'position_title' => (string) ($r->position_title ?: 'Team Member'),
                'status_name' => (string) ($r->status_name ?: 'Active'),
            ];
            if (count($recentHires) >= 60) {
                break;
            }
        }

        $announcements = Schema::hasTable('company_announcements')
            ? DB::table('company_announcements as ca')
                ->leftJoin('legal_entities as le', 'le.id', '=', 'ca.legal_entity_id')
                ->when($entityFilter !== null, static function ($q) use ($entityFilter): void {
                    $q->where(static function ($sub) use ($entityFilter): void {
                        $sub->whereNull('ca.legal_entity_id')
                            ->orWhereIn('ca.legal_entity_id', $entityFilter);
                    });
                })
                ->orderByDesc('ca.published_at')
                ->orderByDesc('ca.id')
                ->limit(40)
                ->get([
                    'ca.id',
                    'ca.uuid',
                    'ca.legal_entity_id',
                    'ca.title',
                    'ca.body',
                    'ca.priority',
                    'ca.published_at',
                    'le.code as legal_entity_code',
                ])
                ->map(static fn (object $a): array => [
                    'id' => (int) $a->id,
                    'uuid' => (string) $a->uuid,
                    'legal_entity_id' => $a->legal_entity_id !== null ? (int) $a->legal_entity_id : null,
                    'legal_entity_code' => $a->legal_entity_code ? (string) $a->legal_entity_code : 'GLOBAL',
                    'title' => (string) $a->title,
                    'body' => (string) $a->body,
                    'priority' => (string) ($a->priority ?: 'normal'),
                    'published_at' => $a->published_at ? (string) $a->published_at : null,
                ])
                ->all()
            : [];

        $branchesTotal = array_sum(array_map('intval', $branchCountsByEntity));
        $activeEmployeesTotal = $employmentRows->count();

        usort($statusBuckets, static fn (array $a, array $b): int => $b['total'] <=> $a['total']);

        return [
            'legalEntities' => $legalEntities,
            'metrics' => [
                'legal_entities_count' => count($legalEntities),
                'branches_count' => $branchesTotal,
                'departments_count' => $departmentsTotal,
                'active_employees_count' => $activeEmployeesTotal,
                'new_hires_30d_count' => $new30Total,
                'new_hires_90d_count' => $new90Total,
                'pending_approvals_total' => (int) $pendingActions['approvals_total'],
                'today_clocked_in_count' => (int) $pendingActions['today_clocked_in']['total'],
                'today_on_leave_count' => (int) $pendingActions['today_on_leave']['total'],
            ],
            'dashboardConfig' => $this->config(false),
            'analytics' => [
                'departments' => $departmentsBreakdown,
                'statuses' => array_values($statusBuckets),
                'hiring_trend' => array_values($monthSeries),
                'pulse' => $pendingActions,
                'recent_hires' => $recentHires,
                'announcements' => $announcements,
            ],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function recentSettingsLogs(): array
    {
        if (! Schema::hasTable('audit_logs')) {
            return [];
        }

        $prefix = $this->config()['org_prefix'];

        return DB::table('audit_logs as al')
            ->leftJoin('users as u', 'u.id', '=', 'al.actor_user_id')
            ->where('al.action', 'settings.command_dashboard.updated')
            ->orderByDesc('al.id')
            ->limit(100)
            ->get([
                'al.id',
                'al.new_values',
                'al.ip_address',
                'al.occurred_at',
                'u.name as actor_name',
            ])
            ->map(static function (object $r) use ($prefix): array {
                $new = is_string($r->new_values) ? (json_decode($r->new_values, true) ?: []) : [];

                return [
                    'id' => (int) $r->id,
                    'ref_code' => sprintf('%s-DSHCFG-%04d', $prefix, (int) $r->id),
                    'actor_name' => (string) ($r->actor_name ?: 'System Admin'),
                    'ip_address' => (string) ($r->ip_address ?: '-'),
                    'occurred_at' => (string) ($r->occurred_at ?: ''),
                    'summary' => (string) ($new['summary'] ?? 'Updated Command Dashboard configuration'),
                ];
            })
            ->all();
    }

    private function sanitizeHex(mixed $candidate, string $fallback): string
    {
        $str = trim((string) ($candidate ?? ''));

        return preg_match('/^#[0-9A-Fa-f]{6}$/', $str) === 1 ? strtolower($str) : strtolower($fallback);
    }

    /**
     * @param  list<int>|null  $entityFilter
     * @return array<string, mixed>
     */
    private function collectOperationalPulse(User $user, ?array $entityFilter, string $todayStr): array
    {
        $groupCount = static function (iterable $rows): array {
            $total = 0;
            $byEntity = [];
            foreach ($rows as $row) {
                $cnt = (int) $row->cnt;
                $eid = (int) $row->legal_entity_id;
                $total += $cnt;
                $byEntity[$eid] = ($byEntity[$eid] ?? 0) + $cnt;
            }

            return ['total' => $total, 'by_entity' => $byEntity];
        };

        $essPending = ['total' => 0, 'by_entity' => []];
        if (Schema::hasTable('ess_change_requests')) {
            $essRows = DB::table('ess_change_requests as ecr')
                ->join('employments as e', 'e.id', '=', 'ecr.employment_id')
                ->whereNull('e.deleted_at')
                ->where('ecr.status', 'pending')
                ->when($entityFilter !== null, fn ($q) => $q->whereIn('e.legal_entity_id', $entityFilter))
                ->select('e.legal_entity_id', DB::raw('COUNT(*) as cnt'))
                ->groupBy('e.legal_entity_id')
                ->get();
            $essPending = $groupCount($essRows);
        }

        $onboardingPendingCount = 0;
        if (Schema::hasTable('offer_onboarding_intakes')) {
            if ($this->scopeService->hasGlobalScope($user) || $user->hasPermission('recruitment.manage')) {
                $onboardingPendingCount = DB::table('offer_onboarding_intakes')
                    ->where('status', 'submitted_for_review')
                    ->count();
            } elseif (class_exists(OnboardingIntakeAuthorizationService::class)) {
                $ids = app(OnboardingIntakeAuthorizationService::class)->accessibleIntakeIdsForManager($user);
                if ($ids !== []) {
                    $onboardingPendingCount = DB::table('offer_onboarding_intakes')
                        ->whereIn('id', $ids)
                        ->where('status', 'submitted_for_review')
                        ->count();
                }
            }
        }

        $leavePending = ['total' => 0, 'by_entity' => []];
        $todayOnLeave = ['total' => 0, 'by_entity' => []];
        if (Schema::hasTable('leave_requests')) {
            $lvRows = DB::table('leave_requests as lr')
                ->join('employments as e', 'e.id', '=', 'lr.employment_id')
                ->whereNull('e.deleted_at')
                ->where('lr.status', 'pending')
                ->when($entityFilter !== null, fn ($q) => $q->whereIn('e.legal_entity_id', $entityFilter))
                ->select('e.legal_entity_id', DB::raw('COUNT(*) as cnt'))
                ->groupBy('e.legal_entity_id')
                ->get();
            $leavePending = $groupCount($lvRows);

            $onLeaveRows = DB::table('leave_requests as lr')
                ->join('employments as e', 'e.id', '=', 'lr.employment_id')
                ->whereNull('e.deleted_at')
                ->where('lr.status', 'approved')
                ->where('lr.start_date', '<=', $todayStr)
                ->where('lr.end_date', '>=', $todayStr)
                ->when($entityFilter !== null, fn ($q) => $q->whereIn('e.legal_entity_id', $entityFilter))
                ->select('e.legal_entity_id', DB::raw('COUNT(DISTINCT lr.employment_id) as cnt'))
                ->groupBy('e.legal_entity_id')
                ->get();
            $todayOnLeave = $groupCount($onLeaveRows);
        }

        $expensePending = ['total' => 0, 'by_entity' => []];
        if (Schema::hasTable('expense_claims')) {
            $expRows = DB::table('expense_claims as ec')
                ->join('employments as e', 'e.id', '=', 'ec.employment_id')
                ->whereNull('e.deleted_at')
                ->whereIn('ec.status', ['pending', 'submitted', 'pending_manager', 'pending_finance'])
                ->when($entityFilter !== null, fn ($q) => $q->whereIn('e.legal_entity_id', $entityFilter))
                ->select('e.legal_entity_id', DB::raw('COUNT(*) as cnt'))
                ->groupBy('e.legal_entity_id')
                ->get();
            $expensePending = $groupCount($expRows);
        }

        $hrTicketsOpen = ['total' => 0, 'by_entity' => []];
        if (Schema::hasTable('hr_service_requests')) {
            $hrRows = DB::table('hr_service_requests as hr')
                ->join('employments as e', 'e.id', '=', 'hr.employment_id')
                ->whereNull('e.deleted_at')
                ->where('hr.status', 'open')
                ->when($entityFilter !== null, fn ($q) => $q->whereIn('e.legal_entity_id', $entityFilter))
                ->select('e.legal_entity_id', DB::raw('COUNT(*) as cnt'))
                ->groupBy('e.legal_entity_id')
                ->get();
            $hrTicketsOpen = $groupCount($hrRows);
        }

        $todayClockedIn = ['total' => 0, 'by_entity' => []];
        if (Schema::hasTable('attendance_records')) {
            $attRows = DB::table('attendance_records as ar')
                ->join('employments as e', 'e.id', '=', 'ar.employment_id')
                ->whereNull('e.deleted_at')
                ->where('ar.work_date', $todayStr)
                ->when($entityFilter !== null, fn ($q) => $q->whereIn('e.legal_entity_id', $entityFilter))
                ->select('e.legal_entity_id', DB::raw('COUNT(DISTINCT ar.employment_id) as cnt'))
                ->groupBy('e.legal_entity_id')
                ->get();
            $todayClockedIn = $groupCount($attRows);
        }

        $approvalsTotal = $essPending['total']
            + $onboardingPendingCount
            + $leavePending['total']
            + $expensePending['total'];

        return [
            'approvals_total' => $approvalsTotal,
            'ess_requests' => $essPending,
            'onboarding_intakes' => ['total' => $onboardingPendingCount, 'by_entity' => []],
            'leave_requests' => $leavePending,
            'expense_claims' => $expensePending,
            'hr_service_requests' => $hrTicketsOpen,
            'today_clocked_in' => $todayClockedIn,
            'today_on_leave' => $todayOnLeave,
        ];
    }
}
