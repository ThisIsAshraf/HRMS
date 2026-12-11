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
        ]);

        $groupId = (int) DB::table('organization_groups')->value('id');
        if ($groupId === 0) {
            $usdId = (int) (DB::table('currencies')->where('code', 'USD')->value('id') ?? DB::table('currencies')->value('id'));
            $groupId = DB::table('organization_groups')->insertGetId([
                'uuid' => (string) Str::uuid(),
                'code' => 'NOOR-GRP',
                'name' => 'Noor Staffing Group',
                'default_currency_id' => $usdId,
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

        DB::table('companies')->insert([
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

        return redirect()->back()->with('success', "Company / Subsidiary '{$validated['name']}' ({$code}) created.");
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
}
