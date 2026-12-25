<?php

declare(strict_types=1);

namespace App\Domains\Administration\Services;

use App\Domains\Identity\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class MilestoneAlertService
{
    public const WIDGET_VIEW_MODES = ['cards', 'timeline', 'table'];

    public function __construct(
        private readonly SystemSettingsService $settingsService,
        private readonly ScopeAuthorizationService $scopeService,
        private readonly RuntimeMailerService $mailerService,
        private readonly EmailTemplateService $templateService,
        private readonly ?MilestoneDigestEmailBuilder $emailBuilder = null,
    ) {}

    /**
     * Return milestone alert settings (plus safe read-only branding/signature preview defaults).
     *
     * @return array<string, string>
     */
    public function settings(): array
    {
        $cfg = $this->settingsService->allSettings();
        $orgPrefix = strtoupper(trim((string) ($cfg['org_prefix'] ?? 'NSG'))) ?: 'NSG';
        $orgPrefix = preg_replace('/[^A-Z0-9]/', '', $orgPrefix) ?: 'NSG';

        $defaultView = (string) ($cfg['milestone_widget_default_view'] ?? 'cards');
        if (! in_array($defaultView, self::WIDGET_VIEW_MODES, true)) {
            $defaultView = 'cards';
        }

        $emailFormat = (string) ($cfg['milestone_email_format'] ?? 'html');
        if (! in_array($emailFormat, MilestoneDigestEmailBuilder::FORMAT_MODES, true)) {
            $emailFormat = 'html';
        }

        $emailGrouping = (string) ($cfg['milestone_email_grouping'] ?? 'category');
        if (! in_array($emailGrouping, MilestoneDigestEmailBuilder::GROUPING_MODES, true)) {
            $emailGrouping = 'category';
        }

        $brandHeaderFallback = MilestoneDigestEmailBuilder::sanitizeHex($cfg['sidebar_color'] ?? null, '#7d1c2f');
        $brandAccentFallback = MilestoneDigestEmailBuilder::sanitizeHex($cfg['primary_color'] ?? null, '#0284c7');

        $widgetPerPage = max(3, min(50, (int) ($cfg['milestone_widget_per_page'] ?? 9)));
        $defaultPerPage = max(5, min(100, (int) ($cfg['per_page'] ?? 15)));
        $maxRowsPerSection = max(5, min(100, (int) ($cfg['milestone_email_max_rows_per_section'] ?? 25)));
        $logoMaxHeight = max(24, min(120, (int) ($cfg['milestone_email_logo_max_height'] ?? 44)));
        $logoMaxWidth = max(60, min(320, (int) ($cfg['milestone_email_logo_max_width'] ?? 180)));

        return [
            'org_prefix' => $orgPrefix,
            'default_per_page' => (string) $defaultPerPage,
            'milestone_alerts_enabled' => (string) ($cfg['milestone_alerts_enabled'] ?? '1'),
            'milestone_anniversary_email_enabled' => (string) ($cfg['milestone_anniversary_email_enabled'] ?? '1'),
            'milestone_birthday_email_enabled' => (string) ($cfg['milestone_birthday_email_enabled'] ?? '1'),
            'milestone_probation_email_enabled' => (string) ($cfg['milestone_probation_email_enabled'] ?? '1'),
            'milestone_contract_email_enabled' => (string) ($cfg['milestone_contract_email_enabled'] ?? '1'),
            'milestone_dashboard_popup_enabled' => (string) ($cfg['milestone_dashboard_popup_enabled'] ?? '1'),
            'milestone_lead_days' => (string) max(1, min(90, (int) ($cfg['milestone_lead_days'] ?? 14))),
            'milestone_send_hour' => (string) ($cfg['milestone_send_hour'] ?? '08:00'),
            'milestone_recipient_emails' => (string) ($cfg['milestone_recipient_emails'] ?? ($cfg['admin_notification_emails'] ?? '')),
            'milestone_include_global_admins' => (string) ($cfg['milestone_include_global_admins'] ?? '1'),
            'milestone_email_subject_prefix' => (string) ($cfg['milestone_email_subject_prefix'] ?? "[{$orgPrefix} HR Milestone Alert]"),
            'milestone_email_intro' => (string) ($cfg['milestone_email_intro'] ?? 'Below is your upcoming employee Work Anniversary, Birthday, and HR Compliance alert summary.'),

            // HTML / Digest Email Designer settings
            'milestone_email_format' => $emailFormat,
            'milestone_email_grouping' => $emailGrouping,
            'milestone_email_header_title' => trim((string) ($cfg['milestone_email_header_title'] ?? '')) ?: 'Upcoming HR Milestones & Alerts',
            'milestone_email_subject_template' => trim((string) ($cfg['milestone_email_subject_template'] ?? '')) ?: '{{prefix}} {{ref_no}} - {{count}} Upcoming Event(s) ({{date}})',
            'milestone_email_header_color' => MilestoneDigestEmailBuilder::sanitizeHex($cfg['milestone_email_header_color'] ?? '', $brandHeaderFallback),
            'milestone_email_accent_color' => MilestoneDigestEmailBuilder::sanitizeHex($cfg['milestone_email_accent_color'] ?? '', $brandAccentFallback),
            'milestone_email_table_header_bg' => MilestoneDigestEmailBuilder::sanitizeHex($cfg['milestone_email_table_header_bg'] ?? '', '#f1f5f9'),
            'milestone_email_show_logo' => (string) ($cfg['milestone_email_show_logo'] ?? '1'),
            'milestone_email_logo_max_height' => (string) $logoMaxHeight,
            'milestone_email_logo_max_width' => (string) $logoMaxWidth,
            'milestone_email_show_kpi_summary' => (string) ($cfg['milestone_email_show_kpi_summary'] ?? '1'),
            'milestone_email_show_emp_id' => (string) ($cfg['milestone_email_show_emp_id'] ?? '1'),
            'milestone_email_show_department' => (string) ($cfg['milestone_email_show_department'] ?? '1'),
            'milestone_email_show_entity' => (string) ($cfg['milestone_email_show_entity'] ?? '1'),
            'milestone_email_show_countdown' => (string) ($cfg['milestone_email_show_countdown'] ?? '1'),
            'milestone_email_show_profile_link' => (string) ($cfg['milestone_email_show_profile_link'] ?? '1'),
            'milestone_email_show_signature' => (string) ($cfg['milestone_email_show_signature'] ?? '1'),
            'milestone_email_max_rows_per_section' => (string) $maxRowsPerSection,
            'milestone_email_profile_btn_label' => trim((string) ($cfg['milestone_email_profile_btn_label'] ?? '')) ?: 'View Profile',
            'milestone_email_cta_label' => trim((string) ($cfg['milestone_email_cta_label'] ?? '')) ?: 'Open Command Dashboard',
            'milestone_email_footer_note' => (string) ($cfg['milestone_email_footer_note'] ?? 'Automated HR digest generated by Enterprise HRMS. Please review dates and approvals in the portal.'),

            // Dashboard Widget defaults
            'milestone_widget_title' => trim((string) ($cfg['milestone_widget_title'] ?? '')) ?: 'Upcoming Anniversaries, Birthdays & HR Alerts',
            'milestone_widget_subtitle' => trim((string) ($cfg['milestone_widget_subtitle'] ?? '')) ?: 'Automated celebrations, work milestones & compliance alerts across your authorized scope.',
            'milestone_widget_default_view' => $defaultView,
            'milestone_widget_show_today_spotlight' => (string) ($cfg['milestone_widget_show_today_spotlight'] ?? '1'),
            'milestone_widget_per_page' => (string) $widgetPerPage,

            // Read-only branding & Global Signature display values for Live Email Preview
            'brand_site_title' => trim((string) ($cfg['site_title'] ?? '')) ?: 'Noor Staffing Group',
            'brand_logo_url' => trim((string) ($cfg['logo_url'] ?? '')),
            'sig_enabled' => $this->templateService->signatureEnabled($cfg) ? '1' : '0',
            'sig_closing' => (string) ($cfg['email_signature_closing'] ?? ''),
            'sig_name' => (string) ($cfg['email_signature_name'] ?? ''),
            'sig_title' => (string) ($cfg['email_signature_title'] ?? ''),
            'sig_company' => (string) ($cfg['email_signature_company'] ?? ''),
            'sig_color' => MilestoneDigestEmailBuilder::sanitizeHex($cfg['email_signature_color'] ?? null, '#cc0000'),
            'sig_email' => (string) ($cfg['email_signature_email'] ?? ''),
            'sig_phone' => (string) ($cfg['email_signature_phone'] ?? ''),
            'sig_footer' => (string) ($cfg['email_signature_footer'] ?? ''),
        ];
    }

    /**
     * Normalized presentation config for Dashboard MilestoneAlertsWidget.
     *
     * @param  array<string, string>|null  $cfg
     * @return array<string, mixed>
     */
    public function widgetConfig(?array $cfg = null): array
    {
        $s = $cfg ?? $this->settings();

        return [
            'org_prefix' => $s['org_prefix'] ?? 'NSG',
            'ref_pattern' => ($s['org_prefix'] ?? 'NSG') . '-MLST-####',
            'title' => $s['milestone_widget_title'],
            'subtitle' => $s['milestone_widget_subtitle'],
            'default_view' => $s['milestone_widget_default_view'],
            'show_today_spotlight' => ($s['milestone_widget_show_today_spotlight'] ?? '1') === '1',
            'per_page' => max(3, min(50, (int) ($s['milestone_widget_per_page'] ?? 9))),
        ];
    }

    /**
     * Resolve all valid HR & Global Admin recipient email addresses.
     *
     * @param  array<string, string>|null  $cfg
     * @return array<int, string>
     */
    public function resolveRecipients(?array $cfg = null): array
    {
        $s = $cfg ?? $this->settings();
        $emails = [];

        $raw = (string) ($s['milestone_recipient_emails'] ?? '');
        foreach (preg_split('/[,;\s\r\n]+/', $raw) ?: [] as $part) {
            $clean = strtolower(trim($part));
            if ($clean !== '' && filter_var($clean, FILTER_VALIDATE_EMAIL) !== false) {
                $emails[] = $clean;
            }
        }

        if (($s['milestone_include_global_admins'] ?? '1') === '1' && Schema::hasTable('users') && Schema::hasTable('user_roles') && Schema::hasTable('roles')) {
            $adminEmails = DB::table('users')
                ->join('user_roles', 'user_roles.user_id', '=', 'users.id')
                ->join('roles', 'roles.id', '=', 'user_roles.role_id')
                ->whereIn('roles.code', ['global_super_admin', 'global_hr_admin'])
                ->where('users.is_active', true)
                ->whereNull('users.deleted_at')
                ->whereNull('user_roles.effective_to')
                ->distinct()
                ->pluck('users.email')
                ->all();

            foreach ($adminEmails as $ae) {
                $clean = strtolower(trim((string) $ae));
                if ($clean !== '' && filter_var($clean, FILTER_VALIDATE_EMAIL) !== false) {
                    $emails[] = $clean;
                }
            }
        }

        return array_values(array_unique($emails));
    }

    /**
     * Collect upcoming anniversaries, birthdays, probation reviews, and expiring contracts.
     *
     * @return array{lead_days:int,counts:array<string,int>,items:array<int,array<string,mixed>>}
     */
    public function collectUpcomingMilestones(?User $user = null, ?int $leadDaysOverride = null): array
    {
        $s = $this->settings();
        $leadDays = $leadDaysOverride !== null
            ? max(1, min(90, $leadDaysOverride))
            : max(1, min(90, (int) $s['milestone_lead_days']));

        $today = CarbonImmutable::now('UTC')->startOfDay();
        $todayStr = $today->toDateString();
        $endWindowStr = $today->addDays($leadDays)->toDateString();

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
                'persons.first_name',
                'persons.last_name',
                'persons.date_of_birth',
                'legal_entities.code as legal_entity',
                'countries.name as country',
                'departments.name as department',
                'job_positions.title as job_title',
            ])
            ->get();

        $items = [];
        $counts = [
            'anniversary' => 0,
            'birthday' => 0,
            'probation' => 0,
            'contract' => 0,
            'total' => 0,
        ];

        $empById = [];
        foreach ($employees as $emp) {
            if (isset($empById[(int) $emp->id])) {
                continue;
            }
            $empById[(int) $emp->id] = $emp;
            $fullName = trim(((string) $emp->first_name) . ' ' . ((string) ($emp->last_name ?? '')));

            // 1. Work Anniversary
            $hireStr = substr((string) ($emp->hire_date ?? ''), 0, 10);
            $anniv = $this->nextOccurrence($hireStr, $today, true);
            if ($anniv !== null && $anniv['days_until'] >= 0 && $anniv['days_until'] <= $leadDays) {
                $yrLabel = MilestoneDigestEmailBuilder::formatOrdinal((int) $anniv['years']) . ' Work Anniversary';
                $counts['anniversary']++;
                $items[] = [
                    'id_key' => "anniv-{$emp->id}-{$anniv['date']}",
                    'category' => 'anniversary',
                    'category_label' => 'Work Anniversary',
                    'employment_uuid' => (string) $emp->uuid,
                    'employee_number' => (string) $emp->employee_number,
                    'employee_name' => $fullName,
                    'legal_entity' => (string) $emp->legal_entity,
                    'country' => (string) $emp->country,
                    'department' => (string) ($emp->department ?? '-'),
                    'job_title' => (string) ($emp->job_title ?? '-'),
                    'event_date' => $anniv['date'],
                    'event_date_formatted' => $this->settingsService->formatDate($anniv['date'], (int) $emp->legal_entity_id),
                    'days_until' => $anniv['days_until'],
                    'milestone_detail' => $yrLabel,
                ];
            }

            // 2. Birthday
            $dobStr = ! empty($emp->date_of_birth) ? substr((string) $emp->date_of_birth, 0, 10) : '';
            $bday = $this->nextOccurrence($dobStr, $today, false);
            if ($bday !== null && $bday['days_until'] >= 0 && $bday['days_until'] <= $leadDays) {
                $counts['birthday']++;
                $items[] = [
                    'id_key' => "bday-{$emp->id}-{$bday['date']}",
                    'category' => 'birthday',
                    'category_label' => 'Birthday',
                    'employment_uuid' => (string) $emp->uuid,
                    'employee_number' => (string) $emp->employee_number,
                    'employee_name' => $fullName,
                    'legal_entity' => (string) $emp->legal_entity,
                    'country' => (string) $emp->country,
                    'department' => (string) ($emp->department ?? '-'),
                    'job_title' => (string) ($emp->job_title ?? '-'),
                    'event_date' => $bday['date'],
                    'event_date_formatted' => $this->settingsService->formatDate($bday['date'], (int) $emp->legal_entity_id),
                    'days_until' => $bday['days_until'],
                    'milestone_detail' => $bday['days_until'] === 0 ? 'Birthday Today' : 'Upcoming Birthday',
                ];
            }
        }

        $empIds = array_keys($empById);

        // 3. Pending Probation Reviews Due
        if ($empIds !== [] && Schema::hasTable('probation_periods')) {
            $endCol = Schema::hasColumn('probation_periods', 'initial_end_date')
                ? 'initial_end_date'
                : (Schema::hasColumn('probation_periods', 'end_date') ? 'end_date' : null);

            if ($endCol !== null) {
                $pq = DB::table('probation_periods')
                    ->whereIn('employment_id', $empIds)
                    ->whereNotNull($endCol)
                    ->where($endCol, '<=', $endWindowStr);

                if (Schema::hasColumn('probation_periods', 'outcome')) {
                    $pq->where('outcome', 'pending');
                }

                foreach ($pq->get(['id', 'employment_id', DB::raw("{$endCol} as due_date")]) as $pr) {
                    $emp = $empById[(int) $pr->employment_id] ?? null;
                    if ($emp === null) {
                        continue;
                    }
                    $dueStr = substr((string) $pr->due_date, 0, 10);
                    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dueStr) !== 1) {
                        continue;
                    }
                    $days = (int) $today->diffInDays(CarbonImmutable::createFromFormat('Y-m-d', $dueStr, 'UTC'), false);
                    $fullName = trim(((string) $emp->first_name) . ' ' . ((string) ($emp->last_name ?? '')));
                    $counts['probation']++;
                    $items[] = [
                        'id_key' => "prob-{$pr->id}-{$dueStr}",
                        'category' => 'probation',
                        'category_label' => 'Probation Review',
                        'employment_uuid' => (string) $emp->uuid,
                        'employee_number' => (string) $emp->employee_number,
                        'employee_name' => $fullName,
                        'legal_entity' => (string) $emp->legal_entity,
                        'country' => (string) $emp->country,
                        'department' => (string) ($emp->department ?? '-'),
                        'job_title' => (string) ($emp->job_title ?? '-'),
                        'event_date' => $dueStr,
                        'event_date_formatted' => $this->settingsService->formatDate($dueStr, (int) $emp->legal_entity_id),
                        'days_until' => $days,
                        'milestone_detail' => $days < 0 ? 'Probation Confirmation Overdue' : 'Probation Confirmation Due',
                    ];
                }
            }
        }

        // 4. Active Contracts Ending Soon
        if ($empIds !== [] && Schema::hasTable('employment_contracts')) {
            $contracts = DB::table('employment_contracts')
                ->whereIn('employment_id', $empIds)
                ->where('status', 'active')
                ->whereNotNull('end_date')
                ->whereBetween('end_date', [$todayStr, $endWindowStr])
                ->get(['id', 'employment_id', 'contract_number', 'end_date']);

            foreach ($contracts as $c) {
                $emp = $empById[(int) $c->employment_id] ?? null;
                if ($emp === null) {
                    continue;
                }
                $endStr = substr((string) $c->end_date, 0, 10);
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $endStr) !== 1) {
                    continue;
                }
                $days = (int) $today->diffInDays(CarbonImmutable::createFromFormat('Y-m-d', $endStr, 'UTC'), false);
                $fullName = trim(((string) $emp->first_name) . ' ' . ((string) ($emp->last_name ?? '')));
                $counts['contract']++;
                $items[] = [
                    'id_key' => "ctr-{$c->id}-{$endStr}",
                    'category' => 'contract',
                    'category_label' => 'Contract Expiry',
                    'employment_uuid' => (string) $emp->uuid,
                    'employee_number' => (string) $emp->employee_number,
                    'employee_name' => $fullName,
                    'legal_entity' => (string) $emp->legal_entity,
                    'country' => (string) $emp->country,
                    'department' => (string) ($emp->department ?? '-'),
                    'job_title' => (string) ($emp->job_title ?? '-'),
                    'event_date' => $endStr,
                    'event_date_formatted' => $this->settingsService->formatDate($endStr, (int) $emp->legal_entity_id),
                    'days_until' => $days,
                    'milestone_detail' => "Contract {$c->contract_number} Ending",
                ];
            }
        }

        usort($items, static fn (array $a, array $b): int => ($a['days_until'] <=> $b['days_until']) ?: strcmp($a['employee_name'], $b['employee_name']));
        $counts['total'] = count($items);

        return [
            'lead_days' => $leadDays,
            'counts' => $counts,
            'items' => $items,
        ];
    }

    public function isPopupDismissedToday(User $user): bool
    {
        if (! Schema::hasTable('notification_logs')) {
            return false;
        }

        $todayStart = CarbonImmutable::now('UTC')->startOfDay()->toDateTimeString();

        return DB::table('notification_logs')
            ->where('recipient_user_id', $user->id)
            ->where('template_code', 'milestone_popup_dismissed')
            ->where('channel', 'in_app')
            ->where('created_at', '>=', $todayStart)
            ->exists();
    }

    public function dismissPopupForToday(User $user): void
    {
        if (! Schema::hasTable('notification_logs')) {
            return;
        }

        $now = now('UTC');
        DB::table('notification_logs')->insert([
            'uuid' => (string) Str::uuid(),
            'recipient_user_id' => $user->id,
            'template_code' => 'milestone_popup_dismissed',
            'channel' => 'in_app',
            'title' => 'Dashboard milestone popup dismissed',
            'body' => 'User dismissed the daily milestone notification popup.',
            'data_payload' => (string) json_encode(['date' => $now->toDateString()]),
            'read_at' => $now,
            'sent_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function nextAlertReference(): string
    {
        $seq = Schema::hasTable('notification_logs')
            ? ((int) DB::table('notification_logs')->where('template_code', 'milestone_digest_email')->count()) + 1
            : 1;

        return $this->settingsService->formatDocumentNumber('MLST', $seq);
    }

    /**
     * Dispatch the upcoming milestones digest email (Rich HTML + plain-text fallback, or text-only).
     *
     * @return array{status:string,reference:string,recipients_count:int,items_count:int,message:string}
     */
    public function dispatchDigestEmail(?User $actor = null, bool $force = false, ?string $overrideEmail = null): array
    {
        $allCfg = $this->settingsService->allSettings();
        $s = $this->settings();
        $ref = $this->nextAlertReference();

        if (! $force && ($s['milestone_alerts_enabled'] ?? '1') !== '1') {
            return [
                'status' => 'disabled',
                'reference' => $ref,
                'recipients_count' => 0,
                'items_count' => 0,
                'message' => 'Milestone email alerts are disabled in Site Settings.',
            ];
        }

        if (! $force && Schema::hasTable('notification_logs')) {
            $todayStart = CarbonImmutable::now('UTC')->startOfDay()->toDateTimeString();
            $alreadySent = DB::table('notification_logs')
                ->where('template_code', 'milestone_digest_email')
                ->where('channel', 'email')
                ->where('sent_at', '>=', $todayStart)
                ->exists();

            if ($alreadySent) {
                return [
                    'status' => 'skipped_already_sent',
                    'reference' => $ref,
                    'recipients_count' => 0,
                    'items_count' => 0,
                    'message' => 'Daily milestone alert digest was already sent today.',
                ];
            }
        }

        $recipients = $overrideEmail !== null && trim($overrideEmail) !== ''
            ? [strtolower(trim($overrideEmail))]
            : $this->resolveRecipients($s);

        if ($recipients === []) {
            return [
                'status' => 'no_recipients',
                'reference' => $ref,
                'recipients_count' => 0,
                'items_count' => 0,
                'message' => 'No valid HR / Global Admin recipient emails are configured.',
            ];
        }

        $bundle = $this->collectUpcomingMilestones(null);
        $enabledCategories = [];
        if (($s['milestone_anniversary_email_enabled'] ?? '1') === '1') {
            $enabledCategories[] = 'anniversary';
        }
        if (($s['milestone_birthday_email_enabled'] ?? '1') === '1') {
            $enabledCategories[] = 'birthday';
        }
        if (($s['milestone_probation_email_enabled'] ?? '1') === '1') {
            $enabledCategories[] = 'probation';
        }
        if (($s['milestone_contract_email_enabled'] ?? '1') === '1') {
            $enabledCategories[] = 'contract';
        }

        $filteredItems = array_values(array_filter(
            $bundle['items'],
            static fn (array $item): bool => in_array($item['category'], $enabledCategories, true)
        ));

        if ($filteredItems === [] && ! $force) {
            return [
                'status' => 'skipped_no_items',
                'reference' => $ref,
                'recipients_count' => count($recipients),
                'items_count' => 0,
                'message' => "No upcoming milestones within the next {$bundle['lead_days']} days.",
            ];
        }

        $todayFormatted = $this->settingsService->formatDate(CarbonImmutable::now('UTC')->toDateString());
        $builder = $this->emailBuilder ?? app(MilestoneDigestEmailBuilder::class);
        $payload = $builder->buildPayload($s, $allCfg, $filteredItems, $bundle['lead_days'], $ref, $todayFormatted);

        $subject = (string) $payload['subject'];
        $plainBody = (string) $payload['plain_text'];
        $format = (string) ($payload['design']['format'] ?? 'html');

        try {
            $this->mailerService->configureFromSettings();
            if ($format === 'text') {
                Mail::mailer('smtp')->raw($plainBody, static function ($msg) use ($recipients, $subject): void {
                    $msg->to($recipients)->subject($subject);
                });
            } else {
                Mail::mailer('smtp')->send(
                    ['html' => 'emails.milestone-digest-html', 'text' => 'emails.milestone-digest-text'],
                    $payload,
                    static function ($msg) use ($recipients, $subject): void {
                        $msg->to($recipients)->subject($subject);
                    }
                );
            }
        } catch (Throwable $e) {
            return [
                'status' => 'failed',
                'reference' => $ref,
                'recipients_count' => count($recipients),
                'items_count' => count($filteredItems),
                'message' => 'SMTP delivery failed: ' . $e->getMessage(),
            ];
        }

        if (Schema::hasTable('notification_logs')) {
            $logUserId = $actor?->id ?? (int) (DB::table('users')->where('is_active', true)->orderBy('id')->value('id') ?? 0);
            if ($logUserId > 0) {
                $now = now('UTC');
                DB::table('notification_logs')->insert([
                    'uuid' => (string) Str::uuid(),
                    'recipient_user_id' => $logUserId,
                    'template_code' => 'milestone_digest_email',
                    'channel' => 'email',
                    'title' => substr($subject, 0, 255),
                    'body' => $plainBody,
                    'data_payload' => (string) json_encode([
                        'reference' => $ref,
                        'recipients' => $recipients,
                        'items_count' => count($filteredItems),
                        'lead_days' => $bundle['lead_days'],
                        'format' => $format,
                        'grouping' => (string) ($payload['design']['grouping'] ?? 'category'),
                        'entity_breakdown' => $payload['entity_counts'],
                        'forced' => $force,
                    ]),
                    'sent_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        return [
            'status' => 'sent',
            'reference' => $ref,
            'recipients_count' => count($recipients),
            'items_count' => count($filteredItems),
            'message' => "Milestone alert digest ({$ref}) sent ({$format}) to " . count($recipients) . ' recipient(s) with ' . count($filteredItems) . ' event(s).',
        ];
    }

    /**
     * Recent email dispatch history for Admin Panel display.
     *
     * @return array<int, array<string, mixed>>
     */
    public function recentDispatchLogs(int $limit = 100): array
    {
        if (! Schema::hasTable('notification_logs')) {
            return [];
        }

        return DB::table('notification_logs')
            ->where('template_code', 'milestone_digest_email')
            ->orderByDesc('id')
            ->limit($limit)
            ->get(['id', 'uuid', 'title', 'data_payload', 'sent_at'])
            ->map(function ($row): array {
                $payload = json_decode((string) ($row->data_payload ?? '{}'), true);
                $payload = is_array($payload) ? $payload : [];

                return [
                    'id' => (int) $row->id,
                    'reference' => (string) ($payload['reference'] ?? 'MLST'),
                    'title' => (string) $row->title,
                    'recipients' => is_array($payload['recipients'] ?? null) ? $payload['recipients'] : [],
                    'items_count' => (int) ($payload['items_count'] ?? 0),
                    'lead_days' => (int) ($payload['lead_days'] ?? 14),
                    'sent_at' => $row->sent_at ? $this->settingsService->formatDateTime((string) $row->sent_at) : '',
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array{date:string,days_until:int,years:int}|null
     */
    private function nextOccurrence(string $originDateStr, CarbonImmutable $today, bool $requireAtLeastOneYear): ?array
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
