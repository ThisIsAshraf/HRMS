<?php

declare(strict_types=1);

namespace App\Http\Controllers\Recruitment;

use App\Domains\Identity\Models\User;
use App\Domains\Recruitment\Services\OfferOnboardingIntakeService;
use App\Domains\Recruitment\Services\OnboardingIntakeAuthorizationService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class OfferOnboardingIntakeController extends Controller
{
    public function __construct(
        private readonly OnboardingIntakeAuthorizationService $intakeAuth,
        private readonly OfferOnboardingIntakeService $intakeService,
    ) {}

    public function showPublic(string $token): Response
    {
        $bundle = $this->intakeService->getIntakeBundleByToken($token);

        return Inertia::render('Recruitment/OfferOnboardingIntake', $bundle);
    }

    public function submitPublic(Request $request, string $token): RedirectResponse
    {
        $validated = $request->validate([
            'full_legal_name' => ['required', 'string', 'max:180'],
            'address' => ['required', 'string', 'max:500'],
            'phone' => ['required', 'string', 'max:60'],
            'personal_email' => ['required', 'email', 'max:191'],
            'id_type' => ['required', 'string', 'max:60'],
            'id_number' => ['required', 'string', 'max:120'],
            'bank_name' => ['required', 'string', 'max:150'],
            'account_holder_name' => ['required', 'string', 'max:180'],
            'account_number' => ['required', 'string', 'max:100'],
            'routing_swift' => ['nullable', 'string', 'max:80'],
            'custom_values' => ['nullable', 'array'],
            'emergency_contacts' => ['nullable', 'array', 'max:10'],
            'emergency_contacts.*.full_name' => ['nullable', 'string', 'max:150'],
            'emergency_contacts.*.relationship' => ['nullable', 'string', 'max:80'],
            'emergency_contacts.*.phone' => ['nullable', 'string', 'max:50'],
            'emergency_contacts.*.address' => ['nullable', 'string', 'max:500'],
            'emergency_contacts.*.identifier_type' => ['nullable', 'string', 'max:60'],
            'emergency_contacts.*.identifier_number' => ['nullable', 'string', 'max:120'],
            'references' => ['nullable', 'array', 'max:10'],
            'references.*.full_name' => ['nullable', 'string', 'max:150'],
            'references.*.relationship_type' => ['nullable', 'string', 'max:80'],
            'references.*.company_organization' => ['nullable', 'string', 'max:150'],
            'references.*.job_title' => ['nullable', 'string', 'max:150'],
            'references.*.email' => ['nullable', 'email', 'max:191'],
            'references.*.phone' => ['nullable', 'string', 'max:50'],
            'references.*.known_duration' => ['nullable', 'string', 'max:80'],
            'references.*.notes' => ['nullable', 'string', 'max:1000'],
            'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'gov_id' => ['nullable', 'file', 'mimes:pdf,png', 'max:2048'],
            'checkbook_page' => ['nullable', 'file', 'mimes:pdf,png', 'max:2048'],
            'ec_photos' => ['nullable', 'array'],
            'ec_photos.*' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $uploads = [
            'photo' => $request->file('photo'),
            'gov_id' => $request->file('gov_id'),
            'checkbook_page' => $request->file('checkbook_page'),
        ];

        foreach ((array) $request->file('ec_photos', []) as $key => $file) {
            if (is_string($key) && preg_match('/^ec_photo_\d+$/', $key) === 1 && $file instanceof UploadedFile) {
                $uploads[$key] = $file;
            }
        }

        try {
            $this->intakeService->submitCandidateIntake($token, $validated, $uploads);

            return redirect()->back()->with('success', 'Onboarding details, emergency contacts, references, ID/checkbook uploads, and banking info submitted for HR / Manager review.');
        } catch (Throwable $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    public function approve(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $intakeRow = DB::table('offer_onboarding_intakes')->where('uuid', $uuid)->firstOrFail();
        $this->intakeAuth->authorizeIntakeReview($user, $intakeRow);

        $overrides = $request->validate([
            'legal_entity_id' => ['nullable', 'integer', 'exists:legal_entities,id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'job_position_id' => ['nullable', 'integer', 'exists:job_positions,id'],
            'employment_type_id' => ['nullable', 'integer', 'exists:employment_types,id'],
        ]);

        try {
            $res = $this->intakeService->approveAndCommit($uuid, (int) $user->id, $overrides);

            return redirect()->back()->with('success', "Onboarding packet approved and committed to HRMS (Person #{$res['person_id']}, Employment #{$res['employment_id']}).");
        } catch (Throwable $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    public function requestChanges(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $intakeRow = DB::table('offer_onboarding_intakes')->where('uuid', $uuid)->firstOrFail();
        $this->intakeAuth->authorizeIntakeReview($user, $intakeRow);

        $validated = $request->validate([
            'hr_remarks' => ['required', 'string', 'min:3', 'max:2000'],
        ]);

        try {
            $this->intakeService->requestChanges($uuid, (int) $user->id, $validated['hr_remarks']);

            return redirect()->back()->with('success', 'Correction remarks saved and candidate notified by email.');
        } catch (Throwable $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    public function downloadFile(Request $request, string $fileUuid): BinaryFileResponse
    {
        /** @var User $user */
        $user = $request->user();
        $file = DB::table('offer_onboarding_intake_files')->where('uuid', $fileUuid)->firstOrFail();
        $intakeRow = DB::table('offer_onboarding_intakes')->where('id', (int) $file->intake_id)->firstOrFail();
        $this->intakeAuth->authorizeIntakeReview($user, $intakeRow);

        abort_unless(Storage::disk((string) $file->storage_disk)->exists((string) $file->storage_path), 404);

        return response()->download(
            Storage::disk((string) $file->storage_disk)->path((string) $file->storage_path),
            (string) $file->original_name
        );
    }

    public function previewFile(Request $request, string $fileUuid): BinaryFileResponse
    {
        /** @var User $user */
        $user = $request->user();
        $file = DB::table('offer_onboarding_intake_files')->where('uuid', $fileUuid)->firstOrFail();
        $intakeRow = DB::table('offer_onboarding_intakes')->where('id', (int) $file->intake_id)->firstOrFail();
        $this->intakeAuth->authorizeIntakeReview($user, $intakeRow);

        abort_unless(Storage::disk((string) $file->storage_disk)->exists((string) $file->storage_path), 404);

        return response()->file(
            Storage::disk((string) $file->storage_disk)->path((string) $file->storage_path),
            [
                'Content-Type' => (string) ($file->mime_type ?: 'application/octet-stream'),
                'Content-Disposition' => 'inline; filename="' . addslashes((string) $file->original_name) . '"',
            ]
        );
    }
}
