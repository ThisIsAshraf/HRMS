<?php

declare(strict_types=1);

namespace App\Http\Controllers\Administration;

use App\Domains\Administration\Services\RuntimeMailerService;
use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Administration\Services\SystemBackupService;
use App\Domains\Administration\Services\SystemSettingsService;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class SystemSettingsController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
        private readonly SystemSettingsService $settingsService,
        private readonly RuntimeMailerService $mailerService,
        private readonly SystemBackupService $backupService,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $settings = $this->settingsService->allSettings();
        $settings['smtp_password'] = $settings['smtp_password'] !== '' ? '••••••••' : '';

        return Inertia::render('Administration/Settings', [
            'initialTab' => (string) $request->query('tab', 'branding'),
            'settings' => $settings,
            'emailTemplates' => app(\App\Domains\Administration\Services\EmailTemplateService::class)->allTemplates(),
            'legalEntities' => DB::table('legal_entities')
                ->join('countries', 'countries.id', '=', 'legal_entities.country_id')
                ->join('currencies', 'currencies.id', '=', 'legal_entities.base_currency_id')
                ->select([
                    'legal_entities.id',
                    'legal_entities.code',
                    'legal_entities.legal_name',
                    'legal_entities.timezone',
                    'countries.name as country_name',
                    'currencies.code as currency_code',
                ])
                ->orderBy('legal_entities.id')
                ->get(),
            'branches' => DB::table('branches')
                ->join('legal_entities', 'legal_entities.id', '=', 'branches.legal_entity_id')
                ->whereNull('branches.deleted_at')
                ->select(['branches.id', 'branches.code', 'branches.name', 'branches.timezone', 'legal_entities.code as legal_entity_code'])
                ->orderBy('branches.id')
                ->get(),
            'companies' => DB::table('companies')
                ->whereNull('deleted_at')
                ->select(['id', 'code', 'name', 'company_type'])
                ->orderByRaw("CASE WHEN company_type = 'parent' THEN 0 ELSE 1 END")
                ->orderBy('name')
                ->get(),
            'departments' => DB::table('departments')
                ->join('legal_entities', 'legal_entities.id', '=', 'departments.legal_entity_id')
                ->join('companies', 'companies.id', '=', 'legal_entities.company_id')
                ->whereNull('departments.deleted_at')
                ->select(['departments.id', 'departments.code', 'departments.name', 'legal_entities.code as legal_entity_code', 'companies.name as company_name'])
                ->orderBy('companies.name')
                ->orderBy('departments.name')
                ->get(),
            'currencies' => DB::table('currencies')->select(['id', 'code', 'name', 'symbol'])->orderBy('code')->get(),
            'documentTypes' => DB::table('document_types')->orderBy('id')->get(),
                        'genderOptions' => app(\App\Domains\Administration\Services\GenderOptionService::class)->allOptionsWithUsage(),
            'milestoneSettings' => app(\App\Domains\Administration\Services\MilestoneAlertService::class)->settings(),
            'milestonePreview' => app(\App\Domains\Administration\Services\MilestoneAlertService::class)->collectUpcomingMilestones($user),
            'milestoneLogs' => app(\App\Domains\Administration\Services\MilestoneAlertService::class)->recentDispatchLogs(),
            'roles' => DB::table('roles')->select(['id', 'code', 'name'])->orderBy('id')->get(),
            'apiClients' => DB::table('api_clients')->orderByDesc('id')->get(),
            'apiLogs' => DB::table('audit_logs')
                ->where('action', 'like', 'api.%')
                ->orderByDesc('id')
                ->limit(20)
                ->get(),
            'ssoProviders' => DB::table('sso_providers')
                ->select(['id', 'uuid', 'provider_key', 'display_name', 'client_id', 'issuer_or_tenant_url', 'is_active'])
                ->orderByDesc('id')
                ->get(),
            'backups' => $this->backupService->paginateEnrichedSnapshots(),
            'hireFormPolicy' => app(\App\Domains\EmployeeCore\Services\ExistingPersonLookupService::class)->settings(),
            'dashboardSettings' => app(\App\Domains\Administration\Services\CommandDashboardService::class)->config(true),
            'dashboardLogs' => app(\App\Domains\Administration\Services\CommandDashboardService::class)->recentSettingsLogs(),
            'familySettings' => app(\App\Domains\EmployeeCore\Services\EmployeeFamilyRecordService::class)->settings(),
            'familyLogs' => app(\App\Domains\EmployeeCore\Services\EmployeeFamilyRecordService::class)->recentSettingsLogs(),
            'serverRuntime' => app(\App\Domains\Administration\Services\ServerRuntimeLimitsService::class)->inspectRuntime(),
            'serverLimitLogs' => app(\App\Domains\Administration\Services\ServerRuntimeLimitsService::class)->recentChangeLogs(),
            'referenceSettings' => app(\App\Domains\EmployeeCore\Services\EmployeeReferenceService::class)->settings(),
            'referenceLogs' => app(\App\Domains\EmployeeCore\Services\EmployeeReferenceService::class)->recentSettingsLogs(),
        ]);
    }

    public function updateBranding(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $validated = $request->validate([
            'site_title' => ['required', 'string', 'max:120'],
            'site_subtitle' => ['required', 'string', 'max:120'],
            'org_prefix' => ['nullable', 'string', 'max:16'],
            'login_headline' => ['nullable', 'string', 'max:180'],
            'login_subtitle' => ['nullable', 'string', 'max:400'],
            'login_footer' => ['nullable', 'string', 'max:250'],
            'footer_text' => ['nullable', 'string', 'max:200'],
            'show_logo' => ['nullable', 'in:0,1'],
            'logo_max_height' => ['nullable', 'integer', 'min:16', 'max:160'],
            'logo_max_width' => ['nullable', 'integer', 'min:24', 'max:400'],
            'remove_logo' => ['nullable', 'boolean'],
            'remove_login_bg' => ['nullable', 'boolean'],
            'login_bg_image' => ['nullable', 'image', 'max:6144'],
            'login_card_transparent' => ['nullable', 'in:0,1'],
            'login_card_opacity' => ['nullable', 'integer', 'min:20', 'max:100'],
            'primary_color' => ['required', 'string', 'max:20'],
            'sidebar_color' => ['required', 'string', 'max:20'],
            'sidebar_text_color' => ['nullable', 'string', 'max:20'],
            'accent_color' => ['required', 'string', 'max:20'],
            'ess_banner_text' => ['nullable', 'string', 'max:300'],
            'logo' => ['nullable', 'image', 'max:4096'],
        ]);

        $pairs = [
            'site_title' => $validated['site_title'],
            'site_subtitle' => $validated['site_subtitle'],
            'org_prefix' => strtoupper(trim((string) ($validated['org_prefix'] ?? 'NSG'))),
            'login_headline' => $validated['login_headline'] ?? '',
            'login_subtitle' => $validated['login_subtitle'] ?? '',
            'login_footer' => $validated['login_footer'] ?? '',
            'footer_text' => $validated['footer_text'] ?? '',
            'show_logo' => $validated['show_logo'] ?? '1',
            'logo_max_height' => (string) ($validated['logo_max_height'] ?? 38),
            'logo_max_width' => (string) ($validated['logo_max_width'] ?? 170),
            'primary_color' => $validated['primary_color'],
            'sidebar_color' => $validated['sidebar_color'],
            'sidebar_text_color' => $validated['sidebar_text_color'] ?? '#e2e8f0',
            'accent_color' => $validated['accent_color'],
            'ess_banner_text' => $validated['ess_banner_text'] ?? '',
            'login_card_transparent' => $validated['login_card_transparent'] ?? '0',
            'login_card_opacity' => (string) ($validated['login_card_opacity'] ?? 95),
        ];

        if (! empty($validated['remove_login_bg'])) {
            $pairs['login_bg_url'] = '';
        }

        $loginBg = $request->file('login_bg_image');
        if ($loginBg instanceof UploadedFile) {
            $bgFilename = 'login-bg-' . Str::random(8) . '.' . $loginBg->getClientOriginalExtension();
            $loginBg->storeAs('branding', $bgFilename, 'public');
            $pairs['login_bg_url'] = '/storage/branding/' . $bgFilename;
        }

        if (! empty($validated['remove_logo'])) {
            $pairs['logo_url'] = '';
        }

        $logo = $request->file('logo');
        if ($logo instanceof UploadedFile) {
            $filename = 'brand-logo-' . Str::random(8) . '.' . $logo->getClientOriginalExtension();
            $logo->storeAs('branding', $filename, 'public');
            $pairs['logo_url'] = '/storage/branding/' . $filename;
        }

        $this->settingsService->upsertMany('branding', $pairs);

        return redirect()->back()->with('success', 'Branding, prefix, login screen, and sidebar theme saved.');
    }

    public function updateOrgChart(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $validated = $request->validate([
            'org_chart_template' => ['required', 'in:executive_pill,corporate_banner,horizontal_pill,department'],
            'org_chart_layout' => ['nullable', 'in:tree,department'],
            'org_chart_headline' => ['required', 'string', 'max:120'],
            'org_chart_subtitle' => ['nullable', 'string', 'max:160'],
            'org_chart_canvas_bg_color' => ['required', 'string', 'max:20'],
            'org_chart_show_photo' => ['required', 'in:0,1'],
            'org_chart_show_title' => ['required', 'in:0,1'],
            'org_chart_show_department' => ['required', 'in:0,1'],
            'org_chart_show_emp_id' => ['required', 'in:0,1'],
            'org_chart_show_report_count' => ['required', 'in:0,1'],
            'org_chart_show_dotted_line' => ['required', 'in:0,1'],
            'org_chart_default_depth' => ['required', 'integer', 'min:1', 'max:6'],
            'org_chart_card_accent_color' => ['required', 'string', 'max:20'],
            'org_chart_secondary_color' => ['nullable', 'string', 'max:20'],
            'org_chart_default_department_id' => ['nullable', 'string', 'max:20'],
            'org_chart_department_order' => ['nullable', 'array'],
        ]);

        $validated['org_chart_layout'] = $validated['org_chart_template'] === 'department' ? 'department' : 'tree';
        $validated['org_chart_department_order'] = (string) json_encode(array_values(array_map('intval', $validated['org_chart_department_order'] ?? [])));

        $pairs = [];
        foreach ($validated as $k => $v) {
            $pairs[$k] = $v === null ? '' : (string) $v;
        }

        $this->settingsService->upsertMany('org_chart', $pairs);

        return redirect()->back()->with('success', 'Org Chart template, styling, and visibility settings saved.');
    }

    public function updateDateTime(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $validated = $request->validate([
            'default_timezone' => ['required', 'string', 'max:64'],
            'date_format' => ['required', 'string', 'max:30'],
            'time_format' => ['required', 'string', 'max:30'],
            'entity_timezones' => ['nullable', 'array'],
            'branch_timezones' => ['nullable', 'array'],
        ]);

        $entityTzMap = $validated['entity_timezones'] ?? [];
        foreach ($entityTzMap as $entityId => $tz) {
            if (is_string($tz) && $tz !== '') {
                DB::table('legal_entities')->where('id', (int) $entityId)->update(['timezone' => $tz, 'updated_at' => now('UTC')]);
            }
        }

        $branchTzMap = $validated['branch_timezones'] ?? [];
        foreach ($branchTzMap as $branchId => $tz) {
            if (is_string($tz) && $tz !== '') {
                DB::table('branches')->where('id', (int) $branchId)->update(['timezone' => $tz, 'updated_at' => now('UTC')]);
            }
        }

        $this->settingsService->upsertMany('datetime', [
            'default_timezone' => $validated['default_timezone'],
            'date_format' => $validated['date_format'],
            'time_format' => $validated['time_format'],
            'entity_timezones' => (string) json_encode($entityTzMap),
        ]);

        return redirect()->back()->with('success', 'Global & multi-country/branch date and timezone settings applied.');
    }

    public function updateCurrencyRates(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $validated = $request->validate([
            'base_reporting_currency' => ['required', 'string', 'max:10'],
            'exchange_rates' => ['required', 'array'],
        ]);

        $this->settingsService->upsertMany('currency', [
            'base_reporting_currency' => strtoupper($validated['base_reporting_currency']),
            'exchange_rates' => (string) json_encode($validated['exchange_rates']),
        ]);

        return redirect()->back()->with('success', 'Base reporting currency and FX exchange rates updated.');
    }

    public function updateModulesAndPagination(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $validated = $request->validate([
            'per_page' => ['required', 'integer', 'min:5', 'max:100'],
            'emp_seq_default_prefix' => ['nullable', 'string', 'max:20'],
            'emp_seq_default_start' => ['nullable', 'integer', 'min:1', 'max:999999999'],
            'emp_seq_department_rules' => ['nullable', 'array'],
            'date_format' => ['nullable', 'string', 'max:20'],
            'default_timezone' => ['nullable', 'string', 'max:64'],
            'module_organization' => ['required', 'in:0,1'],
            'module_employees' => ['required', 'in:0,1'],
            'module_leave_attendance' => ['required', 'in:0,1'],
            'module_payroll' => ['required', 'in:0,1'],
            'module_recruitment' => ['required', 'in:0,1'],
            'module_talent_expenses' => ['required', 'in:0,1'],
            'module_reports' => ['required', 'in:0,1'],
            'module_ess' => ['required', 'in:0,1'],
            'module_workflows' => ['required', 'in:0,1'],
            'org_tab_teams' => ['nullable', 'in:0,1'],
            'org_tab_positions' => ['nullable', 'in:0,1'],
            'org_tab_projects' => ['nullable', 'in:0,1'],
            'leave_tab_leave_requests' => ['nullable', 'in:0,1'],
            'leave_tab_balances' => ['nullable', 'in:0,1'],
            'leave_tab_holidays' => ['nullable', 'in:0,1'],
            'leave_tab_timesheets' => ['nullable', 'in:0,1'],
            'leave_tab_shifts' => ['nullable', 'in:0,1'],
            'recruit_tab_openings' => ['nullable', 'in:0,1'],
            'recruit_tab_candidates' => ['nullable', 'in:0,1'],
            'recruit_tab_offer_letters' => ['nullable', 'in:0,1'],
            'recruit_tab_interviews_offers' => ['nullable', 'in:0,1'],
            'recruit_tab_onboarding' => ['nullable', 'in:0,1'],
            'recruit_tab_separation' => ['nullable', 'in:0,1'],
            'talent_tab_training' => ['nullable', 'in:0,1'],
            'talent_tab_certifications' => ['nullable', 'in:0,1'],
            'talent_tab_appraisals' => ['nullable', 'in:0,1'],
            'talent_tab_kpis_pips' => ['nullable', 'in:0,1'],
            'talent_tab_expenses' => ['nullable', 'in:0,1'],
            'wf_tab_workflows' => ['nullable', 'in:0,1'],
            'wf_tab_delegations' => ['nullable', 'in:0,1'],
            'wf_tab_custom_fields' => ['nullable', 'in:0,1'],
            'audit_tab_audit_trail' => ['nullable', 'in:0,1'],
            'audit_tab_login_security' => ['nullable', 'in:0,1'],
            'audit_tab_privacy_retention' => ['nullable', 'in:0,1'],
            'audit_tab_notifications_backups' => ['nullable', 'in:0,1'],
            'payroll_tab_payslips' => ['nullable', 'in:0,1'],
            'payroll_tab_runs' => ['nullable', 'in:0,1'],
            'payroll_tab_compensations' => ['nullable', 'in:0,1'],
            'payroll_tab_components_adj' => ['nullable', 'in:0,1'],
            'label_organization' => ['required', 'string', 'max:80'],
            'label_employees' => ['required', 'string', 'max:80'],
            'label_leave_attendance' => ['required', 'string', 'max:80'],
            'label_payroll' => ['required', 'string', 'max:80'],
            'label_recruitment' => ['required', 'string', 'max:80'],
            'label_talent_expenses' => ['required', 'string', 'max:80'],
            'label_reports' => ['required', 'string', 'max:80'],
            'label_workflows' => ['required', 'string', 'max:80'],
            'emp_seq_company_rules' => ['nullable', 'array'],
        ]);

        $validated['emp_seq_default_prefix'] = strtoupper(trim((string) ($validated['emp_seq_default_prefix'] ?? '')));
        $validated['emp_seq_default_start'] = (string) ($validated['emp_seq_default_start'] ?? 100001);
        $validated['emp_seq_department_rules'] = (string) json_encode($validated['emp_seq_department_rules'] ?? []);
        $validated['emp_seq_company_rules'] = (string) json_encode($validated['emp_seq_company_rules'] ?? []);

        $this->settingsService->upsertMany('platform', $validated);

        return redirect()->back()->with('success', 'Employee ID sequences, page modules, labels, and pagination settings updated.');
    }

    public function updateSmtp(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $validated = $request->validate([
            'smtp_host' => ['required', 'string', 'max:150'],
            'smtp_port' => ['required', 'integer', 'min:1', 'max:65535'],
            'smtp_encryption' => ['required', 'in:tls,ssl,none'],
            'smtp_username' => ['nullable', 'string', 'max:150'],
            'smtp_password' => ['nullable', 'string', 'max:255'],
            'smtp_from_address' => ['required', 'email', 'max:150'],
            'smtp_from_name' => ['required', 'string', 'max:120'],
            'admin_notification_emails' => ['nullable', 'string', 'max:500'],
            'offer_signed_to_emails' => ['nullable', 'string', 'max:500'],
            'offer_signed_cc_emails' => ['nullable', 'string', 'max:500'],
            'offer_signed_bcc_emails' => ['nullable', 'string', 'max:500'],
            'admin_alert_subject_prefix' => ['nullable', 'string', 'max:80'],
            'notify_admin_on_bank_change' => ['nullable', 'in:0,1'],
            'notify_admin_on_emergency_change' => ['nullable', 'in:0,1'],
            'ess_require_approval_bank' => ['nullable', 'in:0,1'],
            'ess_require_approval_emergency' => ['nullable', 'in:0,1'],
            'ess_require_approval_references' => ['nullable', 'in:0,1'],
            'ess_require_approval_profile' => ['nullable', 'in:0,1'],
            'ess_notify_manager_on_change' => ['nullable', 'in:0,1'],
            'notify_admin_on_profile_change' => ['nullable', 'in:0,1'],
            'email_signature_enabled' => ['nullable', 'in:0,1'],
            'email_signature_modules' => ['nullable', 'array'],
            'email_signature_closing' => ['nullable', 'string', 'max:250'],
            'email_signature_name' => ['nullable', 'string', 'max:150'],
            'email_signature_title' => ['nullable', 'string', 'max:150'],
            'email_signature_company' => ['nullable', 'string', 'max:150'],
            'email_signature_color' => ['nullable', 'string', 'max:20'],
            'email_signature_email' => ['nullable', 'string', 'max:150'],
            'email_signature_phone' => ['nullable', 'string', 'max:80'],
            'email_signature_footer' => ['nullable', 'string', 'max:300'],
        ]);

        $pairs = [
            'smtp_host' => trim($validated['smtp_host']),
            'smtp_port' => (string) $validated['smtp_port'],
            'smtp_encryption' => $validated['smtp_encryption'],
            'smtp_username' => trim((string) ($validated['smtp_username'] ?? '')),
            'smtp_from_address' => trim($validated['smtp_from_address']),
            'smtp_from_name' => trim($validated['smtp_from_name']),
            'admin_notification_emails' => trim((string) ($validated['admin_notification_emails'] ?? '')),
            'offer_signed_to_emails' => trim((string) ($validated['offer_signed_to_emails'] ?? '')),
            'offer_signed_cc_emails' => trim((string) ($validated['offer_signed_cc_emails'] ?? '')),
            'offer_signed_bcc_emails' => trim((string) ($validated['offer_signed_bcc_emails'] ?? '')),
            'intake_enabled' => (string) ($validated['intake_enabled'] ?? '1'),
            'intake_max_upload_kb' => (string) ($validated['intake_max_upload_kb'] ?? 2048),
            'intake_emergency_contacts_count' => (string) ($validated['intake_emergency_contacts_count'] ?? 2),
            'intake_references_count' => (string) ($validated['intake_references_count'] ?? 2),
            'intake_require_ec_nid' => (string) ($validated['intake_require_ec_nid'] ?? '1'),
            'intake_require_ec_photo' => (string) ($validated['intake_require_ec_photo'] ?? '0'),
            'intake_require_checkbook' => (string) ($validated['intake_require_checkbook'] ?? '1'),
            'intake_reviewer_emails' => trim((string) ($validated['intake_reviewer_emails'] ?? '')),
            'intake_custom_fields_json' => trim((string) ($validated['intake_custom_fields_json'] ?? '[]')),
            'admin_alert_subject_prefix' => trim((string) ($validated['admin_alert_subject_prefix'] ?? '[HRMS Employee Update]')),
            'notify_admin_on_bank_change' => $validated['notify_admin_on_bank_change'] ?? '0',
            'notify_admin_on_emergency_change' => $validated['notify_admin_on_emergency_change'] ?? '0',
            'ess_require_approval_bank' => $validated['ess_require_approval_bank'] ?? '0',
            'ess_require_approval_emergency' => $validated['ess_require_approval_emergency'] ?? '0',
            'ess_require_approval_references' => $validated['ess_require_approval_references'] ?? '1',
            'ess_require_approval_profile' => $validated['ess_require_approval_profile'] ?? '0',
            'ess_notify_manager_on_change' => $validated['ess_notify_manager_on_change'] ?? '0',
            'notify_admin_on_profile_change' => $validated['notify_admin_on_profile_change'] ?? '0',
            'email_signature_enabled' => $validated['email_signature_enabled'] ?? '1',
            'email_signature_modules' => (string) json_encode($validated['email_signature_modules'] ?? []),
            'email_signature_closing' => $validated['email_signature_closing'] ?? '',
            'email_signature_name' => $validated['email_signature_name'] ?? '',
            'email_signature_title' => $validated['email_signature_title'] ?? '',
            'email_signature_company' => $validated['email_signature_company'] ?? '',
            'email_signature_color' => $validated['email_signature_color'] ?? '#cc0000',
            'email_signature_email' => $validated['email_signature_email'] ?? '',
            'email_signature_phone' => $validated['email_signature_phone'] ?? '',
            'email_signature_footer' => $validated['email_signature_footer'] ?? '',
        ];

        $encrypted = [];
        if (! empty($validated['smtp_password']) && $validated['smtp_password'] !== '••••••••') {
            $pairs['smtp_password'] = str_replace(' ', '', trim($validated['smtp_password']));
            $encrypted[] = 'smtp_password';
        }

        $this->settingsService->upsertMany('smtp', $pairs, $encrypted);

        return redirect()->back()->with('success', 'Outgoing SMTP mailer, Admin alert recipients, and corporate email signature saved.');
    }

    public function sendTestEmail(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $validated = $request->validate([
            'test_recipient' => ['required', 'email'],
        ]);

        try {
            $cfg = $this->mailerService->configureFromSettings();

            $testBody = app(\App\Domains\Administration\Services\EmailTemplateService::class)->appendSignature(
                "Live SMTP test email from {$cfg['site_title']} via {$cfg['smtp_host']}:{$cfg['smtp_port']}.",
                $cfg
            );

            Mail::mailer('smtp')->raw(
                $testBody,
                static function ($msg) use ($validated, $cfg): void {
                    $msg->to($validated['test_recipient'])->subject("{$cfg['site_title']} — Live SMTP Verification");
                }
            );

            return redirect()->back()->with('success', "Real SMTP test email sent via {$cfg['smtp_host']}:{$cfg['smtp_port']} to {$validated['test_recipient']}.");
        } catch (Throwable $e) {
            return redirect()->back()->with('error', "SMTP Connection/Delivery Failed: {$e->getMessage()}");
        }
    }

    public function storeApiClient(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'system_type' => ['nullable', 'in:universal,erp,mobile,pos,inventory'],
            'scopes' => ['required', 'string', 'max:500'],
            'role_name' => ['nullable', 'string', 'max:80'],
            'rate_limit' => ['nullable', 'integer', 'min:10', 'max:10000'],
            'ip_allowlist' => ['nullable', 'string', 'max:500'],
            'expires_at' => ['nullable', 'date'],
            'legal_entity_ids' => ['nullable', 'array'],
            'legal_entity_ids.*' => ['integer'],
            'webhook_url' => ['nullable', 'url', 'max:500'],
            'webhook_events' => ['nullable', 'array'],
            'webhook_events.*' => ['string', 'max:80'],
        ]);

        $prefix = strtolower(trim((string) ($this->settingsService->allSettings()['org_prefix'] ?? 'hrms')));
        $plainKey = "{$prefix}_live_" . Str::random(36);
        $webhookSecret = ! empty($validated['webhook_url']) ? 'whsec_' . Str::random(32) : null;
        $scopesArray = array_values(array_filter(array_map('trim', explode(',', $validated['scopes']))));

        $meta = [
            'role' => $validated['role_name'] ?? 'Super Admin',
            'rate_limit' => (int) ($validated['rate_limit'] ?? 120),
            'ip_allowlist' => $validated['ip_allowlist'] ?? '',
            'scopes' => $scopesArray,
        ];

        $insert = [
            'uuid' => (string) Str::uuid(),
            'name' => $validated['name'],
            'key_prefix' => substr($plainKey, 0, 14),
            'key_hash' => hash('sha256', $plainKey),
            'scopes' => (string) json_encode($meta),
            'is_active' => true,
            'created_by_user_id' => $user->id,
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ];

        if (Schema::hasColumn('api_clients', 'system_type')) {
            $insert['system_type'] = $validated['system_type'] ?? 'universal';
        }
        if (Schema::hasColumn('api_clients', 'legal_entity_ids')) {
            $insert['legal_entity_ids'] = ! empty($validated['legal_entity_ids'])
                ? (string) json_encode(array_values(array_map('intval', $validated['legal_entity_ids'])))
                : null;
        }
        if (Schema::hasColumn('api_clients', 'ip_allowlist')) {
            $insert['ip_allowlist'] = $validated['ip_allowlist'] ?? null;
        }
        if (Schema::hasColumn('api_clients', 'rate_limit_per_min')) {
            $insert['rate_limit_per_min'] = (int) ($validated['rate_limit'] ?? 120);
        }
        if (Schema::hasColumn('api_clients', 'expires_at')) {
            $insert['expires_at'] = ! empty($validated['expires_at']) ? $validated['expires_at'] . ' 23:59:59' : null;
        }
        if (Schema::hasColumn('api_clients', 'webhook_url')) {
            $insert['webhook_url'] = $validated['webhook_url'] ?? null;
        }
        if (Schema::hasColumn('api_clients', 'webhook_secret')) {
            $insert['webhook_secret'] = $webhookSecret;
        }
        if (Schema::hasColumn('api_clients', 'webhook_events')) {
            $insert['webhook_events'] = ! empty($validated['webhook_events'])
                ? (string) json_encode(array_values($validated['webhook_events']))
                : (string) json_encode(['*']);
        }

        DB::table('api_clients')->insert($insert);

        $secretNote = $webhookSecret !== null ? " | Webhook HMAC Secret: {$webhookSecret}" : '';

        return redirect()->back()->with('success', "API Key generated (copy now, shown once): {$plainKey}{$secretNote}");
    }

    public function testApiWebhook(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $client = DB::table('api_clients')->where('uuid', $uuid)->first();
        abort_if($client === null, 404);

        $result = app(\App\Services\IntegrationWebhookService::class)->sendToClient($client, 'integration.ping', [
            'client_name' => $client->name,
            'triggered_by' => $user->email,
        ]);

        return redirect()->back()->with('success', "Webhook test dispatched ({$result['status']}).");
    }

    public function toggleApiClient(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $client = DB::table('api_clients')->where('uuid', $uuid)->first();
        abort_if($client === null, 404);

        DB::table('api_clients')->where('uuid', $uuid)->update([
            'is_active' => ! (bool) $client->is_active,
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', 'API client status updated.');
    }

    public function deleteApiClient(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        DB::table('api_clients')->where('uuid', $uuid)->delete();

        return redirect()->back()->with('success', 'API key revoked and deleted.');
    }

    public function exportApiLogsCsv(Request $request): HttpResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $logs = DB::table('audit_logs')->where('action', 'like', 'api.%')->orderByDesc('id')->limit(200)->get();
        $csv = "ID,Event,Auditable Type,Occurred At\n";
        foreach ($logs as $l) {
            $csv .= "{$l->id},{$l->action},{$l->auditable_type},{$l->occurred_at}\n";
        }

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="api-telemetry.csv"',
        ]);
    }

    public function storeSsoProvider(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $validated = $request->validate([
            'provider_key' => ['required', 'string', 'max:60'],
            'display_name' => ['required', 'string', 'max:120'],
            'client_id' => ['required', 'string', 'max:255'],
            'client_secret' => ['required', 'string', 'max:255'],
            'issuer_or_tenant_url' => ['nullable', 'string', 'max:255'],
        ]);

        DB::table('sso_providers')->updateOrInsert(
            ['provider_key' => strtolower($validated['provider_key'])],
            [
                'uuid' => (string) Str::uuid(),
                'display_name' => $validated['display_name'],
                'client_id' => $validated['client_id'],
                'encrypted_client_secret' => encrypt($validated['client_secret']),
                'issuer_or_tenant_url' => $validated['issuer_or_tenant_url'] ?? null,
                'is_active' => true,
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]
        );

                $ssoPolicy = [];
        if ($request->has('sso_auto_provision')) {
            $ssoPolicy['sso_auto_provision'] = $request->input('sso_auto_provision') === '1' ? '1' : '0';
        }
        if ($request->filled('sso_default_role_code')) {
            $ssoPolicy['sso_default_role_code'] = trim((string) $request->input('sso_default_role_code'));
        }
        if ($ssoPolicy !== []) {
            $this->settingsService->upsertMany('sso', $ssoPolicy);
        }
        return redirect()->back()->with('success', "SSO provider '{$validated['display_name']}' saved.");
    }

    public function deleteSsoProvider(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        DB::table('sso_providers')->where('uuid', $uuid)->delete();

        return redirect()->back()->with('success', 'SSO provider removed.');
    }

    public function updateOnboardingPacket(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $validated = $request->validate([
            'intake_enabled' => ['nullable', 'in:0,1'],
            'intake_auto_send_on_offer' => ['nullable', 'in:0,1'],
            'intake_require_checkbook' => ['nullable', 'in:0,1'],
            'intake_max_upload_kb' => ['nullable', 'integer', 'min:256', 'max:2048'],
            'intake_emergency_contacts_count' => ['nullable', 'integer', 'min:1', 'max:5'],
            'intake_references_count' => ['nullable', 'integer', 'min:1', 'max:5'],
            'intake_require_ec_nid' => ['nullable', 'in:0,1'],
            'intake_require_ec_photo' => ['nullable', 'in:0,1'],
            'intake_reviewer_emails' => ['nullable', 'string', 'max:500'],
            'intake_field_flags_json' => ['nullable', 'string', 'max:8000'],
            'intake_custom_fields_json' => ['nullable', 'string', 'max:8000'],
        ]);

        $this->settingsService->upsertMany('onboarding_packet', [
            'intake_enabled' => (string) ($validated['intake_enabled'] ?? '1'),
            'intake_auto_send_on_offer' => (string) ($validated['intake_auto_send_on_offer'] ?? '1'),
            'intake_require_checkbook' => (string) ($validated['intake_require_checkbook'] ?? '1'),
            'intake_max_upload_kb' => (string) ($validated['intake_max_upload_kb'] ?? 2048),
            'intake_emergency_contacts_count' => (string) ($validated['intake_emergency_contacts_count'] ?? 2),
            'intake_references_count' => (string) ($validated['intake_references_count'] ?? 2),
            'intake_require_ec_nid' => (string) ($validated['intake_require_ec_nid'] ?? '1'),
            'intake_require_ec_photo' => (string) ($validated['intake_require_ec_photo'] ?? '0'),
            'intake_reviewer_emails' => trim((string) ($validated['intake_reviewer_emails'] ?? '')),
            'intake_field_flags_json' => trim((string) ($validated['intake_field_flags_json'] ?? '{}')),
            'intake_custom_fields_json' => trim((string) ($validated['intake_custom_fields_json'] ?? '[]')),
        ]);

        return redirect()->back()->with('success', 'Onboarding packet settings saved.');
    }

    public function updateEmailTemplates(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $validated = $request->validate([
            'templates' => ['required', 'array'],
            'templates.*.subject' => ['required', 'string', 'max:250'],
            'templates.*.body' => ['required', 'string', 'max:10000'],
        ]);

        app(\App\Domains\Administration\Services\EmailTemplateService::class)
            ->saveTemplates($validated['templates'], (int) $user->id);

        return redirect()->back()->with('success', 'Email notification templates saved.');
    }

    public function updateMaintenance(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $validated = $request->validate([
            'maintenance_mode_enabled' => ['nullable', 'in:0,1'],
            'maintenance_title' => ['nullable', 'string', 'max:150'],
            'maintenance_message' => ['nullable', 'string', 'max:500'],
            'maintenance_eta' => ['nullable', 'string', 'max:120'],
            'maintenance_allowed_ips' => ['nullable', 'string', 'max:500'],
            'maintenance_bypass_token' => ['nullable', 'string', 'max:120'],
            'maintenance_retry_after' => ['nullable', 'integer', 'min:60', 'max:86400'],
            'error_page_title' => ['nullable', 'string', 'max:150'],
            'error_page_message' => ['nullable', 'string', 'max:500'],
            'error_redirect_on_forbidden' => ['nullable', 'in:0,1'],
        ]);

        $this->settingsService->upsertMany('maintenance', [
            'maintenance_mode_enabled' => $validated['maintenance_mode_enabled'] ?? '0',
            'maintenance_title' => trim((string) ($validated['maintenance_title'] ?? 'Scheduled Maintenance Window')),
            'maintenance_message' => trim((string) ($validated['maintenance_message'] ?? 'We are performing scheduled system upgrades. Please check back shortly.')),
            'maintenance_eta' => trim((string) ($validated['maintenance_eta'] ?? '')),
            'maintenance_allowed_ips' => trim((string) ($validated['maintenance_allowed_ips'] ?? '')),
            'maintenance_bypass_token' => trim((string) ($validated['maintenance_bypass_token'] ?? '')),
            'maintenance_retry_after' => (string) ($validated['maintenance_retry_after'] ?? 300),
            'error_page_title' => trim((string) ($validated['error_page_title'] ?? 'Unable to Complete Request')),
            'error_page_message' => trim((string) ($validated['error_page_message'] ?? 'A temporary system issue occurred. Raw diagnostics are hidden for security.')),
            'error_redirect_on_forbidden' => $validated['error_redirect_on_forbidden'] ?? '1',
        ]);

        return redirect()->back()->with('success', 'Maintenance window and error page settings saved.');
    }
}
