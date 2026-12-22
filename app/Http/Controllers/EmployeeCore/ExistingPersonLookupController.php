<?php

declare(strict_types=1);

namespace App\Http\Controllers\EmployeeCore;

use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Administration\Services\SecurityAuditService;
use App\Domains\Administration\Services\SystemSettingsService;
use App\Domains\EmployeeCore\Services\EmployeeUserLifecycleSyncService;
use App\Domains\EmployeeCore\Services\ExistingPersonLookupService;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ExistingPersonLookupController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
        private readonly ExistingPersonLookupService $lookupService,
        private readonly SystemSettingsService $settingsService,
        private readonly EmployeeUserLifecycleSyncService $lifecycleSync,
        private readonly SecurityAuditService $securityAudit,
    ) {}

    public function search(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'employee.create');

        $q = trim((string) $request->query('q', ''));
        $page = max(1, (int) $request->query('page', 1));
        $perPage = $request->filled('per_page') ? (int) $request->query('per_page') : null;

        return response()->json(
            $this->lookupService->paginateLinkablePersons($user, $q, $page, $perPage),
        );
    }

    public function updatePolicy(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (! $this->scopeService->hasGlobalAdminRole($user)) {
            $this->scopeService->authorizePermission($user, 'audit.view');
        }

        $validated = $request->validate([
            'hire_allow_link_existing_person' => ['required', 'boolean'],
            'hire_existing_person_require_active' => ['required', 'boolean'],
            'hire_existing_person_per_page' => ['required', 'integer', 'min:5', 'max:50'],
        ]);

        $this->settingsService->upsertMany('hire_form', [
            'hire_allow_link_existing_person' => $validated['hire_allow_link_existing_person'] ? '1' : '0',
            'hire_existing_person_require_active' => $validated['hire_existing_person_require_active'] ? '1' : '0',
            'hire_existing_person_per_page' => (string) $validated['hire_existing_person_per_page'],
        ]);

        $this->securityAudit->recordMutation(
            actorUserId: $user->id,
            legalEntityId: null,
            auditableType: 'system_settings',
            auditableId: 1,
            action: 'settings.hire_form_policy.updated',
            oldValues: [],
            newValues: [
                'allow_link_existing_person' => (bool) $validated['hire_allow_link_existing_person'],
                'require_active_workforce' => (bool) $validated['hire_existing_person_require_active'],
                'per_page' => (int) $validated['hire_existing_person_per_page'],
            ],
        );

        return redirect()->back()->with('success', 'Hire Form existing-person linking policy saved.');
    }

    public function cleanupOrphans(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (! $this->scopeService->hasGlobalAdminRole($user)) {
            $this->scopeService->authorizePermission($user, 'audit.view');
        }

        $cleaned = $this->lifecycleSync->syncOrphanedDeletedEmployees();

        return redirect()->back()->with(
            'success',
            $cleaned > 0
                ? "Archived {$cleaned} orphaned deleted person/user record(s) so they no longer appear in selectors."
                : 'Directory is clean — no orphaned deleted person records were found.',
        );
    }
}
