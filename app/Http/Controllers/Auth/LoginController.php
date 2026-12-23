<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Domains\Administration\Services\SecurityAuditService;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Services\PortablePasswordService;
use App\Domains\Identity\Services\SignInPolicyService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class LoginController extends Controller
{
    public function __construct(
        private readonly SecurityAuditService $securityAudit,
        private readonly PortablePasswordService $portablePasswords,
        private readonly SignInPolicyService $signInPolicy,
    ) {}

    public function create(): Response
    {
        return Inertia::render('Auth/Login', [
            'ssoEnabled' => [
                'google' => filled(config('services.google.client_id')),
                'microsoft' => filled(config('services.microsoft.client_id')),
            ],
            'passwordLoginEnabled' => $this->signInPolicy->isPasswordLoginEnabled(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        if (! $this->signInPolicy->isPasswordLoginEnabled()) {
            $email = Str::lower(trim((string) $request->input('email', '')));
            $this->securityAudit->recordLoginAttempt(null, $email !== '' ? $email : null, 'password', 'blocked', 'password_login_disabled');

            return redirect()->route('login')->with('error', 'Password sign-in is disabled. Use your organization SSO.');
        }

        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'remember' => ['boolean'],
        ]);

        $email = Str::lower(trim($credentials['email']));
        $throttleKey = Str::transliterate($email.'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            $this->securityAudit->recordLoginAttempt(null, $email, 'password', 'blocked', 'rate_limited');

            throw ValidationException::withMessages([
                'email' => "Too many login attempts. Please try again in {$seconds} seconds.",
            ]);
        }

        /** @var User|null $user */
        $user = User::query()->whereRaw('LOWER(TRIM(email)) = ?', [$email])->first();

        if (! $user || ! $user->is_active) {
            RateLimiter::hit($throttleKey);
            $this->securityAudit->recordLoginAttempt($user?->id, $email, 'password', 'failed', 'invalid_or_inactive');

            throw ValidationException::withMessages([
                'email' => 'These credentials do not match an active account.',
            ]);
        }

        $plainPassword = (string) $credentials['password'];
        if (! $this->portablePasswords->verifyAndUpgradeUser($user, $plainPassword)) {
            RateLimiter::hit($throttleKey);
            $this->securityAudit->recordLoginAttempt($user->id, $email, 'password', 'failed', 'invalid_password');

            throw ValidationException::withMessages([
                'email' => 'These credentials do not match an active account.',
            ]);
        }

        if (! $this->signInPolicy->userAllowsPasswordLogin($user)) {
            RateLimiter::hit($throttleKey);
            $this->securityAudit->recordLoginAttempt($user->id, $email, 'password', 'blocked', 'sso_only');

            throw ValidationException::withMessages([
                'email' => 'This account must sign in with SSO.',
            ]);
        }

        Auth::login($user, (bool) ($credentials['remember'] ?? false));

        RateLimiter::clear($throttleKey);
        $request->session()->regenerate();

        if ($user->mfa_enabled) {
            $hasConfirmedTotp = $user->mfaMethods()
                ->where('method_type', 'totp')
                ->whereNotNull('confirmed_at')
                ->get()
                ->contains(static fn ($m): bool => strlen((string) $m->encrypted_secret) >= 16);

            if ($hasConfirmedTotp) {
                Auth::logout();
                $request->session()->put('mfa_pending_user_id', $user->id);
                $request->session()->put('mfa_remember', (bool) ($credentials['remember'] ?? false));
                $this->securityAudit->recordLoginAttempt($user->id, $user->email, 'password', 'mfa_required');

                return redirect()->route('mfa.challenge');
            }

            $user->update(['mfa_enabled' => false]);
        }

        $user->update(['last_login_at' => now('UTC')]);
        $this->securityAudit->recordLoginAttempt($user->id, $user->email, 'password', 'success');

        $roleCodes = $user->roles()->pluck('code')->all();
        $hasAdminRole = array_intersect($roleCodes, [
            'global_super_admin',
            'global_hr_admin',
            'regional_hr_manager',
            'country_hr_manager',
            'branch_hr_manager',
            'payroll_admin',
            'finance_officer',
            'it_admin',
            'auditor',
        ]) !== [];

        if (! $hasAdminRole) {
            if (array_intersect($roleCodes, ['department_manager', 'reporting_manager']) !== []) {
                return redirect()->intended('/approvals');
            }

            return redirect()->intended('/ess');
        }

        $request->session()->forget('url.intended');

        return redirect()->to(route('dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
