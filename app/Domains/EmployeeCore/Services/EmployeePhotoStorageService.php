<?php

declare(strict_types=1);

namespace App\Domains\EmployeeCore\Services;

use App\Domains\Identity\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class EmployeePhotoStorageService
{
    /**
     * Resolve a stored profile_photo_path across canonical and legacy layouts.
     *
     * @return array{disk:'local'|'public',path:string,full_path:string,version:int}|null
     */
    public function resolveFile(?string $rawPath): ?array
    {
        $raw = trim((string) ($rawPath ?? ''));
        if ($raw === '' || str_contains($raw, "\0") || str_contains($raw, '\\') || str_contains($raw, '..')) {
            return null;
        }

        $clean = ltrim($raw, '/');
        if ($clean === '') {
            return null;
        }

        $localCandidates = [$clean];
        // Support files migrated out of accidental storage/app/private/private/...
        if (str_starts_with($clean, 'private/')) {
            $stripped = substr($clean, strlen('private/'));
            if ($stripped !== '') {
                $localCandidates[] = $stripped;
            }
        }

        foreach (array_unique($localCandidates) as $candidate) {
            $full = Storage::disk('local')->path($candidate);
            if (is_file($full)) {
                return [
                    'disk' => 'local',
                    'path' => $candidate,
                    'full_path' => $full,
                    'version' => (int) (@filemtime($full) ?: time()),
                ];
            }
        }

        $publicClean = preg_replace('#^storage/#', '', $clean) ?? $clean;
        if ($publicClean !== '' && ! str_contains($publicClean, '..')) {
            $fullPublic = Storage::disk('public')->path($publicClean);
            if (is_file($fullPublic)) {
                return [
                    'disk' => 'public',
                    'path' => $publicClean,
                    'full_path' => $fullPublic,
                    'version' => (int) (@filemtime($fullPublic) ?: time()),
                ];
            }
        }

        return null;
    }

    /**
     * Resolve a cache-busted avatar URL for ESS so Admin uploads, Onboarding approvals,
     * and ESS uploads always stay in sync.
     */
    public function resolveAvatarUrl(?object $employment, ?int $userId = null): ?string
    {
        if ($employment !== null && ! empty($employment->uuid)) {
            $resolved = $this->resolveFile($employment->profile_photo_path ?? null);
            if ($resolved !== null) {
                return "/employees/{$employment->uuid}/photo?v={$resolved['version']}";
            }
        }

        if ($userId !== null && $userId > 0) {
            $avatarPath = (string) (DB::table('system_settings')
                ->where('group', 'user_profile')
                ->where('key', "user_{$userId}_avatar")
                ->value('value') ?? '');

            $clean = ltrim(trim($avatarPath), '/');
            if ($clean !== '' && ! str_contains($clean, '..')) {
                $fullPublic = Storage::disk('public')->path($clean);
                if (is_file($fullPublic)) {
                    $ver = (int) (@filemtime($fullPublic) ?: time());

                    return asset('storage/' . $clean) . "?v={$ver}";
                }
            }
        }

        return null;
    }

    public function storeUploadedForPerson(int $personId, UploadedFile $file, string $personUuid): string
    {
        $ext = strtolower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: 'jpg');
        if (! in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            $ext = 'jpg';
        }

        $bytes = file_get_contents($file->getRealPath());
        if ($bytes === false) {
            throw new \RuntimeException('Failed to read uploaded profile photo.');
        }

        return $this->storeBytesForPerson($personId, $bytes, $ext, $personUuid);
    }

    public function storeBytesForPerson(int $personId, string $bytes, string $ext, string $personUuid): string
    {
        $safeExt = strtolower(preg_replace('/[^a-z0-9]/', '', $ext) ?: 'jpg');
        if (! in_array($safeExt, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            $safeExt = 'jpg';
        }

        $safeUuid = preg_replace('/[^a-zA-Z0-9_-]/', '', $personUuid) ?: "person_{$personId}";
        $key = 'avatars/' . $safeUuid . '_' . Str::lower(Str::random(8)) . '.' . $safeExt;
        $oldPath = (string) (DB::table('persons')->where('id', $personId)->value('profile_photo_path') ?? '');

        Storage::disk('local')->put($key, $bytes);
        @chmod(Storage::disk('local')->path($key), 0664);

        DB::table('persons')->where('id', $personId)->update([
            'profile_photo_path' => $key,
            'updated_at' => now('UTC'),
        ]);

        if ($oldPath !== '' && $oldPath !== $key) {
            $this->deleteStoredPhoto($oldPath);
        }

        $this->clearLinkedUserPublicAvatars($personId);

        return $key;
    }

    public function removeForPerson(int $personId): ?string
    {
        $oldPath = (string) (DB::table('persons')->where('id', $personId)->value('profile_photo_path') ?? '');

        if ($oldPath !== '') {
            $this->deleteStoredPhoto($oldPath);
        }

        DB::table('persons')->where('id', $personId)->update([
            'profile_photo_path' => null,
            'updated_at' => now('UTC'),
        ]);

        $this->clearLinkedUserPublicAvatars($personId);

        return $oldPath !== '' ? $oldPath : null;
    }

    public function storeStandaloneUserAvatar(User $user, UploadedFile $file): string
    {
        $oldPath = (string) (DB::table('system_settings')
            ->where('group', 'user_profile')
            ->where('key', "user_{$user->id}_avatar")
            ->value('value') ?? '');

        if ($oldPath !== '' && Storage::disk('public')->exists($oldPath)) {
            Storage::disk('public')->delete($oldPath);
        }

        $storedPublicPath = $file->store("avatars/{$user->uuid}", 'public');
        @chmod(Storage::disk('public')->path($storedPublicPath), 0664);

        $key = "user_{$user->id}_avatar";
        $existingId = DB::table('system_settings')->where('key', $key)->value('id');
        $now = now('UTC');

        if ($existingId !== null) {
            DB::table('system_settings')->where('id', (int) $existingId)->update([
                'value' => $storedPublicPath,
                'value_type' => 'string',
                'is_encrypted' => false,
                'updated_at' => $now,
            ]);
        } else {
            DB::table('system_settings')->insert([
                'group' => 'user_profile',
                'key' => $key,
                'value' => $storedPublicPath,
                'value_type' => 'string',
                'is_encrypted' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        return $storedPublicPath;
    }

    public function removeStandaloneUserAvatar(int $userId): void
    {
        $key = "user_{$userId}_avatar";
        $oldPublicPath = (string) (DB::table('system_settings')
            ->where('group', 'user_profile')
            ->where('key', $key)
            ->value('value') ?? '');

        if ($oldPublicPath !== '' && Storage::disk('public')->exists($oldPublicPath)) {
            Storage::disk('public')->delete($oldPublicPath);
        }

        DB::table('system_settings')
            ->where('group', 'user_profile')
            ->where('key', $key)
            ->delete();
    }

    public function clearLinkedUserPublicAvatars(int $personId): void
    {
        $userIds = DB::table('users')
            ->where('person_id', $personId)
            ->pluck('id')
            ->map(static fn($id): int => (int) $id)
            ->all();

        if ($userIds === []) {
            return;
        }

        $keys = array_map(static fn(int $uid): string => "user_{$uid}_avatar", $userIds);

        $storedPaths = DB::table('system_settings')
            ->where('group', 'user_profile')
            ->whereIn('key', $keys)
            ->pluck('value')
            ->all();

        foreach ($storedPaths as $publicPath) {
            $clean = ltrim(trim((string) $publicPath), '/');
            if ($clean !== '' && Storage::disk('public')->exists($clean)) {
                Storage::disk('public')->delete($clean);
            }
        }

        DB::table('system_settings')
            ->where('group', 'user_profile')
            ->whereIn('key', $keys)
            ->delete();
    }

    public function deleteStoredPhoto(?string $rawPath): void
    {
        $resolved = $this->resolveFile($rawPath);
        if ($resolved !== null) {
            Storage::disk($resolved['disk'])->delete($resolved['path']);
        }

        $clean = ltrim(trim((string) ($rawPath ?? '')), '/');
        if ($clean !== '' && ! str_contains($clean, '..')) {
            if (Storage::disk('local')->exists($clean)) {
                Storage::disk('local')->delete($clean);
            }
            if (Storage::disk('public')->exists($clean)) {
                Storage::disk('public')->delete($clean);
            }
        }
    }

    /**
     * Normalize a legacy double-nested private/photos/... record into avatars/{person_uuid}_{rand}.{ext}.
     */
    public function migrateLegacyNestedPhoto(int $personId): bool
    {
        $person = DB::table('persons')->where('id', $personId)->first(['id', 'uuid', 'profile_photo_path']);
        if ($person === null) {
            return false;
        }

        $current = trim((string) ($person->profile_photo_path ?? ''));
        if ($current === '' || ! str_starts_with(ltrim($current, '/'), 'private/')) {
            return false;
        }

        $resolved = $this->resolveFile($current);
        if ($resolved === null) {
            return false;
        }

        $bytes = file_get_contents($resolved['full_path']);
        if ($bytes === false) {
            return false;
        }

        $ext = pathinfo($resolved['full_path'], PATHINFO_EXTENSION) ?: 'png';
        $this->storeBytesForPerson((int) $person->id, $bytes, $ext, (string) ($person->uuid ?: "person_{$person->id}"));

        return true;
    }
}
