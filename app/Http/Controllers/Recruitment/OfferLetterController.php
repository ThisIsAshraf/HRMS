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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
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
            'cc_emails' => ['nullable', 'string', 'max:500'],
            'bcc_emails' => ['nullable', 'string', 'max:500'],
            'send_email_immediately' => ['nullable', 'boolean'],
            'extra_attachments.*' => ['nullable', 'file', 'max:20480'],
        ]);

        $created = $this->offerService->createOfferDocument($user->id, [
            'candidate_name' => $validated['candidate_name'],
            'candidate_address' => $validated['candidate_address'],
            'candidate_email' => $validated['candidate_email'],
            'candidate_phone' => $validated['candidate_phone'],
            'position' => $validated['position'],
            'start_date' => $validated['start_date'],
            'reporting_to' => $validated['reporting_to'],
            'monthly_rate' => $validated['monthly_rate'],
            'offer_date' => $validated['offer_date'],
            'cc_emails' => $validated['cc_emails'] ?? '',
            'bcc_emails' => $validated['bcc_emails'] ?? '',
        ]);

        $signUrl = url("/offer/sign/{$created['sign_token']}");

        if (! empty($validated['send_email_immediately'])) {
            try {
                $files = $request->file('extra_attachments', []);
                $sentTo = $this->offerService->emailOfferLetter(
                    uuid: $created['uuid'],
                    ccRaw: $validated['cc_emails'] ?? null,
                    bccRaw: $validated['bcc_emails'] ?? null,
                    uploadedFiles: is_array($files) ? $files : [],
                );

                return redirect()->back()->with('success', "Offer Letter {$created['offer_number']} emailed to {$sentTo} | E-Sign Link: {$signUrl}");
            } catch (Throwable $e) {
                Log::warning('Offer letter initial email failed', [
                    'uuid' => $created['uuid'],
                    'error' => $e->getMessage(),
                ]);

                return redirect()->back()->with('error', "Offer Letter generated (Sign Link: {$signUrl}), but SMTP failed: {$e->getMessage()}");
            }
        }

        return redirect()->back()->with('success', "Offer Letter {$created['offer_number']} generated | Candidate E-Sign Link: {$signUrl}");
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

        $validated = $request->validate([
            'to_email' => ['nullable', 'email', 'max:191'],
            'cc_emails' => ['nullable', 'string', 'max:500'],
            'bcc_emails' => ['nullable', 'string', 'max:500'],
            'subject' => ['nullable', 'string', 'max:250'],
            'body' => ['nullable', 'string', 'max:3000'],
            'extra_attachments.*' => ['nullable', 'file', 'max:20480'],
        ]);

        try {
            $bundle = $this->offerService->buildPdfBundle($uuid);
            $files = $request->file('extra_attachments', []);
            $sentTo = $this->offerService->emailOfferLetter(
                uuid: $uuid,
                overrideTo: $validated['to_email'] ?? null,
                ccRaw: $validated['cc_emails'] ?? null,
                bccRaw: $validated['bcc_emails'] ?? null,
                customSubject: $validated['subject'] ?? null,
                customBody: $validated['body'] ?? null,
                uploadedFiles: is_array($files) ? $files : [],
            );

            return redirect()->back()->with('success', "Offer Letter ({$bundle['filename']}) + attachments emailed to {$sentTo}.");
        } catch (Throwable $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    public function showPublicSign(string $token): Response
    {
        $bundle = $this->offerService->buildPdfBundle($token);

        return Inertia::render('Recruitment/OfferPublicSign', [
            'token' => $token,
            'record' => $bundle['record'],
            'tpl' => $bundle['tpl'],
        ]);
    }

    public function submitPublicSign(Request $request, string $token): RedirectResponse
    {
        $validated = $request->validate([
            'print_name' => ['required', 'string', 'max:180'],
            'signature_type' => ['required', 'in:drawn,typed'],
            'signature_data' => ['required', 'string', 'max:250000'],
        ]);

        $result = $this->offerService->recordCandidateSignature(
            token: $token,
            printName: $validated['print_name'],
            signatureType: $validated['signature_type'],
            signatureData: $validated['signature_data'],
            ipAddress: (string) $request->ip(),
        );

        $record = $result['record'];
        $uuid = (string) ($record['uuid'] ?? '');

        if ($result['already_signed'] && ! empty($record['signed_notified_at'])) {
            return redirect()->back()->with('success', 'This Offer Letter was already digitally signed and recorded.');
        }

        if ($uuid !== '') {
            try {
                $this->offerService->emailOfferLetter(
                    uuid: $uuid,
                    isSignedConfirmation: true,
                );
                $this->offerService->markSignedNotificationResult($uuid);
            } catch (Throwable $e) {
                Log::warning('Signed offer letter confirmation email failed', [
                    'uuid' => $uuid,
                    'error' => $e->getMessage(),
                ]);
                try {
                    $this->offerService->markSignedNotificationResult($uuid, $e->getMessage());
                } catch (Throwable) {
                    // Never block candidate signature response
                }
            }
        }

        return redirect()->back()->with('success', 'Thank you! Your Offer Letter and Remote IT Policy have been digitally signed and recorded.');
    }

    public function downloadPublicSignedPdf(string $token): HttpResponse
    {
        $bundle = $this->offerService->buildPdfBundle($token);

        return $bundle['pdf']->download($bundle['filename']);
    }

    public function destroy(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $isGlobalAdmin = $user->roles()->where('code', 'global_super_admin')->exists();
        abort_unless($isGlobalAdmin, 403, 'Only Global Super Administrators can delete Offer Letters.');

        $deleted = DB::table('audit_logs')
            ->where('action', 'offer_letter.generated')
            ->where('uuid', $uuid)
            ->delete();

        abort_if($deleted === 0, 404, 'Offer Letter record not found.');

        $intakeIds = DB::table('offer_onboarding_intakes')
            ->where('offer_uuid', $uuid)
            ->pluck('id');

        if ($intakeIds->isNotEmpty()) {
            $files = DB::table('offer_onboarding_intake_files')
                ->whereIn('intake_id', $intakeIds)
                ->get();

            foreach ($files as $f) {
                $disk = (string) ($f->storage_disk ?: 'local');
                $path = (string) ($f->storage_path ?? '');
                if ($path !== '' && \Illuminate\Support\Facades\Storage::disk($disk)->exists($path)) {
                    \Illuminate\Support\Facades\Storage::disk($disk)->delete($path);
                }
            }

            DB::table('offer_onboarding_intake_files')->whereIn('intake_id', $intakeIds)->delete();
            DB::table('offer_onboarding_intakes')->whereIn('id', $intakeIds)->delete();
        }

        return redirect()->back()->with('success', 'Offer Letter and linked onboarding intake permanently deleted.');
    }
}
