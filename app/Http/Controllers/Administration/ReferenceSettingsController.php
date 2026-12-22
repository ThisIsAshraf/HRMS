<?php

declare(strict_types=1);

namespace App\Http\Controllers\Administration;

use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Administration\Services\SecurityAuditService;
use App\Domains\Administration\Services\SystemSettingsService;
use App\Domains\EmployeeCore\Services\EmployeeReferenceService;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ReferenceSettingsController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
        private readonly SystemSettingsService $settingsService,
        private readonly EmployeeReferenceService $referenceService,
        private readonly SecurityAuditService $securityAudit,
    ) {}

    public function updateRules(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $validated = $request->validate([
            'reference_min_count' => ['required', 'integer', 'min:0', 'max:20'],
            'reference_max_count' => ['required', 'integer', 'min:0', 'max:50'],
            'reference_require_email_or_phone' => ['required', 'boolean'],
        ]);

        $min = (int) $validated['reference_min_count'];
        $max = (int) $validated['reference_max_count'];
        if ($max > 0 && $max < $min) {
            $max = $min;
        }

        $prev = $this->referenceService->settings();
        $this->settingsService->upsertMany('references', [
            'reference_min_count' => $min,
            'reference_max_count' => $max,
            'reference_require_email_or_phone' => $validated['reference_require_email_or_phone'] ? '1' : '0',
        ]);

        $this->securityAudit->recordMutation(
            actorUserId: $user->id,
            legalEntityId: null,
            auditableType: 'system_settings',
            auditableId: 1,
            action: 'settings.reference_rules.updated',
            oldValues: [
                'min_count' => $prev['min_count'],
                'max_count' => $prev['max_count'],
                'require_email_or_phone' => $prev['require_email_or_phone'],
            ],
            newValues: [
                'min_count' => $min,
                'max_count' => $max,
                'require_email_or_phone' => (bool) $validated['reference_require_email_or_phone'],
                'summary' => sprintf(
                    'Rules updated: Min %d, Max %s, Contact %s',
                    $min,
                    $max === 0 ? 'Unlimited' : (string) $max,
                    $validated['reference_require_email_or_phone'] ? 'Required' : 'Optional',
                ),
            ],
        );

        return redirect()->back()->with('success', 'Employee reference rules saved.');
    }

    public function storeType(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'code' => ['nullable', 'string', 'max:80'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $cfg = $this->referenceService->settings();
        $types = $cfg['types'];

        $rawCode = trim((string) ($validated['code'] ?? ''));
        $code = Str::slug($rawCode !== '' ? $rawCode : $validated['name'], '_');
        if ($code === '') {
            throw ValidationException::withMessages(['name' => 'Please enter a valid reference type name.']);
        }

        foreach ($types as $t) {
            if ($t['code'] === $code) {
                throw ValidationException::withMessages(['code' => "Reference type code '{$code}' already exists."]);
            }
        }

        $types[] = [
            'code' => $code,
            'name' => trim($validated['name']),
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ];

        $this->persistTypes($user, $types, "Added reference type: {$validated['name']} ({$code})");

        return redirect()->back()->with('success', "Reference type '{$validated['name']}' added.");
    }

    public function updateType(Request $request, string $code): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'is_active' => ['required', 'boolean'],
        ]);

        $cfg = $this->referenceService->settings();
        $types = $cfg['types'];
        $found = false;

        foreach ($types as &$t) {
            if ($t['code'] === $code) {
                $t['name'] = trim($validated['name']);
                $t['is_active'] = (bool) $validated['is_active'];
                $found = true;
                break;
            }
        }
        unset($t);

        abort_unless($found, 404, 'Reference type not found.');

        $activeCount = count(array_filter($types, static fn (array $t): bool => $t['is_active']));
        if ($activeCount === 0) {
            throw ValidationException::withMessages(['is_active' => 'At least one reference type must remain active.']);
        }

        $this->persistTypes($user, $types, "Updated reference type: {$validated['name']} ({$code})");

        return redirect()->back()->with('success', "Reference type '{$validated['name']}' updated.");
    }

    public function destroyType(Request $request, string $code): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $cfg = $this->referenceService->settings();
        $remaining = array_values(array_filter(
            $cfg['types'],
            static fn (array $t): bool => $t['code'] !== $code,
        ));

        abort_if(count($remaining) === count($cfg['types']), 404, 'Reference type not found.');

        if ($remaining === []) {
            throw ValidationException::withMessages(['code' => 'Cannot delete the last remaining reference type.']);
        }

        $activeCount = count(array_filter($remaining, static fn (array $t): bool => $t['is_active']));
        if ($activeCount === 0) {
            $remaining[0]['is_active'] = true;
        }

        $this->persistTypes($user, $remaining, "Deleted reference type: {$code}");

        return redirect()->back()->with('success', "Reference type '{$code}' removed.");
    }

    /**
     * @param  list<array{code:string,name:string,is_active:bool}>  $types
     */
    private function persistTypes(User $user, array $types, string $summary): void
    {
        $this->settingsService->upsertMany('references', [
            'reference_types_json' => (string) json_encode(array_values($types), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);

        $this->securityAudit->recordMutation(
            actorUserId: $user->id,
            legalEntityId: null,
            auditableType: 'system_settings',
            auditableId: 1,
            action: 'settings.reference_rules.updated',
            oldValues: [],
            newValues: ['summary' => $summary, 'types_count' => count($types)],
        );
    }
}
