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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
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

    public function update(Request $request, string $documentUuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $document = EmployeeDocument::with('employment')->where('uuid', $documentUuid)->firstOrFail();

        /** @var Employment $employment */
        $employment = $document->employment;
        $this->scopeService->authorizePermission($user, 'documents.manage', $employment->legal_entity_id);

        $validated = $request->validate([
            'document_type_id' => ['required', 'integer', 'exists:document_types,id'],
            'title' => ['required', 'string', 'max:200'],
            'expiry_date' => ['nullable', 'date'],
        ]);

        $document->update([
            'document_type_id' => (int) $validated['document_type_id'],
            'title' => trim($validated['title']),
            'expiry_date' => $validated['expiry_date'] ?: null,
        ]);

        return redirect()->back()->with('success', 'Document details updated.');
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

    public function previewVersion(Request $request, string $versionUuid): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();
        $version = DocumentVersion::with('document.employment')->where('uuid', $versionUuid)->firstOrFail();

        /** @var EmployeeDocument $document */
        $document = $version->document;
        /** @var Employment $employment */
        $employment = $document->employment;

        $this->scopeService->authorizePermission($user, 'documents.view', $employment->legal_entity_id);

        $disk = Storage::disk($version->disk);
        abort_unless($disk->exists($version->storage_key), 404);

        $mime = $this->resolvePreviewMimeType($version->mime_type, $version->original_filename);
        $safeFilename = str_replace(['"', "\r", "\n"], '', (string) $version->original_filename);

        return $disk->response(
            $version->storage_key,
            $safeFilename,
            [
                'Content-Type' => $mime,
                'Content-Disposition' => 'inline; filename="' . $safeFilename . '"',
                'X-Frame-Options' => 'SAMEORIGIN',
                'Cache-Control' => 'private, no-store, max-age=0',
            ]
        );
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

        $mime = $this->resolvePreviewMimeType($version->mime_type, $version->original_filename);

        return Storage::disk($version->disk)->download(
            $version->storage_key,
            $version->original_filename,
            ['Content-Type' => $mime]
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

    public function destroy(Request $request, string $documentUuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $isGlobalAdmin = method_exists($user, 'isGlobalAdmin')
            ? $user->isGlobalAdmin()
            : ($user->hasRole('global_super_admin') || $user->hasRole('global_hr_admin') || $user->hasRole('global_admin') || $user->hasRole('Global Administrator'));
        abort_unless($isGlobalAdmin, 403, 'Only Global Administrator can delete employee documents.');

        $document = EmployeeDocument::with(['employment', 'versions'])->where('uuid', $documentUuid)->firstOrFail();

        /** @var Employment $employment */
        $employment = $document->employment;
        $this->scopeService->authorizePermission($user, 'documents.manage', $employment->legal_entity_id);

        foreach ($document->versions as $ver) {
            if ($ver->disk && $ver->storage_key && Storage::disk($ver->disk)->exists($ver->storage_key)) {
                Storage::disk($ver->disk)->delete($ver->storage_key);
            }
            if (Schema::hasTable('document_access_logs')) {
                DB::table('document_access_logs')->where('document_version_id', $ver->id)->delete();
            }
            $ver->forceDelete();
        }

        $document->forceDelete();

        return redirect()->back()->with('success', 'Document deleted permanently.');
    }

    private function resolvePreviewMimeType(?string $storedMime, ?string $filename): string
    {
        $ext = strtolower(pathinfo((string) $filename, PATHINFO_EXTENSION));
        $byExt = match ($ext) {
            'pdf' => 'application/pdf',
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'svg' => 'image/svg+xml',
            'bmp' => 'image/bmp',
            'txt', 'csv', 'log' => 'text/plain; charset=UTF-8',
            default => null,
        };

        if ($byExt !== null) {
            return $byExt;
        }

        return $storedMime ?: 'application/octet-stream';
    }
}
