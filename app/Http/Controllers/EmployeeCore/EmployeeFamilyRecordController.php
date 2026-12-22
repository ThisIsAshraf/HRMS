<?php

declare(strict_types=1);

namespace App\Http\Controllers\EmployeeCore;

use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Administration\Services\SecurityAuditService;
use App\Domains\EmployeeCore\Models\Employment;
use App\Domains\EmployeeCore\Services\EmployeeFamilyRecordService;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EmployeeFamilyRecordController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
        private readonly SecurityAuditService $securityAudit,
        private readonly EmployeeFamilyRecordService $familyService,
    ) {}

    public function storeEmergency(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $employment = Employment::where('uuid', $uuid)->firstOrFail();
        $this->authorizeWrite($user, (int) $employment->legal_entity_id);

        $cfg = $this->familyService->settings();
        $count = DB::table('emergency_contacts')->where('person_id', $employment->person_id)->count();
        if ($cfg['ec_max_count'] > 0 && $count >= $cfg['ec_max_count']) {
            throw ValidationException::withMessages([
                'full_name' => "Maximum configured emergency contacts ({$cfg['ec_max_count']}) reached. Adjust in Site Settings → Emergency & Dependents.",
            ]);
        }

        $validated = $this->validatePayload($request, 'emergency', null, false);
        $now = now('UTC');
        $recordCode = $this->familyService->generateNextRecordCode('emergency');
        $photoPath = $this->storeUploadedPhoto($request, $employment->uuid, 'emergency', null);

        $isPrimary = array_key_exists('is_primary', $validated)
            ? (bool) $validated['is_primary']
            : ($count === 0);

        if ($isPrimary) {
            DB::table('emergency_contacts')
                ->where('person_id', $employment->person_id)
                ->update(['is_primary' => false]);
        }

        $insert = [
            'record_code' => $recordCode,
            'person_id' => (int) $employment->person_id,
            'name' => trim($validated['full_name']),
            'relationship_id' => $this->familyService->resolveRelationshipId((string) $validated['relationship']),
            'phone' => $this->normalizePhone((string) $validated['phone']),
            'address' => $this->nullableTrim($validated['address'] ?? null),
            'identifier_type' => $this->nullableTrim($validated['identifier_type'] ?? null),
            'identifier_number' => $this->nullableTrim($validated['identifier_number'] ?? null),
            'photo_path' => $photoPath,
            'is_primary' => $isPrimary,
            'created_at' => $now,
            'updated_at' => $now,
        ];

        $id = (int) DB::table('emergency_contacts')->insertGetId($insert);

        $this->securityAudit->recordMutation(
            actorUserId: $user->id,
            legalEntityId: (int) $employment->legal_entity_id,
            auditableType: 'employment',
            auditableId: (int) $employment->id,
            action: 'employee.emergency_contact.created',
            oldValues: [],
            newValues: [
                'id' => $id,
                'record_code' => $recordCode,
                'name' => $insert['name'],
                'phone' => $insert['phone'],
                'identifier_type' => $insert['identifier_type'],
                'has_photo' => $photoPath !== null,
            ],
        );

        return redirect()->back()->with('success', "Emergency contact {$recordCode} ({$insert['name']}) saved.");
    }

    public function storeDependent(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $employment = Employment::where('uuid', $uuid)->firstOrFail();
        $this->authorizeWrite($user, (int) $employment->legal_entity_id);

        $cfg = $this->familyService->settings();
        $count = DB::table('dependents')->where('person_id', $employment->person_id)->count();
        if ($cfg['dep_max_count'] > 0 && $count >= $cfg['dep_max_count']) {
            throw ValidationException::withMessages([
                'full_name' => "Maximum configured dependents ({$cfg['dep_max_count']}) reached. Adjust in Site Settings → Emergency & Dependents.",
            ]);
        }

        $validated = $this->validatePayload($request, 'dependent', null, false);
        $now = now('UTC');
        $recordCode = $this->familyService->generateNextRecordCode('dependent');
        $photoPath = $this->storeUploadedPhoto($request, $employment->uuid, 'dependent', null);

        $rawPhone = $this->nullableTrim($validated['phone'] ?? null);

        $insert = [
            'record_code' => $recordCode,
            'person_id' => (int) $employment->person_id,
            'full_name' => trim($validated['full_name']),
            'relationship_id' => $this->familyService->resolveRelationshipId((string) $validated['relationship']),
            'date_of_birth' => ! empty($validated['date_of_birth']) ? $validated['date_of_birth'] : null,
            'phone' => $rawPhone !== null ? $this->normalizePhone($rawPhone) : null,
            'address' => $this->nullableTrim($validated['address'] ?? null),
            'identifier_type' => $this->nullableTrim($validated['identifier_type'] ?? null),
            'identifier_number' => $this->nullableTrim($validated['identifier_number'] ?? null),
            'photo_path' => $photoPath,
            'is_insurance_beneficiary' => (bool) ($validated['is_beneficiary'] ?? true),
            'created_at' => $now,
            'updated_at' => $now,
        ];

        $id = (int) DB::table('dependents')->insertGetId($insert);

        $this->securityAudit->recordMutation(
            actorUserId: $user->id,
            legalEntityId: (int) $employment->legal_entity_id,
            auditableType: 'employment',
            auditableId: (int) $employment->id,
            action: 'employee.dependent.created',
            oldValues: [],
            newValues: [
                'id' => $id,
                'record_code' => $recordCode,
                'full_name' => $insert['full_name'],
                'phone' => $insert['phone'],
                'identifier_type' => $insert['identifier_type'],
                'has_photo' => $photoPath !== null,
            ],
        );

        return redirect()->back()->with('success', "Dependent {$recordCode} ({$insert['full_name']}) saved.");
    }

    public function update(Request $request, string $uuid, string $kind, int $id): RedirectResponse
    {
        abort_unless(in_array($kind, ['emergency', 'dependent'], true), 404);

        /** @var User $user */
        $user = $request->user();
        $employment = Employment::where('uuid', $uuid)->firstOrFail();
        $this->authorizeWrite($user, (int) $employment->legal_entity_id);

        $table = $kind === 'emergency' ? 'emergency_contacts' : 'dependents';
        $existing = DB::table($table)
            ->where('id', $id)
            ->where('person_id', $employment->person_id)
            ->first();

        abort_if($existing === null, 404, 'Family record not found.');

        $existingHasPhoto = ! empty($existing->photo_path) && Storage::disk('local')->exists((string) $existing->photo_path);
        $removePhoto = $request->boolean('remove_photo');

        $validated = $this->validatePayload(
            $request,
            $kind,
            (string) ($existing->identifier_type ?? ''),
            $existingHasPhoto && ! $removePhoto,
        );

        $now = now('UTC');
        $oldPhotoPath = trim((string) ($existing->photo_path ?? ''));
        $finalPhotoPath = $oldPhotoPath !== '' ? $oldPhotoPath : null;

        if ($request->hasFile('photo')) {
            $finalPhotoPath = $this->storeUploadedPhoto($request, $employment->uuid, $kind, $oldPhotoPath);
        } elseif ($removePhoto) {
            if ($oldPhotoPath !== '' && Storage::disk('local')->exists($oldPhotoPath)) {
                Storage::disk('local')->delete($oldPhotoPath);
            }
            $finalPhotoPath = null;
        }

        $recordCode = trim((string) ($existing->record_code ?? ''));
        if ($recordCode === '') {
            $recordCode = $this->familyService->generateNextRecordCode($kind);
        }

        $relId = $this->familyService->resolveRelationshipId((string) $validated['relationship']);
        $idNumber = $this->nullableTrim($validated['identifier_number'] ?? null);
        $idType = $idNumber !== null ? $this->nullableTrim($validated['identifier_type'] ?? null) : $this->nullableTrim($validated['identifier_type'] ?? null);

        if ($kind === 'emergency') {
            $isPrimary = array_key_exists('is_primary', $validated)
                ? (bool) $validated['is_primary']
                : (bool) $existing->is_primary;

            if ($isPrimary && ! $existing->is_primary) {
                DB::table('emergency_contacts')
                    ->where('person_id', $employment->person_id)
                    ->where('id', '!=', $id)
                    ->update(['is_primary' => false]);
            }

            $updateData = [
                'record_code' => $recordCode,
                'name' => trim($validated['full_name']),
                'relationship_id' => $relId,
                'phone' => $this->normalizePhone((string) $validated['phone']),
                'address' => $this->nullableTrim($validated['address'] ?? null),
                'identifier_type' => $idType,
                'identifier_number' => $idNumber,
                'photo_path' => $finalPhotoPath,
                'is_primary' => $isPrimary,
                'updated_at' => $now,
            ];

            DB::table('emergency_contacts')->where('id', $id)->update($updateData);
            $action = 'employee.emergency_contact.updated';
            $labelName = $updateData['name'];
        } else {
            $rawPhone = $this->nullableTrim($validated['phone'] ?? null);
            $updateData = [
                'record_code' => $recordCode,
                'full_name' => trim($validated['full_name']),
                'relationship_id' => $relId,
                'date_of_birth' => ! empty($validated['date_of_birth']) ? $validated['date_of_birth'] : null,
                'phone' => $rawPhone !== null ? $this->normalizePhone($rawPhone) : null,
                'address' => $this->nullableTrim($validated['address'] ?? null),
                'identifier_type' => $idType,
                'identifier_number' => $idNumber,
                'photo_path' => $finalPhotoPath,
                'is_insurance_beneficiary' => array_key_exists('is_beneficiary', $validated)
                    ? (bool) $validated['is_beneficiary']
                    : (bool) $existing->is_insurance_beneficiary,
                'updated_at' => $now,
            ];

            DB::table('dependents')->where('id', $id)->update($updateData);
            $action = 'employee.dependent.updated';
            $labelName = $updateData['full_name'];
        }

        $this->securityAudit->recordMutation(
            actorUserId: $user->id,
            legalEntityId: (int) $employment->legal_entity_id,
            auditableType: 'employment',
            auditableId: (int) $employment->id,
            action: $action,
            oldValues: [
                'record_code' => $recordCode,
                'name' => (string) ($existing->name ?? $existing->full_name ?? ''),
                'phone' => $existing->phone ?? null,
                'address' => $existing->address ?? null,
                'identifier_type' => $existing->identifier_type ?? null,
                'identifier_number' => $existing->identifier_number ?? null,
            ],
            newValues: [
                'record_code' => $recordCode,
                'name' => $labelName,
                'phone' => $updateData['phone'],
                'address' => $updateData['address'],
                'identifier_type' => $updateData['identifier_type'],
                'identifier_number' => $updateData['identifier_number'],
                'has_photo' => $finalPhotoPath !== null,
            ],
        );

        return redirect()->back()->with('success', ucfirst($kind) . " record {$recordCode} updated.");
    }

    public function destroy(Request $request, string $uuid, string $kind, int $id): RedirectResponse
    {
        abort_unless(in_array($kind, ['emergency', 'dependent'], true), 404);

        /** @var User $user */
        $user = $request->user();
        $employment = Employment::where('uuid', $uuid)->firstOrFail();
        $this->authorizeWrite($user, (int) $employment->legal_entity_id);

        $table = $kind === 'emergency' ? 'emergency_contacts' : 'dependents';
        $existing = DB::table($table)
            ->where('id', $id)
            ->where('person_id', $employment->person_id)
            ->first();

        abort_if($existing === null, 404, 'Family record not found.');

        $photoPath = trim((string) ($existing->photo_path ?? ''));
        if ($photoPath !== '' && Storage::disk('local')->exists($photoPath)) {
            Storage::disk('local')->delete($photoPath);
        }

        DB::table($table)->where('id', $id)->where('person_id', $employment->person_id)->delete();

        $code = (string) ($existing->record_code ?: strtoupper($kind) . '-' . $id);
        $name = (string) ($existing->name ?? $existing->full_name ?? '');

        $this->securityAudit->recordMutation(
            actorUserId: $user->id,
            legalEntityId: (int) $employment->legal_entity_id,
            auditableType: 'employment',
            auditableId: (int) $employment->id,
            action: $kind === 'emergency' ? 'employee.emergency_contact.deleted' : 'employee.dependent.deleted',
            oldValues: [
                'record_code' => $code,
                'name' => $name,
                'phone' => $existing->phone ?? null,
                'identifier_type' => $existing->identifier_type ?? null,
                'identifier_number' => $existing->identifier_number ?? null,
            ],
            newValues: ['status' => 'Deleted'],
        );

        return redirect()->back()->with('success', ucfirst($kind) . " record {$code} removed.");
    }

    public function showPhoto(Request $request, string $uuid, string $kind, int $id): StreamedResponse
    {
        abort_unless(in_array($kind, ['emergency', 'dependent'], true), 404);

        /** @var User $user */
        $user = $request->user();
        $employment = Employment::where('uuid', $uuid)->firstOrFail();

        $isOwnRecord = (int) ($user->person_id ?? 0) > 0 && (int) $user->person_id === (int) $employment->person_id;
        if (! $isOwnRecord && ! $this->scopeService->hasGlobalAdminRole($user)) {
            $this->scopeService->authorizePermission($user, 'employee.view', (int) $employment->legal_entity_id);
        }

        $table = $kind === 'emergency' ? 'emergency_contacts' : 'dependents';
        $row = DB::table($table)
            ->where('id', $id)
            ->where('person_id', $employment->person_id)
            ->first(['photo_path']);

        abort_if($row === null || empty($row->photo_path), 404);

        $path = (string) $row->photo_path;
        abort_unless(Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, [
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePayload(
        Request $request,
        string $kind,
        ?string $keepExistingIdType,
        bool $alreadyHasPhoto,
    ): array {
        $cfg = $this->familyService->settings();
        $maxPhotoKb = $cfg['max_photo_mb'] * 1024;
        $allowedIdTypes = $this->familyService->allowedIdentifierTypeCodes($keepExistingIdType);

        $phoneRule = ($kind === 'emergency' || $cfg['require_dependent_phone'])
            ? ['required', 'string', 'max:50']
            : ['nullable', 'string', 'max:50'];

        $addressRule = $cfg['require_address']
            ? ['required', 'string', 'max:1000']
            : ['nullable', 'string', 'max:1000'];

        $idNumRule = $cfg['require_identifier']
            ? ['required', 'string', 'max:120']
            : ['nullable', 'string', 'max:120'];

        $photoRule = ($cfg['require_photo'] && ! $alreadyHasPhoto)
            ? ['required', 'image', 'mimes:jpg,jpeg,png,webp', "max:{$maxPhotoKb}"]
            : ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', "max:{$maxPhotoKb}"];

        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:150'],
            'relationship' => ['required', 'string', 'max:80'],
            'phone' => $phoneRule,
            'address' => $addressRule,
            'identifier_type' => ['nullable', 'string', 'max:60', Rule::in($allowedIdTypes)],
            'identifier_number' => $idNumRule,
            'date_of_birth' => ['nullable', 'date'],
            'is_primary' => ['nullable', 'boolean'],
            'is_beneficiary' => ['nullable', 'boolean'],
            'remove_photo' => ['nullable', 'boolean'],
            'photo' => $photoRule,
        ]);

        if (! empty($validated['identifier_number']) && empty($validated['identifier_type'])) {
            $validated['identifier_type'] = $allowedIdTypes[0] ?? 'nid';
        }

        return $validated;
    }

    private function storeUploadedPhoto(
        Request $request,
        string $employmentUuid,
        string $kind,
        ?string $previousPath,
    ): ?string {
        if (! $request->hasFile('photo')) {
            return null;
        }

        /** @var UploadedFile $photo */
        $photo = $request->file('photo');
        $ext = strtolower($photo->getClientOriginalExtension() ?: 'jpg');
        $filename = sprintf('%s_%s_%s.%s', $kind, $employmentUuid, Str::lower(Str::random(10)), $ext);

        if ($previousPath !== null && $previousPath !== '' && Storage::disk('local')->exists($previousPath)) {
            Storage::disk('local')->delete($previousPath);
        }

        $photo->storeAs('family_photos', $filename, 'local');

        return "family_photos/{$filename}";
    }

    private function authorizeWrite(User $user, int $legalEntityId): void
    {
        if ($this->scopeService->hasGlobalAdminRole($user)) {
            return;
        }

        $this->scopeService->authorizePermission($user, 'employee.update', $legalEntityId);
    }

    private function normalizePhone(string $phone): string
    {
        $clean = trim($phone);
        if (preg_match('/^\+?(\d+)\.0+$/', $clean, $m) === 1) {
            return (str_starts_with($clean, '+') ? '+' : '') . $m[1];
        }

        return $clean;
    }

    private function nullableTrim(mixed $value): ?string
    {
        $clean = trim((string) ($value ?? ''));

        return $clean !== '' ? $clean : null;
    }
}
