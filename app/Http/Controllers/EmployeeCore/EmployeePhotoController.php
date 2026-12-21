<?php

declare(strict_types=1);

namespace App\Http\Controllers\EmployeeCore;

use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\EmployeeCore\Models\Employment;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class EmployeePhotoController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
    ) {}

    public function store(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $employment = Employment::where('uuid', $uuid)->firstOrFail();
        $this->scopeService->authorizePermission($user, 'employee.update', $employment->legal_entity_id);

        $request->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ]);

        $personId = (int) $employment->person_id;
        $oldPath = (string) (DB::table('persons')->where('id', $personId)->value('profile_photo_path') ?? '');

        /** @var UploadedFile $photo */
        $photo = $request->file('photo');
        $ext = strtolower($photo->getClientOriginalExtension() ?: 'jpg');
        $key = "avatars/{$employment->uuid}.{$ext}";

        if ($oldPath !== '' && $oldPath !== $key && Storage::disk('local')->exists($oldPath)) {
            Storage::disk('local')->delete($oldPath);
        }

        $photo->storeAs('avatars', basename($key), 'local');

        DB::table('persons')->where('id', $personId)->update([
            'profile_photo_path' => $key,
            'updated_at' => now('UTC'),
        ]);

        // Clear any older ESS public avatar override so ESS immediately reflects the Admin-uploaded photo
        $this->clearLinkedUserPublicAvatars($personId);

        $this->recordAudit($user->id, $employment, 'employee.photo.updated', [
            'profile_photo_path' => $key,
        ]);

        return redirect()->back()->with('success', 'Employee profile photograph updated.');
    }

    public function destroy(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $employment = Employment::where('uuid', $uuid)->firstOrFail();
        $this->scopeService->authorizePermission($user, 'employee.update', $employment->legal_entity_id);

        $personId = (int) $employment->person_id;
        $oldPath = (string) (DB::table('persons')->where('id', $personId)->value('profile_photo_path') ?? '');

        if ($oldPath !== '') {
            if (Storage::disk('local')->exists($oldPath)) {
                Storage::disk('local')->delete($oldPath);
            }
            if (Storage::disk('public')->exists($oldPath)) {
                Storage::disk('public')->delete($oldPath);
            }
        }

        DB::table('persons')->where('id', $personId)->update([
            'profile_photo_path' => null,
            'updated_at' => now('UTC'),
        ]);

        $this->clearLinkedUserPublicAvatars($personId);

        $this->recordAudit($user->id, $employment, 'employee.photo.removed', [
            'removed_path' => $oldPath !== '' ? $oldPath : null,
        ]);

        return redirect()->back()->with('success', 'Employee profile photo removed.');
    }

    private function clearLinkedUserPublicAvatars(int $personId): void
    {
        $userIds = DB::table('users')
            ->where('person_id', $personId)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        if ($userIds === []) {
            return;
        }

        $keys = array_map(static fn (int $uid): string => "user_{$uid}_avatar", $userIds);

        $storedPaths = DB::table('system_settings')
            ->where('group', 'user_profile')
            ->whereIn('key', $keys)
            ->pluck('value')
            ->all();

        foreach ($storedPaths as $publicPath) {
            $clean = trim((string) $publicPath);
            if ($clean !== '' && Storage::disk('public')->exists($clean)) {
                Storage::disk('public')->delete($clean);
            }
        }

        DB::table('system_settings')
            ->where('group', 'user_profile')
            ->whereIn('key', $keys)
            ->delete();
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
            // Never block photo updates/removals if audit insert fails
        }
    }
}
