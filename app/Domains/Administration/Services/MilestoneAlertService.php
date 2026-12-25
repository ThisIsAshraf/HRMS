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
        private readonly ?MilestoneRuleEngineService $ruleEngine = null,
    ) {}

    /**
     * @return array<string, string>
     */
    public function settings(): array
    {
        $cfg = $this->settingsService->allSettings();
        $engine = $this->engine();
        $rules = $engine->allRules($cfg);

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
            'milestone_email_intro' => (string) ($cfg['milestone_email_intro'] ?? 'Below is your upcoming employee Probation Completion, Work Anniversary, Birthday, and HR Compliance alert summary.'),

            // Independent Probation & Milestone Rules JSON + Legal Entities catalog
            'milestone_rules_json' => (string) json_encode($rules),
            'available_entities_json' => (string) json_encode($engine->availableEntities()),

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
            'milestone_widget_subtitle' => trim((string) ($cfg['milestone_widget_subtitle'] ?? '')) ?: 'Automated celebrations, probation completions, work milestones & compliance alerts across your authorized scope.',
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
     * @param  array<string, string>|null  $cfg
     * @return array<int, string>
     */
    public function resolveRecipients(?array $cfg = null, ?string $customCsv = null): array
    {
        if ($customCsv !== null && trim($customCsv) !== '') {
            $customList = $this->parseEmailList($customCsv);
            if ($customList !== []) {
                return $customList;
            }
        }

        $s = $cfg ?? $this->settings();
        $emails = $this->parseEmailList((string) ($s['milestone_recipient_emails'] ?? ''));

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
     * @return array{lead_days:int,counts:array<string,int>,rule_counts?:array<string,int>,items:array<int,array<string,mixed>>}
     */
    public function collectUpcomingMilestones(?User $user = null, ?int $leadDaysOverride = null): array
    {
        return $this->engine()->collectItems($user, $leadDaysOverride, true);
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
     * Dispatch combined digest + independent standalone rule emails (or a single rule when $onlyRuleCode is given).
     *
     * @return array{status:string,reference:string,recipients_count:int,items_count:int,message:string}
     */
    public function dispatchDigestEmail(
        ?User $actor = null,
        bool $force = false,
        ?string $overrideEmail = null,
        ?string $onlyRuleCode = null,
    ): array {
        $allCfg = $this->settingsService->allSettings();
        $s = $this->settings();
        $engine = $this->engine();
        $rules = $engine->allRules($allCfg);
        $firstRef = $this->nextAlertReference();

        if (! $force && ($s['milestone_alerts_enabled'] ?? '1') !== '1') {
            return [
                'status' => 'disabled',
                'reference' => $firstRef,
                'recipients_count' => 0,
                'items_count' => 0,
                'message' => 'Milestone email alerts are disabled in Site Settings.',
            ];
        }

        // Single-rule immediate dispatch ("Send Rule Now" in Admin Panel)
        if ($onlyRuleCode !== null && trim($onlyRuleCode) !== '') {
            $targetCode = trim($onlyRuleCode);
            $matchedRule = null;
            foreach ($rules as $r) {
                if ($r['code'] === $targetCode) {
                    $matchedRule = $r;
                    break;
                }
            }
            if ($matchedRule === null) {
                return [
                    'status' => 'not_found',
                    'reference' => $firstRef,
                    'recipients_count' => 0,
                    'items_count' => 0,
                    'message' => "Rule '{$targetCode}' was not found.",
                ];
            }

            $allBundle = $engine->collectItems(null, null, false);
            $ruleItems = array_values(array_filter(
                $allBundle['items'],
                static fn (array $i): bool => ($i['rule_code'] ?? '') === $targetCode
            ));

            $recipients = $overrideEmail !== null && trim($overrideEmail) !== ''
                ? [strtolower(trim($overrideEmail))]
                : $this->resolveRecipients($s, (string) ($matchedRule['custom_recipients'] ?? ''));

            if ($recipients === []) {
                return [
                    'status' => 'no_recipients',
                    'reference' => $firstRef,
                    'recipients_count' => 0,
                    'items_count' => 0,
                    'message' => 'No valid HR / Admin recipient emails are configured for this rule.',
                ];
            }

            $orgPrefix = $s['org_prefix'] ?? 'NSG';
            $subPrefix = trim((string) ($matchedRule['custom_subject_prefix'] ?? '')) ?: "[{$orgPrefix} {$matchedRule['title']}]";

            return $this->sendAndLogBatch(
                $s,
                $allCfg,
                $ruleItems,
                (int) $matchedRule['lead_days'],
                $recipients,
                "rule:{$targetCode}",
                $actor,
                $force,
                (string) $matchedRule['title'],
                $subPrefix,
            );
        }

        // Standard Digest + Independent Standalone Rules run
        $bundle = $engine->collectItems(null, null, true);
        $rulesByCode = [];
        foreach ($rules as $r) {
            if ($r['is_enabled']) {
                $rulesByCode[$r['code']] = $r;
            }
        }

        $digestItems = [];
        $standaloneBuckets = [];
        foreach ($bundle['items'] as $item) {
            $rCode = (string) ($item['rule_code'] ?? '');
            $mode = (string) ($rulesByCode[$rCode]['delivery_mode'] ?? ($item['delivery_mode'] ?? 'digest'));
            if (in_array($mode, ['digest', 'both'], true)) {
                $digestItems[] = $item;
            }
            if (in_array($mode, ['standalone', 'both'], true)) {
                $standaloneBuckets[$rCode][] = $item;
            }
        }

        $sentMessages = [];
        $totalSentItems = 0;
        $totalRecipients = 0;
        $lastRef = $firstRef;

        // 1. Combined Digest Email
        $digestAlreadySent = ! $force && $this->wasScopeSentToday('digest');
        if (! $digestAlreadySent && ($digestItems !== [] || ($force && $standaloneBuckets === []))) {
            $digestRecipients = $overrideEmail !== null && trim($overrideEmail) !== ''
                ? [strtolower(trim($overrideEmail))]
                : $this->resolveRecipients($s);

            if ($digestRecipients === []) {
                return [
                    'status' => 'no_recipients',
                    'reference' => $firstRef,
                    'recipients_count' => 0,
                    'items_count' => 0,
                    'message' => 'No valid HR / Global Admin recipient emails are configured.',
                ];
            }

            $res = $this->sendAndLogBatch($s, $allCfg, $digestItems, $bundle['lead_days'], $digestRecipients, 'digest', $actor, $force);
            if ($res['status'] === 'failed') {
                return $res;
            }
            $lastRef = $res['reference'];
            $totalSentItems += $res['items_count'];
            $totalRecipients = max($totalRecipients, $res['recipients_count']);
            $sentMessages[] = "Digest {$res['reference']} ({$res['items_count']} events)";
        }

        // 2. Independent Standalone Rule Emails
        foreach ($standaloneBuckets as $rCode => $rItems) {
            if ($rItems === [] || (! $force && $this->wasScopeSentToday("rule:{$rCode}"))) {
                continue;
            }
            $rule = $rulesByCode[$rCode] ?? null;
            if ($rule === null) {
                continue;
            }
            $rRecipients = $overrideEmail !== null && trim($overrideEmail) !== ''
                ? [strtolower(trim($overrideEmail))]
                : $this->resolveRecipients($s, (string) ($rule['custom_recipients'] ?? ''));
            if ($rRecipients === []) {
                continue;
            }

            $orgPrefix = $s['org_prefix'] ?? 'NSG';
            $subPrefix = trim((string) ($rule['custom_subject_prefix'] ?? '')) ?: "[{$orgPrefix} {$rule['title']}]";
            $res = $this->sendAndLogBatch(
                $s,
                $allCfg,
                $rItems,
                (int) $rule['lead_days'],
                $rRecipients,
                "rule:{$rCode}",
                $actor,
                $force,
                (string) $rule['title'],
                $subPrefix,
            );
            if ($res['status'] === 'sent') {
                $lastRef = $res['reference'];
                $totalSentItems += $res['items_count'];
                $totalRecipients = max($totalRecipients, $res['recipients_count']);
                $sentMessages[] = "{$rule['title']} {$res['reference']} ({$res['items_count']} events)";
            }
        }

        if ($sentMessages === []) {
            if ($digestAlreadySent) {
                return [
                    'status' => 'skipped_already_sent',
                    'reference' => $firstRef,
                    'recipients_count' => 0,
                    'items_count' => 0,
                    'message' => 'Daily milestone alert emails were already dispatched today.',
                ];
            }

            return [
                'status' => 'skipped_no_items',
                'reference' => $firstRef,
                'recipients_count' => 0,
                'items_count' => 0,
                'message' => "No upcoming probation completions or milestones within the configured lead window.",
            ];
        }

        return [
            'status' => 'sent',
            'reference' => $lastRef,
            'recipients_count' => $totalRecipients,
            'items_count' => $totalSentItems,
            'message' => 'Dispatched: ' . implode('; ', $sentMessages) . '.',
        ];
    }

    /**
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
                    'scope' => (string) ($payload['dispatch_scope'] ?? 'digest'),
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
     * @param  array<string, string>  $s
     * @param  array<string, mixed>  $allCfg
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<int, string>  $recipients
     * @return array{status:string,reference:string,recipients_count:int,items_count:int,message:string}
     */
    private function sendAndLogBatch(
        array $s,
        array $allCfg,
        array $items,
        int $leadDays,
        array $recipients,
        string $dispatchScope,
        ?User $actor,
        bool $force,
        ?string $headerTitleOverride = null,
        ?string $subjectPrefixOverride = null,
    ): array {
        $ref = $this->nextAlertReference();
        $todayFormatted = $this->settingsService->formatDate(CarbonImmutable::now('UTC')->toDateString());
        $builder = $this->emailBuilder ?? app(MilestoneDigestEmailBuilder::class);
        $payload = $builder->buildPayload(
            $s,
            $allCfg,
            $items,
            $leadDays,
            $ref,
            $todayFormatted,
            $headerTitleOverride,
            $subjectPrefixOverride,
        );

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
                'items_count' => count($items),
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
                        'dispatch_scope' => $dispatchScope,
                        'recipients' => $recipients,
                        'items_count' => count($items),
                        'lead_days' => $leadDays,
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
            'items_count' => count($items),
            'message' => "Alert ({$ref}) sent ({$format}) to " . count($recipients) . ' recipient(s) with ' . count($items) . ' event(s).',
        ];
    }

    private function wasScopeSentToday(string $scope): bool
    {
        if (! Schema::hasTable('notification_logs')) {
            return false;
        }

        $todayStart = CarbonImmutable::now('UTC')->startOfDay()->toDateTimeString();
        $rows = DB::table('notification_logs')
            ->where('template_code', 'milestone_digest_email')
            ->where('channel', 'email')
            ->where('sent_at', '>=', $todayStart)
            ->pluck('data_payload')
            ->all();

        foreach ($rows as $raw) {
            $decoded = json_decode((string) $raw, true);
            $loggedScope = is_array($decoded) ? (string) ($decoded['dispatch_scope'] ?? 'digest') : 'digest';
            if ($loggedScope === $scope) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<int, string>
     */
    private function parseEmailList(string $raw): array
    {
        $emails = [];
        foreach (preg_split('/[,;\s\r\n]+/', $raw) ?: [] as $part) {
            $clean = strtolower(trim($part));
            if ($clean !== '' && filter_var($clean, FILTER_VALIDATE_EMAIL) !== false) {
                $emails[] = $clean;
            }
        }

        return array_values(array_unique($emails));
    }

    private function engine(): MilestoneRuleEngineService
    {
        return $this->ruleEngine ?? app(MilestoneRuleEngineService::class);
    }
}
