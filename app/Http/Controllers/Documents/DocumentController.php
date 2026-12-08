<?php

declare(strict_types=1);

namespace App\Http\Controllers\Documents;

use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Documents\Models\DocumentVersion;
use App\Domains\Documents\Models\EmployeeDocument;
use App\Domains\Documents\Services\DocumentManagementService;
use App\Domains\EmployeeCore\Models\Employment;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
        private readonly DocumentManagementService $documentService,
    ) {}

    public function store(Request $request, string $employmentUuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $employment = Employment::where('uuid', $employmentUuid)->firstOrFail();
        $this->scopeService->authorizePermission($user, 'documents.manage', $employment->legal_entity_id);

        $validated = $request->validate([
            'document_type_id' => ['required', 'integer', 'exists:document_types,id'],
            'title' => ['required', 'string', 'max:200'],
            'document_number' => ['nullable', 'string', 'max:100'],
            'issuing_country_id' => ['nullable', 'integer', 'exists:countries,id'],
            'issue_date' => ['nullable', 'date'],
            'expiry_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
            'file' => ['required', 'file', 'max:10240'], // 10MB max
        ]);

        /** @var UploadedFile $file */
        $file = $request->file('file');

        $this->documentService->uploadDocument($employment, $file, $validated, $user->id);

        return redirect()->back()->with('success', 'Document uploaded and encrypted in private storage.');
    }

    public function uploadNewVersion(Request $request, string $documentUuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $document = EmployeeDocument::with('employment')->where('uuid', $documentUuid)->firstOrFail();

        /** @var Employment $employment */
        $employment = $document->employment;
        $this->scopeService->authorizePermission($user, 'documents.manage', $employment->legal_entity_id);

        $validated = $request->validate([
            'expiry_date' => ['nullable', 'date'],
            'file' => ['required', 'file', 'max:10240'],
        ]);

        /** @var UploadedFile $file */
        $file = $request->file('file');

        $this->documentService->uploadDocument($employment, $file, $validated, $user->id, $document);

        return redirect()->back()->with('success', "Uploaded version v{$document->fresh()?->current_version_number}.");
    }

    public function signedUrl(Request $request, string $versionUuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $version = DocumentVersion::with('document.employment')->where('uuid', $versionUuid)->firstOrFail();

        /** @var EmployeeDocument $document */
        $document = $version->document;
        /** @var Employment $employment */
        $employment = $document->employment;

        $this->scopeService->authorizePermission($user, 'documents.view', $employment->legal_entity_id);

        $url = $this->documentService->generateSignedDownloadUrl($version, $user->id, 15);

        return redirect($url);
    }

    public function downloadVersion(Request $request, string $versionUuid): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();
        $version = DocumentVersion::with('document.employment')->where('uuid', $versionUuid)->firstOrFail();

        /** @var EmployeeDocument $document */
        $document = $version->document;
        /** @var Employment $employment */
        $employment = $document->employment;

        $this->scopeService->authorizePermission($user, 'documents.view', $employment->legal_entity_id);

        abort_unless(Storage::disk($version->disk)->exists($version->storage_key), 404);

        return Storage::disk($version->disk)->download(
            $version->storage_key,
            $version->original_filename,
            ['Content-Type' => $version->mime_type]
        );
    }

    public function verify(Request $request, string $documentUuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $document = EmployeeDocument::with('employment')->where('uuid', $documentUuid)->firstOrFail();

        /** @var Employment $employment */
        $employment = $document->employment;
        $this->scopeService->authorizePermission($user, 'documents.manage', $employment->legal_entity_id);

        $validated = $request->validate([
            'status' => ['required', 'in:verified,rejected'],
            'remarks' => ['nullable', 'string', 'max:500'],
        ]);

        $this->documentService->verifyDocument($document, $validated['status'], $user->id, $validated['remarks'] ?? null);

        return redirect()->back()->with('success', "Document marked as {$validated['status']}.");
    }
}
