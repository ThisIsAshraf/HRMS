<?php

declare(strict_types=1);

namespace App\Domains\Documents\Services;

use App\Domains\Documents\Models\DocumentVersion;
use App\Domains\Documents\Models\EmployeeDocument;
use App\Domains\EmployeeCore\Models\Employment;
use App\Domains\Identity\Models\PersonIdentifier;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class DocumentManagementService
{
    /**
     * Upload a new employee document or attach a new version to an existing document.
     *
     * @param  array<string, mixed>  $meta
     */
    public function uploadDocument(
        Employment $employment,
        UploadedFile $file,
        array $meta,
        int $actorUserId,
        ?EmployeeDocument $existingDocument = null,
    ): EmployeeDocument {
        return DB::transaction(function () use ($employment, $file, $meta, $actorUserId, $existingDocument): EmployeeDocument {
            $disk = (string) config('filesystems.default', 'local');
            $pendingStatusId = (int) DB::table('document_verification_statuses')->where('code', 'pending')->value('id');

            if ($existingDocument === null) {
                $rawDocNum = ! empty($meta['document_number']) ? (string) $meta['document_number'] : null;

                $document = EmployeeDocument::create([
                    'employment_id' => $employment->id,
                    'document_type_id' => (int) $meta['document_type_id'],
                    'verification_status_id' => $pendingStatusId,
                    'title' => (string) $meta['title'],
                    'encrypted_document_number' => $rawDocNum,
                    'masked_document_number' => $rawDocNum !== null ? PersonIdentifier::makeMaskedValue($rawDocNum) : null,
                    'issuing_country_id' => $meta['issuing_country_id'] ?? null,
                    'issue_date' => $meta['issue_date'] ?? null,
                    'expiry_date' => $meta['expiry_date'] ?? null,
                    'current_version_number' => 1,
                    'notes' => $meta['notes'] ?? null,
                ]);
                $nextVersion = 1;
            } else {
                $nextVersion = $existingDocument->current_version_number + 1;
                $existingDocument->update([
                    'current_version_number' => $nextVersion,
                    'verification_status_id' => $pendingStatusId,
                    'expiry_date' => $meta['expiry_date'] ?? $existingDocument->expiry_date,
                ]);
                $document = $existingDocument;
            }

            $extension = $file->getClientOriginalExtension();
            $storageKey = sprintf(
                'private/documents/entity-%d/emp-%d/%s-v%d%s',
                $employment->legal_entity_id,
                $employment->id,
                $document->uuid,
                $nextVersion,
                $extension !== '' ? '.'.$extension : ''
            );

            $realPath = $file->getRealPath();
            $checksum = $realPath !== false ? hash_file('sha256', $realPath) : null;

            Storage::disk($disk)->put($storageKey, (string) file_get_contents((string) $realPath));

            $version = DocumentVersion::create([
                'employee_document_id' => $document->id,
                'version_number' => $nextVersion,
                'disk' => $disk,
                'storage_key' => $storageKey,
                'original_filename' => $file->getClientOriginalName(),
                'mime_type' => $file->getClientMimeType(),
                'file_size_bytes' => (int) $file->getSize(),
                'checksum_sha256' => $checksum !== false ? $checksum : null,
                'uploaded_by_user_id' => $actorUserId,
                'uploaded_at' => now('UTC'),
            ]);

            $this->logAccess($document->id, $version->id, $actorUserId, 'upload');

            return $document->fresh(['versions']) ?? $document;
        });
    }

    public function generateSignedDownloadUrl(DocumentVersion $version, int $actorUserId, int $ttlMinutes = 15): string
    {
        $this->logAccess($version->employee_document_id, $version->id, $actorUserId, 'download');

        return URL::temporarySignedRoute(
            'documents.versions.download',
            now()->addMinutes($ttlMinutes),
            ['versionUuid' => $version->uuid]
        );
    }

    public function verifyDocument(EmployeeDocument $document, string $statusCode, int $verifierUserId, ?string $remarks = null): void
    {
        DB::transaction(function () use ($document, $statusCode, $verifierUserId, $remarks): void {
            $statusId = (int) DB::table('document_verification_statuses')->where('code', $statusCode)->value('id');

            $document->update(['verification_status_id' => $statusId]);

            DB::table('document_verifications')->insert([
                'employee_document_id' => $document->id,
                'verification_status_id' => $statusId,
                'verified_by_user_id' => $verifierUserId,
                'remarks' => $remarks,
                'verified_at' => now('UTC'),
            ]);

            $this->logAccess($document->id, null, $verifierUserId, 'verify');
        });
    }

    public function logAccess(int $documentId, ?int $versionId, int $userId, string $action): void
    {
        DB::table('document_access_logs')->insert([
            'employee_document_id' => $documentId,
            'document_version_id' => $versionId,
            'user_id' => $userId,
            'action' => $action,
            'ip_address' => Request::ip(),
            'accessed_at' => now('UTC'),
        ]);
    }

    public function processExpiringDocuments(): int
    {
        $rules = DB::table('document_expiry_rules')->where('is_active', true)->get();
        $alertsSent = 0;

        foreach ($rules as $rule) {
            $targetDate = now('UTC')->addDays((int) $rule->days_before_expiry)->toDateString();

            $docs = DB::table('employee_documents')
                ->join('employments', 'employments.id', '=', 'employee_documents.employment_id')
                ->join('persons', 'persons.id', '=', 'employments.person_id')
                ->leftJoin('users', 'users.person_id', '=', 'persons.id')
                ->where('employee_documents.document_type_id', $rule->document_type_id)
                ->whereDate('employee_documents.expiry_date', '<=', $targetDate)
                ->whereDate('employee_documents.expiry_date', '>=', now('UTC')->toDateString())
                ->whereNull('employee_documents.deleted_at')
                ->select([
                    'employee_documents.id as doc_id',
                    'employee_documents.title',
                    'employee_documents.expiry_date',
                    'users.id as employee_user_id',
                ])
                ->get();

            foreach ($docs as $doc) {
                $alreadySent = DB::table('document_reminders')
                    ->where('employee_document_id', $doc->doc_id)
                    ->where('document_expiry_rule_id', $rule->id)
                    ->exists();

                if ($alreadySent) {
                    continue;
                }

                DB::table('document_reminders')->insert([
                    'employee_document_id' => $doc->doc_id,
                    'document_expiry_rule_id' => $rule->id,
                    'scheduled_for_date' => now('UTC')->toDateString(),
                    'sent_at' => now('UTC'),
                    'status' => 'sent',
                    'created_at' => now('UTC'),
                    'updated_at' => now('UTC'),
                ]);

                if ($rule->notify_employee && $doc->employee_user_id !== null) {
                    DB::table('notification_logs')->insert([
                        'uuid' => (string) Str::uuid(),
                        'recipient_user_id' => $doc->employee_user_id,
                        'template_code' => 'document_expiry_alert',
                        'channel' => 'in_app',
                        'title' => "Document Expiring Soon: {$doc->title}",
                        'body' => "Your document '{$doc->title}' expires on {$doc->expiry_date}. Please upload a renewed copy.",
                        'sent_at' => now('UTC'),
                        'created_at' => now('UTC'),
                        'updated_at' => now('UTC'),
                    ]);
                }

                $alertsSent++;
            }
        }

        return $alertsSent;
    }
}
