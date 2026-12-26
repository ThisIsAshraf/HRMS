<?php

declare(strict_types=1);

namespace App\Domains\Administration\Services;

class EmployeeSequenceRuleResolver
{
    public static function normalizeBucket(?string $typeCode, ?string $statusCode = null): string
    {
        $code = strtolower(trim((string) $typeCode));
        if (in_array($code, ['contract', 'contractual', 'contractor', 'fixed_term_contractor'], true)) {
            return 'contract';
        }
        if (in_array($code, ['part_time', 'part-time', 'parttime'], true)) {
            return 'part_time';
        }
        if (in_array($code, ['temporary', 'temp', 'intern', 'consultant'], true)) {
            return ($code === 'temporary' || $code === 'temp') ? 'temporary' : $code;
        }
        if ($code === 'full_time' || $code === 'full-time' || $code === 'fulltime') {
            return 'full_time';
        }

        $status = strtolower(trim((string) $statusCode));
        if (str_contains($status, 'contract')) {
            return 'contract';
        }

        return $code !== '' ? $code : 'full_time';
    }

    /**
     * @param  array<string, mixed>  $cfg
     * @return array{
     *     mode:string,
     *     use_prefix:bool,
     *     contract_start:int,
     *     temporary_start:int,
     *     dept_starts:array<string, array<string, int>>
     * }
     */
    public static function parseTypeRules(array $cfg): array
    {
        $raw = json_decode((string) ($cfg['emp_seq_type_rules'] ?? '{}'), true);
        $decoded = is_array($raw) ? $raw : [];

        $mode = ($decoded['mode'] ?? 'sequential') === 'random_meaningful'
            ? 'random_meaningful'
            : 'sequential';

        $contractStart = max(1, (int) ($decoded['contract_start'] ?? 55000));
        $temporaryStart = max(1, (int) ($decoded['temporary_start'] ?? 77000));

        $deptStarts = [];
        foreach (['full_time', 'part_time', 'temporary'] as $bucket) {
            $deptStarts[$bucket] = [];
            $bucketMap = $decoded['dept_starts'][$bucket] ?? [];
            if (is_array($bucketMap)) {
                foreach ($bucketMap as $deptId => $start) {
                    $val = (int) $start;
                    if ($val > 0) {
                        $deptStarts[$bucket][(string) $deptId] = $val;
                    }
                }
            }
        }

        return [
            'mode' => $mode,
            'use_prefix' => (string) ($cfg['emp_seq_use_prefix'] ?? '1') === '1',
            'contract_start' => $contractStart,
            'temporary_start' => $temporaryStart,
            'dept_starts' => $deptStarts,
        ];
    }

    /**
     * Compute a non-overlapping [min, max] band for random generation.
     *
     * @return array{0:int, 1:int}
     */
    public static function bandRange(int $start): array
    {
        $start = max(1, $start);
        $span = $start >= 1000000 ? 9999 : ($start >= 100000 ? 9999 : 4999);
        $base = (int) (floor($start / ($span + 1)) * ($span + 1));
        $min = max($start, $base);
        $max = $min + $span;

        return [$min, $max];
    }
}
