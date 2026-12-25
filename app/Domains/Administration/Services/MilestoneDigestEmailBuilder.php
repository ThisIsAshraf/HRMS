<?php

declare(strict_types=1);

namespace App\Domains\Administration\Services;

use Illuminate\Support\Facades\Storage;

class MilestoneDigestEmailBuilder
{
    public const FORMAT_MODES = ['html', 'text'];

    public const GROUPING_MODES = ['category', 'rule', 'date', 'entity'];

    public function __construct(
        private readonly SystemSettingsService $settingsService,
        private readonly EmailTemplateService $templateService,
    ) {}

    public static function formatOrdinal(int $number): string
    {
        $abs = abs($number);
        $mod100 = $abs % 100;
        if ($mod100 >= 11 && $mod100 <= 13) {
            return "{$number}th";
        }

        $suffix = match ($abs % 10) {
            1 => 'st',
            2 => 'nd',
            3 => 'rd',
            default => 'th',
        };

        return "{$number}{$suffix}";
    }

    public static function normalizeAnniversaryDetail(string $detail): string
    {
        if (preg_match('/^(\d+)\s+Years?\s+Work\s+Anniversary$/i', trim($detail), $m) === 1) {
            return self::formatOrdinal((int) $m[1]) . ' Work Anniversary';
        }

        return $detail;
    }

    public static function sanitizeHex(mixed $candidate, string $fallback): string
    {
        $val = trim((string) ($candidate ?? ''));
        if (preg_match('/^#[0-9a-fA-F]{6}$/', $val) === 1) {
            return strtolower($val);
        }
        if (preg_match('/^#([0-9a-fA-F])([0-9a-fA-F])([0-9a-fA-F])$/', $val, $m) === 1) {
            return strtolower("#{$m[1]}{$m[1]}{$m[2]}{$m[2]}{$m[3]}{$m[3]}");
        }

        return $fallback;
    }

