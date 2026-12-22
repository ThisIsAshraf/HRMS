<?php

declare(strict_types=1);

namespace App\Domains\Administration\Services;

use App\Domains\Identity\Models\User;
use Illuminate\Support\Facades\DB;

class ScopeAuthorizationService
{
    public const SUPER_ADMIN_ROLE_CODE = 'global_super_admin';

    /** @var list<string> */
    public const GLOBAL_ADMIN_ROLE_CODES = [
        'global_super_admin',
        'global_hr_admin',
    ];

    public function __construct(
        private readonly SecurityAuditService $securityAudit,
    ) {}

    public function isGlobalAdminRoleCode(?string $roleCode): bool
    {
        return $roleCode !== null && in_array(strtolower(trim($roleCode)), self::GLOBAL_ADMIN_ROLE_CODES, true);
    }

    public function isGlobalAdminRoleId(int $roleId): bool
    {
        $code = DB::table('roles')->where('id', $roleId)->value('code');

        return $this->isGlobalAdminRoleCode(is_string($code) ? $code : null);
    }

    public function hasGlobalSuperAdminRole(User $user): bool
    {
        return DB::table('user_roles')
            ->join('roles', 'roles.id', '=', 'user_roles.role_id')
            ->where('user_roles.user_id', $user->id)
            ->whereNull('user_roles.effective_to')
            ->where('roles.code', self::SUPER_ADMIN_ROLE_CODE)
            ->exists();
    }

    public function hasGlobalAdminRole(User $user): bool
    {
        return DB::table('user_roles')
            ->join('roles', 'roles.id', '=', 'user_roles.role_id')
            ->where('user_roles.user_id', $user->id)
            ->whereNull('user_roles.effective_to')
            ->whereIn('roles.code', self::GLOBAL_ADMIN_ROLE_CODES)
            ->exists();
    }

    public function canManageSystemSettings(User $user): bool
    {
        if ($this->hasGlobalSuperAdminRole($user)) {
            return true;
        }

        return $user->hasPermission('settings.manage');
    }

    public function authorizeSettingsManage(User $user): void
    {
        if (! $this->canManageSystemSettings($user)) {
            $this->securityAudit->recordSecurityEvent(
                userId: $user->id,
                eventType: 'unauthorized_settings_access',
                severity: 'high',
                metadata: [
                    'permission' => 'settings.manage',
                ]
            );

            abort(403, 'Site Settings access is restricted to Global Super Administrator or roles explicitly granted settings.manage.');
        }
    }

    public function hasGlobalScope(User $user): bool
    {
        if ($this->hasGlobalAdminRole($user)) {
            return true;
        }

        return $user->scopeAssignments()
            ->where('scope_type', 'global')
            ->exists();
    }

    /**
     * Resolve all legal_entity_ids this user is authorized to access.
     *
     * @return array<int, int>|null NULL indicates unrestricted global access across all current and future legal entities
     */
    public function allowedLegalEntityIds(User $user): ?array
    {
        if ($this->hasGlobalScope($user)) {
            return null;
        }

        $scopes = $user->scopeAssignments()->get();
        if ($scopes->isEmpty()) {
            return [];
        }

        $entityIds = [];

        foreach ($scopes as $scope) {
            $scopeId = (int) $scope->scope_id;

            switch ($scope->scope_type) {
                case 'organization_group':
                    $ids = DB::table('legal_entities')
                        ->join('companies', 'companies.id', '=', 'legal_entities.company_id')
                        ->where('companies.organization_group_id', $scopeId)
                        ->pluck('legal_entities.id')
                        ->map(fn ($id) => (int) $id)
                        ->all();
                    $entityIds = array_merge($entityIds, $ids);
                    break;

                case 'company':
                    $companyIds = [$scopeId];
                    if ($scope->include_children) {
                        $childIds = DB::table('companies')
                            ->where('parent_company_id', $scopeId)
                            ->pluck('id')
                            ->map(fn ($id) => (int) $id)
                            ->all();
                        $companyIds = array_merge($companyIds, $childIds);
                    }
                    $ids = DB::table('legal_entities')
                        ->whereIn('company_id', $companyIds)
                        ->pluck('id')
                        ->map(fn ($id) => (int) $id)
                        ->all();
                    $entityIds = array_merge($entityIds, $ids);
                    break;

                case 'legal_entity':
                    $entityIds[] = $scopeId;
                    break;

                case 'branch':
                    $leId = DB::table('branches')->where('id', $scopeId)->value('legal_entity_id');
                    if ($leId !== null) {
                        $entityIds[] = (int) $leId;
                    }
                    break;

                case 'department':
                    $leId = DB::table('departments')->where('id', $scopeId)->value('legal_entity_id');
                    if ($leId !== null) {
                        $entityIds[] = (int) $leId;
                    }
                    break;
            }
        }

        return array_values(array_unique($entityIds));
    }

