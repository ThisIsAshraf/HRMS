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
    ) {}

    /**
     * Return milestone alert settings with safe defaults.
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

        $widgetPerPage = max(3, min(50, (int) ($cfg['milestone_widget_per_page'] ?? 9)));

        return [
            'org_prefix' => $orgPrefix,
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
            'milestone_widget_title' => trim((string) ($cfg['milestone_widget_title'] ?? '')) ?: 'Upcoming Anniversaries, Birthdays & HR Alerts',
            'milestone_widget_subtitle' => trim((string) ($cfg['milestone_widget_subtitle'] ?? '')) ?: 'Automated celebrations, work milestones & compliance alerts across your authorized scope.',
            'milestone_widget_default_view' => $defaultView,
            'milestone_widget_show_today_spotlight' => (string) ($cfg['milestone_widget_show_today_spotlight'] ?? '1'),
            'milestone_widget_per_page' => (string) $widgetPerPage,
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
                $yrLabel = $anniv['years'] === 1 ? '1st Work Anniversary' : "{$anniv['years']} Years Work Anniversary";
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
                    'department' => (string) ($emp->department ?? '—'),
                    'job_title' => (string) ($emp->job_title ?? '—'),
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
                    'department' => (string) ($emp->department ?? '—'),
                    'job_title' => (string) ($emp->job_title ?? '—'),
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
                        'department' => (string) ($emp->department ?? '—'),
                        'job_title' => (string) ($emp->job_title ?? '—'),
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
                    'department' => (string) ($emp->department ?? '—'),
                    'job_title' => (string) ($emp->job_title ?? '—'),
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
     * Dispatch the upcoming milestones digest email to configured HR & Global Admin recipients.
     *
     * @return array{status:string,reference:string,recipients_count:int,items_count:int,message:string}
     */
    public function dispatchDigestEmail(?User $actor = null, bool $force = false, ?string $overrideEmail = null): array
    {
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
        $subjectPrefix = trim((string) ($s['milestone_email_subject_prefix'] ?? '[HR Milestone Alert]'));
        $subject = trim("{$subjectPrefix} {$ref} — " . count($filteredItems) . " Upcoming Event(s) ({$todayFormatted})");

        $lines = [
            "Reference ID : {$ref}",
            "Generated On : {$todayFormatted} (Next {$bundle['lead_days']} Days Window)",
            '',
            (string) $s['milestone_email_intro'],
            '',
        ];

        if ($filteredItems === []) {
            $lines[] = "No employee anniversaries, birthdays, probation reviews, or expiring contracts fall within the next {$bundle['lead_days']} days.";
        } else {
            $sections = [
                'anniversary' => 'UPCOMING WORK ANNIVERSARIES',
                'birthday' => 'UPCOMING BIRTHDAYS',
                'probation' => 'PROBATION REVIEWS DUE',
                'contract' => 'CONTRACTS EXPIRING SOON',
            ];

            foreach ($sections as $catKey => $heading) {
                $catItems = array_values(array_filter($filteredItems, static fn (array $i): bool => $i['category'] === $catKey));
                if ($catItems === []) {
                    continue;
                }
                $lines[] = "=== {$heading} (" . count($catItems) . ') ===';
                foreach ($catItems as $item) {
                    $when = $item['days_until'] === 0
                        ? 'TODAY'
                        : ($item['days_until'] < 0 ? abs((int) $item['days_until']) . 'd overdue' : "in {$item['days_until']}d");
                    $lines[] = sprintf(
                        ' - %s (%s) | %s | %s (%s) | %s (%s) — %s',
                        $item['employee_name'],
                        $item['employee_number'],
                        $item['milestone_detail'],
                        $item['department'],
                        $item['legal_entity'],
                        $item['event_date_formatted'],
                        $when,
                        url("/employees/{$item['employment_uuid']}")
                    );
                }
                $lines[] = '';
            }
        }

        $lines[] = 'Open Command Dashboard: ' . url('/dashboard');
        $body = $this->templateService->appendSignature(implode("\n", $lines));

        try {
            $this->mailerService->configureFromSettings();
            Mail::mailer('smtp')->raw($body, static function ($msg) use ($recipients, $subject): void {
                $msg->to($recipients)->subject($subject);
            });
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
                    'body' => $body,
                    'data_payload' => (string) json_encode([
                        'reference' => $ref,
                        'recipients' => $recipients,
                        'items_count' => count($filteredItems),
                        'lead_days' => $bundle['lead_days'],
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
            'message' => "Milestone alert digest ({$ref}) sent to " . count($recipients) . ' recipient(s) with ' . count($filteredItems) . ' event(s).',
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
