<?php

declare(strict_types=1);

namespace App\Domains\Recruitment\Services;

use App\Domains\Administration\Services\RuntimeMailerService;
use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Administration\Services\SystemSettingsService;
use App\Domains\Banking\Models\EmployeeBankAccount;
use App\Domains\EmployeeCore\Services\EmployeeAccountProvisioningService;
use App\Domains\EmployeeCore\Services\EmployeeLifecycleService;
use App\Domains\Identity\Models\Person;
use App\Domains\Identity\Models\PersonIdentifier;
use App\Domains\Identity\Models\User;
use App\Domains\Organization\Models\LegalEntity;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class OfferOnboardingIntakeService
{
    public const MAX_DOC_KB = 2048; // 2 MB strict limit for gov ID & blank checkbook page
    public const MAX_PHOTO_KB = 2048;

    public function __construct(
        private readonly SystemSettingsService $settingsService,
        private readonly OfferLetterDocumentService $offerService,
        private readonly EmployeeLifecycleService $lifecycleService,
        private readonly EmployeeAccountProvisioningService $accountProvisioning,
        private readonly OnboardingIntakeAuthorizationService $intakeAuth,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function policyConfig(): array
    {
        $cfg = $this->settingsService->allSettings();
        $customFields = [];
        $rawFields = $cfg['intake_custom_fields_json'] ?? '[]';
        $decoded = is_string($rawFields) ? json_decode($rawFields, true) : $rawFields;
        if (is_array($decoded)) {
            foreach ($decoded as $field) {
                if (! is_array($field) || empty($field['key']) || empty($field['label'])) {
                    continue;
                }
                $customFields[] = [
                    'key' => preg_replace('/[^a-z0-9_]/', '_', strtolower((string) $field['key'])) ?: 'custom_field',
                    'label' => (string) $field['label'],
                    'type' => in_array((string) ($field['type'] ?? 'text'), ['text', 'textarea', 'file'], true)
                        ? (string) $field['type']
                        : 'text',
                    'required' => (bool) ($field['required'] ?? false),
                ];
            }
        }

        return [
            'enabled' => ($cfg['intake_enabled'] ?? '1') === '1',
            'max_upload_kb' => max(256, min(2048, (int) ($cfg['intake_max_upload_kb'] ?? self::MAX_DOC_KB))),
            'require_checkbook' => ($cfg['intake_require_checkbook'] ?? '1') === '1',
            'reviewer_emails' => trim((string) ($cfg['intake_reviewer_emails'] ?? '')) ?: (trim((string) ($cfg['offer_signed_to_emails'] ?? '')) ?: trim((string) ($cfg['admin_notification_emails'] ?? ''))),
            'custom_fields' => $customFields,
            ...app(OnboardingIntakeContactsAndReferencesService::class)->policyExtras($cfg),
        ];
    }

    /**
     * @return object
     */
    public function ensureIntakeForOfferUuid(string $offerUuid): object
    {
        $existing = DB::table('offer_onboarding_intakes')->where('offer_uuid', $offerUuid)->first();
        if ($existing !== null) {
            return $existing;
        }

        $record = $this->offerService->findRecordByUuidOrToken($offerUuid);
        $uuid = (string) Str::uuid();
        $token = Str::random(48);

        $initialPayload = [
            'full_legal_name' => (string) ($record['candidate_name'] ?? ''),
            'address' => (string) ($record['candidate_address'] ?? ''),
            'phone' => (string) ($record['candidate_phone'] ?? ''),
            'personal_email' => (string) ($record['candidate_email'] ?? ''),
            'id_type' => 'nid',
            'id_number' => '',
            'bank_name' => '',
            'account_holder_name' => (string) ($record['candidate_name'] ?? ''),
            'account_number' => '',
            'routing_swift' => '',
            'custom_values' => [],
            'emergency_contacts' => [],
            'references' => [],
        ];

        $id = DB::table('offer_onboarding_intakes')->insertGetId([
            'uuid' => $uuid,
            'offer_uuid' => $offerUuid,
            'intake_token' => $token,
            'status' => 'pending_candidate',
            'payload_json' => json_encode($initialPayload),
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        return (object) DB::table('offer_onboarding_intakes')->where('id', $id)->first();
    }

    /**
     * @return array{intake:array<string,mixed>,offer:array<string,mixed>,files:array<int,array<string,mixed>>,policy:array<string,mixed>}
     */
    public function getIntakeBundleByToken(string $token): array
    {
        $intake = DB::table('offer_onboarding_intakes')->where('intake_token', $token)->first();
        abort_if($intake === null, 404);

        $offer = $this->offerService->findRecordByUuidOrToken((string) $intake->offer_uuid);
        $files = DB::table('offer_onboarding_intake_files')
            ->where('intake_id', $intake->id)
            ->orderBy('id')
            ->get()
            ->map(static fn ($f): array => [
                'uuid' => $f->uuid,
                'file_category' => $f->file_category,
                'field_key' => $f->field_key,
                'original_name' => $f->original_name,
                'mime_type' => $f->mime_type,
                'size_bytes' => (int) $f->size_bytes,
                'sha256' => $f->sha256,
            ])
            ->all();

        $payload = is_string($intake->payload_json) ? (json_decode($intake->payload_json, true) ?? []) : [];

        return [
            'intake' => [
                'uuid' => $intake->uuid,
                'intake_number' => $this->settingsService->formatDocumentNumber('ONB', (int) $intake->id),
                'offer_uuid' => $intake->offer_uuid,
                'intake_token' => $intake->intake_token,
                'status' => $intake->status,
                'payload' => $payload,
                'hr_remarks' => $intake->hr_remarks,
                'revision_count' => (int) $intake->revision_count,
                'submitted_at' => $intake->submitted_at,
                'reviewed_at' => $intake->reviewed_at,
                'person_id' => $intake->person_id,
                'employment_id' => $intake->employment_id,
            ],
            'offer' => $offer,
            'files' => $files,
            'policy' => $this->policyConfig(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, UploadedFile|null>  $uploads
     */
    public function submitCandidateIntake(string $token, array $data, array $uploads): array
    {
        $bundle = $this->getIntakeBundleByToken($token);
        $intakeRow = DB::table('offer_onboarding_intakes')->where('intake_token', $token)->firstOrFail();

        if ($intakeRow->status === 'approved') {
            throw new RuntimeException('This onboarding submission has already been approved and locked.');
        }
        if ($intakeRow->status === 'submitted_for_review') {
            throw new RuntimeException('This onboarding submission is locked while under HR review. HR will reopen this link if any corrections are required.');
        }

        $policy = $this->policyConfig();
        $maxBytes = ((int) $policy['max_upload_kb']) * 1024;

        $this->validateIntakeFiles($intakeRow->id, $uploads, $policy, $maxBytes);
        $contactsAndRefs = app(OnboardingIntakeContactsAndReferencesService::class)
            ->validateAndNormalizeSubmission((int) $intakeRow->id, $data, $uploads, $policy, $maxBytes);

        $payload = [
            'full_legal_name' => trim((string) $data['full_legal_name']),
            'address' => trim((string) $data['address']),
            'phone' => trim((string) $data['phone']),
            'personal_email' => strtolower(trim((string) $data['personal_email'])),
            'id_type' => (string) $data['id_type'],
            'id_number' => trim((string) $data['id_number']),
            'bank_name' => trim((string) $data['bank_name']),
            'account_holder_name' => trim((string) $data['account_holder_name']),
            'account_number' => trim((string) $data['account_number']),
            'routing_swift' => trim((string) ($data['routing_swift'] ?? '')),
            'custom_values' => is_array($data['custom_values'] ?? null) ? $data['custom_values'] : [],
            'emergency_contacts' => $contactsAndRefs['emergency_contacts'],
            'references' => $contactsAndRefs['references'],
        ];

        $this->persistUploadedFiles((int) $intakeRow->id, (string) $intakeRow->uuid, $uploads);

        $nextRevision = ((int) $intakeRow->revision_count) + ($intakeRow->status === 'changes_requested' ? 1 : 0);

        DB::table('offer_onboarding_intakes')
            ->where('id', $intakeRow->id)
            ->update([
                'status' => 'submitted_for_review',
                'payload_json' => json_encode($payload),
                'revision_count' => $nextRevision,
                'submitted_at' => now('UTC'),
                'submitted_notified_at' => null,
                'updated_at' => now('UTC'),
            ]);

        $this->notifyReviewersOnce((int) $intakeRow->id, $bundle['offer'], $payload, $policy);

        return $this->getIntakeBundleByToken($token);
    }

    public function requestChanges(string $intakeUuid, int $reviewerUserId, string $remarks): void
    {
        $intake = DB::table('offer_onboarding_intakes')->where('uuid', $intakeUuid)->firstOrFail();
        if ($intake->status === 'approved') {
            throw new RuntimeException('Approved onboarding records cannot be sent back for changes.');
        }

        DB::table('offer_onboarding_intakes')
            ->where('id', $intake->id)
            ->update([
                'status' => 'changes_requested',
                'hr_remarks' => trim($remarks),
                'reviewed_by_user_id' => $reviewerUserId,
                'reviewed_at' => now('UTC'),
                'reviewed_notified_at' => null,
                'updated_at' => now('UTC'),
            ]);

        $offer = $this->offerService->findRecordByUuidOrToken((string) $intake->offer_uuid);
        $payload = is_string($intake->payload_json) ? (json_decode($intake->payload_json, true) ?? []) : [];
        $candidateEmail = strtolower(trim((string) ($payload['personal_email'] ?? $offer['candidate_email'] ?? '')));

        if ($candidateEmail !== '' && filter_var($candidateEmail, FILTER_VALIDATE_EMAIL)) {
            $intakeUrl = url("/offer/intake/{$intake->intake_token}");
            try {
                app(RuntimeMailerService::class)->configureFromSettings();
                $tpl = app(\App\Domains\Administration\Services\EmailTemplateService::class)->render('intake_changes_requested', [
                    'candidate_name' => (string) ($payload['full_legal_name'] ?? ''),
                    'offer_number' => (string) ($offer['offer_number'] ?? ''),
                    'hr_remarks' => trim($remarks),
                    'intake_url' => $intakeUrl,
                ]);
                Mail::raw(
                    $tpl['body'],
                    static function ($m) use ($candidateEmail, $tpl): void {
                        $m->to($candidateEmail)->subject($tpl['subject']);
                    }
                );
                DB::table('offer_onboarding_intakes')->where('id', $intake->id)->update(['reviewed_notified_at' => now('UTC')]);
            } catch (Throwable $e) {
                Log::warning('Intake revision email failed', ['intake_uuid' => $intakeUuid, 'error' => $e->getMessage()]);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    public function approveAndCommit(string $intakeUuid, int $reviewerUserId, array $overrides = []): array
    {
        $intake = DB::table('offer_onboarding_intakes')->where('uuid', $intakeUuid)->firstOrFail();
        if ($intake->status === 'approved' && $intake->employment_id !== null) {
            return ['person_id' => (int) $intake->person_id, 'employment_id' => (int) $intake->employment_id];
        }

        $offer = $this->offerService->findRecordByUuidOrToken((string) $intake->offer_uuid);
        $payload = is_string($intake->payload_json) ? (json_decode($intake->payload_json, true) ?? []) : [];

        $legalEntityId = (int) ($overrides['legal_entity_id'] ?? DB::table('legal_entities')->orderBy('id')->value('id'));
        $branchId = (int) ($overrides['branch_id'] ?? DB::table('branches')->where('legal_entity_id', $legalEntityId)->value('id') ?? DB::table('branches')->value('id'));
        $departmentId = (int) ($overrides['department_id'] ?? DB::table('departments')->where('legal_entity_id', $legalEntityId)->value('id') ?? DB::table('departments')->value('id'));
        $positionId = (int) ($overrides['job_position_id'] ?? DB::table('job_positions')->where('legal_entity_id', $legalEntityId)->value('id') ?? DB::table('job_positions')->value('id'));
        $employmentTypeId = (int) ($overrides['employment_type_id'] ?? DB::table('employment_types')->where('code', 'full_time')->value('id') ?? DB::table('employment_types')->value('id'));

        /** @var LegalEntity $legalEntity */
        $legalEntity = LegalEntity::findOrFail($legalEntityId);

        $fullName = trim((string) ($payload['full_legal_name'] ?? $offer['candidate_name'] ?? 'Employee'));
        $parts = preg_split('/\s+/', $fullName, 2) ?: ['Employee'];
        $firstName = $parts[0];
        $lastName = $parts[1] ?? null;

        $result = DB::transaction(function () use (
            $intake,
            $offer,
            $payload,
            $reviewerUserId,
            $legalEntity,
            $branchId,
            $departmentId,
            $positionId,
            $employmentTypeId,
            $firstName,
            $lastName
        ): array {
            $candidateEmails = array_values(array_unique(array_filter([
                strtolower(trim((string) ($payload['personal_email'] ?? ''))),
                strtolower(trim((string) ($offer['candidate_email'] ?? ''))),
            ])));

            $existingEmpId = $intake->employment_id !== null ? (int) $intake->employment_id : null;
            if ($existingEmpId === null && $candidateEmails !== []) {
                $hasPersonSoftDeletes = Schema::hasColumn('persons', 'deleted_at');
                $hasEmpStatuses = Schema::hasTable('employment_statuses');

                $matchByContact = DB::table('employments')
                    ->join('persons', 'persons.id', '=', 'employments.person_id')
                    ->join('person_contact_details as pcd', 'pcd.person_id', '=', 'persons.id')
                    ->whereNull('employments.deleted_at')
                    ->when($hasPersonSoftDeletes, static fn ($q) => $q->whereNull('persons.deleted_at'))
                    ->whereIn(DB::raw('LOWER(TRIM(pcd.value))'), $candidateEmails);

                if ($hasEmpStatuses) {
                    $matchByContact
                        ->leftJoin('employment_statuses as es_match', 'es_match.id', '=', 'employments.employment_status_id')
                        ->orderByRaw("CASE WHEN es_match.code IN ('active', 'probation', 'on_leave') THEN 0 ELSE 1 END");
                }

                $matchedId = $matchByContact->orderByDesc('employments.id')->value('employments.id');

                if ($matchedId === null) {
                    $matchByUser = DB::table('employments')
                        ->join('persons', 'persons.id', '=', 'employments.person_id')
                        ->join('users as u', 'u.person_id', '=', 'persons.id')
                        ->whereNull('employments.deleted_at')
                        ->whereNull('u.deleted_at')
                        ->when($hasPersonSoftDeletes, static fn ($q) => $q->whereNull('persons.deleted_at'))
                        ->whereIn(DB::raw('LOWER(TRIM(u.email))'), $candidateEmails);

                    if ($hasEmpStatuses) {
                        $matchByUser
                            ->leftJoin('employment_statuses as es_match', 'es_match.id', '=', 'employments.employment_status_id')
                            ->orderByRaw("CASE WHEN es_match.code IN ('active', 'probation', 'on_leave') THEN 0 ELSE 1 END");
                    }

                    $matchedId = $matchByUser->orderByDesc('employments.id')->value('employments.id');
                }

                $existingEmpId = $matchedId !== null ? (int) $matchedId : null;
            }

            if ($existingEmpId !== null) {
                $employment = \App\Domains\EmployeeCore\Models\Employment::findOrFail((int) $existingEmpId);
                $legalEntity = LegalEntity::findOrFail((int) $employment->legal_entity_id);
            } else {
                $hireDate = now('UTC')->toDateString();
                $empNumber = 'EMP-' . strtoupper(Str::random(6));

                $employment = $this->lifecycleService->hireEmployee([
                    'first_name' => $firstName,
                    'last_name' => $lastName,
                    'personal_email' => $payload['personal_email'] ?? null,
                    'work_email' => $offer['candidate_email'] ?? null,
                    'create_user_account' => true,
                    'is_manager' => false,
                    'legal_entity_id' => (int) $legalEntity->id,
                    'employee_number' => $empNumber,
                    'employment_type_id' => $employmentTypeId,
                    'hire_date' => $hireDate,
                    'branch_id' => $branchId,
                    'department_id' => $departmentId,
                    'job_position_id' => $positionId,
                ], $reviewerUserId);
            }

            /** @var Person $person */
            $person = Person::findOrFail((int) $employment->person_id);

            $personalEmailVal = strtolower(trim((string) ($payload['personal_email'] ?? '')));
            if ($personalEmailVal !== '') {
                $personalEmailTypeId = (int) (DB::table('contact_types')->where('code', 'personal_email')->value('id')
                    ?? DB::table('contact_types')->insertGetId([
                        'code' => 'personal_email',
                        'name' => 'Personal Email',
                        'created_at' => now('UTC'),
                        'updated_at' => now('UTC'),
                    ]));
                $existingPeId = DB::table('person_contact_details')
                    ->where('person_id', $person->id)
                    ->where('contact_type_id', $personalEmailTypeId)
                    ->value('id');
                if ($existingPeId !== null) {
                    DB::table('person_contact_details')->where('id', (int) $existingPeId)->update([
                        'value' => $personalEmailVal,
                        'is_verified' => true,
                        'updated_at' => now('UTC'),
                    ]);
                } else {
                    $hasWorkEmail = DB::table('person_contact_details as pcd')
                        ->join('contact_types as ct', 'ct.id', '=', 'pcd.contact_type_id')
                        ->where('pcd.person_id', $person->id)
                        ->where('ct.code', 'work_email')
                        ->exists();
                    DB::table('person_contact_details')->insert([
                        'person_id' => $person->id,
                        'contact_type_id' => $personalEmailTypeId,
                        'value' => $personalEmailVal,
                        'is_primary' => ! $hasWorkEmail,
                        'is_verified' => true,
                        'created_at' => now('UTC'),
                        'updated_at' => now('UTC'),
                    ]);
                }
            }

            $phoneVal = trim((string) ($payload['phone'] ?? ''));
            if ($phoneVal !== '') {
                $existingPhoneRow = DB::table('person_contact_details as pcd')
                    ->join('contact_types as ct', 'ct.id', '=', 'pcd.contact_type_id')
                    ->where('pcd.person_id', $person->id)
                    ->whereIn('ct.code', ['mobile', 'mobile_phone', 'personal_mobile', 'phone'])
                    ->orderByRaw("CASE WHEN ct.code = 'mobile' THEN 0 WHEN ct.code = 'mobile_phone' THEN 1 WHEN ct.code = 'personal_mobile' THEN 2 ELSE 3 END")
                    ->select('pcd.id')
                    ->first();

                if ($existingPhoneRow !== null) {
                    DB::table('person_contact_details')->where('id', (int) $existingPhoneRow->id)->update([
                        'value' => $phoneVal,
                        'is_verified' => true,
                        'updated_at' => now('UTC'),
                    ]);
                } else {
                    $phoneTypeId = (int) (DB::table('contact_types')->where('code', 'mobile')->value('id')
                        ?? DB::table('contact_types')->whereIn('code', ['mobile_phone', 'personal_mobile', 'phone'])->value('id')
                        ?? DB::table('contact_types')->insertGetId([
                            'code' => 'mobile',
                            'name' => 'Mobile Phone',
                            'created_at' => now('UTC'),
                            'updated_at' => now('UTC'),
                        ]));
                    DB::table('person_contact_details')->insert([
                        'person_id' => $person->id,
                        'contact_type_id' => $phoneTypeId,
                        'value' => $phoneVal,
                        'is_primary' => true,
                        'is_verified' => true,
                        'created_at' => now('UTC'),
                        'updated_at' => now('UTC'),
                    ]);
                }
            }

            $addrVal = trim((string) ($payload['address'] ?? ''));
            if ($addrVal !== '') {
                $addrTypeId = DB::table('address_types')->whereIn('code', ['present', 'residential', 'home'])->value('id')
                    ?? DB::table('address_types')->value('id');
                if ($addrTypeId !== null) {
                    DB::table('person_addresses')->updateOrInsert(
                        ['person_id' => $person->id, 'address_type_id' => (int) $addrTypeId],
                        [
                            'country_id' => (int) $legalEntity->country_id,
                            'address_line_1' => $addrVal,
                            'updated_at' => now('UTC'),
                            'created_at' => now('UTC'),
                        ]
                    );
                }
            }

            $idValue = trim((string) ($payload['id_number'] ?? ''));
            if ($idValue !== '') {
                $idCode = in_array((string) ($payload['id_type'] ?? ''), ['nid', 'birth_certificate', 'passport'], true)
                    ? (string) $payload['id_type']
                    : 'nid';
                $typeId = (int) (DB::table('identifier_types')->where('code', $idCode)->value('id')
                    ?? DB::table('identifier_types')->insertGetId([
                        'country_id' => (int) $legalEntity->country_id,
                        'code' => $idCode,
                        'name' => strtoupper(str_replace('_', ' ', $idCode)),
                        'is_sensitive' => true,
                        'is_active' => true,
                        'created_at' => now('UTC'),
                        'updated_at' => now('UTC'),
                    ]));

                PersonIdentifier::updateOrCreate(
                    ['person_id' => $person->id, 'identifier_type_id' => $typeId],
                    [
                        'country_id' => (int) $legalEntity->country_id,
                        'encrypted_value' => $idValue,
                        'value_hash' => PersonIdentifier::makeBlindIndex($idValue),
                        'masked_value' => PersonIdentifier::makeMaskedValue($idValue),
                        'is_verified' => true,
                    ]
                );
            }

            $bankName = trim((string) ($payload['bank_name'] ?? ''));
            $acctNum = trim((string) ($payload['account_number'] ?? ''));
            if ($bankName !== '' && $acctNum !== '') {
                $bankId = (int) (DB::table('banks')->where('name', $bankName)->value('id')
                    ?? DB::table('banks')->insertGetId([
                        'country_id' => (int) $legalEntity->country_id,
                        'code' => 'BNK-' . strtoupper(Str::random(5)),
                        'name' => $bankName,
                        'is_active' => true,
                        'created_at' => now('UTC'),
                        'updated_at' => now('UTC'),
                    ]));
                $acctTypeId = (int) (DB::table('bank_account_types')->where('code', 'checking')->value('id') ?? DB::table('bank_account_types')->value('id') ?? 1);
                $masked = strlen($acctNum) > 4 ? str_repeat('*', strlen($acctNum) - 4) . substr($acctNum, -4) : '****' . $acctNum;

                EmployeeBankAccount::create([
                    'uuid' => (string) Str::uuid(),
                    'employment_id' => (int) $employment->id,
                    'bank_id' => $bankId,
                    'bank_account_type_id' => $acctTypeId,
                    'currency_id' => (int) $legalEntity->base_currency_id,
                    'account_holder_name' => trim((string) ($payload['account_holder_name'] ?? '')) ?: (trim(($person->first_name ?? '') . ' ' . ($person->last_name ?? '')) ?: 'Employee'),
                    'encrypted_account_number' => $acctNum,
                    'account_number_hash' => hash('sha256', $acctNum),
                    'masked_account_number' => $masked,
                    'swift_bic' => ($payload['routing_swift'] ?? '') !== '' ? strtoupper((string) $payload['routing_swift']) : null,
                    'is_primary' => true,
                    'verification_status' => 'verified',
                    'is_active' => true,
                ]);
            }

            $photoFile = DB::table('offer_onboarding_intake_files')
                ->where('intake_id', $intake->id)
                ->where('file_category', 'photo')
                ->orderByDesc('id')
                ->first();
            if ($photoFile !== null) {
                $photoStorage = app(\App\Domains\EmployeeCore\Services\EmployeePhotoStorageService::class);
                $resolvedPhoto = $photoStorage->resolveFile((string) $photoFile->storage_path);
                if ($resolvedPhoto !== null) {
                    $ext = strtolower(pathinfo((string) $photoFile->original_name, PATHINFO_EXTENSION) ?: 'png');
                    $bytes = file_get_contents($resolvedPhoto['full_path']);
                    if ($bytes !== false) {
                        $photoStorage->storeBytesForPerson(
                            personId: (int) $person->id,
                            bytes: $bytes,
                            ext: $ext,
                            personUuid: (string) ($person->uuid ?? $employment->uuid),
                        );
                    }
                }
            }

            $intakeFiles = DB::table('offer_onboarding_intake_files')
                ->where('intake_id', $intake->id)
                ->whereIn('file_category', ['gov_id', 'checkbook_page'])
                ->get();

            $docTypeMapper = app(\App\Domains\Recruitment\Services\OnboardingDocumentTypeMappingService::class);
            $docTypeMapper->ensureDefaultDocumentTypes();
            $verifiedStatusId = Schema::hasTable('document_verification_statuses')
                ? (DB::table('document_verification_statuses')->where('code', 'verified')->value('id')
                    ?? DB::table('document_verification_statuses')->orderBy('id')->value('id'))
                : null;

            foreach ($intakeFiles as $iFile) {
                $isGovId = $iFile->file_category === 'gov_id';
                $title = $isGovId
                    ? 'Government ID (' . strtoupper((string) ($payload['id_type'] ?? 'NID')) . ')'
                    : 'Blank Checkbook Page Copy';
                $resolvedDocTypeId = $docTypeMapper->resolveForIntakeFile(
                    (string) $iFile->file_category,
                    (string) ($payload['id_type'] ?? 'nid'),
                );
                $docNumRaw = $isGovId ? trim((string) ($payload['id_number'] ?? '')) : '';

                $existsDoc = DB::table('employee_documents')
                    ->where('employment_id', (int) $employment->id)
                    ->where('title', $title)
                    ->whereNull('deleted_at')
                    ->first();

                if ($existsDoc === null && $resolvedDocTypeId !== null) {
                    $docUuid = (string) Str::uuid();
                    $insertDoc = [
                        'uuid' => $docUuid,
                        'employment_id' => (int) $employment->id,
                        'document_type_id' => $resolvedDocTypeId,
                        'verification_status_id' => $verifiedStatusId !== null ? (int) $verifiedStatusId : 1,
                        'title' => $title,
                        'issuing_country_id' => (int) $legalEntity->country_id,
                        'current_version_number' => 1,
                        'notes' => 'Synced from approved Onboarding Intake (' . (string) $iFile->original_name . ')',
                        'created_at' => now('UTC'),
                        'updated_at' => now('UTC'),
                    ];
                    if ($docNumRaw !== '' && Schema::hasColumn('employee_documents', 'encrypted_document_number')) {
                        $insertDoc['encrypted_document_number'] = \Illuminate\Support\Facades\Crypt::encryptString($docNumRaw);
                        $insertDoc['masked_document_number'] = PersonIdentifier::makeMaskedValue($docNumRaw);
                    }
                    $docId = DB::table('employee_documents')->insertGetId($insertDoc);

                    if (Schema::hasTable('document_versions')) {
                        DB::table('document_versions')->insert([
                            'uuid' => (string) Str::uuid(),
                            'employee_document_id' => $docId,
                            'version_number' => 1,
                            'disk' => (string) ($iFile->storage_disk ?: 'local'),
                            'storage_key' => (string) $iFile->storage_path,
                            'original_filename' => (string) $iFile->original_name,
                            'mime_type' => (string) ($iFile->mime_type ?: 'application/octet-stream'),
                            'file_size_bytes' => (int) ($iFile->size_bytes ?? 0),
                            'checksum_sha256' => (string) ($iFile->sha256 ?? ''),
                            'uploaded_by_user_id' => $reviewerUserId,
                            'uploaded_at' => now('UTC'),
                        ]);
                    }
                }
            }

            app(OnboardingIntakeContactsAndReferencesService::class)->commitToEmployee(
                intakeId: (int) $intake->id,
                personId: (int) $person->id,
                employmentId: (int) $employment->id,
                employmentUuid: (string) $employment->uuid,
                payload: $payload,
                reviewerUserId: $reviewerUserId,
            );

            DB::table('offer_onboarding_intakes')
                ->where('id', $intake->id)
                ->update([
                    'status' => 'approved',
                    'reviewed_by_user_id' => $reviewerUserId,
                    'reviewed_at' => now('UTC'),
                    'person_id' => $person->id,
                    'employment_id' => $employment->id,
                    'updated_at' => now('UTC'),
                ]);


            return ['person_id' => (int) $person->id, 'employment_id' => (int) $employment->id];
        });

        $candidateEmail = strtolower(trim((string) ($payload['personal_email'] ?? $offer['candidate_email'] ?? '')));
        if ($candidateEmail !== '' && filter_var($candidateEmail, FILTER_VALIDATE_EMAIL)) {
            $loginUrl = url('/login');
            $empNo = (string) DB::table('employments')->where('id', $result['employment_id'])->value('employee_number');
            try {
                app(RuntimeMailerService::class)->configureFromSettings();
                $tpl = app(\App\Domains\Administration\Services\EmailTemplateService::class)->render('intake_approved', [
                    'candidate_name' => $fullName,
                    'offer_number' => (string) ($offer['offer_number'] ?? ''),
                    'employee_number' => $empNo,
                    'login_url' => $loginUrl,
                ]);
                Mail::raw(
                    $tpl['body'],
                    static function ($m) use ($candidateEmail, $tpl): void {
                        $m->to($candidateEmail)->subject($tpl['subject']);
                    }
                );
            } catch (Throwable $e) {
                Log::warning('Intake approval email failed', ['intake_uuid' => $intakeUuid, 'error' => $e->getMessage()]);
            }
        }

        return $result;
    }

    public function paginateForAdmin(string $search = '', string $status = '', string $highlightUuid = ''): LengthAwarePaginator
    {
        $perPage = $this->settingsService->perPage();

        $query = DB::table('offer_onboarding_intakes');

        if ($status !== '') {
            $query->where('status', $status);
        }

        if ($search !== '') {
            $like = '%' . $search . '%';
            $query->where(static function ($q) use ($like): void {
                $q->where('payload_json', 'like', $like)
                    ->orWhere('offer_uuid', 'like', $like)
                    ->orWhere('uuid', 'like', $like)
                    ->orWhere('status', 'like', $like);
            });
        }

        if ($highlightUuid !== '') {
            $query->orderByRaw('CASE WHEN uuid = ? THEN 0 ELSE 1 END', [$highlightUuid]);
        }

        return $query
            ->orderByDesc('id')
            ->paginate($perPage, ['*'], 'intakes_page')
            ->withQueryString()
            ->through(fn ($row): array => $this->formatIntakeRow($row));
    }

    /**
     * Paginated Onboarding Packet Submissions queue for Unified Approvals Inbox (/approvals),
     * scoped to Global Admins, Global HR Admins, Recruitment HR, and Reporting Managers.
     */
    public function paginateForApprovalsInbox(User $user, string $search = '', string $status = 'submitted_for_review'): LengthAwarePaginator
    {
        $perPage = $this->settingsService->perPage();

        $query = DB::table('offer_onboarding_intakes');

        if (! $this->intakeAuth->canReviewAllIntakes($user)) {
            $allowedIds = $this->intakeAuth->accessibleIntakeIdsForManager($user);
            $query->whereIn('id', $allowedIds !== [] ? $allowedIds : [0]);
        }

        if ($status !== '' && $status !== 'all') {
            $query->where('status', $status);
        }

        if ($search !== '') {
            $like = '%' . $search . '%';
            $query->where(static function ($q) use ($like): void {
                $q->where('payload_json', 'like', $like)
                    ->orWhere('offer_uuid', 'like', $like)
                    ->orWhere('uuid', 'like', $like)
                    ->orWhere('status', 'like', $like);
            });
        }

        return $query
            ->orderByRaw("CASE WHEN status = 'submitted_for_review' THEN 0 WHEN status = 'changes_requested' THEN 1 ELSE 2 END")
            ->orderByDesc('id')
            ->paginate($perPage, ['*'], 'intake_inbox_page')
            ->withQueryString()
            ->through(fn ($row): array => $this->formatIntakeRow($row));
    }

    /**
     * @return array<string, mixed>
     */
    private function formatIntakeRow(object $row): array
    {
        $payload = is_string($row->payload_json) ? (json_decode($row->payload_json, true) ?? []) : [];
        $files = DB::table('offer_onboarding_intake_files')
            ->where('intake_id', $row->id)
            ->orderBy('id')
            ->get()
            ->map(static fn ($f): array => [
                'uuid' => $f->uuid,
                'file_category' => $f->file_category,
                'original_name' => $f->original_name,
                'mime_type' => $f->mime_type,
                'size_bytes' => (int) $f->size_bytes,
                'preview_url' => url("/recruitment/onboarding-intakes/files/{$f->uuid}/preview"),
                'download_url' => url("/recruitment/onboarding-intakes/files/{$f->uuid}/download"),
            ])
            ->all();

        $acctNum = (string) ($payload['account_number'] ?? '');
        $maskedAcct = $acctNum !== ''
            ? (strlen($acctNum) > 4 ? str_repeat('*', strlen($acctNum) - 4) . substr($acctNum, -4) : '****' . $acctNum)
            : '';

        return [
            'id' => (int) $row->id,
            'uuid' => (string) $row->uuid,
            'intake_number' => $this->settingsService->formatDocumentNumber('ONB', (int) $row->id),
            'offer_uuid' => (string) $row->offer_uuid,
            'intake_token' => (string) $row->intake_token,
            'intake_url' => url("/offer/intake/{$row->intake_token}"),
            'status' => (string) $row->status,
            'revision_count' => (int) $row->revision_count,
            'hr_remarks' => $row->hr_remarks,
            'submitted_at' => $row->submitted_at,
            'reviewed_at' => $row->reviewed_at,
            'full_legal_name' => (string) ($payload['full_legal_name'] ?? ''),
            'personal_email' => (string) ($payload['personal_email'] ?? ''),
            'phone' => (string) ($payload['phone'] ?? ''),
            'address' => (string) ($payload['address'] ?? ''),
            'id_type' => (string) ($payload['id_type'] ?? ''),
            'id_number' => (string) ($payload['id_number'] ?? ''),
            'bank_name' => (string) ($payload['bank_name'] ?? ''),
            'account_holder_name' => (string) ($payload['account_holder_name'] ?? ''),
            'account_number' => $acctNum,
            'masked_account_number' => $maskedAcct,
            'routing_swift' => (string) ($payload['routing_swift'] ?? ''),
            'file_count' => count($files),
            'files' => $files,
            ...app(OnboardingIntakeContactsAndReferencesService::class)->presentForReview($payload, $files),
            'employment_id' => $row->employment_id,
        ];
    }

    /**
     * @param  array<string, UploadedFile|null>  $uploads
     * @param  array<string, mixed>  $policy
     */
    private function validateIntakeFiles(int $intakeId, array $uploads, array $policy, int $maxBytes): void
    {
        $allowedDocMimes = ['application/pdf', 'image/png'];
        $allowedPhotoMimes = ['image/jpeg', 'image/png', 'image/webp'];

        $photo = $uploads['photo'] ?? null;
        $govId = $uploads['gov_id'] ?? null;
        $checkbook = $uploads['checkbook_page'] ?? null;

        $hasExisting = static fn (string $cat): bool => DB::table('offer_onboarding_intake_files')
            ->where('intake_id', $intakeId)
            ->where('file_category', $cat)
            ->exists();

        if ($photo === null && ! $hasExisting('photo')) {
            throw new RuntimeException('Recent photo upload is required.');
        }
        if ($govId === null && ! $hasExisting('gov_id')) {
            throw new RuntimeException('Government ID (NID / Birth Certificate / Passport) PDF or PNG (max 2 MB) is required.');
        }
        if (($policy['require_checkbook'] ?? true) && $checkbook === null && ! $hasExisting('checkbook_page')) {
            throw new RuntimeException('Blank checkbook page copy (PDF or PNG, max 2 MB) is required.');
        }

        if ($photo instanceof UploadedFile) {
            if ($photo->getSize() > self::MAX_PHOTO_KB * 1024 || ! in_array((string) $photo->getMimeType(), $allowedPhotoMimes, true)) {
                throw new RuntimeException('Photo must be JPG, PNG, or WEBP and at most 2 MB.');
            }
        }

        foreach (['gov_id' => $govId, 'checkbook_page' => $checkbook] as $label => $file) {
            if ($file instanceof UploadedFile) {
                $mime = strtolower((string) $file->getMimeType());
                $ext = strtolower($file->getClientOriginalExtension());
                $validExt = in_array($ext, ['pdf', 'png'], true);
                $validMime = in_array($mime, $allowedDocMimes, true);
                if (! $validExt || ! $validMime || $file->getSize() > $maxBytes) {
                    throw new RuntimeException("{$label} must be a PDF or PNG file and no larger than 2 MB.");
                }
            }
        }
    }

    /**
     * @param  array<string, UploadedFile|null>  $uploads
     */
    private function persistUploadedFiles(int $intakeId, string $intakeUuid, array $uploads): void
    {
        foreach ($uploads as $category => $file) {
            if (! ($file instanceof UploadedFile) || ! $file->isValid()) {
                continue;
            }
            $realPath = $file->getRealPath();
            if ($realPath === false) {
                continue;
            }
            $bytes = (string) file_get_contents($realPath);
            $ext = strtolower($file->getClientOriginalExtension() ?: 'bin');
            $storedRel = "onboarding_intakes/{$intakeUuid}/{$category}_" . Str::uuid() . ".{$ext}";

            Storage::disk('local')->put($storedRel, $bytes);

            DB::table('offer_onboarding_intake_files')
                ->where('intake_id', $intakeId)
                ->where('file_category', $category)
                ->delete();

            DB::table('offer_onboarding_intake_files')->insert([
                'uuid' => (string) Str::uuid(),
                'intake_id' => $intakeId,
                'file_category' => $category,
                'field_key' => $category,
                'original_name' => $file->getClientOriginalName(),
                'storage_disk' => 'local',
                'storage_path' => $storedRel,
                'mime_type' => (string) ($file->getMimeType() ?: 'application/octet-stream'),
                'size_bytes' => strlen($bytes),
                'sha256' => hash('sha256', $bytes),
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $offer
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $policy
     */
    private function notifyReviewersOnce(int $intakeId, array $offer, array $payload, array $policy): void
    {
        $intakeRow = DB::table('offer_onboarding_intakes')->where('id', $intakeId)->first();
        if ($intakeRow === null) {
            return;
        }

        $intakeRef = $this->settingsService->formatDocumentNumber('ONB', $intakeId);
        $candidateName = (string) ($payload['full_legal_name'] ?? 'Candidate');
        $offerNumber = (string) ($offer['offer_number'] ?? '');

        $emails = [];
        $raw = (string) ($policy['reviewer_emails'] ?? '');
        foreach (preg_split('/[,;\s]+/', trim($raw)) ?: [] as $e) {
            $clean = strtolower(trim($e));
            if ($clean !== '' && filter_var($clean, FILTER_VALIDATE_EMAIL)) {
                $emails[] = $clean;
            }
        }

        // Always include active Global Super Admins & Global HR Admins + Employee's Manager
        $globalAdmins = DB::table('users')
            ->join('user_roles', 'user_roles.user_id', '=', 'users.id')
            ->join('roles', 'roles.id', '=', 'user_roles.role_id')
            ->whereIn('roles.code', ScopeAuthorizationService::GLOBAL_ADMIN_ROLE_CODES)
            ->where('users.is_active', true)
            ->whereNull('users.deleted_at')
            ->whereNull('user_roles.effective_to')
            ->distinct()
            ->get(['users.id', 'users.email']);

        $notifyUserIds = [];
        foreach ($globalAdmins as $ga) {
            $notifyUserIds[] = (int) $ga->id;
            $clean = strtolower(trim((string) $ga->email));
            if ($clean !== '' && filter_var($clean, FILTER_VALIDATE_EMAIL)) {
                $emails[] = $clean;
            }
        }

        $manager = $this->intakeAuth->resolveManagerForIntake($intakeRow, $payload, $offer);
        if (! empty($manager['user_id'])) {
            $notifyUserIds[] = (int) $manager['user_id'];
        }
        if (! empty($manager['email']) && filter_var($manager['email'], FILTER_VALIDATE_EMAIL)) {
            $emails[] = strtolower(trim((string) $manager['email']));
        }

        $emails = array_values(array_unique($emails));
        $notifyUserIds = array_values(array_unique(array_filter($notifyUserIds)));

        // Write in-app alerts so Global Admins, Global HR Admins, and Manager see instant notification on /approvals
        if (Schema::hasTable('notification_logs') && $notifyUserIds !== []) {
            try {
                $now = now('UTC');
                foreach ($notifyUserIds as $uid) {
                    DB::table('notification_logs')->insert([
                        'uuid' => (string) Str::uuid(),
                        'recipient_user_id' => $uid,
                        'template_code' => 'onboarding_packet_submitted',
                        'channel' => 'in_app',
                        'title' => substr("[{$intakeRef}] Onboarding Packet Ready for Review — {$candidateName}", 0, 255),
                        'body' => "Candidate {$candidateName} submitted onboarding packet {$intakeRef}" . ($offerNumber !== '' ? " (Offer {$offerNumber})" : '') . '. Review & approve in Unified Approvals Inbox (/approvals) or Recruitment.',
                        'data_payload' => (string) json_encode([
                            'intake_uuid' => (string) $intakeRow->uuid,
                            'intake_number' => $intakeRef,
                        ]),
                        'sent_at' => $now,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            } catch (Throwable) {
                // Never block candidate intake submission
            }
        }

        if ($emails === []) {
            return;
        }

        try {
            app(RuntimeMailerService::class)->configureFromSettings();
            $reviewUrl = url('/approvals');
            $tpl = app(\App\Domains\Administration\Services\EmailTemplateService::class)->render('intake_ready_for_review', [
                'candidate_name' => $candidateName,
                'offer_number' => $offerNumber !== '' ? "{$offerNumber} ({$intakeRef})" : $intakeRef,
                'review_url' => $reviewUrl,
            ]);
            Mail::raw(
                $tpl['body'],
                static function ($m) use ($emails, $tpl): void {
                    $m->to($emails[0]);
                    if (count($emails) > 1) {
                        $m->cc(array_slice($emails, 1));
                    }
                    $m->subject($tpl['subject']);
                }
            );
            DB::table('offer_onboarding_intakes')->where('id', $intakeId)->update(['submitted_notified_at' => now('UTC')]);
        } catch (Throwable $e) {
            Log::warning('Intake reviewer notification failed', ['intake_id' => $intakeId, 'error' => $e->getMessage()]);
        }
    }
}
