<?php

declare(strict_types=1);

namespace App\Http\Controllers\Administration;

use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Administration\Services\SystemSettingsService;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class UserAccessController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
        private readonly SystemSettingsService $settingsService,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'rbac.manage');

        $perPage = $this->settingsService->perPage();
        $search = trim((string) $request->query('search', ''));
        $filterRoleId = (int) $request->query('role_id', 0);
        $filterStatus = (string) $request->query('status', '');

        $users = DB::table('users')
            ->leftJoin('persons', 'persons.id', '=', 'users.person_id')
            ->leftJoin('employments', static function ($join): void {
                $join->on('employments.person_id', '=', 'persons.id')
                    ->whereNull('employments.deleted_at');
            })
            ->whereNull('users.deleted_at')
            ->when($search !== '', static function ($q) use ($search): void {
                $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $search) . '%';
                $q->where(static function ($sub) use ($like): void {
                    $sub->where('users.name', 'like', $like)
                        ->orWhere('users.email', 'like', $like)
                        ->orWhere('employments.employee_number', 'like', $like);
                });
            })
            ->when($filterRoleId > 0, static function ($q) use ($filterRoleId): void {
                $q->whereExists(static function ($sub) use ($filterRoleId): void {
                    $sub->select(DB::raw(1))
                        ->from('user_roles')
                        ->whereColumn('user_roles.user_id', 'users.id')
                        ->where('user_roles.role_id', $filterRoleId);
                });
            })
            ->when($filterStatus === 'active', static fn ($q) => $q->where('users.is_active', true))
            ->when($filterStatus === 'disabled', static fn ($q) => $q->where('users.is_active', false))
            ->select([
                'users.id',
                'users.uuid',
                'users.person_id',
                'users.name',
                'users.email',
                'users.timezone',
                'users.is_active',
                'users.mfa_enabled',
                'users.last_login_at',
                'employments.employee_number',
            ])
            ->orderByDesc('users.id')
            ->paginate($perPage, ['*'], 'users_page')
            ->withQueryString()
            ->through(static function ($u): array {
                $assignedRoles = DB::table('user_roles')
                    ->join('roles', 'roles.id', '=', 'user_roles.role_id')
                    ->where('user_roles.user_id', $u->id)
                    ->whereNull('user_roles.effective_to')
                    ->select(['roles.id', 'roles.code', 'roles.name'])
                    ->get();

                $hasGlobalAdminRole = $assignedRoles->contains(
                    static fn ($r): bool => in_array((string) $r->code, ScopeAuthorizationService::GLOBAL_ADMIN_ROLE_CODES, true)
                );

                $scopes = DB::table('user_scope_assignments')
                    ->leftJoin('roles', 'roles.id', '=', 'user_scope_assignments.role_id')
                    ->leftJoin('legal_entities', static function ($join): void {
                        $join->on('legal_entities.id', '=', 'user_scope_assignments.scope_id')
                            ->where('user_scope_assignments.scope_type', '=', 'legal_entity');
                    })
                    ->where('user_scope_assignments.user_id', $u->id)
                    ->select([
                        'user_scope_assignments.id',
                        'roles.id as role_id',
                        'roles.name as role_name',
                        'user_scope_assignments.scope_type',
                        'user_scope_assignments.scope_id',
                        'legal_entities.code as legal_entity_code',
                        'user_scope_assignments.include_children',
                    ])
                    ->get()
                    ->map(static function ($sc) use ($hasGlobalAdminRole) {
                        if ($hasGlobalAdminRole) {
                            $sc->scope_type = 'global';
                            $sc->scope_id = null;
                            $sc->legal_entity_code = null;
                        }

                        return $sc;
                    });

                $authMode = (string) (DB::table('system_settings')
                    ->where('group', 'user_auth')
                    ->where('key', "user_{$u->id}_signin")
                    ->value('value') ?? 'password_sso');

                return [
                    'id' => $u->id,
                    'uuid' => $u->uuid,
                    'person_id' => $u->person_id,
                    'employee_number' => $u->employee_number,
                    'name' => $u->name,
                    'email' => $u->email,
                    'timezone' => $u->timezone,
                    'is_active' => (bool) $u->is_active,
                    'mfa_enabled' => (bool) $u->mfa_enabled,
                    'signin_mode' => $authMode,
                    'roles' => $assignedRoles,
                    'scopes' => $scopes,
                ];
            });

        $permissions = DB::table('permissions')
            ->select(['id', 'code', 'module', 'name', 'description'])
            ->orderBy('module')
            ->orderBy('id')
            ->get();

        $roles = DB::table('roles')
            ->select(['id', 'code', 'name', 'description'])
            ->orderBy('id')
            ->get()
            ->map(static function ($r): array {
                $permIds = DB::table('role_permissions')
                    ->where('role_id', $r->id)
                    ->pluck('permission_id')
                    ->map(static fn ($id): int => (int) $id)
                    ->all();

                return [
                    'id' => $r->id,
                    'code' => $r->code,
                    'name' => $r->name,
                    'description' => $r->description,
                    'is_system' => in_array((string) $r->code, ['global_super_admin', 'global_hr_admin', 'regional_hr_manager', 'payroll_admin', 'department_manager', 'employee_ess'], true),
                    'permission_ids' => $permIds,
                ];
            });

        $workEmailTypeId = (int) (DB::table('contact_types')->where('code', 'work_email')->value('id') ?? 0);
        $personalEmailTypeId = (int) (DB::table('contact_types')->where('code', 'personal_email')->value('id') ?? 0);

        $employees = DB::table('employments')
            ->join('persons', 'persons.id', '=', 'employments.person_id')
            ->join('legal_entities', 'legal_entities.id', '=', 'employments.legal_entity_id')
            ->leftJoin('person_contact_details as pcd_work', static function ($join) use ($workEmailTypeId): void {
                $join->on('pcd_work.person_id', '=', 'persons.id')
                    ->where('pcd_work.contact_type_id', '=', $workEmailTypeId);
            })
            ->leftJoin('person_contact_details as pcd_personal', static function ($join) use ($personalEmailTypeId): void {
                $join->on('pcd_personal.person_id', '=', 'persons.id')
                    ->where('pcd_personal.contact_type_id', '=', $personalEmailTypeId);
            })
            ->whereNull('employments.deleted_at')
            ->select([
                'employments.id as employment_id',
                'persons.id as person_id',
                'employments.employee_number',
                'persons.first_name',
                'persons.last_name',
                DB::raw('COALESCE(MAX(pcd_work.value), MAX(pcd_personal.value), "") as work_email'),
                'employments.legal_entity_id',
                'legal_entities.code as legal_entity_code',
                'employments.work_timezone',
            ])
            ->groupBy([
                'employments.id',
                'persons.id',
                'employments.employee_number',
                'persons.first_name',
                'persons.last_name',
                'employments.legal_entity_id',
                'legal_entities.code',
                'employments.work_timezone',
            ])
            ->orderBy('employments.employee_number')
            ->get();

        return Inertia::render('Administration/UsersAndScopes', [
            'filters' => [
                'search' => $search,
                'role_id' => $filterRoleId > 0 ? $filterRoleId : '',
                'status' => $filterStatus,
            ],
            'users' => $users->items(),
            'paginatedUsers' => $users,
            'roles' => $roles,
            'permissions' => $permissions,
            'employees' => $employees,
            'legalEntities' => DB::table('legal_entities')->select(['id', 'code', 'legal_name', 'timezone'])->orderBy('id')->get(),
            'branches' => DB::table('branches')->select(['id', 'code', 'name'])->orderBy('id')->get(),
            'departments' => DB::table('departments')->select(['id', 'code', 'name'])->orderBy('id')->get(),
        ]);
    }

    public function storeUser(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $this->scopeService->authorizePermission($actor, 'rbac.manage');

        $validated = $request->validate([
            'person_id' => ['nullable', 'integer', 'exists:persons,id'],
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:191', 'unique:users,email'],
            'password' => ['required', 'string', 'min:6'],
            'timezone' => ['required', 'string', 'max:64'],
            'role_id' => ['required', 'integer', 'exists:roles,id'],
            'scope_type' => ['required', 'in:global,organization_group,company,legal_entity,branch,department'],
            'scope_id' => ['nullable', 'integer'],
            'include_children' => ['boolean'],
            'signin_mode' => ['nullable', 'in:password_sso,password_only,sso_only'],
        ]);

        $roleId = (int) $validated['role_id'];
        $forceGlobal = $this->scopeService->isGlobalAdminRoleId($roleId);

        DB::transaction(function () use ($validated, $roleId, $forceGlobal): void {
            $now = now('UTC');
            $personId = ! empty($validated['person_id']) ? (int) $validated['person_id'] : null;

            $user = User::create([
                'uuid' => (string) Str::uuid(),
                'person_id' => $personId,
                'name' => $validated['name'],
                'email' => strtolower(trim($validated['email'])),
                'email_verified_at' => $now,
                'password' => Hash::make($validated['password']),
                'timezone' => $validated['timezone'],
                'is_active' => true,
            ]);

            DB::table('user_roles')->insert([
                'user_id' => $user->id,
                'role_id' => $roleId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $scopeType = $forceGlobal ? 'global' : $validated['scope_type'];
            $scopeId = $scopeType === 'global' ? null : ($validated['scope_id'] ?? null);
            if ($scopeType === 'organization_group' && $scopeId === null) {
                $scopeId = (int) DB::table('organization_groups')->value('id');
            }

            DB::table('user_scope_assignments')->insert([
                'user_id' => $user->id,
                'role_id' => $roleId,
                'scope_type' => $scopeType,
                'scope_id' => $scopeId,
                'include_children' => (bool) ($validated['include_children'] ?? true),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('system_settings')->updateOrInsert(
                ['group' => 'user_auth', 'key' => "user_{$user->id}_signin"],
                ['value' => $validated['signin_mode'] ?? 'password_sso', 'value_type' => 'string', 'is_encrypted' => false, 'created_at' => $now, 'updated_at' => $now]
            );
        });

        return redirect()->back()->with('success', $forceGlobal
            ? 'Global Administrator account created with full Global Scope across all current and future legal entities.'
            : 'User account created, linked, and enabled.');
    }

    public function updateUserAccess(Request $request, int $userId): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $this->scopeService->authorizePermission($actor, 'rbac.manage');

        $validated = $request->validate([
            'role_id' => ['required', 'integer', 'exists:roles,id'],
            'scope_type' => ['required', 'in:global,legal_entity'],
            'scope_id' => ['nullable', 'integer'],
            'signin_mode' => ['required', 'in:password_sso,password_only,sso_only'],
            'timezone' => ['required', 'string', 'max:64'],
        ]);

        $now = now('UTC');
        $roleId = (int) $validated['role_id'];
        $forceGlobal = $this->scopeService->isGlobalAdminRoleId($roleId);
        $resolvedScopeType = $forceGlobal ? 'global' : $validated['scope_type'];
        $resolvedScopeId = $resolvedScopeType === 'global' ? null : ($validated['scope_id'] ?? null);

        DB::table('users')->where('id', $userId)->update([
            'timezone' => $validated['timezone'],
            'updated_at' => $now,
        ]);

        DB::table('user_roles')->where('user_id', $userId)->delete();
        DB::table('user_roles')->insert([
            'user_id' => $userId,
            'role_id' => $roleId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('user_scope_assignments')->where('user_id', $userId)->delete();
        DB::table('user_scope_assignments')->insert([
            'user_id' => $userId,
            'role_id' => $roleId,
            'scope_type' => $resolvedScopeType,
            'scope_id' => $resolvedScopeId,
            'include_children' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('system_settings')->updateOrInsert(
            ['group' => 'user_auth', 'key' => "user_{$userId}_signin"],
            ['value' => $validated['signin_mode'], 'value_type' => 'string', 'is_encrypted' => false, 'created_at' => $now, 'updated_at' => $now]
        );

        return redirect()->back()->with('success', $forceGlobal
            ? 'User updated with full Global Scope across all current and future legal entities.'
            : 'User access, role, and sign-in policy updated.');
    }

    public function resetUserPassword(Request $request, int $userId): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $this->scopeService->authorizePermission($actor, 'rbac.manage');

        $validated = $request->validate([
            'new_password' => ['required', 'string', 'min:6'],
        ]);

        DB::table('users')->where('id', $userId)->update([
            'password' => Hash::make($validated['new_password']),
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', 'User password updated.');
    }

    public function toggleUserStatus(Request $request, int $userId): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $this->scopeService->authorizePermission($actor, 'rbac.manage');

        $target = DB::table('users')->where('id', $userId)->first();
        abort_if($target === null, 404);

        DB::table('users')->where('id', $userId)->update([
            'is_active' => ! (bool) $target->is_active,
            'updated_at' => now('UTC'),
        ]);

        if ((bool) $target->is_active) {
            app(\App\Domains\EmployeeCore\Services\EmployeeUserLifecycleSyncService::class)->syncUserDisabled($userId);
        }

        return redirect()->back()->with('success', 'User account status updated.');
    }

    public function resetUserMfa(Request $request, int $userId): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $this->scopeService->authorizePermission($actor, 'rbac.manage');

        $target = DB::table('users')->where('id', $userId)->first();
        abort_if($target === null, 404);

        DB::table('mfa_methods')->where('user_id', $userId)->where('method_type', 'totp')->delete();
        DB::table('users')->where('id', $userId)->update([
            'mfa_enabled' => false,
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', "MFA reset for {$target->email}. They can now sign in with their password and re-enroll if needed.");
    }

    public function assignScope(Request $request, int $userId): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $this->scopeService->authorizePermission($actor, 'rbac.manage');

        $validated = $request->validate([
            'role_id' => ['required', 'integer', 'exists:roles,id'],
            'scope_type' => ['required', 'in:global,organization_group,company,legal_entity,branch,department'],
            'scope_id' => ['nullable', 'integer'],
            'include_children' => ['boolean'],
        ]);

        $now = now('UTC');
        $roleId = (int) $validated['role_id'];
        $forceGlobal = $this->scopeService->isGlobalAdminRoleId($roleId);
        $resolvedScopeType = $forceGlobal ? 'global' : $validated['scope_type'];

        DB::table('user_roles')->updateOrInsert(
            ['user_id' => $userId, 'role_id' => $roleId],
            ['created_at' => $now, 'updated_at' => $now]
        );

        DB::table('user_scope_assignments')->insert([
            'user_id' => $userId,
            'role_id' => $roleId,
            'scope_type' => $resolvedScopeType,
            'scope_id' => $resolvedScopeType === 'global' ? null : ($validated['scope_id'] ?? null),
            'include_children' => (bool) ($validated['include_children'] ?? true),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return redirect()->back()->with('success', 'Additional role & scope bound to user.');
    }

    public function storeRole(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $this->scopeService->authorizePermission($actor, 'rbac.manage');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        $code = Str::slug($validated['name'], '_');
        DB::table('roles')->updateOrInsert(
            ['code' => $code],
            [
                'uuid' => (string) Str::uuid(),
                'name' => $validated['name'],
                'description' => $validated['description'] ?? 'Custom RBAC Role',
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]
        );

        return redirect()->back()->with('success', "Role '{$validated['name']}' created.");
    }

    public function syncRolePermissions(Request $request, int $roleId): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $this->scopeService->authorizePermission($actor, 'rbac.manage');

        $validated = $request->validate([
            'permission_ids' => ['array'],
            'permission_ids.*' => ['integer', 'exists:permissions,id'],
        ]);

        $now = now('UTC');
        DB::table('role_permissions')->where('role_id', $roleId)->delete();

        $hasPivotTimestamps = \Illuminate\Support\Facades\Schema::hasColumn('role_permissions', 'created_at');
        $rows = [];
        foreach ($validated['permission_ids'] ?? [] as $permId) {
            $row = [
                'role_id' => $roleId,
                'permission_id' => (int) $permId,
            ];
            if ($hasPivotTimestamps) {
                $row['created_at'] = $now;
                $row['updated_at'] = $now;
            }
            $rows[] = $row;
        }
        if ($rows !== []) {
            DB::table('role_permissions')->insert($rows);
        }

        return redirect()->back()->with('success', 'Role permissions matrix updated.');
    }
}
