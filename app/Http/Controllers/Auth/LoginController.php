<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Domains\Administration\Services\SecurityAuditService;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class LoginController extends Controller
{
    public function __construct(
        private readonly SecurityAuditService $securityAudit,
    ) {}

    public function create(): Response
    {
        return Inertia::render('Auth/Login', [
            'ssoEnabled' => [
                'google' => filled(config('services.google.client_id')),
                'microsoft' => filled(config('services.microsoft.client_id')),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'remember' => ['boolean'],
        ]);

        $throttleKey = Str::transliterate(Str::lower($credentials['email']) . '|' . $request->ip());

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            $this->securityAudit->recordLoginAttempt(null, $credentials['email'], 'password', 'blocked', 'rate_limited');

            throw ValidationException::withMessages([
                'email' => "Too many login attempts. Please try again in {$seconds} seconds.",
            ]);
        }

        /** @var User|null $user */
        $user = User::where('email', $credentials['email'])->first();

        if (! $user || ! $user->is_active) {
            RateLimiter::hit($throttleKey);
            $this->securityAudit->recordLoginAttempt($user?->id, $credentials['email'], 'password', 'failed', 'invalid_or_inactive');

            throw ValidationException::withMessages([
                'email' => 'These credentials do not match an active account.',
            ]);
        }

        $plainPassword = (string) $credentials['password'];
        $storedHash = (string) $user->getAuthPassword();
        $passwordValid = false;

        if ($storedHash !== '') {
            if (str_starts_with($storedHash, '$2y$') || str_starts_with($storedHash, '$2a$') || str_starts_with($storedHash, '$2b$')) {
                $passwordValid = password_verify($plainPassword, $storedHash);
            } else {
                $passwordValid = Hash::check($plainPassword, $storedHash);
            }
        }

        if (! $passwordValid) {
            RateLimiter::hit($throttleKey);
            $this->securityAudit->recordLoginAttempt($user->id, $credentials['email'], 'password', 'failed', 'invalid_password');

            throw ValidationException::withMessages([
                'email' => 'These credentials do not match an active account.',
            ]);
        }

        // Transparently rehash legacy Bcrypt passwords to the configured default hash driver (e.g. argon2id)
        if (Hash::needsRehash($storedHash)) {
            DB::table('users')
                ->where('id', $user->id)
                ->update([
                    'password' => Hash::make($plainPassword),
                    'updated_at' => now('UTC'),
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
                ->contains(static fn($m): bool => strlen((string) $m->encrypted_secret) >= 16);

            if ($hasConfirmedTotp) {
                Auth::logout();
                $request->session()->put('mfa_pending_user_id', $user->id);
                $request->session()->put('mfa_remember', (bool) ($credentials['remember'] ?? false));
                $this->securityAudit->recordLoginAttempt($user->id, $user->email, 'password', 'mfa_required');

                return redirect()->route('mfa.challenge');
            }

            // Auto-heal orphaned mfa_enabled flag when mfa_methods row is missing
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
