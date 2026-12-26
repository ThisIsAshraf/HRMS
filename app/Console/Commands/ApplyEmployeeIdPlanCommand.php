<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Administration\Services\CodeSequenceService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ApplyEmployeeIdPlanCommand extends Command
{
    protected $signature = 'hrms:apply-employee-id-plan {--backfill : Re-assign existing employee numbers using the new bands}';

    protected $description = 'Populate emp_seq_type_rules with agreed random bands per employment type & department, and optionally backfill existing employees.';

    public function handle(CodeSequenceService $sequenceService): int
    {
        $departments = DB::table('departments')->orderBy('id')->get(['id', 'name', 'code']);

        $fullTimeMap = [];
        $partTimeMap = [];
        $tempMap = [];

        foreach ($departments as $index => $dept) {
            $deptId = (string) $dept->id;
            $fullTimeMap[$deptId] = 1017000 + ($index * 10000);
            $partTimeMap[$deptId] = 0;
            $tempMap[$deptId] = 0;
        }

        $rules = [
            'mode' => 'random_meaningful',
            'contract_start' => 55000,
            'temporary_start' => 77000,
            'dept_starts' => [
                'full_time' => $fullTimeMap,
                'part_time' => $partTimeMap,
                'temporary' => $tempMap,
            ],
        ];

        $payload = json_encode($rules, JSON_UNESCAPED_SLASHES);

        $settingData = ['value' => $payload, 'updated_at' => now()];
        if (Schema::hasColumn('system_settings', 'group')) {
            $existingGroup = DB::table('system_settings')
                ->whereIn('key', ['emp_seq_type_rules', 'emp_seq_default_start', 'emp_seq_use_prefix'])
                ->value('group');
            $settingData['group'] = $existingGroup ?: 'general';
        }
        $exists = DB::table('system_settings')->where('key', 'emp_seq_type_rules')->exists();
        if ($exists) {
            DB::table('system_settings')->where('key', 'emp_seq_type_rules')->update($settingData);
        } else {
            if (Schema::hasColumn('system_settings', 'created_at')) {
                $settingData['created_at'] = now();
            }
            DB::table('system_settings')->insert(array_merge(['key' => 'emp_seq_type_rules'], $settingData));
        }

        $this->info('Saved emp_seq_type_rules for ' . $departments->count() . ' departments.');

        if (! $this->option('backfill')) {
            return self::SUCCESS;
        }

        $assignmentTable = $this->resolveAssignmentTable();
        $this->line('Using assignment table: ' . ($assignmentTable ?? 'none (falling back to employments.department_id)'));

        $employments = DB::table('employments')->orderBy('id')->get();
        $updated = 0;

        foreach ($employments as $emp) {
            $deptId = null;

            if ($assignmentTable !== null) {
                $q = DB::table($assignmentTable)->where('employment_id', $emp->id);
                if (Schema::hasColumn($assignmentTable, 'effective_from')) {
                    $q->orderByDesc('effective_from');
                } else {
                    $q->orderByDesc('id');
                }
                $assignment = $q->first();
                if ($assignment !== null && isset($assignment->department_id)) {
                    $deptId = (int) $assignment->department_id;
                }
            } elseif (isset($emp->department_id) && $emp->department_id !== null) {
                $deptId = (int) $emp->department_id;
            }

            $typeCode = null;
            if (isset($emp->employment_type_id) && Schema::hasTable('employment_types')) {
                $typeCode = DB::table('employment_types')->where('id', $emp->employment_type_id)->value('code');
            }

            $statusCode = null;
            if (isset($emp->employment_status_id) && Schema::hasTable('employment_statuses')) {
                $statusCode = DB::table('employment_statuses')->where('id', $emp->employment_status_id)->value('code');
            }

            $oldNumber = (string) $emp->employee_number;
            $newNumber = $sequenceService->nextEmployeeNumber(
                $deptId,
                (int) $emp->legal_entity_id,
                $typeCode !== null ? (string) $typeCode : null,
                $statusCode !== null ? (string) $statusCode : null
            );

            DB::table('employments')
                ->where('id', $emp->id)
                ->update([
                    'employee_number' => $newNumber,
                    'updated_at' => now(),
                ]);

            if (Schema::hasTable('employment_numbers')) {
                DB::table('employment_numbers')
                    ->where('employment_id', $emp->id)
                    ->update(['employee_number' => $newNumber]);
            }

            $this->line("  - Employment #{$emp->id}: {$oldNumber} -> {$newNumber}");
            $updated++;
        }

        $this->info("Backfilled {$updated} existing employee records with band-scoped random IDs.");

        return self::SUCCESS;
    }

    private function resolveAssignmentTable(): ?string
    {
        $candidates = [
            'employee_assignments',
            'employment_assignments',
            'job_assignments',
            'assignments',
            'employment_job_assignments',
        ];

        foreach ($candidates as $table) {
            if (
                Schema::hasTable($table)
                && Schema::hasColumn($table, 'employment_id')
                && Schema::hasColumn($table, 'department_id')
            ) {
                return $table;
            }
        }

        $rows = DB::select("SHOW TABLES LIKE '%assign%'");
        foreach ($rows as $row) {
            $table = (string) current((array) $row);
            if (
                $table !== ''
                && Schema::hasColumn($table, 'employment_id')
                && Schema::hasColumn($table, 'department_id')
            ) {
                return $table;
            }
        }

        return null;
    }
}
