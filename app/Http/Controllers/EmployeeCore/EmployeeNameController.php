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
use Illuminate\Support\Str;
use Throwable;

class EmployeeNameController extends Controller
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
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'preferred_name' => ['nullable', 'string', 'max:100'],
            'sync_user_name' => ['nullable', 'boolean'],
        ]);

        $person = DB::table('persons')->where('id', $employment->person_id)->first();
        abort_if($person === null, 404, 'Person record not found.');

        $firstName = trim($validated['first_name']);
        $middleName = trim((string) ($validated['middle_name'] ?? ''));
        $lastName = trim((string) ($validated['last_name'] ?? ''));
        $preferredName = trim((string) ($validated['preferred_name'] ?? ''));
        $syncUserName = array_key_exists('sync_user_name', $validated) ? (bool) $validated['sync_user_name'] : true;

        $oldFull = trim(implode(' ', array_filter([
            (string) ($person->first_name ?? ''),
            (string) ($person->middle_name ?? ''),
            (string) ($person->last_name ?? ''),
        ])));
        $newFull = trim(implode(' ', array_filter([$firstName, $middleName, $lastName])));
        $now = now('UTC');

        DB::transaction(static function () use ($employment, $firstName, $middleName, $lastName, $preferredName, $syncUserName, $newFull, $now): void {
            DB::table('persons')->where('id', $employment->person_id)->update([
                'first_name' => $firstName,
                'middle_name' => $middleName !== '' ? $middleName : null,
                'last_name' => $lastName !== '' ? $lastName : null,
                'preferred_name' => $preferredName !== '' ? $preferredName : null,
                'updated_at' => $now,
            ]);

            if ($syncUserName && $newFull !== '' && Schema::hasTable('users')) {
                DB::table('users')
                    ->where('person_id', $employment->person_id)
                    ->whereNull('deleted_at')
                    ->update([
                        'name' => $newFull,
                        'updated_at' => $now,
                    ]);
            }
        });

        $this->recordAudit($user->id, $employment, 'employee.name.updated', [
            'old_name' => $oldFull,
            'new_name' => $newFull,
            'preferred_name' => $preferredName !== '' ? $preferredName : null,
        ]);

        return redirect()->back()->with('success', "Employee name updated to {$newFull}.");
    }

    public function clearField(Request $request, string $uuid, string $field): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $employment = Employment::where('uuid', $uuid)->firstOrFail();
        $this->scopeService->authorizePermission($user, 'employee.update', $employment->legal_entity_id);

        abort_unless(
            in_array($field, ['middle_name', 'last_name', 'preferred_name'], true),
            422,
            'Only middle_name, last_name, or preferred_name can be cleared. First name is required.'
        );

        $person = DB::table('persons')->where('id', $employment->person_id)->first();
        abort_if($person === null, 404);

        $now = now('UTC');

        DB::transaction(static function () use ($employment, $person, $field, $now): void {
            DB::table('persons')->where('id', $employment->person_id)->update([
                $field => null,
                'updated_at' => $now,
            ]);

            if (in_array($field, ['middle_name', 'last_name'], true) && Schema::hasTable('users')) {
                $parts = [
                    (string) ($person->first_name ?? ''),
                    $field === 'middle_name' ? '' : (string) ($person->middle_name ?? ''),
                    $field === 'last_name' ? '' : (string) ($person->last_name ?? ''),
                ];
                $newFull = trim(implode(' ', array_filter($parts)));
                if ($newFull !== '') {
                    DB::table('users')
                        ->where('person_id', $employment->person_id)
                        ->whereNull('deleted_at')
                        ->update(['name' => $newFull, 'updated_at' => $now]);
                }
            }
        });

        $label = Str::headline($field);
        $this->recordAudit($user->id, $employment, 'employee.name.field_cleared', ['cleared_field' => $field]);

        return redirect()->back()->with('success', "{$label} cleared.");
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function recordAudit(int $actorUserId, Employment $employment, string $action, array $values): void
    {
        if (! Schema::hasTable('audit_logs')) {
            return;
        }

        try {
            DB::table('audit_logs')->insert([
                'uuid' => (string) Str::uuid(),
                'actor_user_id' => $actorUserId,
                'legal_entity_id' => $employment->legal_entity_id,
                'action' => $action,
                'auditable_type' => 'employment',
                'auditable_id' => $employment->id,
                'new_values' => (string) json_encode($values),
                'occurred_at' => now('UTC'),
            ]);
        } catch (Throwable) {
            // Never fail name save if audit insert fails
        }
    }
}
