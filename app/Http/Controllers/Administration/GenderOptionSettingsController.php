<?php

declare(strict_types=1);

namespace App\Http\Controllers\Administration;

use App\Domains\Administration\Services\GenderOptionService;
use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class GenderOptionSettingsController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
        private readonly GenderOptionService $genderService,
    ) {}

    public function store(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $validated = $request->validate([
            'option_number' => ['nullable', 'string', 'max:40', 'unique:gender_options,option_number'],
            'code' => ['nullable', 'string', 'max:30'],
            'name' => ['required', 'string', 'max:100'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $rawCode = ! empty($validated['code'])
            ? Str::slug($validated['code'], '_')
            : Str::slug($validated['name'], '_');

        $code = substr($rawCode !== '' ? $rawCode : 'gender_opt', 0, 30);
        if (DB::table('gender_options')->where('code', $code)->exists()) {
            $suffix = '_' . substr((string) time(), -4);
            $code = substr($code, 0, 30 - strlen($suffix)) . $suffix;
        }

        $optionNumber = trim((string) ($validated['option_number'] ?? ''));
        if ($optionNumber === '') {
            $optionNumber = $this->genderService->nextOptionNumber();
        }

        $nextSort = array_key_exists('sort_order', $validated) && $validated['sort_order'] !== null
            ? (int) $validated['sort_order']
            : (((int) DB::table('gender_options')->max('sort_order')) + 1);

        DB::table('gender_options')->insert([
            'option_number' => $optionNumber,
            'code' => $code,
            'name' => trim($validated['name']),
            'sort_order' => $nextSort,
            'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : true,
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', "Gender option '{$validated['name']}' added.");
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $existing = DB::table('gender_options')->where('id', $id)->first();
        abort_if($existing === null, 404, 'Gender option not found.');

        $validated = $request->validate([
            'option_number' => ['required', 'string', 'max:40', Rule::unique('gender_options', 'option_number')->ignore($id)],
            'code' => ['required', 'string', 'max:30'],
            'name' => ['required', 'string', 'max:100'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $newCode = substr(Str::slug($validated['code'], '_'), 0, 30);
        if ($newCode === '') {
            return redirect()->back()->withErrors(['code' => 'Gender code cannot be empty.']);
        }

        $codeExists = DB::table('gender_options')
            ->where('code', $newCode)
            ->where('id', '!=', $id)
            ->exists();

        if ($codeExists) {
            return redirect()->back()->withErrors(['code' => "The gender code '{$newCode}' is already in use."]);
        }

        $oldCode = (string) $existing->code;
        $now = now('UTC');

        DB::transaction(static function () use ($id, $validated, $newCode, $oldCode, $existing, $now): void {
            DB::table('gender_options')->where('id', $id)->update([
                'option_number' => trim($validated['option_number']),
                'code' => $newCode,
                'name' => trim($validated['name']),
                'sort_order' => isset($validated['sort_order']) ? (int) $validated['sort_order'] : (int) $existing->sort_order,
                'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : (bool) $existing->is_active,
                'updated_at' => $now,
            ]);

            if ($newCode !== $oldCode && Schema::hasTable('persons')) {
                DB::table('persons')
                    ->where('gender_code', $oldCode)
                    ->update([
                        'gender_code' => $newCode,
                        'updated_at' => $now,
                    ]);
            }
        });

        return redirect()->back()->with('success', "Gender option '{$validated['name']}' updated.");
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $existing = DB::table('gender_options')->where('id', $id)->first();
        abort_if($existing === null, 404, 'Gender option not found.');

        $inUseCount = Schema::hasTable('persons')
            ? (int) DB::table('persons')
                ->where('gender_code', (string) $existing->code)
                ->whereNull('deleted_at')
                ->count()
            : 0;

        $clearAssigned = $request->boolean('clear_assigned');

        if ($inUseCount > 0 && ! $clearAssigned) {
            return redirect()->back()->with(
                'error',
                "Cannot delete '{$existing->name}': currently assigned to {$inUseCount} employee(s). Reassign them first or confirm unassign on delete."
            );
        }

        DB::transaction(static function () use ($id, $existing, $inUseCount, $clearAssigned): void {
            if ($inUseCount > 0 && $clearAssigned && Schema::hasTable('persons')) {
                DB::table('persons')
                    ->where('gender_code', (string) $existing->code)
                    ->update([
                        'gender_code' => null,
                        'updated_at' => now('UTC'),
                    ]);
            }

            DB::table('gender_options')->where('id', $id)->delete();
        });

        return redirect()->back()->with('success', "Gender option '{$existing->name}' deleted.");
    }
}
