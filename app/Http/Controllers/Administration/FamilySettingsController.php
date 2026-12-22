<?php

declare(strict_types=1);

namespace App\Http\Controllers\Administration;

use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Administration\Services\SecurityAuditService;
use App\Domains\Administration\Services\SystemSettingsService;
use App\Domains\EmployeeCore\Services\EmployeeFamilyRecordService;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class FamilySettingsController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
        private readonly SystemSettingsService $settingsService,
        private readonly EmployeeFamilyRecordService $familyService,
        private readonly SecurityAuditService $securityAudit,
    ) {}

    public function updateRules(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $validated = $request->validate([
            'family_ec_max_count' => ['required', 'integer', 'min:0', 'max:50'],
            'family_dep_max_count' => ['required', 'integer', 'min:0', 'max:50'],
            'family_max_photo_mb' => ['required', 'integer', 'min:1', 'max:15'],
            'family_require_address' => ['required', 'boolean'],
            'family_require_identifier' => ['required', 'boolean'],
            'family_require_dependent_phone' => ['required', 'boolean'],
            'family_require_photo' => ['required', 'boolean'],
        ]);

        $this->settingsService->upsertMany('family_records', [
            'family_ec_max_count' => (int) $validated['family_ec_max_count'],
            'family_dep_max_count' => (int) $validated['family_dep_max_count'],
            'family_max_photo_mb' => (int) $validated['family_max_photo_mb'],
            'family_require_address' => $validated['family_require_address'] ? '1' : '0',
            'family_require_identifier' => $validated['family_require_identifier'] ? '1' : '0',
            'family_require_dependent_phone' => $validated['family_require_dependent_phone'] ? '1' : '0',
            'family_require_photo' => $validated['family_require_photo'] ? '1' : '0',
        ]);

        $summary = sprintf(
            'Updated rules: Address=%s, ID/NID=%s, DepPhone=%s, Photo=%s (Max %dMB)',
            $validated['family_require_address'] ? 'Req' : 'Opt',
            $validated['family_require_identifier'] ? 'Req' : 'Opt',
            $validated['family_require_dependent_phone'] ? 'Req' : 'Opt',
            $validated['family_require_photo'] ? 'Req' : 'Opt',
            (int) $validated['family_max_photo_mb'],
        );

        $this->logChange($user, $summary);

        return redirect()->back()->with('success', 'Emergency contact & dependent collection rules saved.');
    }

    public function storeIdentifierType(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'code' => ['nullable', 'string', 'max:60'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $types = $this->familyService->settings()['identifier_types'];
        $rawCode = trim((string) ($validated['code'] ?? ''));
        $code = Str::slug($rawCode !== '' ? $rawCode : $validated['name'], '_');

        if ($code === '') {
            throw ValidationException::withMessages(['name' => 'Please enter a valid ID type name.']);
        }

        foreach ($types as $t) {
            if ($t['code'] === $code) {
                throw ValidationException::withMessages(['code' => "ID type code '{$code}' already exists."]);
            }
        }

        $types[] = [
            'code' => $code,
            'name' => trim($validated['name']),
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ];

        $this->persistIdentifierTypes($user, $types, "Added ID document type: {$validated['name']} ({$code})");

        return redirect()->back()->with('success', "ID document type '{$validated['name']}' added.");
    }

    public function updateIdentifierType(Request $request, string $code): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'is_active' => ['required', 'boolean'],
        ]);

        $types = $this->familyService->settings()['identifier_types'];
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

        abort_unless($found, 404, 'ID document type not found.');

        if (count(array_filter($types, static fn (array $t): bool => $t['is_active'])) === 0) {
            throw ValidationException::withMessages(['is_active' => 'At least one ID document type must remain active.']);
        }

        $this->persistIdentifierTypes($user, $types, "Updated ID document type: {$validated['name']} ({$code})");

        return redirect()->back()->with('success', "ID document type '{$validated['name']}' updated.");
    }

    public function destroyIdentifierType(Request $request, string $code): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $current = $this->familyService->settings()['identifier_types'];
        $remaining = array_values(array_filter(
            $current,
            static fn (array $t): bool => $t['code'] !== $code,
        ));

        abort_if(count($remaining) === count($current), 404, 'ID document type not found.');

        if ($remaining === []) {
            throw ValidationException::withMessages(['code' => 'Cannot remove the last remaining ID document type.']);
        }

        if (count(array_filter($remaining, static fn (array $t): bool => $t['is_active'])) === 0) {
            $remaining[0]['is_active'] = true;
        }

        $this->persistIdentifierTypes($user, $remaining, "Deleted ID document type: {$code}");

        return redirect()->back()->with('success', "ID document type '{$code}' removed.");
    }

    public function storeRelationship(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'code' => ['nullable', 'string', 'max:50'],
        ]);

        $rawCode = trim((string) ($validated['code'] ?? ''));
        $code = Str::slug($rawCode !== '' ? $rawCode : $validated['name'], '_');
        if ($code === '') {
            throw ValidationException::withMessages(['name' => 'Please enter a valid relationship name.']);
        }

        if (DB::table('relationships')->where('code', $code)->exists()) {
            throw ValidationException::withMessages(['code' => "Relationship code '{$code}' already exists."]);
        }

        DB::table('relationships')->insert([
            'code' => $code,
            'name' => trim($validated['name']),
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        $this->logChange($user, "Added family relationship option: {$validated['name']} ({$code})");

        return redirect()->back()->with('success', "Relationship '{$validated['name']}' added.");
    }

    public function updateRelationship(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
        ]);

        $existing = DB::table('relationships')->where('id', $id)->first();
        abort_if($existing === null, 404, 'Relationship option not found.');

        DB::table('relationships')->where('id', $id)->update([
            'name' => trim($validated['name']),
            'updated_at' => now('UTC'),
        ]);

        $this->logChange($user, "Renamed family relationship '{$existing->code}' to '{$validated['name']}'");

        return redirect()->back()->with('success', "Relationship '{$validated['name']}' updated.");
    }

    public function destroyRelationship(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $existing = DB::table('relationships')->where('id', $id)->first();
        abort_if($existing === null, 404, 'Relationship option not found.');

        $usedInEc = DB::table('emergency_contacts')->where('relationship_id', $id)->count();
        $usedInDep = DB::table('dependents')->where('relationship_id', $id)->count();
        if (($usedInEc + $usedInDep) > 0) {
            return redirect()->back()->with(
                'error',
                "Cannot delete '{$existing->name}' because it is assigned to " . ($usedInEc + $usedInDep) . ' emergency contact / dependent record(s).',
            );
        }

        if (DB::table('relationships')->count() <= 1) {
            return redirect()->back()->with('error', 'At least one relationship option must remain.');
        }

        DB::table('relationships')->where('id', $id)->delete();
        $this->logChange($user, "Deleted unused family relationship option: {$existing->name} ({$existing->code})");

        return redirect()->back()->with('success', "Relationship '{$existing->name}' deleted.");
    }

    /**
     * @param  list<array{code:string,name:string,is_active:bool}>  $types
     */
    private function persistIdentifierTypes(User $user, array $types, string $summary): void
    {
        $this->settingsService->upsertMany('family_records', [
            'family_identifier_types_json' => (string) json_encode(array_values($types), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);

        $this->logChange($user, $summary);
    }

    private function logChange(User $user, string $summary): void
    {
        $this->securityAudit->recordMutation(
            actorUserId: $user->id,
            legalEntityId: null,
            auditableType: 'system_settings',
            auditableId: 1,
            action: 'settings.family_rules.updated',
            oldValues: [],
            newValues: ['summary' => $summary],
        );
    }
}
