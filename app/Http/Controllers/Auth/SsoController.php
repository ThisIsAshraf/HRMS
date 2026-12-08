<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Domains\Administration\Services\SecurityAuditService;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Models\UserIdentity;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Throwable;

class SsoController extends Controller
{
    /** @var array<int, string> */
    private array $supportedProviders = ['google', 'microsoft'];

    public function __construct(
        private readonly SecurityAuditService $securityAudit,
    ) {}

    public function redirect(string $provider): RedirectResponse
    {
        abort_unless(in_array($provider, $this->supportedProviders, true), 404);

        return Socialite::driver($provider)->redirect();
    }

    public function callback(Request $request, string $provider): RedirectResponse
    {
        abort_unless(in_array($provider, $this->supportedProviders, true), 404);

        try {
            $socialUser = Socialite::driver($provider)->user();
        } catch (Throwable) {
            $this->securityAudit->recordLoginAttempt(null, null, $provider, 'failed', 'oauth_callback_error');

            return redirect()->route('login')->with('error', 'Single Sign-On authentication failed. Please try again.');
        }

        $email = $socialUser->getEmail();
        $subjectId = (string) $socialUser->getId();

        $identity = UserIdentity::where('provider', $provider)
            ->where('provider_subject_id', $subjectId)
            ->first();

        /** @var User|null $user */
        $user = $identity !== null
            ? $identity->user
            : ($email ? User::where('email', $email)->first() : null);

        if (! $user || ! $user->is_active) {
            $this->securityAudit->recordLoginAttempt($user?->id, $email, $provider, 'blocked', 'unprovisioned_sso_account');

            return redirect()->route('login')->with('error', 'No active HRMS account is provisioned for this corporate identity.');
        }

        UserIdentity::updateOrCreate(
            ['provider' => $provider, 'provider_subject_id' => $subjectId],
            [
                'user_id' => $user->id,
                'provider_email' => $email,
                'access_token' => $socialUser->token ?? null,
                'refresh_token' => $socialUser->refreshToken ?? null,
            ]
        );

        Auth::login($user, true);
        $request->session()->regenerate();
        $user->update(['last_login_at' => now('UTC')]);
        $this->securityAudit->recordLoginAttempt($user->id, $user->email, $provider, 'success');

        return redirect()->intended(route('dashboard'));
    }
}
