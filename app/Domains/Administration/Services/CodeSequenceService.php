<?php

declare(strict_types=1);

namespace App\Domains\Administration\Services;

use Illuminate\Support\Facades\DB;

class CodeSequenceService
{
    public function __construct(
        private readonly SystemSettingsService $settingsService,
    ) {}

    /**
     * Return parsed sequence configuration from system_settings.
     *
     * @return array{
     *     employee_default_prefix:string,
     *     employee_default_start:int,
     *     department_sequences:array<string, array{prefix:string,start:int}>
     * }
     */
    public function getConfig(): array
    {
        $cfg = $this->settingsService->allSettings();
        $defaultPrefix = strtoupper(trim((string) ($cfg['emp_seq_default_prefix'] ?? '')));
        $defaultStart = max(1, (int) ($cfg['emp_seq_default_start'] ?? 100001));

        $rawMap = json_decode((string) ($cfg['emp_seq_department_rules'] ?? '{}'), true);
        $deptRules = [];
        if (is_array($rawMap)) {
            foreach ($rawMap as $deptKey => $rule) {
                if (is_array($rule)) {
                    $deptRules[(string) $deptKey] = [
                        'prefix' => strtoupper(trim((string) ($rule['prefix'] ?? ''))),
                        'start' => max(1, (int) ($rule['start'] ?? $defaultStart)),
                    ];
                }
            }
        }

        return [
            'employee_default_prefix' => $defaultPrefix,
            'employee_default_start' => $defaultStart,
            'department_sequences' => $deptRules,
        ];
    }

    /**
     * Compute the next unique employee_number for a given department ID (or global fallback).
     */
    public function nextEmployeeNumber(?int $departmentId = null): string
    {
        $config = $this->getConfig();
        $prefix = $config['employee_default_prefix'];
        $start = $config['employee_default_start'];

        if ($departmentId !== null && $departmentId > 0) {
            $deptKey = (string) $departmentId;
            if (isset($config['department_sequences'][$deptKey])) {
                $prefix = $config['department_sequences'][$deptKey]['prefix'];
                $start = $config['department_sequences'][$deptKey]['start'];
            }
        }

        $existingNumbers = DB::table('employments')
            ->pluck('employee_number')
            ->all();

        $maxNumeric = $start - 1;
        foreach ($existingNumbers as $raw) {
            $str = (string) $raw;
            if ($prefix !== '') {
                if (! str_starts_with($str, $prefix)) {
                    continue;
                }
                $numPart = substr($str, strlen($prefix));
            } else {
                $numPart = $str;
            }

            if (ctype_digit($numPart)) {
                $val = (int) $numPart;
                $bandCeiling = (int) (floor($start / 100000) + 1) * 100000;
                if ($val >= $start && ($start < 100000 || $val < $bandCeiling) && $val > $maxNumeric) {
                    $maxNumeric = $val;
                }
            }
        }

        $next = $maxNumeric + 1;
        $candidate = $prefix . (string) $next;

        while (DB::table('employments')->where('employee_number', $candidate)->exists()) {
            $next++;
            $candidate = $prefix . (string) $next;
        }

        return $candidate;
    }

    /**
     * Build a preview map of next employee_number keyed by department_id (plus 'default').
     *
     * @return array<string, string>
     */
    public function previewMapForDepartments(): array
    {
        $map = [
            'default' => $this->nextEmployeeNumber(null),
        ];

        $deptIds = DB::table('departments')->whereNull('deleted_at')->pluck('id');
        foreach ($deptIds as $id) {
            $map[(string) $id] = $this->nextEmployeeNumber((int) $id);
        }

        return $map;
    }

    /**
     * Generate a clean unique code for an organization unit when left blank by the user.
     */
    public function generateOrgUnitCode(string $table, string $prefix, ?string $nameHint = null): string
    {
        $cleanPrefix = strtoupper(trim($prefix));

        if ($nameHint !== null && trim($nameHint) !== '') {
            $slug = strtoupper((string) preg_replace('/[^A-Za-z0-9]+/', '', trim($nameHint)));
            $short = substr($slug, 0, 8);
            if ($short !== '') {
                $base = $cleanPrefix !== '' ? "{$cleanPrefix}-{$short}" : $short;
                if (! DB::table($table)->where('code', $base)->exists()) {
                    return $base;
                }
            }
        }

        $seq = DB::table($table)->count() + 1;
        while (true) {
            $code = $cleanPrefix !== ''
                ? sprintf('%s-%03d', $cleanPrefix, $seq)
                : sprintf('%03d', $seq);
            if (! DB::table($table)->where('code', $code)->exists()) {
                return $code;
            }
            $seq++;
        }
    }
}
