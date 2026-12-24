<?php

declare(strict_types=1);

namespace App\Http\Controllers\Ess;

use App\Domains\Documents\Services\EssDocumentService;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EssDocumentController extends Controller
{
    public function __construct(
        private readonly EssDocumentService $essDocuments,
    ) {}

    public function preview(Request $request, string $uuid): BinaryFileResponse|StreamedResponse
    {
        /** @var User|null $user */
        $user = $request->user();
        abort_if($user === null, 403);

        $emp = $this->essDocuments->resolveOwnedEmployment($user);
        abort_if($emp === null, 403);

        $doc = DB::table('employee_documents')
            ->where('uuid', $uuid)
            ->where('employment_id', (int) $emp->id)
            ->whereNull('deleted_at')
            ->first();
        abort_if($doc === null, 404);

        $version = $this->essDocuments->findLatestVersionForDocument((int) $doc->id);
        abort_if($version === null, 404);

        $resolved = $this->essDocuments->resolveVersionFile($version);
        abort_if($resolved === null, 404);

        $origName = (string) ($version->original_filename ?: 'document');
        $safeFilename = preg_replace('/[^A-Za-z0-9._ -]/', '_', $origName) ?: 'document';
        $mime = $this->essDocuments->normalizePreviewMime(
            (string) ($version->mime_type ?? ''),
            $origName
        );
        $canInline = $this->essDocuments->canPreviewInline($mime, $origName);
        $disposition = $canInline ? 'inline' : 'attachment';

        $headers = [
            'Content-Type' => $mime,
            'Content-Disposition' => "{$disposition}; filename=\"{$safeFilename}\"",
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=300',
        ];

        if ($resolved['full_path'] !== null) {
            return response()->file($resolved['full_path'], $headers);
        }

        /** @var \Illuminate\Filesystem\FilesystemAdapter $adapter */
        $adapter = Storage::disk($resolved['disk']);

        return $canInline
            ? $adapter->response($resolved['key'], $safeFilename, $headers)
            : $adapter->download($resolved['key'], $safeFilename, $headers);
    }
}
