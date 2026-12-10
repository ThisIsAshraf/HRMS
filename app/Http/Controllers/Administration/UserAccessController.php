<?php

declare(strict_types=1);

namespace App\Http\Controllers\Administration;

use App\Domains\Administration\Services\ScopeAuthorizationService;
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
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'users.manage');

        $users = DB::table('users')
            ->select(['id', 'uuid', 'name', 'email', 'timezone', 'is_active', 'mfa_enabled', 'last_login_at'])
            ->orderByDesc('id')
            ->get()
            ->map(static function ($u): array {
                $scopes = DB::table('user_scope_assignments')
                    ->join('roles', 'roles.id', '=', 'user_scope_assignments.role_id')
                    ->leftJoin('legal_entities', static function ($join): void {
                        $join->on('legal_entities.id', '=', 'user_scope_assignments.scope_id')
                            ->where('user_scope_assignments.scope_type', '=', 'legal_entity');
                    })
                    ->where('user_scope_assignments.user_id', $u->id)
                    ->select([
                        'user_scope_assignments.id',
                        'roles.name as role_name',
                        'user_scope_assignments.scope_type',
                        'user_scope_assignments.scope_id',
                        'legal_entities.code as legal_entity_code',
                        'user_scope_assignments.include_children',
                    ])
                    ->get();

                return [
                    'id' => $u->id,
                    'uuid' => $u->uuid,
                    'name' => $u->name,
                    'email' => $u->email,
                    'timezone' => $u->timezone,
                    'is_active' => (bool) $u->is_active,
                    'mfa_enabled' => (bool) $u->mfa_enabled,
                    'scopes' => $scopes,
                ];
            });

        return Inertia::render('Administration/UsersAndScopes', [
            'users' => $users,
            'roles' => DB::table('roles')->select(['id', 'code', 'name', 'description'])->orderBy('id')->get(),
            'legalEntities' => DB::table('legal_entities')->select(['id', 'code', 'legal_name', 'timezone'])->orderBy('id')->get(),
            'branches' => DB::table('branches')->select(['id', 'code', 'name'])->orderBy('id')->get(),
            'departments' => DB::table('departments')->select(['id', 'code', 'name'])->orderBy('id')->get(),
        ]);
    }

    public function storeUser(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $this->scopeService->authorizePermission($actor, 'users.manage');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:191', 'unique:users,email'],
            'password' => ['required', 'string', 'min:10'],
            'timezone' => ['required', 'string', 'max:64'],
            'role_id' => ['required', 'integer', 'exists:roles,id'],
            'scope_type' => ['required', 'in:global,organization_group,company,legal_entity,branch,department'],
            'scope_id' => ['nullable', 'integer'],
            'include_children' => ['boolean'],
        ]);

        DB::transaction(function () use ($validated): void {
            $now = now('UTC');
            $user = User::create([
                'uuid' => (string) Str::uuid(),
                'name' => $validated['name'],
                'email' => $validated['email'],
                'email_verified_at' => $now,
                'password' => Hash::make($validated['password']),
                'timezone' => $validated['timezone'],
                'is_active' => true,
            ]);

            $roleId = (int) $validated['role_id'];
            DB::table('user_roles')->insert([
                'user_id' => $user->id,
                'role_id' => $roleId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $scopeType = $validated['scope_type'];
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
        });

        return redirect()->back()->with('success', 'User provisioned with Argon2id password and organizational scope.');
    }

    public function assignScope(Request $request, int $userId): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $this->scopeService->authorizePermission($actor, 'users.manage');

        $validated = $request->validate([
            'role_id' => ['required', 'integer', 'exists:roles,id'],
            'scope_type' => ['required', 'in:global,organization_group,company,legal_entity,branch,department'],
            'scope_id' => ['nullable', 'integer'],
            'include_children' => ['boolean'],
        ]);

        $now = now('UTC');
        $roleId = (int) $validated['role_id'];

        DB::table('user_roles')->updateOrInsert(
            ['user_id' => $userId, 'role_id' => $roleId],
            ['created_at' => $now, 'updated_at' => $now]
        );

        DB::table('user_scope_assignments')->insert([
            'user_id' => $userId,
            'role_id' => $roleId,
            'scope_type' => $validated['scope_type'],
            'scope_id' => $validated['scope_type'] === 'global' ? null : ($validated['scope_id'] ?? null),
            'include_children' => (bool) ($validated['include_children'] ?? true),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return redirect()->back()->with('success', 'Additional role & scope bound to user.');
    }
}