    public function isManagerOnly(User $user): bool
    {
        if ($this->hasGlobalScope($user)) {
            return false;
        }

        return DB::table('user_roles')
            ->join('roles', 'roles.id', '=', 'user_roles.role_id')
            ->where('user_roles.user_id', $user->id)
            ->whereNull('user_roles.effective_to')
            ->whereIn('roles.code', ['manager', 'department_manager', 'reporting_manager'])
            ->exists();
    }

    /**
     * Resolve all direct and indirect subordinate employment IDs managed by this user across all legal entities.
     *
     * @return array<int, int>
     */
    public function managedEmploymentIds(User $user): array
    {
        if ($user->person_id === null) {
            return [];
        }

        $rootEmpIds = DB::table('employments')
            ->where('person_id', (int) $user->person_id)
            ->whereNull('deleted_at')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if ($rootEmpIds === []) {
            return [];
        }

        $allManaged = [];
        $frontier = $rootEmpIds;

        while ($frontier !== []) {
            $directIds = DB::table('assignment_managers')
                ->join('employee_assignments', 'employee_assignments.id', '=', 'assignment_managers.employee_assignment_id')
                ->whereIn('assignment_managers.manager_employment_id', $frontier)
                ->whereNull('assignment_managers.effective_to')
                ->whereNull('employee_assignments.effective_to')
                ->where('employee_assignments.is_primary', true)
                ->pluck('employee_assignments.employment_id')
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->all();

            $nextFrontier = [];
            foreach ($directIds as $empId) {
                if (! in_array($empId, $allManaged, true) && ! in_array($empId, $rootEmpIds, true)) {
                    $allManaged[] = $empId;
                    $nextFrontier[] = $empId;
                }
            }
            $frontier = $nextFrontier;
        }

        return $allManaged;
    }

    /**
     * Resolve all employment IDs managed directly or via active out-of-office approval delegations today.
     *
     * @return array<int, int>
     */
    public function managedEmploymentIdsWithDelegations(User $user): array
    {
        $today = now('UTC')->toDateString();

        $delegatorUserIds = DB::table('approval_delegations')
            ->where('delegatee_user_id', $user->id)
            ->where('is_active', true)
            ->whereDate('start_date', '<=', $today)
            ->whereDate('end_date', '>=', $today)
            ->pluck('delegator_user_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $managerUserIds = array_values(array_unique([$user->id, ...$delegatorUserIds]));
        $managerPersonIds = DB::table('users')
            ->whereIn('id', $managerUserIds)
            ->whereNotNull('person_id')
            ->pluck('person_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        if ($managerPersonIds === []) {
            return [];
        }

        $rootEmpIds = DB::table('employments')
            ->whereIn('person_id', $managerPersonIds)
            ->whereNull('deleted_at')
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        if ($rootEmpIds === []) {
            return [];
        }

        $allManaged = [];
        $frontier = $rootEmpIds;

        while ($frontier !== []) {
            $directIds = DB::table('assignment_managers')
                ->join('employee_assignments', 'employee_assignments.id', '=', 'assignment_managers.employee_assignment_id')
                ->whereIn('assignment_managers.manager_employment_id', $frontier)
                ->whereNull('assignment_managers.effective_to')
                ->whereNull('employee_assignments.effective_to')
                ->pluck('employee_assignments.employment_id')
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->all();

            $nextFrontier = [];
            foreach ($directIds as $empId) {
                if (! in_array($empId, $allManaged, true) && ! in_array($empId, $rootEmpIds, true)) {
                    $allManaged[] = $empId;
                    $nextFrontier[] = $empId;
                }
            }
            $frontier = $nextFrontier;
        }

        return $allManaged;
    }

    public function canAccessLegalEntity(User $user, int $legalEntityId): bool
    {
        $allowed = $this->allowedLegalEntityIds($user);

        if ($allowed === null) {
            return true;
        }

        return in_array($legalEntityId, $allowed, true);
    }

    public function authorizeLegalEntity(User $user, int $legalEntityId, string $context = 'general'): void
    {
        if (! $this->canAccessLegalEntity($user, $legalEntityId)) {
            $this->securityAudit->recordSecurityEvent(
                userId: $user->id,
                eventType: 'unauthorized_scope_access',
                severity: 'high',
                metadata: [
                    'target_legal_entity_id' => $legalEntityId,
                    'context' => $context,
                ]
            );

            abort(403, 'You are not authorized to access records in this legal entity.');
        }
    }

    public function authorizePermission(User $user, string $permissionCode, ?int $legalEntityId = null): void
    {
        if (! $this->hasGlobalSuperAdminRole($user) && ! $user->hasPermission($permissionCode)) {
            $this->securityAudit->recordSecurityEvent(
                userId: $user->id,
                eventType: 'unauthorized_permission_attempt',
                severity: 'medium',
                metadata: [
                    'permission' => $permissionCode,
                    'target_legal_entity_id' => $legalEntityId,
                ]
            );

            abort(403, "Missing required permission: {$permissionCode}");
        }

        if ($legalEntityId !== null) {
            $this->authorizeLegalEntity($user, $legalEntityId, $permissionCode);
        }
    }
}
