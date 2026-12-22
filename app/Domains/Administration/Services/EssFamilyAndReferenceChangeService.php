<?php

declare(strict_types=1);

namespace App\Domains\Administration\Services;

use App\Domains\EmployeeCore\Services\EmployeeFamilyRecordService;
use App\Domains\EmployeeCore\Services\EmployeeReferenceService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class EssFamilyAndReferenceChangeService
{
    public const HANDLED_ACTIONS = [
        'add_emergency',
        'edit_emergency',
        'delete_emergency',
        'add_dependent',
        'edit_dependent',
        'delete_dependent',
        'add_reference',
        'edit_reference',
        'delete_reference',
    ];

    public function __construct(
        private readonly EmployeeFamilyRecordService $familyService,
        private readonly EmployeeReferenceService $referenceService,
        private readonly SecurityAuditService $securityAudit,
    ) {}

    public function supports(string $actionType): bool
    {
        return in_array($actionType, self::HANDLED_ACTIONS, true);
    }

    /**
     * Apply an approved (or direct-mode) ESS family or reference change payload.
     *
     * @param  array<string, mixed>  $payload
     */
    public function apply(
        string $actionType,
        object $employment,
        array $payload,
        int $actorUserId,
    ): void {
        $empId = (int) $employment->id;
        $empUuid = (string) ($employment->uuid ?? 'emp');
        $legalEntityId = isset($employment->legal_entity_id) ? (int) $employment->legal_entity_id : null;
        $personId = (int) $employment->person_id;
        $now = now('UTC');

        match ($actionType) {
            'add_emergency' => $this->applyAddEmergency($empId, $empUuid, $legalEntityId, $personId, $payload, $actorUserId, $now),
            'edit_emergency' => $this->applyEditEmergency($empId, $empUuid, $legalEntityId, $personId, $payload, $actorUserId, $now),
            'delete_emergency' => $this->applyDeleteEmergency($empId, $legalEntityId, $personId, $payload, $actorUserId),
            'add_dependent' => $this->applyAddDependent($empId, $empUuid, $legalEntityId, $personId, $payload, $actorUserId, $now),
            'edit_dependent' => $this->applyEditDependent($empId, $empUuid, $legalEntityId, $personId, $payload, $actorUserId, $now),
            'delete_dependent' => $this->applyDeleteDependent($empId, $legalEntityId, $personId, $payload, $actorUserId),
            'add_reference' => $this->applyAddReference($empId, $legalEntityId, $personId, $payload, $actorUserId, $now),
            'edit_reference' => $this->applyEditReference($empId, $legalEntityId, $personId, $payload, $actorUserId, $now),
            'delete_reference' => $this->applyDeleteReference($empId, $legalEntityId, $personId, $payload, $actorUserId, $now),
            default => null,
        };
    }

    /**
     * Remove staged photo files when a pending ESS request is rejected or withdrawn.
     *
     * @param  array<string, mixed>  $rawPayload
     */
    public function cleanupStagedFiles(array $rawPayload): void
    {
        $data = isset($rawPayload['data']) && is_array($rawPayload['data'])
            ? $rawPayload['data']
            : $rawPayload;

        $staged = trim((string) ($data['staged_photo_path'] ?? ''));
        if ($staged !== '' && str_starts_with($staged, 'ess_staged_photos/') && Storage::disk('local')->exists($staged)) {
            Storage::disk('local')->delete($staged);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function applyAddEmergency(
        int $empId,
        string $empUuid,
        ?int $legalEntityId,
        int $personId,
        array $payload,
        int $actorUserId,
        mixed $now,
    ): void {
        $hasEnhanced = Schema::hasColumn('emergency_contacts', 'record_code');
        $relId = $this->resolveRelationshipIdFromPayload($payload, 'Spouse');
        $name = trim((string) ($payload['full_name'] ?? $payload['name'] ?? ''));
        $phone = trim((string) ($payload['phone'] ?? ''));
        if ($name === '' || $phone === '') {
            $this->cleanupStagedFiles($payload);
            return;
        }

        $existingCount = DB::table('emergency_contacts')->where('person_id', $personId)->count();
        $isPrimary = array_key_exists('is_primary', $payload)
            ? (bool) $payload['is_primary']
            : ($existingCount === 0);

        if ($isPrimary) {
            DB::table('emergency_contacts')->where('person_id', $personId)->update(['is_primary' => false]);
        }

        $photoPath = $this->promoteStagedPhoto($payload, 'emergency', $empUuid, null);
        $recordCode = $this->familyService->generateNextRecordCode('emergency');

        $insert = [
            'person_id' => $personId,
            'name' => $name,
            'relationship_id' => $relId,
            'phone' => $phone,
            'address' => $this->nullableTrim($payload['address'] ?? null),
            'is_primary' => $isPrimary,
            'created_at' => $now,
            'updated_at' => $now,
        ];

        if ($hasEnhanced) {
            $insert['record_code'] = $recordCode;
            $insert['identifier_type'] = $this->nullableTrim($payload['identifier_type'] ?? null);
            $insert['identifier_number'] = $this->nullableTrim($payload['identifier_number'] ?? null);
            $insert['photo_path'] = $photoPath;
        }

        $id = (int) DB::table('emergency_contacts')->insertGetId($insert);

        $this->securityAudit->recordMutation(
            actorUserId: $actorUserId,
            legalEntityId: $legalEntityId,
            auditableType: 'employment',
            auditableId: $empId,
            action: 'employee.emergency_contact.created',
            oldValues: [],
            newValues: ['id' => $id, 'record_code' => $recordCode, 'name' => $name, 'source' => 'ess_approved'],
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function applyEditEmergency(
        int $empId,
        string $empUuid,
        ?int $legalEntityId,
        int $personId,
        array $payload,
        int $actorUserId,
        mixed $now,
    ): void {
        $recordId = (int) ($payload['record_id'] ?? 0);
        $existing = DB::table('emergency_contacts')
            ->where('id', $recordId)
            ->where('person_id', $personId)
            ->first();

        if ($existing === null) {
            $this->cleanupStagedFiles($payload);
            return;
        }

        $hasEnhanced = Schema::hasColumn('emergency_contacts', 'record_code');
        $relId = $this->resolveRelationshipIdFromPayload($payload, 'Spouse');
        $isPrimary = array_key_exists('is_primary', $payload)
            ? (bool) $payload['is_primary']
            : (bool) $existing->is_primary;

        if ($isPrimary && ! $existing->is_primary) {
            DB::table('emergency_contacts')
                ->where('person_id', $personId)
                ->where('id', '!=', $recordId)
                ->update(['is_primary' => false]);
        }

        $oldPhoto = $hasEnhanced ? trim((string) ($existing->photo_path ?? '')) : '';
        $finalPhoto = $oldPhoto !== '' ? $oldPhoto : null;

        if (! empty($payload['staged_photo_path'])) {
            $finalPhoto = $this->promoteStagedPhoto($payload, 'emergency', $empUuid, $oldPhoto);
        } elseif (! empty($payload['remove_photo'])) {
            if ($oldPhoto !== '' && Storage::disk('local')->exists($oldPhoto)) {
                Storage::disk('local')->delete($oldPhoto);
            }
            $finalPhoto = null;
        }

        $recordCode = $hasEnhanced && ! empty($existing->record_code)
            ? (string) $existing->record_code
            : $this->familyService->generateNextRecordCode('emergency');

        $update = [
            'name' => trim((string) ($payload['full_name'] ?? $payload['name'] ?? $existing->name)),
            'relationship_id' => $relId,
            'phone' => trim((string) ($payload['phone'] ?? $existing->phone)),
            'address' => $this->nullableTrim($payload['address'] ?? null),
            'is_primary' => $isPrimary,
            'updated_at' => $now,
        ];

        if ($hasEnhanced) {
            $update['record_code'] = $recordCode;
            $update['identifier_type'] = $this->nullableTrim($payload['identifier_type'] ?? null);
            $update['identifier_number'] = $this->nullableTrim($payload['identifier_number'] ?? null);
            $update['photo_path'] = $finalPhoto;
        }

        DB::table('emergency_contacts')->where('id', $recordId)->update($update);

        $this->securityAudit->recordMutation(
            actorUserId: $actorUserId,
            legalEntityId: $legalEntityId,
            auditableType: 'employment',
            auditableId: $empId,
            action: 'employee.emergency_contact.updated',
            oldValues: ['record_code' => $recordCode, 'name' => (string) $existing->name, 'phone' => (string) $existing->phone],
            newValues: ['record_code' => $recordCode, 'name' => $update['name'], 'phone' => $update['phone'], 'source' => 'ess_approved'],
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function applyDeleteEmergency(
        int $empId,
        ?int $legalEntityId,
        int $personId,
        array $payload,
        int $actorUserId,
    ): void {
        $recordId = (int) ($payload['record_id'] ?? 0);
        $existing = DB::table('emergency_contacts')
            ->where('id', $recordId)
            ->where('person_id', $personId)
            ->first();

        if ($existing === null) {
            return;
        }

        if (Schema::hasColumn('emergency_contacts', 'photo_path')) {
            $photo = trim((string) ($existing->photo_path ?? ''));
            if ($photo !== '' && Storage::disk('local')->exists($photo)) {
                Storage::disk('local')->delete($photo);
            }
        }

        DB::table('emergency_contacts')->where('id', $recordId)->where('person_id', $personId)->delete();

        $this->securityAudit->recordMutation(
            actorUserId: $actorUserId,
            legalEntityId: $legalEntityId,
            auditableType: 'employment',
            auditableId: $empId,
            action: 'employee.emergency_contact.deleted',
            oldValues: ['name' => (string) $existing->name, 'phone' => (string) $existing->phone],
            newValues: ['status' => 'Deleted via ESS Approval'],
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function applyAddDependent(
        int $empId,
        string $empUuid,
        ?int $legalEntityId,
        int $personId,
        array $payload,
        int $actorUserId,
        mixed $now,
    ): void {
        $hasEnhanced = Schema::hasColumn('dependents', 'record_code');
        $relId = $this->resolveRelationshipIdFromPayload($payload, 'Child');
        $name = trim((string) ($payload['full_name'] ?? $payload['name'] ?? ''));
        if ($name === '') {
            $this->cleanupStagedFiles($payload);
            return;
        }

        $photoPath = $this->promoteStagedPhoto($payload, 'dependent', $empUuid, null);
        $recordCode = $this->familyService->generateNextRecordCode('dependent');

        $insert = [
            'person_id' => $personId,
            'full_name' => $name,
            'relationship_id' => $relId,
            'date_of_birth' => ! empty($payload['date_of_birth']) ? $payload['date_of_birth'] : null,
            'is_insurance_beneficiary' => array_key_exists('is_beneficiary', $payload) ? (bool) $payload['is_beneficiary'] : true,
            'created_at' => $now,
            'updated_at' => $now,
        ];

        if ($hasEnhanced) {
            $insert['record_code'] = $recordCode;
            $insert['phone'] = $this->nullableTrim($payload['phone'] ?? null);
            $insert['address'] = $this->nullableTrim($payload['address'] ?? null);
            $insert['identifier_type'] = $this->nullableTrim($payload['identifier_type'] ?? null);
            $insert['identifier_number'] = $this->nullableTrim($payload['identifier_number'] ?? null);
            $insert['photo_path'] = $photoPath;
        }

        $id = (int) DB::table('dependents')->insertGetId($insert);

        $this->securityAudit->recordMutation(
            actorUserId: $actorUserId,
            legalEntityId: $legalEntityId,
            auditableType: 'employment',
            auditableId: $empId,
            action: 'employee.dependent.created',
            oldValues: [],
            newValues: ['id' => $id, 'record_code' => $recordCode, 'full_name' => $name, 'source' => 'ess_approved'],
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function applyEditDependent(
        int $empId,
        string $empUuid,
        ?int $legalEntityId,
        int $personId,
        array $payload,
        int $actorUserId,
        mixed $now,
    ): void {
        $recordId = (int) ($payload['record_id'] ?? 0);
        $existing = DB::table('dependents')
            ->where('id', $recordId)
            ->where('person_id', $personId)
            ->first();

        if ($existing === null) {
            $this->cleanupStagedFiles($payload);
            return;
        }

        $hasEnhanced = Schema::hasColumn('dependents', 'record_code');
        $relId = $this->resolveRelationshipIdFromPayload($payload, 'Child');

        $oldPhoto = $hasEnhanced ? trim((string) ($existing->photo_path ?? '')) : '';
        $finalPhoto = $oldPhoto !== '' ? $oldPhoto : null;

        if (! empty($payload['staged_photo_path'])) {
            $finalPhoto = $this->promoteStagedPhoto($payload, 'dependent', $empUuid, $oldPhoto);
        } elseif (! empty($payload['remove_photo'])) {
            if ($oldPhoto !== '' && Storage::disk('local')->exists($oldPhoto)) {
                Storage::disk('local')->delete($oldPhoto);
            }
            $finalPhoto = null;
        }

        $recordCode = $hasEnhanced && ! empty($existing->record_code)
            ? (string) $existing->record_code
            : $this->familyService->generateNextRecordCode('dependent');

        $update = [
            'full_name' => trim((string) ($payload['full_name'] ?? $payload['name'] ?? $existing->full_name)),
            'relationship_id' => $relId,
            'date_of_birth' => ! empty($payload['date_of_birth']) ? $payload['date_of_birth'] : null,
            'is_insurance_beneficiary' => array_key_exists('is_beneficiary', $payload)
                ? (bool) $payload['is_beneficiary']
                : (bool) $existing->is_insurance_beneficiary,
            'updated_at' => $now,
        ];

        if ($hasEnhanced) {
            $update['record_code'] = $recordCode;
            $update['phone'] = $this->nullableTrim($payload['phone'] ?? null);
            $update['address'] = $this->nullableTrim($payload['address'] ?? null);
            $update['identifier_type'] = $this->nullableTrim($payload['identifier_type'] ?? null);
            $update['identifier_number'] = $this->nullableTrim($payload['identifier_number'] ?? null);
            $update['photo_path'] = $finalPhoto;
        }

        DB::table('dependents')->where('id', $recordId)->update($update);

        $this->securityAudit->recordMutation(
            actorUserId: $actorUserId,
            legalEntityId: $legalEntityId,
            auditableType: 'employment',
            auditableId: $empId,
            action: 'employee.dependent.updated',
            oldValues: ['record_code' => $recordCode, 'full_name' => (string) $existing->full_name],
            newValues: ['record_code' => $recordCode, 'full_name' => $update['full_name'], 'source' => 'ess_approved'],
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function applyDeleteDependent(
        int $empId,
        ?int $legalEntityId,
        int $personId,
        array $payload,
        int $actorUserId,
    ): void {
        $recordId = (int) ($payload['record_id'] ?? 0);
        $existing = DB::table('dependents')
            ->where('id', $recordId)
            ->where('person_id', $personId)
            ->first();

        if ($existing === null) {
            return;
        }

        if (Schema::hasColumn('dependents', 'photo_path')) {
            $photo = trim((string) ($existing->photo_path ?? ''));
            if ($photo !== '' && Storage::disk('local')->exists($photo)) {
                Storage::disk('local')->delete($photo);
            }
        }

        DB::table('dependents')->where('id', $recordId)->where('person_id', $personId)->delete();

        $this->securityAudit->recordMutation(
            actorUserId: $actorUserId,
            legalEntityId: $legalEntityId,
            auditableType: 'employment',
            auditableId: $empId,
            action: 'employee.dependent.deleted',
            oldValues: ['full_name' => (string) $existing->full_name],
            newValues: ['status' => 'Deleted via ESS Approval'],
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function applyAddReference(
        int $empId,
        ?int $legalEntityId,
        int $personId,
        array $payload,
        int $actorUserId,
        mixed $now,
    ): void {
        if (! Schema::hasTable('person_references')) {
            return;
        }

        $name = trim((string) ($payload['full_name'] ?? ''));
        if ($name === '') {
            return;
        }

        $refCode = $this->referenceService->generateNextReferenceCode();
        $insert = [
            'uuid' => (string) Str::uuid(),
            'reference_code' => $refCode,
            'person_id' => $personId,
            'employment_id' => $empId,
            'full_name' => $name,
            'relationship_type' => trim((string) ($payload['relationship_type'] ?? 'colleague')) ?: 'colleague',
            'company_organization' => $this->nullableTrim($payload['company_organization'] ?? null),
            'job_title' => $this->nullableTrim($payload['job_title'] ?? null),
            'email' => $this->nullableLowerTrim($payload['email'] ?? null),
            'phone' => $this->nullableTrim($payload['phone'] ?? null),
            'known_duration' => $this->nullableTrim($payload['known_duration'] ?? null),
            'verification_status' => 'pending',
            'notes' => $this->nullableTrim($payload['notes'] ?? null),
            'created_by_user_id' => $actorUserId > 0 ? $actorUserId : null,
            'created_at' => $now,
            'updated_at' => $now,
        ];

        DB::table('person_references')->insert($insert);

        $this->securityAudit->recordMutation(
            actorUserId: $actorUserId,
            legalEntityId: $legalEntityId,
            auditableType: 'employment',
            auditableId: $empId,
            action: 'employee.reference.created',
            oldValues: [],
            newValues: ['reference_code' => $refCode, 'full_name' => $name, 'source' => 'ess_approved'],
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function applyEditReference(
        int $empId,
        ?int $legalEntityId,
        int $personId,
        array $payload,
        int $actorUserId,
        mixed $now,
    ): void {
        if (! Schema::hasTable('person_references')) {
            return;
        }

        $recordId = (int) ($payload['record_id'] ?? 0);
        $existing = DB::table('person_references')
            ->where('id', $recordId)
            ->where('person_id', $personId)
            ->whereNull('deleted_at')
            ->first();

        if ($existing === null) {
            return;
        }

        $update = [
            'full_name' => trim((string) ($payload['full_name'] ?? $existing->full_name)),
            'relationship_type' => trim((string) ($payload['relationship_type'] ?? $existing->relationship_type)) ?: 'colleague',
            'company_organization' => $this->nullableTrim($payload['company_organization'] ?? null),
            'job_title' => $this->nullableTrim($payload['job_title'] ?? null),
            'email' => $this->nullableLowerTrim($payload['email'] ?? null),
            'phone' => $this->nullableTrim($payload['phone'] ?? null),
            'known_duration' => $this->nullableTrim($payload['known_duration'] ?? null),
            'notes' => $this->nullableTrim($payload['notes'] ?? null),
            'verification_status' => 'pending',
            'verified_at' => null,
            'verified_by_user_id' => null,
            'updated_at' => $now,
        ];

        DB::table('person_references')->where('id', $recordId)->update($update);

        $this->securityAudit->recordMutation(
            actorUserId: $actorUserId,
            legalEntityId: $legalEntityId,
            auditableType: 'employment',
            auditableId: $empId,
            action: 'employee.reference.updated',
            oldValues: $this->referenceService->snapshotRow($existing),
            newValues: ['reference_code' => (string) $existing->reference_code, 'full_name' => $update['full_name'], 'source' => 'ess_approved'],
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function applyDeleteReference(
        int $empId,
        ?int $legalEntityId,
        int $personId,
        array $payload,
        int $actorUserId,
        mixed $now,
    ): void {
        if (! Schema::hasTable('person_references')) {
            return;
        }

        $recordId = (int) ($payload['record_id'] ?? 0);
        $existing = DB::table('person_references')
            ->where('id', $recordId)
            ->where('person_id', $personId)
            ->whereNull('deleted_at')
            ->first();

        if ($existing === null) {
            return;
        }

        DB::table('person_references')->where('id', $recordId)->update([
            'deleted_at' => $now,
            'updated_at' => $now,
        ]);

        $this->securityAudit->recordMutation(
            actorUserId: $actorUserId,
            legalEntityId: $legalEntityId,
            auditableType: 'employment',
            auditableId: $empId,
            action: 'employee.reference.deleted',
            oldValues: $this->referenceService->snapshotRow($existing),
            newValues: ['reference_code' => (string) $existing->reference_code, 'status' => 'Deleted via ESS Approval'],
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function promoteStagedPhoto(array $payload, string $kind, string $empUuid, ?string $oldPhotoPath): ?string
    {
        $staged = trim((string) ($payload['staged_photo_path'] ?? ''));
        if ($staged === '' || ! Storage::disk('local')->exists($staged)) {
            return $oldPhotoPath !== '' ? $oldPhotoPath : null;
        }

        $ext = strtolower(pathinfo($staged, PATHINFO_EXTENSION) ?: 'jpg');
        $dest = sprintf('family_photos/%s_%s_%s.%s', $kind, $empUuid, Str::lower(Str::random(10)), $ext);

        Storage::disk('local')->put($dest, (string) Storage::disk('local')->get($staged));
        Storage::disk('local')->delete($staged);

        if ($oldPhotoPath !== null && $oldPhotoPath !== '' && $oldPhotoPath !== $dest && Storage::disk('local')->exists($oldPhotoPath)) {
            Storage::disk('local')->delete($oldPhotoPath);
        }

        return $dest;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function resolveRelationshipIdFromPayload(array $payload, string $fallback): int
    {
        if (! empty($payload['relationship_id']) && is_numeric($payload['relationship_id'])) {
            $exists = DB::table('relationships')->where('id', (int) $payload['relationship_id'])->exists();
            if ($exists) {
                return (int) $payload['relationship_id'];
            }
        }

        $relLabel = trim((string) ($payload['relationship'] ?? ''));

        return $this->familyService->resolveRelationshipId($relLabel !== '' ? $relLabel : $fallback);
    }

    private function nullableTrim(mixed $val): ?string
    {
        $clean = trim((string) ($val ?? ''));

        return $clean !== '' ? $clean : null;
    }

    private function nullableLowerTrim(mixed $val): ?string
    {
        $clean = strtolower(trim((string) ($val ?? '')));

        return $clean !== '' ? $clean : null;
    }
}
