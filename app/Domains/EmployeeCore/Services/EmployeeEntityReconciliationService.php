<?php

declare(strict_types=1);

namespace App\Domains\EmployeeCore\Services;

use App\Domains\Administration\Services\SecurityAuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class EmployeeEntityReconciliationService
{
    /** @var list<string> */
    private const EXCLUDED_MANAGER_AND_ADMIN_ROLES = [
        'global_super_admin',
        'global_hr_admin',
        'regional_hr_manager',
        'country_hr_manager',
        'branch_hr_manager',
        'department_manager',
        'reporting_manager',
        'manager',
        'payroll_admin',
        'finance_officer',
        'it_admin',
        'auditor',
    ];

    public function __construct(
        private readonly SecurityAuditService $securityAudit,
    ) {}

    /**
     * Reconcile Bangladesh non-manager employees (Employees Only — Managers strictly excluded)
     * so no BD employee retains LE-NSG-US in employments, assignments, departments, positions,
     * employment_numbers, user_scope_assignments, or America/New_York timezones.
     *
     * @param  list<string>  $explicitEmployeeNumbers
     * @return array<string, int>
     */
    public function reconcileBangladeshEmployeesOnly(
        bool $dryRun = false,
        array $explicitEmployeeNumbers = [],
        ?int $actorUserId = null,
    ): array {
        $usEntity = DB::table('legal_entities')->where('code', 'LE-NSG-US')->first();
        $bdEntity = DB::table('legal_entities')->where('code', 'LE-NSG-BD')->first();

        if ($usEntity === null || $bdEntity === null) {
            throw new \RuntimeException('Both LE-NSG-US and LE-NSG-BD legal entities must exist.');
        }

        $usId = (int) $usEntity->id;
        $bdId = (int) $bdEntity->id;
        $bdTimezone = trim((string) ($bdEntity->timezone ?: 'Asia/Dhaka')) ?: 'Asia/Dhaka';
        $bdCountryId = (int) $bdEntity->country_id;

        $defaultBdBranchId = (int) (DB::table('branches')
            ->where('legal_entity_id', $bdId)
            ->whereNull('deleted_at')
            ->orderByRaw("CASE WHEN LOWER(name) LIKE '%bangladesh%' THEN 0 ELSE 1 END")
            ->orderBy('id')
            ->value('id') ?? 0);

        if ($defaultBdBranchId === 0) {
            throw new \RuntimeException('No active branch found under LE-NSG-BD.');
        }

        $bdBranchIds = DB::table('branches')
            ->where('legal_entity_id', $bdId)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        // Build strict Manager & Admin exclusion sets
        $directReportManagerEmpIds = DB::table('assignment_managers')
            ->whereNull('effective_to')
            ->distinct()
            ->pluck('manager_employment_id')
            ->map(static fn ($id): int => (int) $id)
            ->flip()
            ->all();

        $excludedUserIds = $this->resolveExcludedManagerAndAdminUserIds();
        $explicitEmpLookup = array_flip(array_values(array_filter(array_map('trim', $explicitEmployeeNumbers))));

        $stats = [
            'inspected_non_managers' => 0,
            'skipped_managers_or_admins' => 0,
            'employments_moved_us_to_bd' => 0,
            'departments_created_or_restored_in_bd' => 0,
            'positions_created_or_mapped_in_bd' => 0,
            'assignments_reconciled' => 0,
            'employment_numbers_reconciled' => 0,
            'user_scopes_cleaned' => 0,
            'timezones_updated' => 0,
        ];

        $runner = function () use (
            $usId,
            $bdId,
            $bdTimezone,
            $bdCountryId,
            $defaultBdBranchId,
            $bdBranchIds,
            $directReportManagerEmpIds,
            $excludedUserIds,
            $explicitEmpLookup,
            $dryRun,
            $actorUserId,
            &$stats
        ): void {
            $now = now('UTC');
            $deptCache = [];
            $posCache = [];

            $employeeRoleId = (int) (DB::table('roles')->where('code', 'employee')->value('id')
                ?? DB::table('roles')->where('code', 'employee_ess')->value('id')
                ?? 0);

            $employments = DB::table('employments as e')
                ->join('persons as p', 'p.id', '=', 'e.person_id')
                ->whereNull('e.deleted_at')
                ->whereIn('e.legal_entity_id', [$bdId, $usId])
                ->orderBy('e.id')
                ->get([
                    'e.id',
                    'e.person_id',
                    'e.legal_entity_id',
                    'e.employee_number',
                    'e.work_timezone',
                    'p.nationality_country_id',
                ]);

            foreach ($employments as $emp) {
                $empId = (int) $emp->id;
                $personId = (int) $emp->person_id;
                $empNo = trim((string) $emp->employee_number);

                $linkedUsers = DB::table('users')
                    ->where('person_id', $personId)
                    ->whereNull('deleted_at')
                    ->get(['id', 'email', 'timezone']);

                // STRICT GUARD: Never touch any Manager (by direct reports or RBAC role) or Admin
                $hasExcludedUser = false;
                foreach ($linkedUsers as $u) {
                    if (
                        isset($excludedUserIds[(int) $u->id])
                        || strtolower(trim((string) $u->email)) === 'admin@noorstaffing.com'
                    ) {
                        $hasExcludedUser = true;
                        break;
                    }
                }

                if (isset($directReportManagerEmpIds[$empId]) || $hasExcludedUser) {
                    $stats['skipped_managers_or_admins']++;
                    continue;
                }

                $shouldBeBd = ((int) $emp->legal_entity_id === $bdId)
                    || isset($explicitEmpLookup[$empNo])
                    || $this->hasExplicitBangladeshSignals($empId, $personId, (int) ($emp->nationality_country_id ?? 0), $bdCountryId, $bdBranchIds, (string) ($emp->work_timezone ?? ''));

                if (! $shouldBeBd) {
                    continue;
                }

                $stats['inspected_non_managers']++;

                // 1. If employments.legal_entity_id is still LE-NSG-US on a BD non-manager, move safely across composite FKs
                if ((int) $emp->legal_entity_id !== $bdId) {
                    $stats['employments_moved_us_to_bd']++;
                    if (! $dryRun) {
                        DB::statement('SET FOREIGN_KEY_CHECKS=0');
                        try {
                            DB::table('employments')->where('id', $empId)->update([
                                'legal_entity_id' => $bdId,
                                'work_timezone' => $bdTimezone,
                                'updated_at' => $now,
                            ]);
                            DB::table('employee_compensations')->where('employment_id', $empId)->update([
                                'legal_entity_id' => $bdId,
                                'updated_at' => $now,
                            ]);
                            DB::table('payroll_run_employees')->where('employment_id', $empId)->update([
                                'legal_entity_id' => $bdId,
                                'updated_at' => $now,
                            ]);
                        } finally {
                            DB::statement('SET FOREIGN_KEY_CHECKS=1');
                        }
                    }
                }

                // 2. Sync work_timezone -> Asia/Dhaka if still set to America/New_York or blank
                $currentTz = trim((string) ($emp->work_timezone ?? ''));
                if ($currentTz === '' || $currentTz === 'America/New_York' || $currentTz === 'UTC') {
                    $stats['timezones_updated']++;
                    if (! $dryRun) {
                        DB::table('employments')->where('id', $empId)->update([
                            'work_timezone' => $bdTimezone,
                            'updated_at' => $now,
                        ]);
                    }
                }

                // 3. Reconcile employee_assignments (entity, branch, department, job_position)
                $assignments = DB::table('employee_assignments')
                    ->where('employment_id', $empId)
                    ->orderBy('id')
                    ->get();

                foreach ($assignments as $asgn) {
                    $targetBranchId = in_array((int) $asgn->branch_id, $bdBranchIds, true)
                        ? (int) $asgn->branch_id
                        : $defaultBdBranchId;

                    $targetDeptId = $this->resolveOrMirrorBdDepartment(
                        sourceDeptId: (int) $asgn->department_id,
                        bdEntityId: $bdId,
                        defaultBdBranchId: $defaultBdBranchId,
                        dryRun: $dryRun,
                        deptCache: $deptCache,
                        stats: $stats,
                    );

                    $targetPosId = $this->resolveOrMirrorBdJobPosition(
                        sourcePosId: (int) $asgn->job_position_id,
                        targetBdDeptId: $targetDeptId,
                        bdEntityId: $bdId,
                        dryRun: $dryRun,
                        posCache: $posCache,
                        stats: $stats,
                    );

                    $needsAsgnUpdate = (int) $asgn->legal_entity_id !== $bdId
                        || (int) $asgn->branch_id !== $targetBranchId
                        || (int) $asgn->department_id !== $targetDeptId
                        || (int) $asgn->job_position_id !== $targetPosId;

                    if ($needsAsgnUpdate) {
                        $stats['assignments_reconciled']++;
                        if (! $dryRun) {
                            DB::table('employee_assignments')
                                ->where('id', (int) $asgn->id)
                                ->update([
                                    'legal_entity_id' => $bdId,
                                    'branch_id' => $targetBranchId,
                                    'department_id' => $targetDeptId,
                                    'job_position_id' => $targetPosId,
                                    'updated_at' => $now,
                                ]);
                        }
                    }
                }

                // 4. Reconcile employment_numbers (LE-NSG-US -> LE-NSG-BD)
                $empNumRows = DB::table('employment_numbers')
                    ->where('employment_id', $empId)
                    ->where('legal_entity_id', $usId)
                    ->get();

                foreach ($empNumRows as $numRow) {
                    $existingBdNum = DB::table('employment_numbers')
                        ->where('legal_entity_id', $bdId)
                        ->where('employee_number', $numRow->employee_number)
                        ->first();

                    if ($existingBdNum !== null && (int) $existingBdNum->employment_id === $empId) {
                        $stats['employment_numbers_reconciled']++;
                        if (! $dryRun) {
                            DB::table('employment_numbers')->where('id', (int) $numRow->id)->delete();
                        }
                    } elseif ($existingBdNum === null) {
                        $stats['employment_numbers_reconciled']++;
                        if (! $dryRun) {
                            DB::table('employment_numbers')
                                ->where('id', (int) $numRow->id)
                                ->update([
                                    'legal_entity_id' => $bdId,
                                    'updated_at' => $now,
                                ]);
                        }
                    }
                }

                // 5. Reconcile user_scope_assignments (remove stale LE-NSG-US scope & ensure LE-NSG-BD scope) + users.timezone
                foreach ($linkedUsers as $u) {
                    $uid = (int) $u->id;

                    $hasOtherActiveEntity = DB::table('employments')
                        ->where('person_id', $personId)
                        ->whereNull('deleted_at')
                        ->where('legal_entity_id', '!=', $bdId)
                        ->exists();

                    $staleScopeQuery = DB::table('user_scope_assignments')
                        ->where('user_id', $uid)
                        ->where('scope_type', 'legal_entity')
                        ->when(
                            $hasOtherActiveEntity,
                            static fn ($q) => $q->where('scope_id', $usId),
                            static fn ($q) => $q->where('scope_id', '!=', $bdId),
                        );

                    $hasStaleUsScope = (clone $staleScopeQuery)->exists();
                    $bdScopes = DB::table('user_scope_assignments')
                        ->where('user_id', $uid)
                        ->where('scope_type', 'legal_entity')
                        ->where('scope_id', $bdId)
                        ->orderBy('id')
                        ->get();

                    if ($hasStaleUsScope || $bdScopes->isEmpty() || $bdScopes->count() > 1) {
                        $stats['user_scopes_cleaned']++;
                        if (! $dryRun) {
                            $staleScopeQuery->delete();

                            if ($bdScopes->isEmpty()) {
                                DB::table('user_scope_assignments')->insert([
                                    'user_id' => $uid,
                                    'role_id' => $employeeRoleId > 0 ? $employeeRoleId : null,
                                    'scope_type' => 'legal_entity',
                                    'scope_id' => $bdId,
                                    'include_children' => 0,
                                    'created_at' => $now,
                                    'updated_at' => $now,
                                ]);
                            } elseif ($bdScopes->count() > 1) {
                                $keepId = (int) $bdScopes->first()->id;
                                DB::table('user_scope_assignments')
                                    ->where('user_id', $uid)
                                    ->where('scope_type', 'legal_entity')
                                    ->where('scope_id', $bdId)
                                    ->where('id', '!=', $keepId)
                                    ->delete();
                            }
                        }
                    }

                    $uTz = trim((string) ($u->timezone ?? ''));
                    if (! $dryRun && ($uTz === '' || $uTz === 'America/New_York' || $uTz === 'UTC')) {
                        DB::table('users')->where('id', $uid)->update([
                            'timezone' => $bdTimezone,
                            'updated_at' => $now,
                        ]);
                    }
                }
            }

            $totalChanges = $stats['employments_moved_us_to_bd']
                + $stats['assignments_reconciled']
                + $stats['employment_numbers_reconciled']
                + $stats['user_scopes_cleaned']
                + $stats['timezones_updated'];

            if (! $dryRun && $totalChanges > 0 && Schema::hasTable('audit_logs')) {
                $this->securityAudit->recordMutation(
                    actorUserId: $actorUserId,
                    legalEntityId: $bdId,
                    auditableType: 'legal_entity',
                    auditableId: $bdId,
                    action: 'employees.entity.reconciled_to_bd',
                    oldValues: ['source_entity' => 'LE-NSG-US (Employees Only)'],
                    newValues: $stats,
                );
            }
        };

        if ($dryRun) {
            DB::beginTransaction();
            try {
                $runner();
            } finally {
                DB::rollBack();
            }
        } else {
            DB::transaction($runner);
        }

        return $stats;
    }

    /**
     * @return array<int, bool>
     */
    private function resolveExcludedManagerAndAdminUserIds(): array
    {
        $roleAssigned = DB::table('user_roles as ur')
            ->join('roles as r', 'r.id', '=', 'ur.role_id')
            ->whereNull('ur.effective_to')
            ->whereIn('r.code', self::EXCLUDED_MANAGER_AND_ADMIN_ROLES)
            ->pluck('ur.user_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $globalScoped = DB::table('user_scope_assignments')
            ->where('scope_type', 'global')
            ->pluck('user_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        return array_fill_keys(array_unique([...$roleAssigned, ...$globalScoped]), true);
    }

    /**
     * @param  list<int>  $bdBranchIds
     */
    private function hasExplicitBangladeshSignals(
        int $employmentId,
        int $personId,
        int $nationalityCountryId,
        int $bdCountryId,
        array $bdBranchIds,
        string $workTimezone,
    ): bool {
        if ($bdCountryId > 0 && $nationalityCountryId === $bdCountryId) {
            return true;
        }
        if (stripos($workTimezone, 'Dhaka') !== false) {
            return true;
        }
        if ($bdBranchIds !== [] && DB::table('employee_assignments')
            ->where('employment_id', $employmentId)
            ->whereNull('effective_to')
            ->whereIn('branch_id', $bdBranchIds)
            ->exists()) {
            return true;
        }
        if ($bdCountryId > 0 && DB::table('person_addresses')
            ->where('person_id', $personId)
            ->where('country_id', $bdCountryId)
            ->exists()) {
            return true;
        }

        $phones = DB::table('person_contact_details as pcd')
            ->join('contact_types as ct', 'ct.id', '=', 'pcd.contact_type_id')
            ->where('pcd.person_id', $personId)
            ->where('ct.code', 'like', '%phone%')
            ->pluck('pcd.value');

        foreach ($phones as $ph) {
            $clean = trim((string) $ph);
            if (str_starts_with($clean, '+88') || preg_match('/^01[3-9]\d{8}$/', $clean) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int, int>  $deptCache
     * @param  array<string, int>  $stats
     */
    private function resolveOrMirrorBdDepartment(
        int $sourceDeptId,
        int $bdEntityId,
        int $defaultBdBranchId,
        bool $dryRun,
        array &$deptCache,
        array &$stats,
    ): int {
        if (isset($deptCache[$sourceDeptId])) {
            return $deptCache[$sourceDeptId];
        }

        $src = DB::table('departments')->where('id', $sourceDeptId)->first();
        if ($src === null) {
            return $sourceDeptId;
        }
        if ((int) $src->legal_entity_id === $bdEntityId) {
            return $deptCache[$sourceDeptId] = (int) $src->id;
        }

        $existing = DB::table('departments')
            ->where('legal_entity_id', $bdEntityId)
            ->where(static function ($q) use ($src): void {
                $q->where('code', $src->code)
                    ->orWhereRaw('LOWER(TRIM(name)) = ?', [strtolower(trim((string) $src->name))]);
            })
            ->orderByRaw('CASE WHEN deleted_at IS NULL THEN 0 ELSE 1 END')
            ->first();

        $now = now('UTC');

        if ($existing !== null) {
            if ($existing->deleted_at !== null || $existing->status !== 'active') {
                $stats['departments_created_or_restored_in_bd']++;
                if (! $dryRun) {
                    DB::table('departments')->where('id', (int) $existing->id)->update([
                        'deleted_at' => null,
                        'status' => 'active',
                        'updated_at' => $now,
                    ]);
                }
            }

            return $deptCache[$sourceDeptId] = (int) $existing->id;
        }

        $stats['departments_created_or_restored_in_bd']++;
        if ($dryRun) {
            return $deptCache[$sourceDeptId] = -1 * $sourceDeptId;
        }

        $newId = (int) DB::table('departments')->insertGetId([
            'uuid' => (string) Str::uuid(),
            'legal_entity_id' => $bdEntityId,
            'branch_id' => $defaultBdBranchId > 0 ? $defaultBdBranchId : null,
            'parent_department_id' => null,
            'code' => (string) $src->code,
            'name' => (string) $src->name,
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $deptCache[$sourceDeptId] = $newId;
    }

    /**
     * @param  array<string, int>  $posCache
     * @param  array<string, int>  $stats
     */
    private function resolveOrMirrorBdJobPosition(
        int $sourcePosId,
        int $targetBdDeptId,
        int $bdEntityId,
        bool $dryRun,
        array &$posCache,
        array &$stats,
    ): int {
        $cacheKey = "{$sourcePosId}:{$targetBdDeptId}";
        if (isset($posCache[$cacheKey])) {
            return $posCache[$cacheKey];
        }

        $src = DB::table('job_positions')->where('id', $sourcePosId)->first();
        if ($src === null) {
            return $sourcePosId;
        }

        $now = now('UTC');

        if ((int) $src->legal_entity_id === $bdEntityId) {
            if ($targetBdDeptId > 0 && (int) ($src->department_id ?? 0) !== $targetBdDeptId) {
                $stats['positions_created_or_mapped_in_bd']++;
                if (! $dryRun) {
                    DB::table('job_positions')->where('id', (int) $src->id)->update([
                        'department_id' => $targetBdDeptId,
                        'updated_at' => $now,
                    ]);
                }
            }

            return $posCache[$cacheKey] = (int) $src->id;
        }

        $existingByTitle = DB::table('job_positions')
            ->where('legal_entity_id', $bdEntityId)
            ->whereRaw('LOWER(TRIM(title)) = ?', [strtolower(trim((string) $src->title))])
            ->when($targetBdDeptId > 0, static function ($q) use ($targetBdDeptId): void {
                $q->where(static function ($sub) use ($targetBdDeptId): void {
                    $sub->where('department_id', $targetBdDeptId)->orWhereNull('department_id');
                });
            })
            ->orderByRaw('CASE WHEN deleted_at IS NULL THEN 0 ELSE 1 END')
            ->first();

        if ($existingByTitle !== null) {
            if ($existingByTitle->deleted_at !== null || ($targetBdDeptId > 0 && (int) ($existingByTitle->department_id ?? 0) !== $targetBdDeptId)) {
                if (! $dryRun) {
                    DB::table('job_positions')->where('id', (int) $existingByTitle->id)->update([
                        'deleted_at' => null,
                        'status' => 'active',
                        'department_id' => $targetBdDeptId > 0 ? $targetBdDeptId : $existingByTitle->department_id,
                        'updated_at' => $now,
                    ]);
                }
            }

            return $posCache[$cacheKey] = (int) $existingByTitle->id;
        }

        $stats['positions_created_or_mapped_in_bd']++;
        if ($dryRun) {
            return $posCache[$cacheKey] = -1 * $sourcePosId;
        }

        $baseCode = trim((string) $src->code) !== '' ? trim((string) $src->code) : 'POS-BD';
        $candidateCode = substr($baseCode, 0, 50);
        $seq = 2;
        while (DB::table('job_positions')->where('legal_entity_id', $bdEntityId)->where('code', $candidateCode)->exists()) {
            $suffix = "-BD{$seq}";
            $candidateCode = substr($baseCode, 0, max(1, 50 - strlen($suffix))) . $suffix;
            $seq++;
        }

        $newId = (int) DB::table('job_positions')->insertGetId([
            'uuid' => (string) Str::uuid(),
            'legal_entity_id' => $bdEntityId,
            'department_id' => $targetBdDeptId > 0 ? $targetBdDeptId : null,
            'job_family_id' => $src->job_family_id,
            'job_grade_id' => $src->job_grade_id,
            'code' => $candidateCode,
            'title' => (string) $src->title,
            'headcount_limit' => max(1, (int) ($src->headcount_limit ?? 1)),
            'description' => $src->description,
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $posCache[$cacheKey] = $newId;
    }
}
