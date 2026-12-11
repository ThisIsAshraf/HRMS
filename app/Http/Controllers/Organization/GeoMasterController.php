<?php

declare(strict_types=1);

namespace App\Http\Controllers\Organization;

use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

class GeoMasterController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
    ) {}

    public function storeCountry(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'org.manage');

        $validated = $request->validate([
            'iso2' => ['required', 'string', 'size:2'],
            'iso3' => ['required', 'string', 'size:3'],
            'name' => ['required', 'string', 'max:120'],
            'phone_code' => ['required', 'string', 'max:15'],
            'default_currency_id' => ['nullable', 'integer', 'exists:currencies,id'],
            'default_timezone' => ['required', 'string', 'max:80'],
        ]);

        DB::table('countries')->updateOrInsert(
            ['iso2' => strtoupper(trim($validated['iso2']))],
            [
                'iso3' => strtoupper(trim($validated['iso3'])),
                'name' => trim($validated['name']),
                'phone_code' => trim($validated['phone_code']),
                'default_currency_id' => $validated['default_currency_id'] ?: null,
                'default_timezone' => trim($validated['default_timezone']),
                'is_active' => true,
                'updated_at' => now('UTC'),
                'created_at' => now('UTC'),
            ]
        );

        return redirect()->back()->with('success', "Country '{$validated['name']}' saved.");
    }

    public function updateCountry(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'org.manage');

        $validated = $request->validate([
            'iso2' => ['required', 'string', 'size:2'],
            'iso3' => ['required', 'string', 'size:3'],
            'name' => ['required', 'string', 'max:120'],
            'phone_code' => ['required', 'string', 'max:15'],
            'default_currency_id' => ['nullable', 'integer', 'exists:currencies,id'],
            'default_timezone' => ['required', 'string', 'max:80'],
        ]);

        DB::table('countries')->where('id', $id)->update([
            'iso2' => strtoupper(trim($validated['iso2'])),
            'iso3' => strtoupper(trim($validated['iso3'])),
            'name' => trim($validated['name']),
            'phone_code' => trim($validated['phone_code']),
            'default_currency_id' => $validated['default_currency_id'] ?: null,
            'default_timezone' => trim($validated['default_timezone']),
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', 'Country updated.');
    }

    public function destroyCountry(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'org.manage');

        try {
            DB::table('countries')->where('id', $id)->delete();

            return redirect()->back()->with('success', 'Country removed.');
        } catch (Throwable) {
            return redirect()->back()->with('error', 'Cannot delete country while legal entities, branches, or employee addresses reference it.');
        }
    }

    public function storeCurrency(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'org.manage');

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:10'],
            'name' => ['required', 'string', 'max:100'],
            'symbol' => ['required', 'string', 'max:10'],
            'decimal_places' => ['nullable', 'integer', 'min:0', 'max:4'],
        ]);

        DB::table('currencies')->updateOrInsert(
            ['code' => strtoupper(trim($validated['code']))],
            [
                'name' => trim($validated['name']),
                'symbol' => trim($validated['symbol']),
                'decimal_places' => (int) ($validated['decimal_places'] ?? 2),
                'is_active' => true,
                'updated_at' => now('UTC'),
                'created_at' => now('UTC'),
            ]
        );

        return redirect()->back()->with('success', "Currency '{$validated['code']}' saved.");
    }

    public function updateCurrency(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'org.manage');

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:10'],
            'name' => ['required', 'string', 'max:100'],
            'symbol' => ['required', 'string', 'max:10'],
            'decimal_places' => ['nullable', 'integer', 'min:0', 'max:4'],
        ]);

        DB::table('currencies')->where('id', $id)->update([
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'symbol' => trim($validated['symbol']),
            'decimal_places' => (int) ($validated['decimal_places'] ?? 2),
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', 'Currency updated.');
    }

    public function destroyCurrency(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'org.manage');

        try {
            DB::table('currencies')->where('id', $id)->delete();

            return redirect()->back()->with('success', 'Currency removed.');
        } catch (Throwable) {
            return redirect()->back()->with('error', 'Cannot delete currency while legal entities or payroll records reference it.');
        }
    }
}
