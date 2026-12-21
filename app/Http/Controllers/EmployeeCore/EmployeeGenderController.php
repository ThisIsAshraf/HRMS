<?php

declare(strict_types=1);

namespace App\Http\Controllers\EmployeeCore;

use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\EmployeeCore\Models\Employment;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class EmployeeGenderController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
    ) {}

    public function update(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $employment = Employment::where('uuid', $uuid)->firstOrFail();
        $this->scopeService->authorizePermission($user, 'employee.update', $employment->legal_entity_id);

        $validated = $request->validate([
            'gender_code' => ['nullable', 'string', 'max:30'],
        ]);

        $raw = trim((string) ($validated['gender_code'] ?? ''));
        $genderCode = $raw !== '' ? $raw : null;

        if ($genderCode !== null && Schema::hasTable('gender_options')) {
            $validOption = DB::table('gender_options')->where('code', $genderCode)->exists();
            $currentOnPerson = (string) (DB::table('persons')->where('id', $employment->person_id)->value('gender_code') ?? '');
            if (! $validOption && $genderCode !== $currentOnPerson) {
                return redirect()->back()->withErrors([
                    'gender_code' => 'Selected gender option is not configured in Site Settings.',
                ]);
            }
        }

        DB::table('persons')
            ->where('id', $employment->person_id)
            ->update([
                'gender_code' => $genderCode,
                'updated_at' => now('UTC'),
            ]);

        return redirect()->back()->with(
            'success',
            $genderCode !== null ? 'Employee gender updated.' : 'Employee gender cleared.'
        );
    }

    public function destroy(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $employment = Employment::where('uuid', $uuid)->firstOrFail();
        $this->scopeService->authorizePermission($user, 'employee.update', $employment->legal_entity_id);

        DB::table('persons')
            ->where('id', $employment->person_id)
            ->update([
                'gender_code' => null,
                'updated_at' => now('UTC'),
            ]);

        return redirect()->back()->with('success', 'Employee gender deleted/cleared.');
    }
}
