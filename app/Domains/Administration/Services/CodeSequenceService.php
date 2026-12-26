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
     *     company_sequences:array<string, array{prefix:string,start:int}>,
     *     department_sequences:array<string, array{prefix:string,start:int}>
     * }
     */
    public function getConfig(): array
    {
        $cfg = $this->settingsService->allSettings();
        $defaultPrefix = strtoupper(trim((string) ($cfg['emp_seq_default_prefix'] ?? '')));
        $defaultStart = max(1, (int) ($cfg['emp_seq_default_start'] ?? 100001));

        $rawCompMap = json_decode((string) ($cfg['emp_seq_company_rules'] ?? '{}'), true);
        $compRules = [];
        if (is_array($rawCompMap)) {
            foreach ($rawCompMap as $compKey => $rule) {
                if (is_array($rule)) {
                    $compRules[(string) $compKey] = [
                        'prefix' => strtoupper(trim((string) ($rule['prefix'] ?? ''))),
                        'start' => max(1, (int) ($rule['start'] ?? $defaultStart)),
                    ];
                }
            }
        }

        $rawDeptMap = json_decode((string) ($cfg['emp_seq_department_rules'] ?? '{}'), true);
        $deptRules = [];
        if (is_array($rawDeptMap)) {
            foreach ($rawDeptMap as $deptKey => $rule) {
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
            'company_sequences' => $compRules,
            'department_sequences' => $deptRules,
        ];
    }

    /**
     * Compute the next unique employee_number for a given department ID (inherits from parent Company if no dept-specific rule exists).
     */
    public function nextEmployeeNumber(?int $departmentId = null, ?int $legalEntityId = null, ?string $employmentTypeCode = null, ?string $employmentStatusCode = null): string
    {
        $config = $this->getConfig();
        $prefix = $config['employee_default_prefix'];
        $start = $config['employee_default_start'];

        $resolvedCompanyId = null;
        if ($departmentId !== null && $departmentId > 0) {
            $deptRow = DB::table('departments')
                ->join('legal_entities', 'legal_entities.id', '=', 'departments.legal_entity_id')
                ->where('departments.id', $departmentId)
                ->select(['departments.id', 'legal_entities.company_id'])
                ->first();
            if ($deptRow !== null) {
                $resolvedCompanyId = (int) $deptRow->company_id;
            }
        } elseif ($legalEntityId !== null && $legalEntityId > 0) {
            $resolvedCompanyId = (int) (DB::table('legal_entities')->where('id', $legalEntityId)->value('company_id') ?? 0);
        }

        if ($resolvedCompanyId !== null && $resolvedCompanyId > 0 && isset($config['company_sequences'][(string) $resolvedCompanyId])) {
            $prefix = $config['company_sequences'][(string) $resolvedCompanyId]['prefix'];
            $start = $config['company_sequences'][(string) $resolvedCompanyId]['start'];
        }

        if ($departmentId !== null && $departmentId > 0 && isset($config['department_sequences'][(string) $departmentId])) {
            $deptRule = $config['department_sequences'][(string) $departmentId];
            if ($deptRule['prefix'] !== '' || $deptRule['start'] > 0) {
                $prefix = $deptRule['prefix'];
                $start = $deptRule['start'];
            }
        }

        $bucket = EmployeeSequenceRuleResolver::normalizeBucket($employmentTypeCode, $employmentStatusCode);
        $typeRules = EmployeeSequenceRuleResolver::parseTypeRules($this->settingsService->allSettings());
        if ($bucket === 'contract') {
            $start = $typeRules['contract_start'];
        } elseif ($bucket === 'temporary') {
            $deptTemp = ($departmentId !== null && $departmentId > 0)
                ? ($typeRules['dept_starts']['temporary'][(string) $departmentId] ?? 0)
                : 0;
            $start = $deptTemp > 0 ? $deptTemp : $typeRules['temporary_start'];
        } elseif ($departmentId !== null && $departmentId > 0 && (int) ($typeRules['dept_starts'][$bucket][(string) $departmentId] ?? 0) > 0) {
            $start = (int) $typeRules['dept_starts'][$bucket][(string) $departmentId];
        }

        $effectivePrefix = $typeRules['use_prefix'] ? $prefix : '';

        if ($typeRules['mode'] === 'random_meaningful') {
            [$bandMin, $bandMax] = EmployeeSequenceRuleResolver::bandRange($start);
            for ($attempt = 0; $attempt < 200; $attempt++) {
                $randNum = random_int($bandMin, $bandMax);
                $candidate = $effectivePrefix !== ''
                    ? $effectivePrefix . '-' . (string) $randNum
                    : (string) $randNum;

                $exists = DB::table('employments')->where('employee_number', $candidate)->exists()
                    || (\Illuminate\Support\Facades\Schema::hasTable('employment_numbers') && DB::table('employment_numbers')->where('employee_number', $candidate)->exists());
                if (! $exists) {
                    return $candidate;
                }
            }
        }
        $existingNumbers = DB::table('employments')
            ->pluck('employee_number')
            ->all();

        $maxNumeric = $start - 1;
        foreach ($existingNumbers as $raw) {
            $str = (string) $raw;
            if ($effectivePrefix !== '') {
                if (! str_starts_with($str, $effectivePrefix)) {
                    continue;
                }
                $numPart = substr($str, strlen($effectivePrefix));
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
        $candidate = $effectivePrefix . (string) $next;

        while (DB::table('employments')->where('employee_number', $candidate)->exists()) {
            $next++;
            $candidate = $effectivePrefix . (string) $next;
        }

        return $candidate;
    }

    /**
     * Build a preview map of next employee_number keyed by department_id (plus 'entity_{id}' and 'default').
     *
     * @return array<string, string>
     */
    public function previewMapForDepartments(): array
    {
        $map = [
            'default' => $this->nextEmployeeNumber(null, null),
        ];

        $entityIds = DB::table('legal_entities')->whereNull('deleted_at')->pluck('id');
        foreach ($entityIds as $leId) {
            $map['entity_' . $leId] = $this->nextEmployeeNumber(null, (int) $leId);
        }

        $deptIds = DB::table('departments')->whereNull('deleted_at')->pluck('id');
        foreach ($deptIds as $id) {
            $map[(string) $id] = $this->nextEmployeeNumber((int) $id, null);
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
