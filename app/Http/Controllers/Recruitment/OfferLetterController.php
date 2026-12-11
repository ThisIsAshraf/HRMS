<?php

declare(strict_types=1);

namespace App\Http\Controllers\Recruitment;

use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Identity\Models\User;
use App\Domains\Recruitment\Services\OfferLetterDocumentService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Throwable;

class OfferLetterController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
        private readonly OfferLetterDocumentService $offerService,
    ) {}

    public function store(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'recruitment.manage');

        $validated = $request->validate([
            'candidate_name' => ['required', 'string', 'max:180'],
            'candidate_address' => ['required', 'string', 'max:400'],
            'candidate_email' => ['required', 'email', 'max:191'],
            'candidate_phone' => ['required', 'string', 'max:60'],
            'position' => ['required', 'string', 'max:180'],
            'start_date' => ['required', 'string', 'max:160'],
            'reporting_to' => ['required', 'string', 'max:220'],
            'monthly_rate' => ['required', 'string', 'max:120'],
            'offer_date' => ['required', 'date'],
            'send_email_immediately' => ['nullable', 'boolean'],
        ]);

        $uuid = $this->offerService->createOfferDocument($user->id, [
            'candidate_name' => $validated['candidate_name'],
            'candidate_address' => $validated['candidate_address'],
            'candidate_email' => $validated['candidate_email'],
            'candidate_phone' => $validated['candidate_phone'],
            'position' => $validated['position'],
            'start_date' => $validated['start_date'],
            'reporting_to' => $validated['reporting_to'],
            'monthly_rate' => $validated['monthly_rate'],
            'offer_date' => $validated['offer_date'],
        ]);

        if (! empty($validated['send_email_immediately'])) {
            try {
                $sentTo = $this->offerService->emailOfferLetter($uuid);

                return redirect()->back()->with('success', "4-Page Offer Letter PDF generated and emailed to {$sentTo}.");
            } catch (Throwable $e) {
                return redirect()->back()->with('error', "Offer Letter generated, but SMTP send failed: {$e->getMessage()}");
            }
        }

        return redirect()->back()->with('success', "4-Page Offer Letter generated for {$validated['candidate_name']}.");
    }

    public function downloadPdf(Request $request, string $uuid): HttpResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'recruitment.manage');

        $bundle = $this->offerService->buildPdfBundle($uuid);

        return $bundle['pdf']->download($bundle['filename']);
    }

    public function email(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'recruitment.manage');

        try {
            $bundle = $this->offerService->buildPdfBundle($uuid);
            $sentTo = $this->offerService->emailOfferLetter($uuid);

            return redirect()->back()->with('success', "Offer Letter PDF ({$bundle['filename']}) emailed to {$sentTo}.");
        } catch (Throwable $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }
}
