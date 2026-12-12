<?php

declare(strict_types=1);

namespace App\Domains\EmployeeCore\Services;

use App\Domains\Identity\Models\Person;
use App\Domains\Identity\Models\User;
use App\Domains\Organization\Models\LegalEntity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class EmployeeAccountProvisioningService
{
    public const DEFAULT_EMPLOYEE_PASSWORD = '123456';

    public const DEFAULT_MANAGER_PASSWORD = '654321';

    private const PROTECTED_ADMIN_ROLE_CODES = [
        'global_super_admin',
        'global_hr_admin',
    ];

    /**
     * Provision or update an employee login account:
     * - Username / login email: work email (falls back to personal email if work email is empty)
     * - Password: `123456` for employees, `654321` for managers (unless explicitly overridden)
     * - Role & scope: `employee` (plus `department_manager` if manager), scoped to `legal_entity`.
     */
    public function provisionAccount(
        Person $person,
        LegalEntity $legalEntity,
        string $loginEmail,
        bool $isManager,
        string $timezone,
        ?string $customPassword = null,
        bool $resetExistingPassword = false,
    ): User {
        $normalizedEmail = strtolower(trim($loginEmail));
        $defaultPassword = $isManager ? self::DEFAULT_MANAGER_PASSWORD : self::DEFAULT_EMPLOYEE_PASSWORD;
        $rawPassword = trim((string) ($customPassword ?? ''));
        $finalPassword = $rawPassword !== '' ? $rawPassword : $defaultPassword;

        /** @var User $user */
        $user = User::firstOrCreate(
            ['email' => $normalizedEmail],
            [
                'person_id' => $person->id,
                'name' => $person->full_name,
                'password' => Hash::make($finalPassword),
                'timezone' => $timezone,
                'is_active' => true,
            ]
        );

        $updates = [];
        if ((int) ($user->person_id ?? 0) !== (int) $person->id) {
            $updates['person_id'] = $person->id;
        }
        if ($person->full_name !== '' && $user->name !== $person->full_name) {
            $updates['name'] = $person->full_name;
        }
        if (! $user->is_active) {
            $updates['is_active'] = true;
        }
        if ($resetExistingPassword) {
            $updates['password'] = Hash::make($finalPassword);
        }
        if ($updates !== []) {
            $user->update($updates);
        }

        $this->syncEmployeeOrManagerRolesAndScope($user, (int) $legalEntity->id, $isManager);

        return $user;
    }

    /**
     * Assign `employee` (and `department_manager` when applicable) and bind `legal_entity` scope,
     * while never granting `global_super_admin` or `global` scope to imported employees.
     */
    public function syncEmployeeOrManagerRolesAndScope(User $user, int $legalEntityId, bool $isManager): void
    {
        $now = now('UTC');
        $roleIds = [];

        $employeeRoleId = (int) DB::table('roles')->where('code', 'employee')->value('id');
        if ($employeeRoleId > 0) {
            $roleIds[] = $employeeRoleId;
        }

        $primaryRoleId = $employeeRoleId;

        if ($isManager) {
            $deptMgrRoleId = (int) DB::table('roles')->where('code', 'department_manager')->value('id');
            if ($deptMgrRoleId > 0) {
                $roleIds[] = $deptMgrRoleId;
                $primaryRoleId = $deptMgrRoleId;
            }
        }

        $superAdminRoleId = (int) DB::table('roles')->where('code', 'global_super_admin')->value('id');
        if ($superAdminRoleId > 0) {
            DB::table('user_roles')
                ->where('user_id', $user->id)
                ->where('role_id', $superAdminRoleId)
                ->delete();
        }

        foreach (array_unique($roleIds) as $roleId) {
            DB::table('user_roles')->updateOrInsert(
                [
                    'user_id' => $user->id,
                    'role_id' => $roleId,
                ],
                [
                    'created_at' => $now,
                    'updated_at' => $now,
                ]
            );
        }

        DB::table('user_scope_assignments')
            ->where('user_id', $user->id)
            ->where('scope_type', 'global')
            ->delete();

        if ($legalEntityId > 0) {
            $existingScope = DB::table('user_scope_assignments')
                ->where('user_id', $user->id)
                ->where('scope_type', 'legal_entity')
                ->where('scope_id', $legalEntityId)
                ->first();

            if ($existingScope === null) {
                DB::table('user_scope_assignments')->insert([
                    'user_id' => $user->id,
                    'role_id' => $primaryRoleId > 0 ? $primaryRoleId : null,
                    'scope_type' => 'legal_entity',
                    'scope_id' => $legalEntityId,
                    'include_children' => false,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } elseif ((int) ($existingScope->role_id ?? 0) === 0 && $primaryRoleId > 0) {
                DB::table('user_scope_assignments')
                    ->where('id', $existingScope->id)
                    ->update([
                        'role_id' => $primaryRoleId,
                        'updated_at' => $now,
                    ]);
            }
        }
    }

    /**
     * Repair already-provisioned employee/manager accounts while skipping protected admin accounts.
     *
     * @return array{updated:int,managers:int,employees:int,skipped_admins:int}
     */
    public function repairExistingEmployeeAccounts(): array
    {
        $protectedRoleIds = DB::table('roles')
            ->whereIn('code', self::PROTECTED_ADMIN_ROLE_CODES)
            ->pluck('id')
            ->map(static fn($id): int => (int) $id)
            ->all();

        $managerRoleIds = DB::table('roles')
            ->whereIn('code', ['department_manager', 'reporting_manager'])
            ->pluck('id')
            ->map(static fn($id): int => (int) $id)
            ->all();

        $rows = DB::table('employments')
            ->join('persons', 'persons.id', '=', 'employments.person_id')
            ->join('users', 'users.person_id', '=', 'persons.id')
            ->leftJoin('employee_assignments as ea', static function ($join): void {
                $join->on('ea.employment_id', '=', 'employments.id')
                    ->whereNull('ea.effective_to');
            })
            ->leftJoin('job_positions as jp', 'jp.id', '=', 'ea.job_position_id')
            ->whereNull('employments.deleted_at')
            ->whereNull('users.deleted_at')
            ->select([
                'users.id as user_id',
                'users.email',
                'employments.id as employment_id',
                'employments.legal_entity_id',
                'jp.title as position_title',
            ])
            ->get();

        $updated = 0;
        $managers = 0;
        $employees = 0;
        $skippedAdmins = 0;

        foreach ($rows as $row) {
            $user = User::find((int) $row->user_id);
            if ($user === null) {
                continue;
            }

            $isProtectedAdmin = strtolower((string) $user->email) === 'admin@noorstaffing.com'
                || ($protectedRoleIds !== [] && DB::table('user_roles')
                    ->where('user_id', $user->id)
                    ->whereIn('role_id', $protectedRoleIds)
                    ->exists())
                || DB::table('user_scope_assignments')
                ->where('user_id', $user->id)
                ->where('scope_type', 'global')
                ->exists();

            if ($isProtectedAdmin) {
                $skippedAdmins++;
                continue;
            }

            $hasManagerRole = $managerRoleIds !== [] && DB::table('user_roles')
                ->where('user_id', $user->id)
                ->whereIn('role_id', $managerRoleIds)
                ->exists();

            $isSubordinateManager = DB::table('assignment_managers as am')
                ->join('employee_assignments as sub_ea', 'sub_ea.id', '=', 'am.employee_assignment_id')
                ->where('am.manager_employment_id', (int) $row->employment_id)
                ->whereNull('am.effective_to')
                ->exists();

            $titleLower = strtolower((string) ($row->position_title ?? ''));
            $isManager = $hasManagerRole
                || $isSubordinateManager
                || str_contains($titleLower, 'manager')
                || str_contains($titleLower, 'head')
                || str_contains($titleLower, 'director');

            $password = $isManager ? self::DEFAULT_MANAGER_PASSWORD : self::DEFAULT_EMPLOYEE_PASSWORD;

            $user->update([
                'password' => Hash::make($password),
                'is_active' => true,
            ]);

            $this->syncEmployeeOrManagerRolesAndScope($user, (int) $row->legal_entity_id, $isManager);

            $updated++;
            if ($isManager) {
                $managers++;
            } else {
                $employees++;
            }
        }

        return [
            'updated' => $updated,
            'managers' => $managers,
            'employees' => $employees,
            'skipped_admins' => $skippedAdmins,
        ];
    }
}
