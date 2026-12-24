<?php

declare(strict_types=1);

namespace App\Domains\Administration\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SystemSettingsService
{
    /**
     * @return array<string, mixed>
     */
    public function allSettings(): array
    {
        $defaults = [
            // Branding & Theme
            'site_title' => 'Noor Staffing Group',
            'site_subtitle' => 'Enterprise HRMS',
            'org_prefix' => 'NSG',
            'login_headline' => 'Enterprise Workforce Intelligence',
            'login_subtitle' => 'Secure multi-country HR, payroll, attendance, and compliance management for Noor Staffing Group.',
            'login_footer' => 'Authorized Personnel Only. All activities are monitored and audited.',
            'footer_text' => 'Enterprise Multi-Country HRMS · All Rights Reserved',
            'logo_url' => '',
            'offer_logo_url' => '',
            'show_logo' => '1',
            'logo_max_height' => '38',
            'logo_max_width' => '170',
            'primary_color' => '#0284c7',
            'sidebar_color' => '#7d1c2f',
            'sidebar_text_color' => '#e2e8f0',
            'accent_color' => '#0284c7',
            'ess_banner_text' => '',
            'login_bg_url' => '',
            'login_card_transparent' => '0',
            'login_card_opacity' => '95',
            'maintenance_mode_enabled' => '0',
            'maintenance_title' => 'Scheduled Maintenance Window',
            'maintenance_message' => 'We are performing scheduled system upgrades. Please check back shortly.',
            'maintenance_eta' => '',
            'maintenance_allowed_ips' => '',
            'maintenance_bypass_token' => '',
            'maintenance_retry_after' => '300',
            'error_page_title' => 'Unable to Complete Request',
            'error_page_message' => 'A temporary system issue occurred. Raw diagnostics are hidden for security.',
            'error_redirect_on_forbidden' => '1',

            // Date & Multi-Timezone
            'per_page' => '15',
            'default_timezone' => 'UTC',
            'date_format' => 'Y-m-d',
            'time_format' => 'h:i:s A',
            'entity_timezones' => '{}',

            // Currency & Rates
            'base_reporting_currency' => 'USD',
            'exchange_rates' => '{"USD":1,"BDT":119.5,"PHP":58.2,"INR":84.1,"PEN":3.75,"COP":4250}',

            // Outgoing SMTP, Admin Change Alerts & Global Signature
            'smtp_host' => 'smtp.mailtrap.io',
            'smtp_port' => '587',
            'smtp_encryption' => 'tls',
            'smtp_username' => '',
            'smtp_password' => '',
            'smtp_from_address' => 'noreply@noorstaffing.com',
            'smtp_from_name' => 'Noor Staffing HR Desk',
            'admin_notification_emails' => 'admin@noorstaffing.com',
            'admin_alert_subject_prefix' => '[HRMS Employee Update]',
            'notify_admin_on_bank_change' => '1',
            'notify_admin_on_emergency_change' => '1',
            'notify_admin_on_profile_change' => '1',
            'email_signature_enabled' => '1',
            'email_signature_modules' => '["offer_letters","payslips","leave_decisions","expense_approvals","smtp_test"]',
            'email_signature_closing' => 'Should you have any questions, please let me know.',
            'email_signature_name' => 'HR Operations Desk',
            'email_signature_title' => 'Global People & Compliance Team',
            'email_signature_company' => 'NOOR STAFFING GROUP',
            'email_signature_color' => '#cc0000',
            'email_signature_email' => 'hr@noorstaffing.com',
            'email_signature_phone' => '+1 (212) 878-2020',
            'email_signature_footer' => '',

            // Backup Schedule & Retention
            'backup_frequency' => 'daily',
            'backup_hour' => '02:00',
            'backup_retention_days' => '30',

            // Server, Nginx & PHP-FPM Runtime Limits
            'server_client_max_body_mb' => '1024',
            'server_upload_max_filesize_mb' => '1024',
            'server_post_max_size_mb' => '1024',
            'server_memory_limit_mb' => '2048',
            'server_max_execution_seconds' => '600',
            'server_backup_chunk_kb' => '768',

            // Command Dashboard Interactive Layout, Theme & Launchpad
            'dashboard_hero_title' => 'Global Workforce & Command Center',
            'dashboard_hero_subtitle' => 'Centralized multi-company, multi-country operations with strict legal-entity isolation.',
            'dashboard_theme_preset' => 'maroon',
            'dashboard_color_hero_start' => '#650d1b',
            'dashboard_color_hero_via' => '#7f1d1d',
            'dashboard_color_hero_end' => '#0f172a',
            'dashboard_color_hero_text' => '#ffffff',
            'dashboard_color_hero_accent' => '#fbbf24',
            'dashboard_color_chart_primary' => '#7f1d1d',
            'dashboard_color_chart_secondary' => '#f43f5e',
            'dashboard_texts_json' => '{"greeting_mode":"auto","custom_greeting":"Welcome back","scope_badge_global":"Global Multi-Country Scope","scope_badge_entity":"Entity-Isolated Scope","filter_label":"Interactive Scope Filter:","all_entities_label":"All Authorized Entities","charts_title":"Workforce Distribution & Hiring Velocity","charts_subtitle":"Switch views interactively or click any legal entity to isolate metrics.","donut_title":"Workforce Status Mix & Action Center","donut_subtitle":"Hover any status slice to inspect composition, or jump straight into pending approvals.","recent_hires_title":"Recent Hires & Workforce Directory","entities_card_title":"Registered Legal Entities & Bulletins"}',
            'dashboard_clock_timezone' => 'America/New_York',
            'dashboard_clock_label' => 'New York, USA',
            'dashboard_clock_format' => '12h',
            'dashboard_allow_clock_switcher' => '1',
            'dashboard_world_clocks_json' => '[{"code":"new_york_usa","label":"New York, USA","timezone":"America/New_York","is_active":true},{"code":"dhaka_bd","label":"Dhaka, BD","timezone":"Asia/Dhaka","is_active":true},{"code":"utc_global","label":"UTC Global","timezone":"UTC","is_active":false}]',
            'dashboard_default_chart_tab' => 'departments',
            'dashboard_dept_display_mode' => 'unified',
            'dashboard_hiring_trend_months' => '12',
            'dashboard_widget_per_page' => '6',
            'dashboard_show_live_clock' => '1',
            'dashboard_show_entity_filter' => '1',
            'dashboard_widgets_json' => '{"show_hero_banner":true,"show_quick_actions":true,"show_kpi_cards":true,"show_visual_charts":true,"show_status_donut_and_pulse":true,"show_milestone_alerts":true,"show_recent_hires":true,"show_entities_and_bulletins":true}',
            'dashboard_quick_actions_json' => '[{"code":"hire_employee","label":"Hire New Employee","description":"Onboard employee & assign entity","href":"/employees/create","accent":"emerald","is_active":true},{"code":"employee_directory","label":"Employee 360\u00b0 Directory","description":"Profiles, docs, family & references","href":"/employees","accent":"blue","is_active":true},{"code":"approvals_inbox","label":"Unified Approvals Inbox","description":"ESS, onboarding, leave & expenses","href":"/approvals","accent":"amber","is_active":true},{"code":"offer_letters","label":"Offer Letters & Packets","description":"4-page PDF, e-sign & intake links","href":"/recruitment","accent":"rose","is_active":true},{"code":"payroll_console","label":"Compensation & Payroll","description":"Structures, runs & payslips","href":"/payroll","accent":"violet","is_active":true},{"code":"org_hierarchy","label":"Org Chart & Entities","description":"Reporting lines & jurisdictions","href":"/org-chart","accent":"slate","is_active":true}]',
            'ess_require_approval_references' => '1',
            'ess_allow_password_change' => '0',
            'ess_allow_admin_password_change' => '1',

            // Onboarding Packet Emergency Contacts & References Counts
            'intake_emergency_contacts_count' => '2',
            'hire_allow_link_existing_person' => '1',
            'hire_existing_person_require_active' => '1',
            'hire_existing_person_per_page' => '10',
            'intake_references_count' => '2',
            'intake_require_ec_nid' => '1',
            'intake_require_ec_photo' => '0',

            // Emergency Contacts & Dependents Rules & ID Document Types
            'family_ec_max_count' => '5',
            'family_dep_max_count' => '10',
            'family_max_photo_mb' => '5',
            'family_require_address' => '0',
            'family_require_identifier' => '0',
            'family_require_dependent_phone' => '0',
            'family_require_photo' => '0',
            'family_identifier_types_json' => '[{"code":"nid","name":"National ID (NID)","is_active":true},{"code":"smart_nid","name":"Smart NID Card","is_active":true},{"code":"birth_certificate","name":"Birth Certificate","is_active":true},{"code":"passport","name":"Passport","is_active":true},{"code":"driving_license","name":"Driving License","is_active":true},{"code":"ssn_tin","name":"SSN / Tax ID (TIN)","is_active":true},{"code":"other_gov_id","name":"Other Government ID","is_active":true}]',

            // Employee Reference Collection Rules & Types
            'reference_min_count' => '2',
            'reference_max_count' => '10',
            'reference_require_email_or_phone' => '1',
            'reference_types_json' => '[{"code":"former_manager","name":"Former Manager / Supervisor","is_active":true},{"code":"colleague","name":"Professional / Colleague","is_active":true},{"code":"client","name":"Client / Stakeholder","is_active":true},{"code":"academic","name":"Academic / Professor","is_active":true},{"code":"personal","name":"Personal / Character","is_active":true}]',

            // Page & Module Management
            'module_organization' => '1',
            'module_employees' => '1',
            'module_leave_attendance' => '1',
            'module_payroll' => '1',
            'module_recruitment' => '1',
            'module_talent_expenses' => '1',
            'module_reports' => '1',
            'module_ess' => '1',
            'label_organization' => 'Organization & Entities',
            'label_employees' => 'Employees, Docs & Banking',
            'label_leave_attendance' => 'Leave & Attendance',
            'label_payroll' => 'Compensation & Payroll',
            'label_recruitment' => 'Recruitment & Lifecycle',
            'label_talent_expenses' => 'Performance, Training & Expenses',
            'label_reports' => 'Reports & Analytics',
        ];

        if (! Schema::hasTable('system_settings')) {
            return $defaults;
        }

        $rows = DB::table('system_settings')->get();
        foreach ($rows as $row) {
            $val = (string) ($row->value ?? '');
            if ((bool) $row->is_encrypted && $val !== '') {
                try {
                    $val = Crypt::decryptString($val);
                } catch (\Throwable) {
                    // keep raw value if key rotated
                }
            }
            $defaults[(string) $row->key] = $val;
        }

        return $defaults;
    }

