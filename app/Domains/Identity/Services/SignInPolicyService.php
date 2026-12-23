<?php

declare(strict_types=1);

namespace App\Domains\Identity\Services;

use App\Domains\Identity\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SignInPolicyService
{
    public const MODE_PASSWORD_SSO = 'password_sso';

    public const MODE_PASSWORD_ONLY = 'password_only';

    public const MODE_SSO_ONLY = 'sso_only';

    public function isPasswordLoginEnabled(): bool
    {
        return (bool) config('auth.password_login_enabled', true);
    }

    public function signinModeForUser(User $user): string
    {
        if (! Schema::hasTable('system_settings')) {
            return self::MODE_PASSWORD_SSO;
        }

        $mode = (string) (DB::table('system_settings')
            ->where('group', 'user_auth')
            ->where('key', 'user_'.$user->id.'_signin')
            ->value('value') ?? self::MODE_PASSWORD_SSO);

        if (! in_array($mode, [self::MODE_PASSWORD_SSO, self::MODE_PASSWORD_ONLY, self::MODE_SSO_ONLY], true)) {
            return self::MODE_PASSWORD_SSO;
        }

        return $mode;
    }

    public function userAllowsPasswordLogin(User $user): bool
    {
        if (! $this->isPasswordLoginEnabled()) {
            return false;
        }

        return $this->signinModeForUser($user) !== self::MODE_SSO_ONLY;
    }

    public function userAllowsSsoLogin(User $user): bool
    {
        return $this->signinModeForUser($user) !== self::MODE_PASSWORD_ONLY;
    }
}
