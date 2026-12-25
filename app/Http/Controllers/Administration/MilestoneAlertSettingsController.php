<?php

declare(strict_types=1);

namespace App\Http\Controllers\Administration;

use App\Domains\Administration\Services\MilestoneAlertService;
use App\Domains\Administration\Services\MilestoneDigestEmailBuilder;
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

            // Email Designer fields
            'milestone_email_format' => ['nullable', 'string', Rule::in(MilestoneDigestEmailBuilder::FORMAT_MODES)],
            'milestone_email_grouping' => ['nullable', 'string', Rule::in(MilestoneDigestEmailBuilder::GROUPING_MODES)],
            'milestone_email_header_title' => ['nullable', 'string', 'max:140'],
            'milestone_email_subject_template' => ['nullable', 'string', 'max:200'],
            'milestone_email_header_color' => ['nullable', 'string', 'max:20'],
            'milestone_email_accent_color' => ['nullable', 'string', 'max:20'],
            'milestone_email_table_header_bg' => ['nullable', 'string', 'max:20'],
            'milestone_email_show_logo' => ['nullable', 'boolean'],
            'milestone_email_logo_max_height' => ['nullable', 'integer', 'min:24', 'max:120'],
            'milestone_email_logo_max_width' => ['nullable', 'integer', 'min:60', 'max:320'],
            'milestone_email_show_kpi_summary' => ['nullable', 'boolean'],
            'milestone_email_show_emp_id' => ['nullable', 'boolean'],
            'milestone_email_show_department' => ['nullable', 'boolean'],
            'milestone_email_show_entity' => ['nullable', 'boolean'],
            'milestone_email_show_countdown' => ['nullable', 'boolean'],
            'milestone_email_show_profile_link' => ['nullable', 'boolean'],
            'milestone_email_show_signature' => ['nullable', 'boolean'],
            'milestone_email_max_rows_per_section' => ['nullable', 'integer', 'min:5', 'max:100'],
            'milestone_email_profile_btn_label' => ['nullable', 'string', 'max:40'],
            'milestone_email_cta_label' => ['nullable', 'string', 'max:60'],
            'milestone_email_footer_note' => ['nullable', 'string', 'max:500'],

            // Dashboard Widget fields
            'milestone_widget_title' => ['nullable', 'string', 'max:140'],
            'milestone_widget_subtitle' => ['nullable', 'string', 'max:240'],
            'milestone_widget_default_view' => ['nullable', 'string', Rule::in(MilestoneAlertService::WIDGET_VIEW_MODES)],
            'milestone_widget_show_today_spotlight' => ['nullable', 'boolean'],
            'milestone_widget_per_page' => ['nullable', 'integer', 'min:3', 'max:50'],
        ]);

        $current = $this->alertService->settings();
        $boolOrCurrent = static fn (string $key): string => array_key_exists($key, $validated)
            ? (! empty($validated[$key]) ? '1' : '0')
            : (string) ($current[$key] ?? '1');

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

            // Email Designer values
            'milestone_email_format' => (string) ($validated['milestone_email_format'] ?? $current['milestone_email_format']),
            'milestone_email_grouping' => (string) ($validated['milestone_email_grouping'] ?? $current['milestone_email_grouping']),
            'milestone_email_header_title' => trim((string) ($validated['milestone_email_header_title'] ?? '')) ?: $current['milestone_email_header_title'],
            'milestone_email_subject_template' => trim((string) ($validated['milestone_email_subject_template'] ?? '')) ?: '{{prefix}} {{ref_no}} - {{count}} Upcoming Event(s) ({{date}})',
            'milestone_email_header_color' => MilestoneDigestEmailBuilder::sanitizeHex($validated['milestone_email_header_color'] ?? null, $current['milestone_email_header_color']),
            'milestone_email_accent_color' => MilestoneDigestEmailBuilder::sanitizeHex($validated['milestone_email_accent_color'] ?? null, $current['milestone_email_accent_color']),
            'milestone_email_table_header_bg' => MilestoneDigestEmailBuilder::sanitizeHex($validated['milestone_email_table_header_bg'] ?? null, $current['milestone_email_table_header_bg']),
            'milestone_email_show_logo' => $boolOrCurrent('milestone_email_show_logo'),
            'milestone_email_logo_max_height' => (string) ($validated['milestone_email_logo_max_height'] ?? $current['milestone_email_logo_max_height']),
            'milestone_email_logo_max_width' => (string) ($validated['milestone_email_logo_max_width'] ?? $current['milestone_email_logo_max_width']),
            'milestone_email_show_kpi_summary' => $boolOrCurrent('milestone_email_show_kpi_summary'),
            'milestone_email_show_emp_id' => $boolOrCurrent('milestone_email_show_emp_id'),
            'milestone_email_show_department' => $boolOrCurrent('milestone_email_show_department'),
            'milestone_email_show_entity' => $boolOrCurrent('milestone_email_show_entity'),
            'milestone_email_show_countdown' => $boolOrCurrent('milestone_email_show_countdown'),
            'milestone_email_show_profile_link' => $boolOrCurrent('milestone_email_show_profile_link'),
            'milestone_email_show_signature' => $boolOrCurrent('milestone_email_show_signature'),
            'milestone_email_max_rows_per_section' => (string) ($validated['milestone_email_max_rows_per_section'] ?? $current['milestone_email_max_rows_per_section']),
            'milestone_email_profile_btn_label' => trim((string) ($validated['milestone_email_profile_btn_label'] ?? '')) ?: 'View Profile',
            'milestone_email_cta_label' => trim((string) ($validated['milestone_email_cta_label'] ?? '')) ?: 'Open Command Dashboard',
            'milestone_email_footer_note' => trim((string) ($validated['milestone_email_footer_note'] ?? '')),

            // Dashboard Widget values
            'milestone_widget_title' => trim((string) ($validated['milestone_widget_title'] ?? '')) ?: $current['milestone_widget_title'],
            'milestone_widget_subtitle' => trim((string) ($validated['milestone_widget_subtitle'] ?? '')) ?: $current['milestone_widget_subtitle'],
            'milestone_widget_default_view' => (string) ($validated['milestone_widget_default_view'] ?? $current['milestone_widget_default_view']),
            'milestone_widget_show_today_spotlight' => $boolOrCurrent('milestone_widget_show_today_spotlight'),
            'milestone_widget_per_page' => (string) ($validated['milestone_widget_per_page'] ?? $current['milestone_widget_per_page']),
        ];

        $this->settingsService->upsertMany('milestones', $pairs);

        return redirect()->back()->with('success', 'Work Anniversary, Birthday & Milestone alert rules, email template design, and Dashboard widget settings saved.');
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
