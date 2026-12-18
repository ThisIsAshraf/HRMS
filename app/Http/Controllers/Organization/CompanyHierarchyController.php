<?php

declare(strict_types=1);

namespace App\Http\Controllers\Organization;

use App\Domains\Administration\Services\CodeSequenceService;
use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class CompanyHierarchyController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
        private readonly CodeSequenceService $sequenceService,
    ) {}

    public function store(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'org.manage');

        $validated = $request->validate([
            'code' => ['nullable', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:200'],
            'company_type' => ['required', 'in:parent,subsidiary'],
            'parent_company_id' => ['nullable', 'integer', 'exists:companies,id'],
            'country_ids' => ['nullable', 'array'],
            'country_ids.*' => ['integer', 'exists:countries,id'],
            'starter_departments' => ['nullable', 'string', 'max:500'],
        ]);

        $groupId = (int) DB::table('organization_groups')->value('id');
        if ($groupId === 0) {
            $usdId = DB::table('currencies')->where('code', 'USD')->value('id')
                ?? DB::table('currencies')->value('id');

            if ($usdId === null) {
                return redirect()->back()->with(
                    'error',
                    'Setup Prerequisite Required: Please add at least one Currency (e.g., USD) and Country in the "Countries & Currencies" tab before creating your Head Office or Subsidiaries.'
                );
            }

            $groupId = DB::table('organization_groups')->insertGetId([
                'uuid' => (string) Str::uuid(),
                'code' => 'NOOR-GRP',
                'name' => 'Noor Staffing Group',
                'default_currency_id' => (int) $usdId,
                'status' => 'active',
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]);
        }

        $code = strtoupper(trim((string) ($validated['code'] ?? '')));
        if ($code === '') {
            $prefix = $validated['company_type'] === 'parent' ? 'HQ' : 'SUB';
            $code = $this->sequenceService->generateOrgUnitCode('companies', $prefix, $validated['name']);
        }

        $parentId = null;
        if ($validated['company_type'] === 'subsidiary') {
            $parentId = ! empty($validated['parent_company_id'])
                ? (int) $validated['parent_company_id']
                : (DB::table('companies')->where('company_type', 'parent')->value('id') ?: null);
        }

        $companyId = DB::table('companies')->insertGetId([
            'organization_group_id' => $groupId,
            'parent_company_id' => $parentId,
            'uuid' => (string) Str::uuid(),
            'name' => trim($validated['name']),
            'code' => $code,
            'company_type' => $validated['company_type'],
            'status' => 'active',
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        $countryIds = array_values(array_unique(array_map('intval', $validated['country_ids'] ?? [])));
        $deptNames = array_values(array_filter(array_map('trim', explode(',', (string) ($validated['starter_departments'] ?? '')))));

        if ($countryIds !== []) {
            $this->provisionEntitiesAndDepartments($companyId, $code, trim($validated['name']), $countryIds, $deptNames);
        }

        return redirect()->back()->with('success', "Company / Subsidiary '{$validated['name']}' ({$code}) created and provisioned.");
    }

    public function provision(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'org.manage');

        $company = DB::table('companies')->where('id', $id)->first();
        abort_if($company === null, 404);

        $validated = $request->validate([
            'country_ids' => ['required', 'array', 'min:1'],
            'country_ids.*' => ['integer', 'exists:countries,id'],
            'starter_departments' => ['nullable', 'string', 'max:500'],
        ]);

        $countryIds = array_values(array_unique(array_map('intval', $validated['country_ids'])));
        $deptNames = array_values(array_filter(array_map('trim', explode(',', (string) ($validated['starter_departments'] ?? '')))));

        $this->provisionEntitiesAndDepartments((int) $company->id, (string) $company->code, (string) $company->name, $countryIds, $deptNames);

        return redirect()->back()->with('success', "Country Legal Entities, Offices & Departments provisioned for '{$company->name}'.");
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'org.manage');

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:200'],
            'company_type' => ['required', 'in:parent,subsidiary'],
            'parent_company_id' => ['nullable', 'integer', 'exists:companies,id'],
        ]);

        $parentId = $validated['company_type'] === 'subsidiary' && ! empty($validated['parent_company_id']) && (int) $validated['parent_company_id'] !== $id
            ? (int) $validated['parent_company_id']
            : null;

        DB::table('companies')->where('id', $id)->update([
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'company_type' => $validated['company_type'],
            'parent_company_id' => $parentId,
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', 'Company / Subsidiary updated.');
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'org.manage');

        try {
            DB::table('companies')->where('id', $id)->delete();

            return redirect()->back()->with('success', 'Company / Subsidiary deleted.');
        } catch (Throwable) {
            return redirect()->back()->with('error', 'Cannot delete company while child subsidiaries or legal entities are linked to it.');
        }
    }

    /**
     * @param  array<int, int>  $countryIds
     * @param  array<int, string>  $deptNames
     */
    private function provisionEntitiesAndDepartments(int $companyId, string $companyCode, string $companyName, array $countryIds, array $deptNames): void
    {
        $now = now('UTC');
        $fallbackCurrencyId = (int) (DB::table('currencies')->where('code', 'USD')->value('id') ?? DB::table('currencies')->value('id'));

        foreach ($countryIds as $countryId) {
            $country = DB::table('countries')->where('id', $countryId)->first();
            if ($country === null) {
                continue;
            }

            $iso2 = strtoupper((string) ($country->iso2 ?? 'XX'));
            $tz = (string) ($country->default_timezone ?: 'UTC');
            $currId = (int) ($country->default_currency_id ?: $fallbackCurrencyId);

            $existingLe = DB::table('legal_entities')
                ->where('company_id', $companyId)
                ->where('country_id', $countryId)
                ->whereNull('deleted_at')
                ->first();

            if ($existingLe === null) {
                $leCode = $this->sequenceService->generateOrgUnitCode('legal_entities', "LE-{$iso2}-{$companyCode}");
                $leId = DB::table('legal_entities')->insertGetId([
                    'uuid' => (string) Str::uuid(),
                    'company_id' => $companyId,
                    'country_id' => $countryId,
                    'base_currency_id' => $currId,
                    'code' => $leCode,
                    'legal_name' => "{$companyName} ({$country->name})",
                    'timezone' => $tz,
                    'status' => 'active',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } else {
                $leId = (int) $existingLe->id;
                $leCode = (string) $existingLe->code;
            }

            $existingBranch = DB::table('branches')
                ->where('legal_entity_id', $leId)
                ->whereNull('deleted_at')
                ->first();

            if ($existingBranch === null) {
                $brCode = $this->sequenceService->generateOrgUnitCode('branches', "BR-{$iso2}", $companyName);
                $brId = DB::table('branches')->insertGetId([
                    'uuid' => (string) Str::uuid(),
                    'legal_entity_id' => $leId,
                    'country_id' => $countryId,
                    'code' => $brCode,
                    'name' => "{$companyName} {$country->name} Office",
                    'timezone' => $tz,
                    'is_head_office' => true,
                    'status' => 'active',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } else {
                $brId = (int) $existingBranch->id;
            }

            foreach ($deptNames as $dName) {
                $existsDept = DB::table('departments')
                    ->where('legal_entity_id', $leId)
                    ->where('name', $dName)
                    ->whereNull('deleted_at')
                    ->exists();

                if (! $existsDept) {
                    $dCode = $this->sequenceService->generateOrgUnitCode('departments', $iso2, $dName);
                    DB::table('departments')->insert([
                        'uuid' => (string) Str::uuid(),
                        'legal_entity_id' => $leId,
                        'branch_id' => $brId,
                        'code' => $dCode,
                        'name' => $dName,
                        'status' => 'active',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }
    }
}
