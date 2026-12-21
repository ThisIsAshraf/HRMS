<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Domains\Administration\Services\SecurityAuditService;
use App\Domains\Identity\Services\EnterpriseSsoService;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Throwable;

class SsoController extends Controller
{
    /** @var array<int, string> */
    private array $supportedProviders = ['google', 'microsoft'];

    public function __construct(
        private readonly SecurityAuditService $securityAudit,
        private readonly EnterpriseSsoService $ssoService,
    ) {}

    public function redirect(Request $request, string $provider): RedirectResponse
    {
        abort_unless(in_array($provider, $this->supportedProviders, true), 404);

        try {
            $url = $this->ssoService->buildRedirectUrl($request, $provider);
            return redirect()->away($url);
        } catch (Throwable $e) {
            return redirect()->route('login')->with('error', $e->getMessage());
        }
    }

    public function callback(Request $request, string $provider): RedirectResponse
    {
        abort_unless(in_array($provider, $this->supportedProviders, true), 404);

        $email = null;

        try {
            $profile = $this->ssoService->exchangeCodeForProfile($request, $provider);
            $email = $profile['email'];
            $user = $this->ssoService->resolveOrProvisionUser($provider, $profile);
        } catch (Throwable $e) {
            $this->securityAudit->recordLoginAttempt(null, $email, $provider, 'blocked', $e->getMessage());
            return redirect()->route('login')->with('error', $e->getMessage());
        }

        Auth::login($user, true);
        $request->session()->regenerate();
        $user->update(['last_login_at' => now('UTC')]);
        $this->securityAudit->recordLoginAttempt($user->id, $user->email, $provider, 'success');

        return redirect()->intended(route('dashboard'));
    }
}
