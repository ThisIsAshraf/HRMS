<?php

declare(strict_types=1);

namespace App\Http\Controllers\Administration;

use App\Domains\Administration\Services\CommandDashboardService;
use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Administration\Services\SecurityAuditService;
use App\Domains\Administration\Services\SystemSettingsService;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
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

        $validated = $request->validate([
            'dashboard_hero_title' => ['required', 'string', 'max:140'],
            'dashboard_hero_subtitle' => ['required', 'string', 'max:240'],
            'dashboard_theme_preset' => ['required', 'string', Rule::in(CommandDashboardService::THEME_PRESETS)],
            'dashboard_default_chart_tab' => ['required', 'string', Rule::in(CommandDashboardService::DEFAULT_CHART_TABS)],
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

        $this->settingsService->upsertMany('command_dashboard', [
            'dashboard_hero_title' => trim($validated['dashboard_hero_title']),
            'dashboard_hero_subtitle' => trim($validated['dashboard_hero_subtitle']),
            'dashboard_theme_preset' => $validated['dashboard_theme_preset'],
            'dashboard_default_chart_tab' => $validated['dashboard_default_chart_tab'],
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
                'Saved dashboard layout: Theme=%s, DefaultChart=%s, ActiveWidgets=%d/%d',
                ucfirst($validated['dashboard_theme_preset']),
                $validated['dashboard_default_chart_tab'],
                $enabledCount,
                count($normalizedWidgets),
            ),
        );

        return redirect()->back()->with('success', 'Command Dashboard layout, theme, and widget visibility saved.');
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
        if ($this->scopeService->hasGlobalAdminRole($user)) {
            return;
        }

        $this->scopeService->authorizePermission($user, 'audit.view');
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
