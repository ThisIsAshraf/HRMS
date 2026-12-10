<?php

declare(strict_types=1);

namespace App\Domains\Administration\Services;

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
            'site_title' => 'Noor Staffing Group',
            'site_subtitle' => 'Enterprise HRMS',
            'footer_text' => 'Enterprise Multi-Country HRMS · All Rights Reserved',
            'logo_url' => '',
            'primary_color' => '#059669',
            'sidebar_color' => '#0f172a',
            'accent_color' => '#10b981',
            'per_page' => '15',
            'date_format' => 'Y-m-d',
            'default_timezone' => 'UTC',
            'ess_banner_text' => '',
            'smtp_host' => 'smtp.mailtrap.io',
            'smtp_port' => '587',
            'smtp_encryption' => 'tls',
            'smtp_username' => '',
            'smtp_password' => '',
            'smtp_from_address' => 'noreply@noorstaffing.com',
            'smtp_from_name' => 'Enterprise HRMS',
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
                    // leave as-is if rotated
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

    /**
     * @param  array<string, mixed>  $pairs
     * @param  array<int, string>  $encryptedKeys
     */
    public function upsertMany(string $group, array $pairs, array $encryptedKeys = []): void
    {
        foreach ($pairs as $key => $value) {
            $isEnc = in_array($key, $encryptedKeys, true);
            $strVal = $value === null ? '' : (string) $value;
            if ($isEnc && $strVal !== '') {
                $strVal = Crypt::encryptString($strVal);
            }

            DB::table('system_settings')->updateOrInsert(
                ['group' => $group, 'key' => $key],
                [
                    'value' => $strVal,
                    'value_type' => 'string',
                    'is_encrypted' => $isEnc,
                    'updated_at' => now('UTC'),
                    'created_at' => now('UTC'),
                ]
            );
        }
    }
}
