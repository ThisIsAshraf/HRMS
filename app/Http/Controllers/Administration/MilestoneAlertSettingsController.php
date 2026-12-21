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
        $this->scopeService->authorizePermission($user, 'audit.view');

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
        ]);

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
        ];

        $this->settingsService->upsertMany('milestones', $pairs);

        return redirect()->back()->with('success', 'Work Anniversary, Birthday & Milestone alert rules saved.');
    }

    public function sendNow(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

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
