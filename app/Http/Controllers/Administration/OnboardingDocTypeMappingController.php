<?php

declare(strict_types=1);

namespace App\Http\Controllers\Administration;

use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Identity\Models\User;
use App\Domains\Recruitment\Services\OnboardingDocumentTypeMappingService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class OnboardingDocTypeMappingController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
        private readonly OnboardingDocumentTypeMappingService $mappingService,
    ) {}

    public function update(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizeSettingsManage($user);

        $validated = $request->validate([
            'nid_id' => ['required', 'integer', 'exists:document_types,id'],
            'passport_id' => ['required', 'integer', 'exists:document_types,id'],
            'birth_certificate_id' => ['required', 'integer', 'exists:document_types,id'],
            'checkbook_id' => ['required', 'integer', 'exists:document_types,id'],
            'fallback_id' => ['required', 'integer', 'exists:document_types,id'],
        ]);

        $this->mappingService->updateMapping($user, $validated);

        return redirect()->back()->with('success', 'Onboarding document type mapping saved.');
    }
}
