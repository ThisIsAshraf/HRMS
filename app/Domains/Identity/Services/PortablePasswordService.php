<?php

declare(strict_types=1);

namespace App\Domains\Identity\Services;

use App\Domains\EmployeeCore\Services\EmployeeAccountProvisioningService;
use App\Domains\Identity\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class PortablePasswordService
{
    /** @var list<string> */
    private const KNOWN_DEFAULT_ADMIN_PASSWORDS = [
        'Admin@123456',
        'Admin@123',
        'admin123',
        'password',
        'Noor@123456',
        'Noor@2026',
        '123456',
        '654321',
    ];

    /**
     * Always generate a 60-character $2y$ bcrypt hash portable across Windows XAMPP and Rocky Linux.
     */
    public function make(#[\SensitiveParameter] string $plain, ?int $rounds = null): string
    {
        $cost = $rounds ?? (int) config('hashing.bcrypt.rounds', 12);
        $cost = max(4, min(15, $cost > 0 ? $cost : 12));

        return password_hash($plain, PASSWORD_BCRYPT, ['cost' => $cost]);
    }

    public function isPortableBcrypt(string $storedHash): bool
    {
        return str_starts_with($storedHash, '$2y$') && strlen($storedHash) === 60;
    }

    public function isSupportedByCurrentRuntime(string $storedHash): bool
    {
        $clean = trim($storedHash);
        if ($clean === '') {
            return false;
        }

        if (
            str_starts_with($clean, '$2y$')
            || str_starts_with($clean, '$2a$')
            || str_starts_with($clean, '$2b$')
        ) {
            return strlen($clean) >= 59;
        }

        $info = password_get_info($clean);
        if (($info['algoName'] ?? 'unknown') !== 'unknown' && ($info['algo'] ?? 0) !== 0 && ($info['algo'] ?? null) !== null) {
            return true;
        }

        if (str_starts_with($clean, '$argon2id$') || str_starts_with($clean, '$argon2i$')) {
            if (function_exists('sodium_crypto_pwhash_str_verify') && str_contains($clean, ',p=1$')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Verify plaintext password against $2y$, $2a$, $2b$, $argon2id$, or $argon2i$ across Windows & Linux.
     */
    public function verify(#[\SensitiveParameter] string $plain, string $storedHash): bool
    {
        $clean = trim($storedHash);
        if ($clean === '' || $plain === '') {
            return false;
        }

        $normalized = str_starts_with($clean, '$2b$')
            ? '$2y$' . substr($clean, 4)
            : $clean;

        $info = password_get_info($normalized);
        if (($info['algoName'] ?? 'unknown') !== 'unknown' && ($info['algo'] ?? 0) !== 0 && ($info['algo'] ?? null) !== null) {
            return password_verify($plain, $normalized);
        }

        // Fallback for Linux PHP builds compiled without --with-password-argon2 (uses ext-sodium / libsodium)
        if (str_starts_with($clean, '$argon2id$') || str_starts_with($clean, '$argon2i$')) {
            if (function_exists('sodium_crypto_pwhash_str_verify')) {
                try {
                    if (sodium_crypto_pwhash_str_verify($clean, $plain)) {
                        return true;
                    }
                } catch (Throwable) {
                    return false;
                }
            }
        }

        return false;
    }

    /**
     * Verify user password and transparently upgrade any legacy/Argon2 hash to portable $2y$ bcrypt.
     */
    public function verifyAndUpgradeUser(User $user, #[\SensitiveParameter] string $plain): bool
    {
        $storedHash = (string) $user->getAuthPassword();
        if (! $this->verify($plain, $storedHash)) {
            return false;
        }

        if (! $this->isPortableBcrypt($storedHash)) {
            $upgraded = $this->make($plain);
            DB::table('users')->where('id', $user->id)->update([
                'password' => $upgraded,
                'updated_at' => now('UTC'),
            ]);
            $user->password = $upgraded;
        }

        return true;
    }

    /**
     * Ensure admin@noorstaffing.com is active, holds Global Super Admin + Global Scope,
     * clears rate-limit blocks, and converts non-portable hashes to $2y$ bcrypt.
     *
     * @return array{admin_email:string,admin_status:string,upgraded_users:int,rate_limits_cleared:int}
     */
    public function ensureAdminAndRepairUnverifiableHashes(
        #[\SensitiveParameter] ?string $explicitAdminPassword = null,
        bool $resetAdminIfUnsupported = false,
        ?string $fallbackPriorBcryptHash = null,
    ): array {
        $adminEmail = 'admin@noorstaffing.com';
        $now = now('UTC');

        if (! Schema::hasTable('users')) {
            return [
                'admin_email' => $adminEmail,
                'admin_status' => 'users_table_missing',
                'upgraded_users' => 0,
                'rate_limits_cleared' => 0,
            ];
        }

        $admin = DB::table('users')
            ->whereRaw('LOWER(TRIM(email)) = ?', [$adminEmail])
            ->first();

        if ($admin === null) {
            $initialPw = ($explicitAdminPassword !== null && trim($explicitAdminPassword) !== '')
                ? trim($explicitAdminPassword)
                : 'Admin@123456';

            $adminId = (int) DB::table('users')->insertGetId([
                'uuid' => (string) Str::uuid(),
                'person_id' => null,
                'name' => 'Global Administrator',
                'email' => $adminEmail,
                'email_verified_at' => $now,
                'password' => $this->make($initialPw),
                'preferred_locale' => 'en',
                'timezone' => 'UTC',
                'is_active' => 1,
                'mfa_enabled' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $admin = DB::table('users')->where('id', $adminId)->first();
            $adminStatus = 'created_portable_bcrypt';
        } else {
            DB::table('users')->where('id', $admin->id)->update([
                'email' => $adminEmail,
                'is_active' => 1,
                'deleted_at' => null,
                'updated_at' => $now,
            ]);

            $currentHash = trim((string) ($admin->password ?? ''));
            $adminStatus = 'already_portable_bcrypt';

            if ($explicitAdminPassword !== null && trim($explicitAdminPassword) !== '') {
                DB::table('users')->where('id', $admin->id)->update([
                    'password' => $this->make(trim($explicitAdminPassword)),
                    'updated_at' => $now,
                ]);
                $adminStatus = 'explicit_password_set_as_portable_bcrypt';
            } elseif (! $this->isPortableBcrypt($currentHash)) {
                $matchedPlain = null;
                foreach (self::KNOWN_DEFAULT_ADMIN_PASSWORDS as $candidate) {
                    if ($this->verify($candidate, $currentHash)) {
                        $matchedPlain = $candidate;
                        break;
                    }
                }

                if ($matchedPlain !== null) {
                    DB::table('users')->where('id', $admin->id)->update([
                        'password' => $this->make($matchedPlain),
                        'updated_at' => $now,
                    ]);
                    $adminStatus = 'converted_existing_password_to_portable_bcrypt';
                } elseif ($this->isSupportedByCurrentRuntime($currentHash)) {
                    $adminStatus = 'custom_argon2_supported_will_auto_upgrade_on_next_login';
                } elseif ($fallbackPriorBcryptHash !== null && $this->isPortableBcrypt($fallbackPriorBcryptHash)) {
                    DB::table('users')->where('id', $admin->id)->update([
                        'password' => $fallbackPriorBcryptHash,
                        'updated_at' => $now,
                    ]);
                    $adminStatus = 'restored_prior_server_portable_bcrypt';
                } elseif ($resetAdminIfUnsupported) {
                    DB::table('users')->where('id', $admin->id)->update([
                        'password' => $this->make('Admin@123456'),
                        'updated_at' => $now,
                    ]);
                    $adminStatus = 'reset_unsupported_hash_to_Admin@123456';
                } else {
                    $adminStatus = 'UNSUPPORTED_ARGON2_INSTALL_PHP_SODIUM_OR_PASS_PASSWORD_FLAG';
                }
            }
        }

        // Ensure Global Super Admin role, Global Scope, and Local Identity
        if ($admin !== null) {
            $superRoleId = Schema::hasTable('roles')
                ? (int) (DB::table('roles')->where('code', 'global_super_admin')->value('id') ?? 0)
                : 0;

            if ($superRoleId > 0 && Schema::hasTable('user_roles')) {
                DB::table('user_roles')->updateOrInsert(
                    ['user_id' => $admin->id, 'role_id' => $superRoleId],
                    ['effective_to' => null, 'created_at' => $now, 'updated_at' => $now]
                );
            }

            if (Schema::hasTable('user_scope_assignments')) {
                $hasGlobal = DB::table('user_scope_assignments')
                    ->where('user_id', $admin->id)
                    ->where('scope_type', 'global')
                    ->exists();
                if (! $hasGlobal) {
                    DB::table('user_scope_assignments')->insert([
                        'user_id' => $admin->id,
                        'role_id' => $superRoleId > 0 ? $superRoleId : null,
                        'scope_type' => 'global',
                        'scope_id' => null,
                        'include_children' => 1,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }

            if (Schema::hasTable('user_identities')) {
                DB::table('user_identities')->updateOrInsert(
                    ['user_id' => $admin->id, 'provider' => 'local'],
                    [
                        'provider_subject_id' => (string) ($admin->uuid ?: Str::uuid()),
                        'provider_email' => $adminEmail,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]
                );
            }
        }

        // Upgrade non-portable employee/manager default hashes ($argon2 -> $2y$)
        $upgradedUsers = 0;
        $otherUsers = DB::table('users')
            ->whereNull('deleted_at')
            ->where('email', '!=', $adminEmail)
            ->get(['id', 'person_id', 'password']);

        $mgrRoleIds = Schema::hasTable('roles')
            ? DB::table('roles')->whereIn('code', ['department_manager', 'reporting_manager', 'manager'])->pluck('id')->map(static fn ($i): int => (int) $i)->all()
            : [];

        foreach ($otherUsers as $u) {
            $pw = trim((string) ($u->password ?? ''));
            if ($this->isPortableBcrypt($pw)) {
                continue;
            }

            if ($this->verify(EmployeeAccountProvisioningService::DEFAULT_EMPLOYEE_PASSWORD, $pw)) {
                DB::table('users')->where('id', $u->id)->update([
                    'password' => $this->make(EmployeeAccountProvisioningService::DEFAULT_EMPLOYEE_PASSWORD),
                    'updated_at' => $now,
                ]);
                $upgradedUsers++;
                continue;
            }

            if ($this->verify(EmployeeAccountProvisioningService::DEFAULT_MANAGER_PASSWORD, $pw)) {
                DB::table('users')->where('id', $u->id)->update([
                    'password' => $this->make(EmployeeAccountProvisioningService::DEFAULT_MANAGER_PASSWORD),
                    'updated_at' => $now,
                ]);
                $upgradedUsers++;
                continue;
            }

            if (! $this->isSupportedByCurrentRuntime($pw) && $u->person_id !== null) {
                $empIds = Schema::hasTable('employments')
                    ? DB::table('employments')->where('person_id', (int) $u->person_id)->whereNull('deleted_at')->pluck('id')->all()
                    : [];
                $isMgr = ($empIds !== [] && Schema::hasTable('assignment_managers') && DB::table('assignment_managers')->whereIn('manager_employment_id', $empIds)->whereNull('effective_to')->exists())
                    || ($mgrRoleIds !== [] && Schema::hasTable('user_roles') && DB::table('user_roles')->where('user_id', $u->id)->whereIn('role_id', $mgrRoleIds)->exists());

                $fallbackDefault = $isMgr
                    ? EmployeeAccountProvisioningService::DEFAULT_MANAGER_PASSWORD
                    : EmployeeAccountProvisioningService::DEFAULT_EMPLOYEE_PASSWORD;

                DB::table('users')->where('id', $u->id)->update([
                    'password' => $this->make($fallbackDefault),
                    'updated_at' => $now,
                ]);
                $upgradedUsers++;
            }
        }

        // Clear any login rate-limiter lockouts for admin@noorstaffing.com
        $clearedLimits = 0;
        foreach (['127.0.0.1', '::1', '192.168.68.101', '192.168.68.132'] as $ip) {
            RateLimiter::clear(Str::transliterate($adminEmail . '|' . $ip));
        }
        if (Schema::hasTable('cache')) {
            $clearedLimits = DB::table('cache')
                ->where('key', 'like', '%admin@noorstaffing.com%')
                ->delete();
        }

        return [
            'admin_email' => $adminEmail,
            'admin_status' => $adminStatus,
            'upgraded_users' => $upgradedUsers,
            'rate_limits_cleared' => $clearedLimits,
        ];
    }
}
