<?php

declare(strict_types=1);

namespace App\Domains\Documents\Services;

use App\Domains\Identity\Models\User;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class EssDocumentService
{
    private const INLINE_IMAGE_MIMES = [
        'image/jpeg',
        'image/jpg',
        'image/png',
        'image/webp',
        'image/gif',
    ];

    private const INLINE_EXTENSIONS = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
        'gif' => 'image/gif',
        'pdf' => 'application/pdf',
    ];

    public function resolveOwnedEmployment(User $user): ?object
    {
        if ($user->person_id === null) {
            return null;
        }

        return DB::table('employments')
            ->leftJoin('employment_statuses as es_pick', 'es_pick.id', '=', 'employments.employment_status_id')
            ->where('employments.person_id', $user->person_id)
            ->whereNull('employments.deleted_at')
            ->orderByRaw("CASE WHEN es_pick.code IN ('active', 'probation', 'on_leave') THEN 0 ELSE 1 END")
            ->orderByDesc('employments.id')
            ->select('employments.*')
            ->first();
    }

    /**
     * @return array{doc_q:string,doc_type_id:string,doc_status:string}
     */
    public function extractFilters(Request $request): array
    {
        return [
            'doc_q' => trim((string) $request->query('doc_q', '')),
            'doc_type_id' => trim((string) $request->query('doc_type_id', '')),
            'doc_status' => strtolower(trim((string) $request->query('doc_status', ''))),
        ];
    }

    public function paginateForEmployment(int $employmentId, Request $request, int $perPage): ?LengthAwarePaginator
    {
        if ($employmentId <= 0 || ! Schema::hasTable('employee_documents')) {
            return null;
        }

        $filters = $this->extractFilters($request);
        $hasStatusTable = Schema::hasTable('document_verification_statuses');
        $hasStatusCode = $hasStatusTable && Schema::hasColumn('document_verification_statuses', 'code');
        $hasStatusName = $hasStatusTable && Schema::hasColumn('document_verification_statuses', 'name');
        $hasDocNumber = Schema::hasColumn('employee_documents', 'masked_document_number');
        $hasNotes = Schema::hasColumn('employee_documents', 'notes');
        $hasCurrentVer = Schema::hasColumn('employee_documents', 'current_version_number');

        $query = DB::table('employee_documents')
            ->join('document_types', 'document_types.id', '=', 'employee_documents.document_type_id')
            ->where('employee_documents.employment_id', $employmentId)
            ->whereNull('employee_documents.deleted_at');

        $select = [
            'employee_documents.id',
            'employee_documents.uuid',
            'employee_documents.document_type_id',
            'employee_documents.title',
            'employee_documents.expiry_date',
            'document_types.name as type_name',
        ];

        if ($hasCurrentVer) {
            $select[] = 'employee_documents.current_version_number';
        }
        if ($hasDocNumber) {
            $select[] = 'employee_documents.masked_document_number';
        }
        if ($hasNotes) {
            $select[] = 'employee_documents.notes';
        }
        if ($hasStatusTable && Schema::hasColumn('employee_documents', 'verification_status_id')) {
            $query->leftJoin(
                'document_verification_statuses as dvs',
                'dvs.id',
                '=',
                'employee_documents.verification_status_id'
            );
            $select[] = $hasStatusCode ? 'dvs.code as status_code' : DB::raw("'pending' as status_code");
            $select[] = $hasStatusName ? 'dvs.name as status_name' : DB::raw("'Pending' as status_name");
        }

        if ($filters['doc_q'] !== '') {
            $like = '%' . strtolower($filters['doc_q']) . '%';
            $query->where(static function ($sub) use ($like, $hasDocNumber): void {
                $sub->whereRaw('LOWER(employee_documents.title) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(document_types.name) LIKE ?', [$like]);
                if ($hasDocNumber) {
                    $sub->orWhereRaw('LOWER(COALESCE(employee_documents.masked_document_number, \'\')) LIKE ?', [$like]);
                }
            });
        }

        if ($filters['doc_type_id'] !== '' && ctype_digit($filters['doc_type_id'])) {
            $query->where('employee_documents.document_type_id', (int) $filters['doc_type_id']);
        }

        if ($filters['doc_status'] !== '' && $hasStatusCode && Schema::hasColumn('employee_documents', 'verification_status_id')) {
            $query->whereRaw('LOWER(dvs.code) = ?', [$filters['doc_status']]);
        }

        $paginator = $query
            ->select($select)
            ->orderByDesc('employee_documents.id')
            ->paginate($perPage, ['*'], 'documents_page')
            ->withQueryString();

        $docIds = collect($paginator->items())
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $latestVersions = [];
        if ($docIds !== [] && Schema::hasTable('document_versions')) {
            $verRows = DB::table('document_versions')
                ->whereIn('employee_document_id', $docIds)
                ->orderByDesc('version_number')
                ->orderByDesc('id')
                ->get();

            foreach ($verRows as $ver) {
                $dId = (int) $ver->employee_document_id;
                if (! isset($latestVersions[$dId])) {
                    $latestVersions[$dId] = $ver;
                }
            }
        }

        return $paginator->through(function (object $row) use ($latestVersions, $hasDocNumber, $hasNotes, $hasCurrentVer): array {
            $ver = $latestVersions[(int) $row->id] ?? null;
            $versionNum = $ver !== null
                ? (int) $ver->version_number
                : ($hasCurrentVer ? max(1, (int) ($row->current_version_number ?? 1)) : 1);

            $statusCode = strtolower(trim((string) ($row->status_code ?? 'pending'))) ?: 'pending';
            $originalFilename = $ver !== null ? (string) ($ver->original_filename ?? '') : null;
            $rawMime = $ver !== null ? strtolower(trim((string) ($ver->mime_type ?? ''))) : null;
            $sizeBytes = $ver !== null ? (int) ($ver->file_size_bytes ?? 0) : 0;
            $resolved = $ver !== null ? $this->resolveVersionFile($ver) : null;
            $hasFile = $resolved !== null;
            $canInline = $hasFile && $this->canPreviewInline($rawMime, $originalFilename);
            $uuid = (string) $row->uuid;

            return [
                'uuid' => $uuid,
                'document_type_id' => (int) $row->document_type_id,
                'type_name' => (string) $row->type_name,
                'title' => (string) $row->title,
                'document_number' => $hasDocNumber && ! empty($row->masked_document_number) ? (string) $row->masked_document_number : null,
                'expiry_date' => $row->expiry_date ? (string) $row->expiry_date : null,
                'notes' => $hasNotes && ! empty($row->notes) ? (string) $row->notes : null,
                'verification_status' => $statusCode,
                'verification_label' => (string) ($row->status_name ?? ucfirst($statusCode)),
                'current_version_number' => $versionNum,
                'original_filename' => $originalFilename !== '' ? $originalFilename : null,
                'mime_type' => $rawMime ? $this->normalizePreviewMime($rawMime, $originalFilename) : null,
                'file_size_bytes' => $sizeBytes,
                'uploaded_at' => $ver !== null && ! empty($ver->uploaded_at) ? (string) $ver->uploaded_at : null,
                'has_file' => $hasFile,
                'can_preview_inline' => $canInline,
                'preview_url' => $hasFile ? "/ess/profile/documents/{$uuid}/preview?v={$versionNum}" : null,
                'download_url' => $hasFile ? "/ess/profile/documents/{$uuid}/download" : null,
            ];
        });
    }

    public function findLatestVersionForDocument(int $documentId): ?object
    {
        if (! Schema::hasTable('document_versions')) {
            return null;
        }

        return DB::table('document_versions')
            ->where('employee_document_id', $documentId)
            ->orderByDesc('version_number')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * @return array{disk:string,key:string,full_path:?string}|null
     */
    public function resolveVersionFile(object $version): ?array
    {
        $disk = strtolower(trim((string) ($version->disk ?: 'local')));
        if (! in_array($disk, ['local', 'public', 's3'], true)) {
            $disk = 'local';
        }

        $key = ltrim(trim((string) ($version->storage_key ?? '')), '/');
        if ($key === '' || str_contains($key, "\0") || str_contains($key, '\\') || str_contains($key, '..')) {
            return null;
        }

        $candidates = [$key];
        if ($disk === 'local' && str_starts_with($key, 'private/')) {
            $stripped = substr($key, strlen('private/'));
            if ($stripped !== '') {
                $candidates[] = $stripped;
            }
        }

        foreach (array_unique($candidates) as $candidate) {
            if ($disk === 's3') {
                if (Storage::disk($disk)->exists($candidate)) {
                    return ['disk' => $disk, 'key' => $candidate, 'full_path' => null];
                }
                continue;
            }

            $fullPath = Storage::disk($disk)->path($candidate);
            if (is_file($fullPath)) {
                return ['disk' => $disk, 'key' => $candidate, 'full_path' => $fullPath];
            }
        }

        return null;
    }

    public function canPreviewInline(?string $mime, ?string $filename): bool
    {
        $normalized = $this->normalizePreviewMime($mime, $filename);

        return $normalized === 'application/pdf' || in_array($normalized, self::INLINE_IMAGE_MIMES, true);
    }

    public function normalizePreviewMime(?string $mime, ?string $filename): string
    {
        $clean = strtolower(trim((string) ($mime ?? '')));
        if ($clean === 'application/pdf' || in_array($clean, self::INLINE_IMAGE_MIMES, true)) {
            return $clean === 'image/jpg' ? 'image/jpeg' : $clean;
        }

        $ext = strtolower(pathinfo((string) ($filename ?? ''), PATHINFO_EXTENSION));
        if (isset(self::INLINE_EXTENSIONS[$ext])) {
            return self::INLINE_EXTENSIONS[$ext];
        }

        return $clean !== '' ? $clean : 'application/octet-stream';
    }
}
