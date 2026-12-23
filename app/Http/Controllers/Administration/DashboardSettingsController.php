<?php

declare(strict_types=1);

namespace App\Http\Controllers\Administration;

use App\Domains\Administration\Services\CommandDashboardService;
use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Administration\Services\SecurityAuditService;
use App\Domains\Administration\Services\SystemSettingsService;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DashboardSettingsController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
        private readonly SystemSettingsService $settingsService,
        private readonly CommandDashboardService $dashboardService,
        private readonly SecurityAuditService $securityAudit,
    ) {}

    public function updateSettings(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->authorizeSettingsAdmin($user);

        $validTimezones = DateTimeZone::listIdentifiers();
        $hexRule = ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'];

        $validated = $request->validate([
            'dashboard_hero_title' => ['required', 'string', 'max:140'],
            'dashboard_hero_subtitle' => ['required', 'string', 'max:240'],
            'dashboard_theme_preset' => ['required', 'string', Rule::in(CommandDashboardService::THEME_PRESETS)],
            'colors' => ['nullable', 'array'],
            'colors.hero_start' => $hexRule,
            'colors.hero_via' => $hexRule,
            'colors.hero_end' => $hexRule,
            'colors.hero_text' => $hexRule,
            'colors.hero_accent' => $hexRule,
            'colors.chart_primary' => $hexRule,
            'colors.chart_secondary' => $hexRule,
            'texts' => ['nullable', 'array'],
            'texts.greeting_mode' => ['nullable', 'string', Rule::in(['auto', 'custom', 'none'])],
            'texts.custom_greeting' => ['nullable', 'string', 'max:80'],
            'texts.scope_badge_global' => ['nullable', 'string', 'max:80'],
            'texts.scope_badge_entity' => ['nullable', 'string', 'max:80'],
            'texts.filter_label' => ['nullable', 'string', 'max:80'],
            'texts.all_entities_label' => ['nullable', 'string', 'max:80'],
            'texts.charts_title' => ['nullable', 'string', 'max:120'],
            'texts.charts_subtitle' => ['nullable', 'string', 'max:200'],
            'texts.donut_title' => ['nullable', 'string', 'max:120'],
            'texts.donut_subtitle' => ['nullable', 'string', 'max:200'],
            'texts.recent_hires_title' => ['nullable', 'string', 'max:120'],
            'texts.entities_card_title' => ['nullable', 'string', 'max:120'],
            'clock_timezone' => ['nullable', 'string', Rule::in($validTimezones)],
            'clock_label' => ['nullable', 'string', 'max:60'],
            'clock_format' => ['nullable', 'string', Rule::in(['12h', '24h'])],
            'allow_clock_switcher' => ['nullable', 'boolean'],
            'dashboard_default_chart_tab' => ['required', 'string', Rule::in(CommandDashboardService::DEFAULT_CHART_TABS)],
            'dashboard_dept_display_mode' => ['nullable', 'string', Rule::in(CommandDashboardService::DEPT_DISPLAY_MODES)],
            'dashboard_hiring_trend_months' => ['required', 'integer', Rule::in([6, 12])],
            'dashboard_widget_per_page' => ['required', 'integer', 'min:4', 'max:50'],
            'dashboard_show_live_clock' => ['required', 'boolean'],
            'dashboard_show_entity_filter' => ['required', 'boolean'],
            'widgets' => ['required', 'array'],
        ]);

        $normalizedWidgets = CommandDashboardService::defaultWidgetFlags();
        foreach ($normalizedWidgets as $key => $defaultVal) {
            if (array_key_exists($key, $validated['widgets'])) {
                $normalizedWidgets[$key] = (bool) $validated['widgets'][$key];
            }
        }

        $preset = (string) $validated['dashboard_theme_preset'];
        $palettes = CommandDashboardService::themePalettes();
        $fallbackPalette = $palettes[$preset] ?? $palettes['maroon'];
        $incomingColors = is_array($validated['colors'] ?? null) ? $validated['colors'] : [];

        $mergedTexts = CommandDashboardService::defaultTexts();
        if (is_array($validated['texts'] ?? null)) {
            foreach ($mergedTexts as $k => $defVal) {
                if (array_key_exists($k, $validated['texts'])) {
                    $val = trim((string) ($validated['texts'][$k] ?? ''));
                    if ($k === 'greeting_mode') {
                        $mergedTexts[$k] = in_array($val, ['auto', 'custom', 'none'], true) ? $val : 'auto';
                    } elseif ($val !== '') {
                        $mergedTexts[$k] = $val;
                    }
                }
            }
        }

        $currentCfg = $this->dashboardService->config();
        $clockTz = (string) ($validated['clock_timezone'] ?? $currentCfg['clock']['timezone'] ?? 'America/New_York');
        $clockLabel = trim((string) ($validated['clock_label'] ?? ''));
        if ($clockLabel === '') {
            $clockLabel = str_replace('_', ' ', basename($clockTz));
        }
        $clockFormat = (string) ($validated['clock_format'] ?? $currentCfg['clock']['format'] ?? '12h');
        $allowSwitcher = array_key_exists('allow_clock_switcher', $validated)
            ? (bool) $validated['allow_clock_switcher']
            : (bool) ($currentCfg['clock']['allow_switcher'] ?? true);
        $deptDisplayMode = (string) ($validated['dashboard_dept_display_mode'] ?? $currentCfg['dept_display_mode'] ?? 'unified');

        $this->settingsService->upsertMany('command_dashboard', [
            'dashboard_hero_title' => trim($validated['dashboard_hero_title']),
            'dashboard_hero_subtitle' => trim($validated['dashboard_hero_subtitle']),
            'dashboard_theme_preset' => $preset,
            'dashboard_color_hero_start' => strtolower((string) ($incomingColors['hero_start'] ?? $fallbackPalette['hero_start'])),
            'dashboard_color_hero_via' => strtolower((string) ($incomingColors['hero_via'] ?? $fallbackPalette['hero_via'])),
            'dashboard_color_hero_end' => strtolower((string) ($incomingColors['hero_end'] ?? $fallbackPalette['hero_end'])),
            'dashboard_color_hero_text' => strtolower((string) ($incomingColors['hero_text'] ?? $fallbackPalette['hero_text'])),
            'dashboard_color_hero_accent' => strtolower((string) ($incomingColors['hero_accent'] ?? $fallbackPalette['hero_accent'])),
            'dashboard_color_chart_primary' => strtolower((string) ($incomingColors['chart_primary'] ?? $fallbackPalette['chart_primary'])),
            'dashboard_color_chart_secondary' => strtolower((string) ($incomingColors['chart_secondary'] ?? $fallbackPalette['chart_secondary'])),
            'dashboard_texts_json' => (string) json_encode($mergedTexts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'dashboard_clock_timezone' => $clockTz,
            'dashboard_clock_label' => $clockLabel,
            'dashboard_clock_format' => $clockFormat,
            'dashboard_allow_clock_switcher' => $allowSwitcher ? '1' : '0',
            'dashboard_default_chart_tab' => $validated['dashboard_default_chart_tab'],
            'dashboard_dept_display_mode' => $deptDisplayMode,
            'dashboard_hiring_trend_months' => (string) $validated['dashboard_hiring_trend_months'],
            'dashboard_widget_per_page' => (string) $validated['dashboard_widget_per_page'],
            'dashboard_show_live_clock' => $validated['dashboard_show_live_clock'] ? '1' : '0',
            'dashboard_show_entity_filter' => $validated['dashboard_show_entity_filter'] ? '1' : '0',
            'dashboard_widgets_json' => (string) json_encode($normalizedWidgets, JSON_UNESCAPED_SLASHES),
        ]);

        $enabledCount = count(array_filter($normalizedWidgets));
        $this->recordLog(
            $user,
            sprintf(
                'Saved dashboard config: Theme=%s, DeptView=%s, Clock=%s (%s, %s), Widgets=%d/%d',
                ucfirst($preset),
                $deptDisplayMode,
                $clockLabel,
                $clockTz,
                $clockFormat,
                $enabledCount,
                count($normalizedWidgets),
            ),
        );

        return redirect()->back()->with('success', "Command Dashboard layout, colors, and clock region ({$clockLabel} · {$clockTz}) saved.");
    }

    public function storeWorldClock(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->authorizeSettingsAdmin($user);

        $validTimezones = DateTimeZone::listIdentifiers();
        $validated = $request->validate([
            'label' => ['required', 'string', 'max:60'],
            'timezone' => ['required', 'string', Rule::in($validTimezones)],
            'code' => ['nullable', 'string', 'max:60'],
        ]);

        $clocks = $this->dashboardService->config()['world_clocks'];
        $rawCode = trim((string) ($validated['code'] ?? ''));
        $code = Str::slug($rawCode !== '' ? $rawCode : "{$validated['label']}_{$validated['timezone']}", '_');
        if ($code === '') {
            throw ValidationException::withMessages(['label' => 'Please enter a valid region label.']);
        }
        $code = substr($code, 0, 60);

        foreach ($clocks as $c) {
            if ($c['code'] === $code) {
                throw ValidationException::withMessages(['label' => 'This clock region already exists in your list.']);
            }
        }

        $clocks[] = [
            'code' => $code,
            'label' => trim($validated['label']),
            'timezone' => $validated['timezone'],
            'is_active' => true,
        ];

        $this->persistWorldClocks($user, $clocks, "Added dashboard world clock: {$validated['label']} ({$validated['timezone']})");

        return redirect()->back()->with('success', "World clock '{$validated['label']}' ({$validated['timezone']}) added.");
    }

    public function updateWorldClock(Request $request, string $code): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->authorizeSettingsAdmin($user);

        $validTimezones = DateTimeZone::listIdentifiers();
        $validated = $request->validate([
            'label' => ['required', 'string', 'max:60'],
            'timezone' => ['required', 'string', Rule::in($validTimezones)],
            'is_active' => ['required', 'boolean'],
        ]);

        $clocks = $this->dashboardService->config()['world_clocks'];
        $found = false;

        foreach ($clocks as &$c) {
            if ($c['code'] === $code) {
                $c['label'] = trim($validated['label']);
                $c['timezone'] = $validated['timezone'];
                $c['is_active'] = (bool) $validated['is_active'];
                $found = true;
                break;
            }
        }
        unset($c);

        abort_unless($found, 404, 'World clock entry not found.');

        $this->persistWorldClocks($user, $clocks, "Updated dashboard world clock: {$validated['label']} ({$validated['timezone']})");

        return redirect()->back()->with('success', "World clock '{$validated['label']}' updated.");
    }

    public function destroyWorldClock(Request $request, string $code): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->authorizeSettingsAdmin($user);

        $current = $this->dashboardService->config()['world_clocks'];
        $remaining = array_values(array_filter(
            $current,
            static fn (array $c): bool => $c['code'] !== $code,
        ));

        abort_if(count($remaining) === count($current), 404, 'World clock entry not found.');

        $this->persistWorldClocks($user, $remaining, "Deleted dashboard world clock: {$code}");

        return redirect()->back()->with('success', "World clock '{$code}' removed.");
    }

    public function storeQuickAction(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->authorizeSettingsAdmin($user);

        $validated = $request->validate([
            'label' => ['required', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:100'],
            'href' => ['required', 'string', 'max:200'],
            'accent' => ['required', 'string', Rule::in(['emerald', 'blue', 'amber', 'rose', 'violet', 'slate'])],
            'code' => ['nullable', 'string', 'max:60'],
        ]);

        $actions = $this->dashboardService->config()['quick_actions'];
        $rawCode = trim((string) ($validated['code'] ?? ''));
        $code = Str::slug($rawCode !== '' ? $rawCode : $validated['label'], '_');
        if ($code === '') {
            throw ValidationException::withMessages(['label' => 'Please enter a valid shortcut label.']);
        }

        foreach ($actions as $a) {
            if ($a['code'] === $code) {
                throw ValidationException::withMessages(['code' => "Quick-action code '{$code}' already exists."]);
            }
        }

        $href = trim($validated['href']);
        if (! str_starts_with($href, '/') && ! str_starts_with($href, 'http://') && ! str_starts_with($href, 'https://')) {
            $href = '/' . $href;
        }

        $actions[] = [
            'code' => substr($code, 0, 60),
            'label' => trim($validated['label']),
            'description' => trim((string) ($validated['description'] ?? '')),
            'href' => $href,
            'accent' => $validated['accent'],
            'is_active' => true,
        ];

        $this->persistQuickActions($user, $actions, "Added dashboard quick action: {$validated['label']} ({$href})");

        return redirect()->back()->with('success', "Quick action '{$validated['label']}' added to Command Dashboard.");
    }

    public function updateQuickAction(Request $request, string $code): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->authorizeSettingsAdmin($user);

        $validated = $request->validate([
            'label' => ['required', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:100'],
            'href' => ['required', 'string', 'max:200'],
            'accent' => ['required', 'string', Rule::in(['emerald', 'blue', 'amber', 'rose', 'violet', 'slate'])],
            'is_active' => ['required', 'boolean'],
        ]);

        $actions = $this->dashboardService->config()['quick_actions'];
        $found = false;

        $href = trim($validated['href']);
        if (! str_starts_with($href, '/') && ! str_starts_with($href, 'http://') && ! str_starts_with($href, 'https://')) {
            $href = '/' . $href;
        }

        foreach ($actions as &$a) {
            if ($a['code'] === $code) {
                $a['label'] = trim($validated['label']);
                $a['description'] = trim((string) ($validated['description'] ?? ''));
                $a['href'] = $href;
                $a['accent'] = $validated['accent'];
                $a['is_active'] = (bool) $validated['is_active'];
                $found = true;
                break;
            }
        }
        unset($a);

        abort_unless($found, 404, 'Quick action not found.');

        $this->persistQuickActions($user, $actions, "Updated dashboard quick action: {$validated['label']} ({$code})");

        return redirect()->back()->with('success', "Quick action '{$validated['label']}' updated.");
    }

    public function destroyQuickAction(Request $request, string $code): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->authorizeSettingsAdmin($user);

        $current = $this->dashboardService->config()['quick_actions'];
        $remaining = array_values(array_filter(
            $current,
            static fn (array $a): bool => $a['code'] !== $code,
        ));

        abort_if(count($remaining) === count($current), 404, 'Quick action not found.');

        if ($remaining === []) {
            throw ValidationException::withMessages([
                'code' => 'At least one quick action must remain, or disable Quick Actions in widget toggles.',
            ]);
        }

        $this->persistQuickActions($user, $remaining, "Deleted dashboard quick action: {$code}");

        return redirect()->back()->with('success', "Quick action '{$code}' removed.");
    }

    public function resetQuickActions(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->authorizeSettingsAdmin($user);

        $defaults = CommandDashboardService::defaultQuickActions();
        $this->persistQuickActions($user, $defaults, 'Reset dashboard quick-action launchpad to default shortcuts');

        return redirect()->back()->with('success', 'Quick-action launchpad restored to defaults.');
    }

    /**
     * @param  list<array<string, mixed>>  $clocks
     */
    private function persistWorldClocks(User $user, array $clocks, string $summary): void
    {
        $this->settingsService->upsertMany('command_dashboard', [
            'dashboard_world_clocks_json' => (string) json_encode(array_values($clocks), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);

        $this->recordLog($user, $summary);
    }

    /**
     * @param  list<array<string, mixed>>  $actions
     */
    private function persistQuickActions(User $user, array $actions, string $summary): void
    {
        $this->settingsService->upsertMany('command_dashboard', [
            'dashboard_quick_actions_json' => (string) json_encode(array_values($actions), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);

        $this->recordLog($user, $summary);
    }

    private function authorizeSettingsAdmin(User $user): void
    {
        $this->scopeService->authorizeSettingsManage($user);
    }

    private function recordLog(User $user, string $summary): void
    {
        $this->securityAudit->recordMutation(
            actorUserId: $user->id,
            legalEntityId: null,
            auditableType: 'system_settings',
            auditableId: 1,
            action: 'settings.command_dashboard.updated',
            oldValues: [],
            newValues: ['summary' => $summary],
        );
    }
}
