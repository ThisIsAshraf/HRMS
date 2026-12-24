<?php

declare(strict_types=1);

namespace App\Http\Controllers\Administration;

use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Administration\Services\SystemSettingsService;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class EssPasswordPolicyController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
        private readonly SystemSettingsService $settingsService,
    ) {}

    public function update(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizeSettingsManage($user);

        $validated = $request->validate([
            'ess_allow_password_change' => ['required', 'in:0,1'],
            'ess_allow_admin_password_change' => ['nullable', 'in:0,1'],
        ]);

        $allowEss = $validated['ess_allow_password_change'] === '1' ? '1' : '0';
        $allowAdmin = ($validated['ess_allow_admin_password_change'] ?? '0') === '1' ? '1' : '0';

        $this->settingsService->upsertMany('sso', [
            'ess_allow_password_change' => $allowEss,
            'ess_allow_admin_password_change' => $allowAdmin,
        ]);

        $statusMsg = $allowEss === '1'
            ? 'Self-service password change enabled across ESS & Manager portals.'
            : 'Self-service password change hidden and disabled for employees & managers (SSO mode).';

        return redirect()->back()->with('success', $statusMsg);
    }
}