    /**
     * Build the normalized view payload shared by HTML Blade, Plain-Text Blade, and notification logs.
     *
     * @param  array<string, string>  $milestoneSettings
     * @param  array<string, mixed>  $allSettings
     * @param  array<int, array<string, mixed>>  $items
     * @return array<string, mixed>
     */
    public function buildPayload(
        array $milestoneSettings,
        array $allSettings,
        array $items,
        int $leadDays,
        string $ref,
        string $todayFormatted,
        ?string $headerTitleOverride = null,
        ?string $subjectPrefixOverride = null,
    ): array {
        $format = (string) ($milestoneSettings['milestone_email_format'] ?? 'html');
        if (! in_array($format, self::FORMAT_MODES, true)) {
            $format = 'html';
        }

        $grouping = (string) ($milestoneSettings['milestone_email_grouping'] ?? 'category');
        if (! in_array($grouping, self::GROUPING_MODES, true)) {
            $grouping = 'category';
        }

        $defaultHeaderColor = self::sanitizeHex($allSettings['sidebar_color'] ?? null, '#7d1c2f');
        $defaultAccentColor = self::sanitizeHex($allSettings['primary_color'] ?? null, '#0284c7');

        $headerColor = self::sanitizeHex($milestoneSettings['milestone_email_header_color'] ?? '', $defaultHeaderColor);
        $accentColor = self::sanitizeHex($milestoneSettings['milestone_email_accent_color'] ?? '', $defaultAccentColor);
        $tableHeaderBg = self::sanitizeHex($milestoneSettings['milestone_email_table_header_bg'] ?? '', '#f1f5f9');

        $logoMaxHeight = max(24, min(120, (int) ($milestoneSettings['milestone_email_logo_max_height'] ?? 44)));
        $logoMaxWidth = max(60, min(320, (int) ($milestoneSettings['milestone_email_logo_max_width'] ?? 180)));
        $maxRowsPerSection = max(5, min(100, (int) ($milestoneSettings['milestone_email_max_rows_per_section'] ?? 25)));

        $orgPrefix = strtoupper(trim((string) ($milestoneSettings['org_prefix'] ?? ($allSettings['org_prefix'] ?? 'NSG')))) ?: 'NSG';
        $subjectPrefix = $subjectPrefixOverride !== null && trim($subjectPrefixOverride) !== ''
            ? trim($subjectPrefixOverride)
            : trim((string) ($milestoneSettings['milestone_email_subject_prefix'] ?? "[{$orgPrefix} HR Milestone Alert]"));

        $subjectTemplate = trim((string) ($milestoneSettings['milestone_email_subject_template'] ?? ''));
        if ($subjectTemplate === '') {
            $subjectTemplate = '{{prefix}} {{ref_no}} - {{count}} Upcoming Event(s) ({{date}})';
        }

        $counts = [
            'anniversary' => 0,
            'birthday' => 0,
            'probation' => 0,
            'contract' => 0,
            'total' => count($items),
        ];

        $entityCounts = [];
        $enrichedItems = [];

        foreach ($items as $item) {
            $cat = (string) ($item['category'] ?? 'anniversary');
            if (array_key_exists($cat, $counts)) {
                $counts[$cat]++;
            }

            $entity = trim((string) ($item['legal_entity'] ?? '')) ?: 'General';
            $entityCounts[$entity] = ($entityCounts[$entity] ?? 0) + 1;

            $days = (int) ($item['days_until'] ?? 0);
            $when = $this->formatCountdown($days);
            $detail = $cat === 'anniversary'
                ? self::normalizeAnniversaryDetail((string) ($item['milestone_detail'] ?? ''))
                : (string) ($item['milestone_detail'] ?? '');

            $dept = trim((string) ($item['department'] ?? ''));
            if ($dept === '' || $dept === "\u{00D4}\u{00C7}\u{00F6}") {
                $dept = '-';
            }

            $themeName = (string) ($item['color_theme'] ?? '');
            $palette = $themeName !== ''
                ? MilestoneRuleEngineService::themePalette($themeName)
                : $this->categoryBadgeColors($cat);

            $enrichedItems[] = [
                'id_key' => (string) ($item['id_key'] ?? ''),
                'category' => $cat,
                'category_label' => (string) ($item['category_label'] ?? ucfirst($cat)),
                'rule_code' => (string) ($item['rule_code'] ?? $cat),
                'rule_title' => (string) ($item['rule_title'] ?? ''),
                'color_theme' => $themeName,
                'employment_uuid' => (string) ($item['employment_uuid'] ?? ''),
                'employee_number' => (string) ($item['employee_number'] ?? ''),
                'employee_name' => (string) ($item['employee_name'] ?? ''),
                'legal_entity' => $entity,
                'country' => (string) ($item['country'] ?? ''),
                'department' => $dept,
                'job_title' => (string) ($item['job_title'] ?? '-'),
                'event_date' => (string) ($item['event_date'] ?? ''),
                'event_date_formatted' => (string) ($item['event_date_formatted'] ?? ($item['event_date'] ?? '')),
                'days_until' => $days,
                'when_label' => $when['label'],
                'when_bg' => $when['bg'],
                'when_color' => $when['color'],
                'milestone_detail' => $detail,
                'badge' => [
                    'bg' => $palette['bg'],
                    'color' => $palette['color'],
                    'border' => $palette['border'],
                    'stripe' => $palette['stripe'],
                ],
                'profile_url' => ! empty($item['employment_uuid'])
                    ? url('/employees/' . $item['employment_uuid'])
                    : url('/employees'),
            ];
        }

        arsort($entityCounts);

        $sections = $this->buildSections($enrichedItems, $grouping, $maxRowsPerSection, $accentColor);

        $subject = trim(str_replace(
            ['{{prefix}}', '{{ref_no}}', '{{count}}', '{{date}}', '{{lead_days}}'],
            [$subjectPrefix, $ref, (string) $counts['total'], $todayFormatted, (string) $leadDays],
            $subjectTemplate
        ));
        $subject = preg_replace('/\s+/', ' ', $subject) ?: "{$subjectPrefix} {$ref}";

        $showSignature = ($milestoneSettings['milestone_email_show_signature'] ?? '1') === '1';
        $signatureData = $this->buildSignatureData($allSettings, $showSignature);
        $signatureText = $showSignature ? trim($this->templateService->renderSignatureText($allSettings)) : '';

        $logo = $this->resolveLogoForEmail($allSettings);
        $resolvedHeaderTitle = $headerTitleOverride !== null && trim($headerTitleOverride) !== ''
            ? trim($headerTitleOverride)
            : (trim((string) ($milestoneSettings['milestone_email_header_title'] ?? '')) ?: 'Upcoming HR Milestones & Alerts');

        $design = [
            'format' => $format,
            'grouping' => $grouping,
            'header_title' => $resolvedHeaderTitle,
            'header_color' => $headerColor,
            'accent_color' => $accentColor,
            'table_header_bg' => $tableHeaderBg,
            'show_logo' => ($milestoneSettings['milestone_email_show_logo'] ?? '1') === '1',
            'logo_max_height' => $logoMaxHeight,
            'logo_max_width' => $logoMaxWidth,
            'show_kpi_summary' => ($milestoneSettings['milestone_email_show_kpi_summary'] ?? '1') === '1',
            'show_emp_id' => ($milestoneSettings['milestone_email_show_emp_id'] ?? '1') === '1',
            'show_department' => ($milestoneSettings['milestone_email_show_department'] ?? '1') === '1',
            'show_entity' => ($milestoneSettings['milestone_email_show_entity'] ?? '1') === '1',
            'show_countdown' => ($milestoneSettings['milestone_email_show_countdown'] ?? '1') === '1',
            'show_profile_link' => ($milestoneSettings['milestone_email_show_profile_link'] ?? '1') === '1',
            'show_signature' => $showSignature,
            'max_rows_per_section' => $maxRowsPerSection,
            'profile_btn_label' => trim((string) ($milestoneSettings['milestone_email_profile_btn_label'] ?? '')) ?: 'View Profile',
            'cta_label' => trim((string) ($milestoneSettings['milestone_email_cta_label'] ?? '')) ?: 'Open Command Dashboard',
            'footer_note' => trim((string) ($milestoneSettings['milestone_email_footer_note'] ?? '')),
        ];

        $payload = [
            'subject' => $subject,
            'ref' => $ref,
            'today_formatted' => $todayFormatted,
            'lead_days' => $leadDays,
            'org_name' => trim((string) ($allSettings['site_title'] ?? '')) ?: 'Noor Staffing Group',
            'intro' => trim((string) ($milestoneSettings['milestone_email_intro'] ?? '')),
            'counts' => $counts,
            'entity_counts' => $entityCounts,
            'sections' => $sections,
            'total_items' => $counts['total'],
            'dashboard_url' => url('/dashboard'),
            'design' => $design,
            'logo' => $logo,
            'signature' => $signatureData,
            'signature_text' => $signatureText,
        ];

        $payload['plain_text'] = view('emails.milestone-digest-text', $payload)->render();

        return $payload;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    private function buildSections(array $items, string $grouping, int $maxRows, string $accentColor): array
    {
        if ($items === []) {
            return [];
        }

        $sections = [];

        if ($grouping === 'date') {
            $grouped = [];
            foreach ($items as $item) {
                $key = $item['event_date'] !== '' ? $item['event_date'] : 'upcoming';
                $grouped[$key][] = $item;
            }
            ksort($grouped);

            foreach ($grouped as $dateKey => $list) {
                $first = $list[0];
                $title = $first['event_date_formatted'] . ' (' . $first['when_label'] . ')';
                $sections[] = $this->makeSection("date-{$dateKey}", $title, $list, $maxRows, $accentColor, '#eff6ff', '#1e40af', '#bfdbfe');
            }

            return $sections;
        }

        if ($grouping === 'entity') {
            $grouped = [];
            foreach ($items as $item) {
                $key = (string) $item['legal_entity'];
                $grouped[$key][] = $item;
            }
            uasort($grouped, static fn (array $a, array $b): int => count($b) <=> count($a));

            foreach ($grouped as $entityCode => $list) {
                $countries = array_values(array_unique(array_filter(array_column($list, 'country'))));
                $title = count($countries) === 1 ? "{$entityCode} ({$countries[0]})" : $entityCode;
                $sections[] = $this->makeSection("entity-{$entityCode}", $title, $list, $maxRows, $accentColor, '#f8fafc', '#1e293b', '#cbd5e1');
            }

            return $sections;
        }

        // Default ('category' or 'rule'): render each independent rule (3-Month Probation, 6-Month Probation, Anniversaries, Birthdays, Contracts, Custom Rules) as its own dedicated section
        $fallbackTitles = [
            'anniversary' => 'Upcoming Work Anniversaries',
            'birthday' => 'Upcoming Birthdays',
            'probation' => 'Probation Reviews Due',
            'contract' => 'Contracts Expiring Soon',
        ];

        $buckets = [];
        foreach ($items as $item) {
            $rCode = trim((string) ($item['rule_code'] ?? '')) ?: (string) $item['category'];
            if (! isset($buckets[$rCode])) {
                $title = trim((string) ($item['rule_title'] ?? ''));
                if ($title === '') {
                    $title = $fallbackTitles[$item['category']] ?? ucfirst((string) $item['category']);
                }
                $buckets[$rCode] = [
                    'title' => $title,
                    'badge' => $item['badge'],
                    'items' => [],
                ];
            }
            $buckets[$rCode]['items'][] = $item;
        }

        foreach ($buckets as $rCode => $bucket) {
            $b = $bucket['badge'];
            $sections[] = $this->makeSection(
                "rule-{$rCode}",
                $bucket['title'],
                $bucket['items'],
                $maxRows,
                $b['stripe'],
                $b['bg'],
                $b['color'],
                $b['border'],
            );
        }

        return $sections;
    }

    /**
     * @param  array<int, array<string, mixed>>  $list
     * @return array<string, mixed>
     */
    private function makeSection(
        string $key,
        string $title,
        array $list,
        int $maxRows,
        string $stripeColor,
        string $badgeBg,
        string $badgeColor,
        string $badgeBorder,
    ): array {
        $total = count($list);
        $visible = array_slice($list, 0, $maxRows);

        return [
            'key' => $key,
            'title' => $title,
            'total_count' => $total,
            'items' => $visible,
            'overflow_count' => max(0, $total - count($visible)),
            'stripe_color' => $stripeColor,
            'badge_bg' => $badgeBg,
            'badge_color' => $badgeColor,
            'badge_border' => $badgeBorder,
        ];
    }

    /**
     * @return array{label:string,bg:string,color:string}
     */
    private function formatCountdown(int $days): array
    {
        if ($days < 0) {
            return ['label' => abs($days) . 'd overdue', 'bg' => '#dc2626', 'color' => '#ffffff'];
        }
        if ($days === 0) {
            return ['label' => 'TODAY', 'bg' => '#be123c', 'color' => '#ffffff'];
        }
        if ($days <= 3) {
            return ['label' => "in {$days}d", 'bg' => '#d97706', 'color' => '#ffffff'];
        }
        if ($days <= 7) {
            return ['label' => "in {$days}d", 'bg' => '#e0f2fe', 'color' => '#0369a1'];
        }

        return ['label' => "in {$days}d", 'bg' => '#f1f5f9', 'color' => '#475569'];
    }

    /**
     * @return array{stripe:string,bg:string,color:string,border:string}
     */
    private function categoryBadgeColors(string $category): array
    {
        return match ($category) {
            'anniversary' => ['stripe' => '#059669', 'bg' => '#ecfdf5', 'color' => '#065f46', 'border' => '#a7f3d0'],
            'birthday' => ['stripe' => '#0284c7', 'bg' => '#eff6ff', 'color' => '#1e40af', 'border' => '#bfdbfe'],
            'probation' => ['stripe' => '#d97706', 'bg' => '#fffbeb', 'color' => '#92400e', 'border' => '#fde68a'],
            default => ['stripe' => '#dc2626', 'bg' => '#fef2f2', 'color' => '#991b1b', 'border' => '#fecaca'],
        };
    }

    /**
     * @param  array<string, mixed>  $allSettings
     * @return array{local_path:?string,web_url:?string}
     */
    private function resolveLogoForEmail(array $allSettings): array
    {
        $raw = trim((string) ($allSettings['logo_url'] ?? ''));
        if ($raw === '' || str_starts_with(strtolower($raw), 'data:') || str_contains($raw, "\0") || str_contains($raw, '..')) {
            return ['local_path' => null, 'web_url' => null];
        }

        $allowedExts = ['png', 'jpg', 'jpeg', 'gif', 'webp'];
        $pathPart = parse_url($raw, PHP_URL_PATH);
        $pathPart = is_string($pathPart) ? $pathPart : $raw;
        $ext = strtolower(pathinfo($pathPart, PATHINFO_EXTENSION));

        if ($ext === 'svg') {
            return ['local_path' => null, 'web_url' => null];
        }

        $localPath = null;
        $webUrl = null;

        $normalizedRel = ltrim($pathPart, '/');
        if (str_starts_with($normalizedRel, 'storage/')) {
            $diskRel = substr($normalizedRel, strlen('storage/'));
            if ($diskRel !== '' && ! str_contains($diskRel, '..')) {
                $candidate = Storage::disk('public')->path($diskRel);
                if (is_file($candidate) && in_array($ext, $allowedExts, true)) {
                    $localPath = $candidate;
                }
            }
            $webUrl = str_starts_with($raw, 'http://') || str_starts_with($raw, 'https://')
                ? $raw
                : url('/' . $normalizedRel);
        } elseif (str_starts_with($raw, 'http://') || str_starts_with($raw, 'https://')) {
            $webUrl = $raw;
        } elseif ($normalizedRel !== '' && in_array($ext, $allowedExts, true)) {
            $pubCandidate = public_path($normalizedRel);
            if (is_file($pubCandidate)) {
                $localPath = $pubCandidate;
            }
            $webUrl = url('/' . $normalizedRel);
        }

        return ['local_path' => $localPath, 'web_url' => $webUrl];
    }

    /**
     * @param  array<string, mixed>  $allSettings
     * @return array<string, mixed>
     */
    private function buildSignatureData(array $allSettings, bool $milestoneToggle): array
    {
        if (! $milestoneToggle || ! $this->templateService->signatureEnabled($allSettings)) {
            return ['enabled' => false];
        }

        $closing = trim((string) ($allSettings['email_signature_closing'] ?? ''));
        $name = trim((string) ($allSettings['email_signature_name'] ?? ''));
        $title = trim((string) ($allSettings['email_signature_title'] ?? ''));
        $company = trim((string) ($allSettings['email_signature_company'] ?? ''));
        $color = self::sanitizeHex($allSettings['email_signature_color'] ?? null, '#cc0000');
        $email = trim((string) ($allSettings['email_signature_email'] ?? ''));
        $phone = trim((string) ($allSettings['email_signature_phone'] ?? ''));
        $footer = trim((string) ($allSettings['email_signature_footer'] ?? ''));

        $hasContent = ($closing . $name . $title . $company . $email . $phone . $footer) !== '';

        return [
            'enabled' => $hasContent,
            'closing' => $closing,
            'name' => $name,
            'title' => $title,
            'company' => $company,
            'color' => $color,
            'email' => $email,
            'phone' => $phone,
            'footer' => $footer,
        ];
    }
}