    public function perPage(): int
    {
        $val = (int) ($this->allSettings()['per_page'] ?? 15);

        return max(5, min(100, $val));
    }

    public function formatDate(string $dateValue, ?int $legalEntityId = null): string
    {
        $clean = trim($dateValue);
        if ($clean === '') {
            return '';
        }

        $cfg = $this->allSettings();
        $dateFormat = trim((string) ($cfg['date_format'] ?? 'Y-m-d')) ?: 'Y-m-d';

        // Calendar date-only values (YYYY-MM-DD) must never shift across timezones
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $clean) === 1) {
            $parsed = CarbonImmutable::createFromFormat('Y-m-d', $clean, 'UTC');

            return $parsed !== false ? $parsed->format($dateFormat) : $clean;
        }

        $tz = (string) ($cfg['default_timezone'] ?? 'UTC');

        if ($legalEntityId !== null) {
            $decoded = json_decode((string) ($cfg['entity_timezones'] ?? '{}'), true);
            $entityKey = (string) $legalEntityId;
            if (is_array($decoded) && isset($decoded[$entityKey]) && is_string($decoded[$entityKey]) && $decoded[$entityKey] !== '') {
                $tz = $decoded[$entityKey];
            }
        }

        return CarbonImmutable::parse($clean, 'UTC')->setTimezone($tz)->format($dateFormat);
    }

    public function formatDateTime(string $utcDateTime, ?int $legalEntityId = null): string
    {
        $cfg = $this->allSettings();
        $tz = (string) ($cfg['default_timezone'] ?? 'UTC');

        if ($legalEntityId !== null) {
            $decoded = json_decode((string) ($cfg['entity_timezones'] ?? '{}'), true);
            $entityKey = (string) $legalEntityId;
            if (is_array($decoded) && isset($decoded[$entityKey]) && is_string($decoded[$entityKey]) && $decoded[$entityKey] !== '') {
                $tz = $decoded[$entityKey];
            }
        }

        $format = trim(((string) ($cfg['date_format'] ?? 'Y-m-d')) . ' ' . ((string) ($cfg['time_format'] ?? 'h:i:s A')));

        return CarbonImmutable::parse($utcDateTime, 'UTC')->setTimezone($tz)->format($format) . " ({$tz})";
    }

    public function formatDocumentNumber(string $docType, int $sequence): string
    {
        $prefix = strtoupper(trim((string) ($this->allSettings()['org_prefix'] ?? 'NSG')));
        if ($prefix === '') {
            $prefix = 'NSG';
        }

        return sprintf('%s-%s-%s-%04d', $prefix, strtoupper($docType), now('UTC')->format('Y'), $sequence);
    }

    /**
     * @param  array<string, mixed>  $pairs
     * @param  array<int, string>  $encryptedKeys
     */
    public function upsertMany(string $group, array $pairs, array $encryptedKeys = []): void
    {
        $now = now('UTC');

        foreach ($pairs as $key => $value) {
            $isEnc = in_array($key, $encryptedKeys, true);
            $strVal = $value === null ? '' : (string) $value;
            if ($isEnc && $strVal !== '') {
                $strVal = Crypt::encryptString($strVal);
            }

            // Match by unique `key` so cross-group updates never trigger 1062 duplicate key violations
            $existingId = DB::table('system_settings')
                ->where('key', (string) $key)
                ->value('id');

            if ($existingId !== null) {
                DB::table('system_settings')
                    ->where('id', (int) $existingId)
                    ->update([
                        'value' => $strVal,
                        'value_type' => 'string',
                        'is_encrypted' => $isEnc,
                        'updated_at' => $now,
                    ]);
            } else {
                DB::table('system_settings')->insert([
                    'group' => $group,
                    'key' => (string) $key,
                    'value' => $strVal,
                    'value_type' => 'string',
                    'is_encrypted' => $isEnc,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }
}
