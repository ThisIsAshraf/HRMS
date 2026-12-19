<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Domains\Administration\Services\SecurityAuditService;
use App\Domains\Identity\Models\MfaMethod;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use PragmaRX\Google2FA\Google2FA;

class MfaController extends Controller
{
    public function __construct(
        private readonly SecurityAuditService $securityAudit,
    ) {}

    public function showSetup(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $google2fa = new Google2FA();

        $secret = $request->session()->get('mfa_setup_secret');
        if (! is_string($secret) || $secret === '') {
            $secret = $google2fa->generateSecretKey(32);
            $request->session()->put('mfa_setup_secret', $secret);
        }

        $otpAuthUrl = $google2fa->getQRCodeUrl(
            config('app.name', 'Enterprise HRMS'),
            $user->email,
            $secret
        );

        $writer = new Writer(new ImageRenderer(new RendererStyle(200), new SvgImageBackEnd()));
        $qrCodeSvg = $writer->writeString($otpAuthUrl);

        return Inertia::render('Auth/MfaSetup', [
            'secret' => $secret,
            'qrCodeSvg' => $qrCodeSvg,
            'mfaEnabled' => $user->mfa_enabled,
        ]);
    }

    public function confirmSetup(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'digits:6'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $secret = (string) $request->session()->get('mfa_setup_secret');
        $google2fa = new Google2FA();

        if ($secret === '' || ! $google2fa->verifyKey($secret, $validated['code'])) {
            throw ValidationException::withMessages([
                'code' => 'The 6-digit verification code is invalid. Please try again.',
            ]);
        }

        MfaMethod::updateOrCreate(
            ['user_id' => $user->id, 'method_type' => 'totp'],
            [
                'encrypted_secret' => $secret,
                'is_primary' => true,
                'confirmed_at' => now('UTC'),
            ]
        );

        $user->update(['mfa_enabled' => true]);
        $request->session()->forget('mfa_setup_secret');

        return redirect()->route('dashboard')->with('success', 'Two-factor authentication (TOTP) is now enabled.');
    }

    public function showChallenge(Request $request): Response|RedirectResponse
    {
        $pendingUserId = $request->session()->get('mfa_pending_user_id');
        if (! $pendingUserId) {
            return redirect()->route('login');
        }

        /** @var User|null $user */
        $user = User::find($pendingUserId);
        /** @var MfaMethod|null $method */
        $method = $user?->mfaMethods()->where('method_type', 'totp')->whereNotNull('confirmed_at')->first();

        // Auto-heal: if mfa_enabled is true but no valid TOTP record exists, reset and let user in
        if ($user && (! $method || strlen((string) $method->encrypted_secret) < 16)) {
            $remember = (bool) $request->session()->pull('mfa_remember', false);
            $request->session()->forget('mfa_pending_user_id');

            $user->update(['mfa_enabled' => false]);
            MfaMethod::where('user_id', $user->id)->where('method_type', 'totp')->delete();

            Auth::login($user, $remember);
            $request->session()->regenerate();
            $user->update(['last_login_at' => now('UTC')]);

            return redirect()->route('mfa.setup')->with('error', 'Your previous MFA record was missing or incomplete and has been reset. Please re-enroll if needed.');
        }

        return Inertia::render('Auth/MfaChallenge');
    }

    public function verifyChallenge(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'digits:6'],
        ]);

        $pendingUserId = $request->session()->get('mfa_pending_user_id');
        if (! $pendingUserId) {
            return redirect()->route('login');
        }

        /** @var User|null $user */
        $user = User::find($pendingUserId);
        /** @var MfaMethod|null $method */
        $method = $user?->mfaMethods()->where('method_type', 'totp')->whereNotNull('confirmed_at')->first();

        if (! $user) {
            return redirect()->route('login');
        }

        // Auto-heal if TOTP secret is missing or corrupted
        if (! $method || strlen((string) $method->encrypted_secret) < 16) {
            $remember = (bool) $request->session()->pull('mfa_remember', false);
            $request->session()->forget('mfa_pending_user_id');

            $user->update(['mfa_enabled' => false]);
            MfaMethod::where('user_id', $user->id)->where('method_type', 'totp')->delete();

            Auth::login($user, $remember);
            $request->session()->regenerate();
            $user->update(['last_login_at' => now('UTC')]);

            return redirect()->route('mfa.setup')->with('error', 'Your previous MFA record was missing or incomplete and has been reset. Please re-enroll if needed.');
        }

        $google2fa = new Google2FA();
        if (! $google2fa->verifyKey((string) $method->encrypted_secret, $validated['code'], 2)) {
            $this->securityAudit->recordLoginAttempt($user->id, $user->email, 'mfa', 'failed', 'invalid_totp');

            throw ValidationException::withMessages([
                'code' => 'Invalid authenticator code.',
            ]);
        }

        $remember = (bool) $request->session()->pull('mfa_remember', false);
        $request->session()->forget('mfa_pending_user_id');

        Auth::login($user, $remember);
        $request->session()->regenerate();

        $method->update(['last_used_at' => now('UTC')]);
        $user->update(['last_login_at' => now('UTC')]);
        $this->securityAudit->recordLoginAttempt($user->id, $user->email, 'mfa', 'success');

        return redirect()->intended(route('dashboard'));
    }

    public function disable(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $storedHash = (string) $user->getAuthPassword();

        if ($storedHash === '' || ! password_verify($validated['current_password'], $storedHash)) {
            throw ValidationException::withMessages([
                'current_password' => 'Your current password is incorrect.',
            ]);
        }

        MfaMethod::where('user_id', $user->id)->where('method_type', 'totp')->delete();
        $user->update(['mfa_enabled' => false]);
        $request->session()->forget('mfa_setup_secret');

        $this->securityAudit->recordLoginAttempt($user->id, $user->email, 'mfa', 'disabled', 'self_disabled');

        return redirect()->route('mfa.setup')->with('success', 'Two-factor authentication (TOTP MFA) has been disabled.');
    }
}
