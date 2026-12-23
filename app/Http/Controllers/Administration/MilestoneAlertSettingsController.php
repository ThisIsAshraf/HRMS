<?php

declare(strict_types=1);

namespace App\Http\Controllers\Administration;

use App\Domains\Administration\Services\MilestoneAlertService;
use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Administration\Services\SystemSettingsService;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MilestoneAlertSettingsController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
        private readonly SystemSettingsService $settingsService,
        private readonly MilestoneAlertService $alertService,
    ) {}

    public function update(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizeSettingsManage($user);

        $validated = $request->validate([
            'milestone_alerts_enabled' => ['nullable', 'boolean'],
            'milestone_anniversary_email_enabled' => ['nullable', 'boolean'],
            'milestone_birthday_email_enabled' => ['nullable', 'boolean'],
            'milestone_probation_email_enabled' => ['nullable', 'boolean'],
            'milestone_contract_email_enabled' => ['nullable', 'boolean'],
            'milestone_dashboard_popup_enabled' => ['nullable', 'boolean'],
            'milestone_lead_days' => ['required', 'integer', 'min:1', 'max:90'],
            'milestone_send_hour' => ['required', 'regex:/^\d{2}:\d{2}$/'],
            'milestone_recipient_emails' => ['nullable', 'string', 'max:2000'],
            'milestone_include_global_admins' => ['nullable', 'boolean'],
            'milestone_email_subject_prefix' => ['nullable', 'string', 'max:120'],
            'milestone_email_intro' => ['nullable', 'string', 'max:1000'],
            'milestone_widget_title' => ['nullable', 'string', 'max:140'],
            'milestone_widget_subtitle' => ['nullable', 'string', 'max:240'],
            'milestone_widget_default_view' => ['nullable', 'string', Rule::in(MilestoneAlertService::WIDGET_VIEW_MODES)],
            'milestone_widget_show_today_spotlight' => ['nullable', 'boolean'],
            'milestone_widget_per_page' => ['nullable', 'integer', 'min:3', 'max:50'],
        ]);

        $current = $this->alertService->settings();
        $pairs = [
            'milestone_alerts_enabled' => ! empty($validated['milestone_alerts_enabled']) ? '1' : '0',
            'milestone_anniversary_email_enabled' => ! empty($validated['milestone_anniversary_email_enabled']) ? '1' : '0',
            'milestone_birthday_email_enabled' => ! empty($validated['milestone_birthday_email_enabled']) ? '1' : '0',
            'milestone_probation_email_enabled' => ! empty($validated['milestone_probation_email_enabled']) ? '1' : '0',
            'milestone_contract_email_enabled' => ! empty($validated['milestone_contract_email_enabled']) ? '1' : '0',
            'milestone_dashboard_popup_enabled' => ! empty($validated['milestone_dashboard_popup_enabled']) ? '1' : '0',
            'milestone_lead_days' => (string) $validated['milestone_lead_days'],
            'milestone_send_hour' => (string) $validated['milestone_send_hour'],
            'milestone_recipient_emails' => trim((string) ($validated['milestone_recipient_emails'] ?? '')),
            'milestone_include_global_admins' => ! empty($validated['milestone_include_global_admins']) ? '1' : '0',
            'milestone_email_subject_prefix' => trim((string) ($validated['milestone_email_subject_prefix'] ?? '')),
            'milestone_email_intro' => trim((string) ($validated['milestone_email_intro'] ?? '')),
            'milestone_widget_title' => trim((string) ($validated['milestone_widget_title'] ?? '')) ?: $current['milestone_widget_title'],
            'milestone_widget_subtitle' => trim((string) ($validated['milestone_widget_subtitle'] ?? '')) ?: $current['milestone_widget_subtitle'],
            'milestone_widget_default_view' => (string) ($validated['milestone_widget_default_view'] ?? $current['milestone_widget_default_view']),
            'milestone_widget_show_today_spotlight' => array_key_exists('milestone_widget_show_today_spotlight', $validated)
                ? (! empty($validated['milestone_widget_show_today_spotlight']) ? '1' : '0')
                : $current['milestone_widget_show_today_spotlight'],
            'milestone_widget_per_page' => (string) ($validated['milestone_widget_per_page'] ?? $current['milestone_widget_per_page']),
        ];

        $this->settingsService->upsertMany('milestones', $pairs);

        return redirect()->back()->with('success', 'Work Anniversary, Birthday & Milestone alert rules and Dashboard widget view saved.');
    }

    public function sendNow(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizeSettingsManage($user);

        $validated = $request->validate([
            'test_recipient' => ['nullable', 'email', 'max:255'],
        ]);

        $override = isset($validated['test_recipient']) && trim((string) $validated['test_recipient']) !== ''
            ? trim((string) $validated['test_recipient'])
            : null;

        $result = $this->alertService->dispatchDigestEmail($user, true, $override);

        if ($result['status'] === 'sent') {
            return redirect()->back()->with('success', $result['message']);
        }

        return redirect()->back()->with('error', $result['message']);
    }

    public function dismissDashboardPopup(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->alertService->dismissPopupForToday($user);

        return redirect()->back();
    }
}
