<?php

declare(strict_types=1);

namespace App\Domains\Recruitment\Services;

use App\Domains\EmployeeCore\Services\EmployeeFamilyRecordService;
use App\Domains\EmployeeCore\Services\EmployeeReferenceService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class OnboardingIntakeContactsAndReferencesService
{
    public function __construct(
        private readonly EmployeeFamilyRecordService $familyService,
        private readonly EmployeeReferenceService $referenceService,
    ) {}

    /**
     * Build Admin-configurable policy flags & dropdown options for Onboarding Packet Emergency Contacts & References.
     *
     * @param  array<string, mixed>  $cfg
     * @return array<string, mixed>
     */
    public function policyExtras(array $cfg): array
    {
        $rawFlags = $cfg['intake_field_flags_json'] ?? '{}';
        $flags = is_string($rawFlags) ? (json_decode($rawFlags, true) ?: []) : (is_array($rawFlags) ? $rawFlags : []);

        $ecFlag = is_array($flags['emergency_contact'] ?? null) ? $flags['emergency_contact'] : [];
        $refFlag = is_array($flags['employee_references'] ?? null) ? $flags['employee_references'] : [];

        $ecEnabled = array_key_exists('enabled', $ecFlag) ? (bool) $ecFlag['enabled'] : true;
        $ecRequired = $ecEnabled && (array_key_exists('required', $ecFlag) ? (bool) $ecFlag['required'] : true);

        $refEnabled = array_key_exists('enabled', $refFlag) ? (bool) $refFlag['enabled'] : true;
        $refRequired = $refEnabled && (array_key_exists('required', $refFlag) ? (bool) $refFlag['required'] : true);

        $ecCount = max(1, min(5, (int) ($cfg['intake_emergency_contacts_count'] ?? 2)));
        $refCount = max(1, min(5, (int) ($cfg['intake_references_count'] ?? 2)));

        $familySettings = $this->familyService->settings();
        $refSettings = $this->referenceService->settings();

        return [
            'emergency_contacts_enabled' => $ecEnabled,
            'emergency_contacts_required' => $ecRequired,
            'emergency_contacts_count' => $ecCount,
            'require_ec_nid' => ($cfg['intake_require_ec_nid'] ?? '1') === '1',
            'require_ec_photo' => ($cfg['intake_require_ec_photo'] ?? '0') === '1',
            'references_enabled' => $refEnabled,
            'references_required' => $refRequired,
            'references_count' => $refCount,
            'require_reference_contact' => (bool) ($refSettings['require_email_or_phone'] ?? true),
            'family_relationships' => $familySettings['relationships'],
            'family_identifier_types' => $familySettings['active_identifier_types'],
            'reference_types' => $refSettings['active_types'],
        ];
    }

    /**
     * Validate and normalize candidate-submitted Emergency Contacts (with photos & NID) and Employee References.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, UploadedFile|null>  $uploads
     * @param  array<string, mixed>  $policy
     * @return array{emergency_contacts:list<array<string,string>>,references:list<array<string,string>>}
     */
    public function validateAndNormalizeSubmission(
        int $intakeId,
        array $data,
        array $uploads,
        array $policy,
        int $maxBytes,
    ): array {
        $allowedPhotoMimes = ['image/jpeg', 'image/png', 'image/webp'];

        // 1. Emergency Contacts
        $ecEnabled = (bool) ($policy['emergency_contacts_enabled'] ?? true);
        $ecRequired = (bool) ($policy['emergency_contacts_required'] ?? true);
        $ecMinCount = (int) ($policy['emergency_contacts_count'] ?? 2);
        $requireEcNid = (bool) ($policy['require_ec_nid'] ?? true);
        $requireEcPhoto = (bool) ($policy['require_ec_photo'] ?? false);

        $rawContacts = is_array($data['emergency_contacts'] ?? null) ? array_values($data['emergency_contacts']) : [];
        $normalizedContacts = [];

        if ($ecEnabled) {
            foreach ($rawContacts as $idx => $item) {
                if (! is_array($item)) {
                    continue;
                }

                $name = trim((string) ($item['full_name'] ?? ''));
                $rel = trim((string) ($item['relationship'] ?? ''));
                $phone = trim((string) ($item['phone'] ?? ''));
                $address = trim((string) ($item['address'] ?? ''));
                $idType = trim((string) ($item['identifier_type'] ?? 'nid')) ?: 'nid';
                $idNum = trim((string) ($item['identifier_number'] ?? ''));
                $photoKey = "ec_photo_{$idx}";
                $uploadedPhoto = $uploads[$photoKey] ?? null;

                $hasExistingPhoto = DB::table('offer_onboarding_intake_files')
                    ->where('intake_id', $intakeId)
                    ->where('file_category', $photoKey)
                    ->exists();

                $isBlank = $name === '' && $phone === '' && $address === '' && $idNum === '' && ! ($uploadedPhoto instanceof UploadedFile);
                if ($isBlank && (! $ecRequired || count($normalizedContacts) >= $ecMinCount)) {
                    continue;
                }

                $numLabel = $idx + 1;
                if ($name === '' || $phone === '') {
                    throw new RuntimeException("Emergency Contact #{$numLabel}: Full name and phone number are required.");
                }
                if ($address === '') {
                    throw new RuntimeException("Emergency Contact #{$numLabel}: Residential address is required.");
                }
                if ($requireEcNid && $idNum === '') {
                    throw new RuntimeException("Emergency Contact #{$numLabel}: NID / Government ID number is required.");
                }
                if ($requireEcPhoto && ! ($uploadedPhoto instanceof UploadedFile) && ! $hasExistingPhoto) {
                    throw new RuntimeException("Emergency Contact #{$numLabel}: Photo upload is required.");
                }

                if ($uploadedPhoto instanceof UploadedFile) {
                    $mime = strtolower((string) $uploadedPhoto->getMimeType());
                    if ($uploadedPhoto->getSize() > $maxBytes || ! in_array($mime, $allowedPhotoMimes, true)) {
                        throw new RuntimeException("Emergency Contact #{$numLabel} photo must be JPG, PNG, or WEBP within the configured size limit.");
                    }
                }

                $normalizedContacts[] = [
                    'slot_index' => (string) $idx,
                    'photo_category' => $photoKey,
                    'full_name' => $name,
                    'relationship' => $rel !== '' ? $rel : 'Spouse',
                    'phone' => $phone,
                    'address' => $address,
                    'identifier_type' => $idType,
                    'identifier_number' => $idNum,
                ];
            }

            if ($ecRequired && count($normalizedContacts) < $ecMinCount) {
                throw new RuntimeException("Please provide at least {$ecMinCount} complete Emergency Contacts.");
            }
        }

        // 2. Employee References
        $refEnabled = (bool) ($policy['references_enabled'] ?? true);
        $refRequired = (bool) ($policy['references_required'] ?? true);
        $refMinCount = (int) ($policy['references_count'] ?? 2);
        $requireRefContact = (bool) ($policy['require_reference_contact'] ?? true);

        $rawRefs = is_array($data['references'] ?? null) ? array_values($data['references']) : [];
        $normalizedRefs = [];

        if ($refEnabled) {
            foreach ($rawRefs as $idx => $item) {
                if (! is_array($item)) {
                    continue;
                }

                $name = trim((string) ($item['full_name'] ?? ''));
                $relType = trim((string) ($item['relationship_type'] ?? 'former_manager')) ?: 'former_manager';
                $company = trim((string) ($item['company_organization'] ?? ''));
                $title = trim((string) ($item['job_title'] ?? ''));
                $email = strtolower(trim((string) ($item['email'] ?? '')));
                $phone = trim((string) ($item['phone'] ?? ''));
                $duration = trim((string) ($item['known_duration'] ?? ''));
                $notes = trim((string) ($item['notes'] ?? ''));

                $isBlank = $name === '' && $company === '' && $email === '' && $phone === '';
                if ($isBlank && (! $refRequired || count($normalizedRefs) >= $refMinCount)) {
                    continue;
                }

                $numLabel = $idx + 1;
                if ($name === '') {
                    throw new RuntimeException("Employee Reference #{$numLabel}: Full name is required.");
                }
                if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    throw new RuntimeException("Employee Reference #{$numLabel}: Invalid email address format.");
                }
                if ($requireRefContact && $email === '' && $phone === '') {
                    throw new RuntimeException("Employee Reference #{$numLabel}: Please provide at least an email address or phone number.");
                }

                $normalizedRefs[] = [
                    'full_name' => $name,
                    'relationship_type' => $relType,
                    'company_organization' => $company,
                    'job_title' => $title,
                    'email' => $email,
                    'phone' => $phone,
                    'known_duration' => $duration,
                    'notes' => $notes,
                ];
            }

            if ($refRequired && count($normalizedRefs) < $refMinCount) {
                throw new RuntimeException("Please provide at least {$refMinCount} complete Employee References.");
            }
        }

        return [
            'emergency_contacts' => $normalizedContacts,
            'references' => $normalizedRefs,
        ];
    }

    /**
     * Format stored Emergency Contacts & References with photo preview URLs for HR / Manager review screens.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<int, array<string, mixed>>  $files
     * @return array{emergency_contacts:list<array<string,mixed>>,references:list<array<string,mixed>>}
     */
    public function presentForReview(array $payload, array $files): array
    {
        $filesByCategory = [];
        foreach ($files as $f) {
            $cat = (string) ($f['file_category'] ?? '');
            if ($cat !== '') {
                $filesByCategory[$cat] = $f;
            }
        }

        $idTypeMap = [];
        foreach ($this->familyService->settings()['identifier_types'] as $t) {
            $idTypeMap[$t['code']] = $t['name'];
        }

        $refTypeMap = [];
        foreach ($this->referenceService->settings()['types'] as $t) {
            $refTypeMap[$t['code']] = $t['name'];
        }

        $ecOut = [];
        $rawContacts = is_array($payload['emergency_contacts'] ?? null) ? $payload['emergency_contacts'] : [];
        foreach (array_values($rawContacts) as $idx => $ec) {
            if (! is_array($ec) || trim((string) ($ec['full_name'] ?? '')) === '') {
                continue;
            }
            $cat = (string) ($ec['photo_category'] ?? "ec_photo_{$idx}");
            $photoFile = $filesByCategory[$cat] ?? null;
            $idCode = (string) ($ec['identifier_type'] ?? '');

            $ecOut[] = [
                'full_name' => (string) ($ec['full_name'] ?? ''),
                'relationship' => (string) ($ec['relationship'] ?? 'Other'),
                'phone' => (string) ($ec['phone'] ?? ''),
                'address' => (string) ($ec['address'] ?? ''),
                'identifier_type' => $idCode,
                'identifier_type_label' => $idCode !== '' ? ($idTypeMap[$idCode] ?? strtoupper(str_replace('_', ' ', $idCode))) : '',
                'identifier_number' => (string) ($ec['identifier_number'] ?? ''),
                'photo_file' => $photoFile,
                'photo_preview_url' => $photoFile['preview_url'] ?? null,
                'photo_download_url' => $photoFile['download_url'] ?? null,
            ];
        }

        $refOut = [];
        $rawRefs = is_array($payload['references'] ?? null) ? $payload['references'] : [];
        foreach (array_values($rawRefs) as $ref) {
            if (! is_array($ref) || trim((string) ($ref['full_name'] ?? '')) === '') {
                continue;
            }
            $rCode = (string) ($ref['relationship_type'] ?? 'colleague');

            $refOut[] = [
                'full_name' => (string) ($ref['full_name'] ?? ''),
                'relationship_type' => $rCode,
                'relationship_label' => $refTypeMap[$rCode] ?? ucwords(str_replace('_', ' ', $rCode)),
                'company_organization' => (string) ($ref['company_organization'] ?? ''),
                'job_title' => (string) ($ref['job_title'] ?? ''),
                'email' => (string) ($ref['email'] ?? ''),
                'phone' => (string) ($ref['phone'] ?? ''),
                'known_duration' => (string) ($ref['known_duration'] ?? ''),
                'notes' => (string) ($ref['notes'] ?? ''),
            ];
        }

        return [
            'emergency_contacts' => $ecOut,
            'references' => $refOut,
        ];
    }

    /**
     * Commit approved Onboarding Packet Emergency Contacts & Employee References into Employee 360° tables.
     *
     * @param  array<string, mixed>  $payload
     */
    public function commitToEmployee(
        int $intakeId,
        int $personId,
        int $employmentId,
        string $employmentUuid,
        array $payload,
        int $reviewerUserId,
    ): void {
        $now = now('UTC');

        // 1. Sync Emergency Contacts -> emergency_contacts
        if (Schema::hasTable('emergency_contacts') && is_array($payload['emergency_contacts'] ?? null)) {
            $hasEnhancedCols = Schema::hasColumn('emergency_contacts', 'record_code');
            $hasPrimaryAlready = DB::table('emergency_contacts')
                ->where('person_id', $personId)
                ->where('is_primary', true)
                ->exists();

            foreach (array_values($payload['emergency_contacts']) as $idx => $ec) {
                if (! is_array($ec)) {
                    continue;
                }
                $name = trim((string) ($ec['full_name'] ?? ''));
                $phone = trim((string) ($ec['phone'] ?? ''));
                if ($name === '' || $phone === '') {
                    continue;
                }

                $relId = $this->familyService->resolveRelationshipId((string) ($ec['relationship'] ?? 'Other'));
                $address = trim((string) ($ec['address'] ?? ''));
                $idType = trim((string) ($ec['identifier_type'] ?? ''));
                $idNum = trim((string) ($ec['identifier_number'] ?? ''));

                $photoCat = (string) ($ec['photo_category'] ?? "ec_photo_{$idx}");
                $intakePhoto = DB::table('offer_onboarding_intake_files')
                    ->where('intake_id', $intakeId)
                    ->where('file_category', $photoCat)
                    ->orderByDesc('id')
                    ->first();

                $copiedPhotoPath = null;
                if ($intakePhoto !== null && Storage::disk('local')->exists((string) $intakePhoto->storage_path)) {
                    $ext = strtolower(pathinfo((string) $intakePhoto->original_name, PATHINFO_EXTENSION) ?: 'jpg');
                    $copiedPhotoPath = sprintf('family_photos/emergency_%s_%s.%s', $employmentUuid, Str::lower(Str::random(10)), $ext);
                    Storage::disk('local')->put($copiedPhotoPath, (string) Storage::disk('local')->get((string) $intakePhoto->storage_path));
                }

                $existingEc = DB::table('emergency_contacts')
                    ->where('person_id', $personId)
                    ->whereRaw('LOWER(TRIM(name)) = ?', [strtolower($name)])
                    ->first();

                if ($existingEc !== null) {
                    $upd = [
                        'relationship_id' => $relId,
                        'phone' => $phone,
                        'address' => $address !== '' ? $address : $existingEc->address,
                        'updated_at' => $now,
                    ];
                    if ($hasEnhancedCols) {
                        if (empty($existingEc->record_code)) {
                            $upd['record_code'] = $this->familyService->generateNextRecordCode('emergency');
                        }
                        if ($idNum !== '') {
                            $upd['identifier_type'] = $idType !== '' ? $idType : 'nid';
                            $upd['identifier_number'] = $idNum;
                        }
                        if ($copiedPhotoPath !== null) {
                            $upd['photo_path'] = $copiedPhotoPath;
                        }
                    }
                    DB::table('emergency_contacts')->where('id', $existingEc->id)->update($upd);
                } else {
                    $isPrimary = ! $hasPrimaryAlready && $idx === 0;
                    if ($isPrimary) {
                        $hasPrimaryAlready = true;
                    }

                    $ins = [
                        'person_id' => $personId,
                        'name' => $name,
                        'relationship_id' => $relId,
                        'phone' => $phone,
                        'address' => $address !== '' ? $address : null,
                        'is_primary' => $isPrimary,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                    if ($hasEnhancedCols) {
                        $ins['record_code'] = $this->familyService->generateNextRecordCode('emergency');
                        $ins['identifier_type'] = $idNum !== '' ? ($idType !== '' ? $idType : 'nid') : ($idType !== '' ? $idType : null);
                        $ins['identifier_number'] = $idNum !== '' ? $idNum : null;
                        $ins['photo_path'] = $copiedPhotoPath;
                    }
                    DB::table('emergency_contacts')->insert($ins);
                }
            }
        }

        // 2. Sync Employee References -> person_references
        if (Schema::hasTable('person_references') && is_array($payload['references'] ?? null)) {
            foreach (array_values($payload['references']) as $ref) {
                if (! is_array($ref)) {
                    continue;
                }
                $name = trim((string) ($ref['full_name'] ?? ''));
                if ($name === '') {
                    continue;
                }

                $relType = trim((string) ($ref['relationship_type'] ?? 'colleague')) ?: 'colleague';
                $company = trim((string) ($ref['company_organization'] ?? ''));
                $title = trim((string) ($ref['job_title'] ?? ''));
                $email = strtolower(trim((string) ($ref['email'] ?? '')));
                $phone = trim((string) ($ref['phone'] ?? ''));
                $duration = trim((string) ($ref['known_duration'] ?? ''));
                $notes = trim((string) ($ref['notes'] ?? ''));

                $existingRef = DB::table('person_references')
                    ->where('person_id', $personId)
                    ->whereNull('deleted_at')
                    ->whereRaw('LOWER(TRIM(full_name)) = ?', [strtolower($name)])
                    ->first();

                if ($existingRef !== null) {
                    DB::table('person_references')->where('id', $existingRef->id)->update([
                        'employment_id' => $existingRef->employment_id ?: $employmentId,
                        'relationship_type' => $relType,
                        'company_organization' => $company !== '' ? $company : $existingRef->company_organization,
                        'job_title' => $title !== '' ? $title : $existingRef->job_title,
                        'email' => $email !== '' ? $email : $existingRef->email,
                        'phone' => $phone !== '' ? $phone : $existingRef->phone,
                        'known_duration' => $duration !== '' ? $duration : $existingRef->known_duration,
                        'notes' => $notes !== '' ? $notes : $existingRef->notes,
                        'updated_at' => $now,
                    ]);
                } else {
                    DB::table('person_references')->insert([
                        'uuid' => (string) Str::uuid(),
                        'reference_code' => $this->referenceService->generateNextReferenceCode(),
                        'person_id' => $personId,
                        'employment_id' => $employmentId,
                        'full_name' => $name,
                        'relationship_type' => $relType,
                        'company_organization' => $company !== '' ? $company : null,
                        'job_title' => $title !== '' ? $title : null,
                        'email' => $email !== '' ? $email : null,
                        'phone' => $phone !== '' ? $phone : null,
                        'known_duration' => $duration !== '' ? $duration : null,
                        'verification_status' => 'pending',
                        'notes' => $notes !== '' ? $notes : 'Submitted via Candidate Onboarding Packet',
                        'created_by_user_id' => $reviewerUserId > 0 ? $reviewerUserId : null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }
    }
}
