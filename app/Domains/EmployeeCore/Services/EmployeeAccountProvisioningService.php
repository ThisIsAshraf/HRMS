<?php

declare(strict_types=1);

namespace App\Domains\EmployeeCore\Services;

use App\Domains\Identity\Models\Person;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Services\PortablePasswordService;
use App\Domains\Organization\Models\LegalEntity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class EmployeeAccountProvisioningService
{
    public const DEFAULT_EMPLOYEE_PASSWORD = '123456';

    public const DEFAULT_MANAGER_PASSWORD = '654321';

    private const PROTECTED_ADMIN_ROLE_CODES = [
        'global_super_admin',
        'global_hr_admin',
        'regional_hr_manager',
        'country_hr_manager',
        'branch_hr_manager',
        'payroll_admin',
        'finance_officer',
        'it_admin',
        'auditor',
    ];

    public function provisionAccount(
        Person $person,
        LegalEntity $legalEntity,
        string $loginEmail,
        bool $isManager,
        string $timezone,
        ?string $customPassword = null,
        bool $resetExistingPassword = false,
    ): User {
        $portablePasswords = app(PortablePasswordService::class);
        $normalizedEmail = strtolower(trim($loginEmail));
        $defaultPassword = $isManager ? self::DEFAULT_MANAGER_PASSWORD : self::DEFAULT_EMPLOYEE_PASSWORD;
        $rawPassword = trim((string) ($customPassword ?? ''));
        $finalPassword = $rawPassword !== '' ? $rawPassword : $defaultPassword;

        /** @var User|null $userByEmail */
        $userByEmail = User::withTrashed()
            ->whereRaw('LOWER(TRIM(email)) = ?', [$normalizedEmail])
            ->first();

        /** @var User|null $userByPerson */
        $userByPerson = User::withTrashed()
            ->where('person_id', $person->id)
            ->first();

        $user = $userByEmail ?? $userByPerson;
        $fullName = trim((string) ($person->full_name ?? '')) !== ''
            ? trim((string) $person->full_name)
            : trim(((string) $person->first_name) . ' ' . ((string) ($person->last_name ?? '')));
        if ($fullName === '') {
            $fullName = $normalizedEmail;
        }

        if ($user === null) {
            $user = User::create([
                'uuid' => (string) Str::uuid(),
                'person_id' => $person->id,
                'name' => $fullName,
                'email' => $normalizedEmail,
                'email_verified_at' => now('UTC'),
                'password' => $portablePasswords->make($finalPassword),
                'timezone' => $timezone !== '' ? $timezone : 'UTC',
                'is_active' => true,
            ]);
        } else {
            if ($user->trashed()) {
                $user->restore();
            }

            if ($this->isProtectedAdminUser($user)) {
                if ((int) ($user->person_id ?? 0) === 0) {
                    $user->update(['person_id' => $person->id, 'is_active' => true]);
                }

                return $user;
            }

            $updates = [];

            if ((int) ($user->person_id ?? 0) !== (int) $person->id) {
                $updates['person_id'] = $person->id;
            }
            if ($user->email !== $normalizedEmail && $userByEmail === null) {
                $updates['email'] = $normalizedEmail;
            }
            if ($fullName !== '' && $user->name !== $fullName) {
                $updates['name'] = $fullName;
            }
            if (! $user->is_active) {
                $updates['is_active'] = true;
            }
            if ($timezone !== '' && (empty($user->timezone) || (! $isManager && $user->timezone !== $timezone))) {
                $updates['timezone'] = $timezone;
            }

            $storedHash = (string) $user->getAuthPassword();
            $isCorruptedOrEmptyHash = ! $portablePasswords->isSupportedByCurrentRuntime($storedHash);

            if ($resetExistingPassword || $rawPassword !== '' || $isCorruptedOrEmptyHash) {
                $updates['password'] = $portablePasswords->make($finalPassword);
            } else {
                $matchesEmpDefault = $portablePasswords->verify(self::DEFAULT_EMPLOYEE_PASSWORD, $storedHash);
                $matchesMgrDefault = $portablePasswords->verify(self::DEFAULT_MANAGER_PASSWORD, $storedHash);

                if ($isManager && $matchesEmpDefault && ! $matchesMgrDefault) {
                    $updates['password'] = $portablePasswords->make(self::DEFAULT_MANAGER_PASSWORD);
                } elseif (! $isManager && $matchesMgrDefault && ! $matchesEmpDefault) {
                    $updates['password'] = $portablePasswords->make(self::DEFAULT_EMPLOYEE_PASSWORD);
                } elseif (! $portablePasswords->isPortableBcrypt($storedHash) && ($matchesEmpDefault || $matchesMgrDefault)) {
                    $updates['password'] = $portablePasswords->make(
                        $matchesMgrDefault ? self::DEFAULT_MANAGER_PASSWORD : self::DEFAULT_EMPLOYEE_PASSWORD
                    );
                }
            }

            if ($updates !== []) {
                $user->update($updates);
            }
        }

        $this->ensureLocalIdentity($user);
        $this->syncEmployeeOrManagerRolesAndScope($user, (int) $legalEntity->id, $isManager);

        return $user;
    }

    public function syncEmployeeOrManagerRolesAndScope(User $user, int $legalEntityId, bool $isManager): void
    {
        if ($this->isProtectedAdminUser($user)) {
            return;
        }

        $now = now('UTC');
        $roleIds = [];

        $employeeRoleId = (int) DB::table('roles')->where('code', 'employee')->value('id');
        if ($employeeRoleId === 0) {
            $employeeRoleId = (int) DB::table('roles')->where('code', 'employee_ess')->value('id');
        }
        if ($employeeRoleId > 0) {
            $roleIds[] = $employeeRoleId;
        }

        $primaryRoleId = $employeeRoleId;
        $deptMgrRoleId = (int) DB::table('roles')->where('code', 'department_manager')->value('id');

        if ($isManager && $deptMgrRoleId > 0) {
            $roleIds[] = $deptMgrRoleId;
            $primaryRoleId = $deptMgrRoleId;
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
            if (! $isManager) {
                $activeEntityIds = [$legalEntityId];
                if ($user->person_id !== null && Schema::hasTable('employments')) {
                    $personEntityIds = DB::table('employments')
                        ->where('person_id', (int) $user->person_id)
                        ->whereNull('deleted_at')
                        ->pluck('legal_entity_id')
                        ->map(static fn($id): int => (int) $id)
                        ->all();
                    $activeEntityIds = array_values(array_unique([...$activeEntityIds, ...$personEntityIds]));
                }

                DB::table('user_scope_assignments')
                    ->where('user_id', $user->id)
                    ->where('scope_type', 'legal_entity')
                    ->whereNotIn('scope_id', $activeEntityIds)
                    ->delete();
            }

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
            } elseif ($primaryRoleId > 0 && (int) ($existingScope->role_id ?? 0) !== $primaryRoleId) {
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
     * Repair roles/hashes on existing active employee accounts.
     * Respects Admin Panel Hire Form Login Policy so pruned/deleted or missing accounts
     * are never auto-created or resurrected when Google SSO-only mode is active.
     *
     * @return array{updated:int,created:int,managers:int,employees:int,skipped_admins:int}
     */
    public function repairExistingEmployeeAccounts(bool $forceResetNonCustomOnly = false): array
    {
        if (! Schema::hasTable('employments') || ! Schema::hasTable('persons') || ! Schema::hasTable('users')) {
            return ['updated' => 0, 'created' => 0, 'managers' => 0, 'employees' => 0, 'skipped_admins' => 0];
        }

        $allowAutoCreate = app(ExistingPersonLookupService::class)->allowAutoCreateLogin();
        $workEmailTypeId = (int) (DB::table('contact_types')->where('code', 'work_email')->value('id') ?? 0);
        $personalEmailTypeId = (int) (DB::table('contact_types')->where('code', 'personal_email')->value('id') ?? 0);
        $managerRoleIds = DB::table('roles')
            ->whereIn('code', ['department_manager', 'reporting_manager'])
            ->pluck('id')
            ->map(static fn($id): int => (int) $id)
            ->all();

        $inactiveStatuses = DB::table('employment_statuses')
            ->whereIn('code', ['terminated', 'resigned', 'deceased', 'retired'])
            ->pluck('id')
            ->map(static fn($id): int => (int) $id)
            ->all();

        $employments = DB::table('employments')
            ->whereNull('deleted_at')
            ->when($inactiveStatuses !== [], fn($q) => $q->whereNotIn('employment_status_id', $inactiveStatuses))
            ->orderBy('id')
            ->get();

        $updated = 0;
        $created = 0;
        $managers = 0;
        $employees = 0;
        $skippedAdmins = 0;

        foreach ($employments as $empRow) {
            $person = Person::find((int) $empRow->person_id);
            $legalEntity = LegalEntity::find((int) $empRow->legal_entity_id);
            if ($person === null || $legalEntity === null) {
                continue;
            }

            $workEmail = '';
            if ($workEmailTypeId > 0) {
                $workEmail = strtolower(trim((string) (DB::table('person_contact_details')
                    ->where('person_id', $person->id)
                    ->where('contact_type_id', $workEmailTypeId)
                    ->orderByDesc('is_primary')
                    ->orderByDesc('id')
                    ->value('value') ?? '')));
            }

            $personalEmail = '';
            if ($personalEmailTypeId > 0) {
                $personalEmail = strtolower(trim((string) (DB::table('person_contact_details')
                    ->where('person_id', $person->id)
                    ->where('contact_type_id', $personalEmailTypeId)
                    ->orderByDesc('is_primary')
                    ->orderByDesc('id')
                    ->value('value') ?? '')));
            }

            $existingUser = User::withTrashed()
                ->where(static function ($q) use ($person, $workEmail): void {
                    $q->where('person_id', $person->id);
                    if ($workEmail !== '') {
                        $q->orWhereRaw('LOWER(TRIM(email)) = ?', [$workEmail]);
                    }
                })
                ->orderByRaw('CASE WHEN deleted_at IS NULL THEN 0 ELSE 1 END')
                ->orderByDesc('id')
                ->first();

            if ($existingUser !== null && $this->isProtectedAdminUser($existingUser)) {
                $skippedAdmins++;

                continue;
            }

            // Never mass-create, restore trashed/pruned accounts, or re-enable manually disabled accounts
            if ($existingUser === null || $existingUser->trashed()) {
                if (! $allowAutoCreate) {
                    continue;
                }
            } elseif (! $existingUser->is_active) {
                continue;
            }

            $loginEmail = $workEmail !== ''
                ? $workEmail
                : ($existingUser !== null && trim((string) $existingUser->email) !== ''
                    ? strtolower(trim((string) $existingUser->email))
                    : $personalEmail);

            if ($loginEmail === '') {
                continue;
            }

            $hasDirectReports = DB::table('assignment_managers')
                ->where('manager_employment_id', (int) $empRow->id)
                ->whereNull('effective_to')
                ->exists();

            $hasManagerRole = $existingUser !== null
                && $managerRoleIds !== []
                && DB::table('user_roles')
                ->where('user_id', $existingUser->id)
                ->whereIn('role_id', $managerRoleIds)
                ->exists();

            $isManager = $hasDirectReports || $hasManagerRole;
            $wasMissing = $existingUser === null || $existingUser->trashed();

            $this->provisionAccount(
                person: $person,
                legalEntity: $legalEntity,
                loginEmail: $loginEmail,
                isManager: $isManager,
                timezone: (string) ($empRow->work_timezone ?: $legalEntity->timezone ?: 'UTC'),
                customPassword: null,
                resetExistingPassword: $forceResetNonCustomOnly && $wasMissing,
            );

            if ($wasMissing) {
                $created++;
            } else {
                $updated++;
            }

            if ($isManager) {
                $managers++;
            } else {
                $employees++;
            }
        }

        return [
            'updated' => $updated,
            'created' => $created,
            'managers' => $managers,
            'employees' => $employees,
            'skipped_admins' => $skippedAdmins,
        ];
    }

    public function provisionByLoginEmailIfMissing(string $rawEmail): ?User
    {
        $email = strtolower(trim($rawEmail));
        if ($email === '') {
            return null;
        }

        /** @var User|null $existing */
        $existing = User::withTrashed()
            ->whereRaw('LOWER(TRIM(email)) = ?', [$email])
            ->first();

        if ($existing !== null && ! $existing->trashed()) {
            if ($existing->email !== $email) {
                $existing->update(['email' => $email]);
            }

            return $existing;
        }

        $contact = DB::table('person_contact_details')
            ->join('contact_types', 'contact_types.id', '=', 'person_contact_details.contact_type_id')
            ->whereIn('contact_types.code', ['work_email', 'personal_email'])
            ->whereRaw('LOWER(TRIM(person_contact_details.value)) = ?', [$email])
            ->orderByRaw("CASE WHEN contact_types.code = 'work_email' THEN 0 ELSE 1 END")
            ->select(['person_contact_details.person_id'])
            ->first();

        if ($contact === null) {
            return null;
        }

        $inactiveStatuses = DB::table('employment_statuses')
            ->whereIn('code', ['terminated', 'resigned', 'deceased', 'retired'])
            ->pluck('id')
            ->map(static fn($id): int => (int) $id)
            ->all();

        $empRow = DB::table('employments')
            ->where('person_id', (int) $contact->person_id)
            ->whereNull('deleted_at')
            ->when($inactiveStatuses !== [], fn($q) => $q->whereNotIn('employment_status_id', $inactiveStatuses))
            ->orderByDesc('id')
            ->first();

        if ($empRow === null) {
            return null;
        }

        $person = Person::find((int) $empRow->person_id);
        $legalEntity = LegalEntity::find((int) $empRow->legal_entity_id);
        if ($person === null || $legalEntity === null) {
            return null;
        }

        $isManager = DB::table('assignment_managers')
            ->where('manager_employment_id', (int) $empRow->id)
            ->whereNull('effective_to')
            ->exists();

        return $this->provisionAccount(
            person: $person,
            legalEntity: $legalEntity,
            loginEmail: $email,
            isManager: $isManager,
            timezone: (string) ($empRow->work_timezone ?: $legalEntity->timezone ?: 'UTC'),
        );
    }

    private function isProtectedAdminUser(User $user): bool
    {
        if (strtolower(trim((string) $user->email)) === 'admin@noorstaffing.com') {
            return true;
        }

        $protectedRoleIds = DB::table('roles')
            ->whereIn('code', self::PROTECTED_ADMIN_ROLE_CODES)
            ->pluck('id')
            ->map(static fn($id): int => (int) $id)
            ->all();

        if ($protectedRoleIds !== [] && DB::table('user_roles')
            ->where('user_id', $user->id)
            ->whereIn('role_id', $protectedRoleIds)
            ->exists()
        ) {
            return true;
        }

        return DB::table('user_scope_assignments')
            ->where('user_id', $user->id)
            ->where('scope_type', 'global')
            ->exists();
    }

    private function ensureLocalIdentity(User $user): void
    {
        if (! Schema::hasTable('user_identities')) {
            return;
        }

        DB::table('user_identities')->updateOrInsert(
            ['user_id' => $user->id, 'provider' => 'local'],
            [
                'provider_subject_id' => (string) ($user->uuid ?: Str::uuid()),
                'provider_email' => strtolower(trim((string) $user->email)),
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]
        );
    }
}
