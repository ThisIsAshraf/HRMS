<?php

declare(strict_types=1);

namespace App\Domains\Administration\Services;

use App\Domains\Identity\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class EssChangeRequestService
{
    public function __construct(
        private readonly SystemSettingsService $settingsService,
        private readonly RuntimeMailerService $mailerService,
    ) {}

    public function requiresApproval(string $category): bool
    {
        $cfg = $this->settingsService->allSettings();

        return match ($category) {
            'name', 'photo' => false,
            'bank' => ($cfg['ess_require_approval_bank'] ?? '1') === '1',
            'emergency', 'family', 'dependent' => ($cfg['ess_require_approval_emergency'] ?? '1') === '1',
            'reference', 'references' => ($cfg['ess_require_approval_references'] ?? '1') === '1',
            default => ($cfg['ess_require_approval_profile'] ?? '1') === '1',
        };
    }

    public function nextRequestNumber(): string
    {
        $seq = Schema::hasTable('ess_change_requests')
            ? ((int) DB::table('ess_change_requests')->max('id')) + 1
            : 1;

        return $this->settingsService->formatDocumentNumber('ESS', $seq);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $displayFields
     */
    public function submitRequest(
        User $actor,
        object $employment,
        string $category,
        string $actionType,
        string $summary,
        array $payload,
        array $displayFields = [],
    ): string {
        $now = now('UTC');
        $uuid = (string) Str::uuid();
        $requestNumber = $this->nextRequestNumber();
        $manager = $this->resolveManager($employment);

        $storedPayload = [
            '_meta' => [
                'request_number' => $requestNumber,
                'display_fields' => $displayFields,
            ],
            'data' => $payload,
        ];

        DB::table('ess_change_requests')->insert([
            'uuid' => $uuid,
            'employment_id' => (int) $employment->id,
            'requested_by_user_id' => $actor->id,
            'manager_user_id' => $manager['user_id'] ?? null,
            'category' => $category,
            'action_type' => $actionType,
            'summary' => $summary,
            'payload_json' => (string) json_encode($storedPayload),
            'status' => 'pending',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->recordInAppNotifications($actor, $employment, $requestNumber, $category, $summary, $displayFields, $manager['user_id'] ?? null);
        $this->sendApprovalEmail($actor, $employment, $requestNumber, $category, $summary, $displayFields, $manager['email'] ?? null);

        return $uuid;
    }

    /**
     * Apply an ESS change request payload (either directly when approval is disabled, or upon Global HR / Manager approval).
     *
     * @param  array<string, mixed>  $rawPayload
     */
    public function applyRequestPayload(
        string $actionType,
        object $employment,
        array $rawPayload,
        int $actorUserId,
        bool $isApprovedFlow = true,
    ): void {
        $payload = isset($rawPayload['data']) && is_array($rawPayload['data'])
            ? $rawPayload['data']
            : $rawPayload;

        $empId = (int) $employment->id;
        $personId = (int) $employment->person_id;
        $entity = DB::table('legal_entities')->where('id', (int) $employment->legal_entity_id)->first();
        $entityCountryId = (int) ($entity->country_id ?? 1);
        $entityCurrencyId = (int) ($entity->base_currency_id ?? 1);
        $now = now('UTC');

        DB::transaction(function () use (
            $actionType,
            $employment,
            $payload,
            $empId,
            $personId,
            $entityCountryId,
            $entityCurrencyId,
            $actorUserId,
            $isApprovedFlow,
            $now,
        ): void {
            $familyRefSvc = app(EssFamilyAndReferenceChangeService::class);
            if ($familyRefSvc->supports($actionType)) {
                $familyRefSvc->apply($actionType, $employment, $payload, $actorUserId);
                return;
            }

            if ($actionType === 'update_profile') {
                $personUpdate = [];
                foreach (['preferred_name', 'marital_status', 'blood_group'] as $field) {
                    if (array_key_exists($field, $payload)) {
                        $val = trim((string) ($payload[$field] ?? ''));
                        $personUpdate[$field] = $val !== '' ? $val : null;
                    }
                }
                if ($personUpdate !== []) {
                    $personUpdate['updated_at'] = $now;
                    DB::table('persons')->where('id', $personId)->update($personUpdate);
                }

                if (array_key_exists('personal_email', $payload) && trim((string) $payload['personal_email']) !== '') {
                    $emailVal = strtolower(trim((string) $payload['personal_email']));
                    $emailTypeId = (int) (DB::table('contact_types')->where('code', 'personal_email')->value('id')
                        ?? DB::table('contact_types')->insertGetId([
                            'code' => 'personal_email',
                            'name' => 'Personal Email',
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]));
                    $existingEmailId = DB::table('person_contact_details')
                        ->where('person_id', $personId)
                        ->where('contact_type_id', $emailTypeId)
                        ->orderBy('id')
                        ->value('id');

                    if ($existingEmailId !== null) {
                        DB::table('person_contact_details')
                            ->where('id', (int) $existingEmailId)
                            ->update([
                                'value' => $emailVal,
                                'is_verified' => $isApprovedFlow,
                                'updated_at' => $now,
                            ]);
                    } else {
                        $hasWorkEmail = DB::table('person_contact_details as pcd')
                            ->join('contact_types as ct', 'ct.id', '=', 'pcd.contact_type_id')
                            ->where('pcd.person_id', $personId)
                            ->where('ct.code', 'work_email')
                            ->exists();

                        DB::table('person_contact_details')->insert([
                            'person_id' => $personId,
                            'contact_type_id' => $emailTypeId,
                            'value' => $emailVal,
                            'is_primary' => ! $hasWorkEmail,
                            'is_verified' => $isApprovedFlow,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }
                }

                if (array_key_exists('phone', $payload) && trim((string) $payload['phone']) !== '') {
                    $phoneVal = preg_replace('/^(\+?\d+)\.0+$/', '$1', trim((string) $payload['phone'])) ?? trim((string) $payload['phone']);
                    $existingPhoneRow = DB::table('person_contact_details as pcd')
                        ->join('contact_types as ct', 'ct.id', '=', 'pcd.contact_type_id')
                        ->where('pcd.person_id', $personId)
                        ->whereIn('ct.code', ['mobile', 'mobile_phone', 'personal_mobile', 'phone'])
                        ->orderByRaw("CASE WHEN ct.code = 'mobile' THEN 0 WHEN ct.code = 'mobile_phone' THEN 1 WHEN ct.code = 'personal_mobile' THEN 2 ELSE 3 END")
                        ->select('pcd.id')
                        ->first();

                    if ($existingPhoneRow !== null) {
                        DB::table('person_contact_details')
                            ->where('id', (int) $existingPhoneRow->id)
                            ->update([
                                'value' => $phoneVal,
                                'is_verified' => $isApprovedFlow,
                                'updated_at' => $now,
                            ]);
                    } else {
                        $mobileTypeId = (int) (DB::table('contact_types')->where('code', 'mobile')->value('id')
                            ?? DB::table('contact_types')->whereIn('code', ['mobile_phone', 'personal_mobile', 'phone'])->value('id')
                            ?? DB::table('contact_types')->insertGetId([
                                'code' => 'mobile',
                                'name' => 'Mobile Phone',
                                'created_at' => $now,
                                'updated_at' => $now,
                            ]));
                        DB::table('person_contact_details')->insert([
                            'person_id' => $personId,
                            'contact_type_id' => $mobileTypeId,
                            'value' => $phoneVal,
                            'is_primary' => true,
                            'is_verified' => $isApprovedFlow,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }
                }

                foreach (
                    [
                        'present' => [
                            'name' => 'Present Address',
                            'country_id' => $payload['present_country_id'] ?? $entityCountryId,
                            'line1' => $payload['present_address'] ?? null,
                            'line2' => $payload['present_city'] ?? null,
                            'postal' => $payload['present_postal_code'] ?? null,
                            'is_primary' => false,
                        ],
                        'permanent' => [
                            'name' => 'Permanent Address',
                            'country_id' => $payload['permanent_country_id'] ?? $entityCountryId,
                            'line1' => $payload['permanent_address'] ?? null,
                            'line2' => $payload['permanent_city'] ?? null,
                            'postal' => $payload['permanent_postal_code'] ?? null,
                            'is_primary' => true,
                        ],
                    ] as $code => $addr
                ) {
                    if ($addr['line1'] === null || trim((string) $addr['line1']) === '') {
                        continue;
                    }
                    $typeId = (int) (DB::table('address_types')->where('code', $code)->value('id')
                        ?? DB::table('address_types')->insertGetId([
                            'code' => $code,
                            'name' => $addr['name'],
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]));

                    DB::table('person_addresses')->updateOrInsert(
                        ['person_id' => $personId, 'address_type_id' => $typeId],
                        [
                            'country_id' => (int) ($addr['country_id'] ?: $entityCountryId),
                            'address_line_1' => trim((string) $addr['line1']),
                            'address_line_2' => ! empty($addr['line2']) ? trim((string) $addr['line2']) : null,
                            'postal_code' => ! empty($addr['postal']) ? trim((string) $addr['postal']) : null,
                            'is_primary' => $addr['is_primary'],
                            'updated_at' => $now,
                            'created_at' => $now,
                        ]
                    );
                }

                return;
            }

            if ($actionType === 'add_bank') {
                $bankName = trim((string) ($payload['bank_name'] ?? 'Bank Account'));
                $swift = ! empty($payload['swift_bic']) ? strtoupper(trim((string) $payload['swift_bic'])) : null;
                $bankId = $this->resolveOrCreateBankId($bankName, $entityCountryId, $swift, $now);

                $rawAccount = $this->extractAccountNumber($payload);
                $masked = strlen($rawAccount) > 4
                    ? str_repeat('*', max(4, strlen($rawAccount) - 4)) . substr($rawAccount, -4)
                    : $rawAccount;

                $bankTypeId = (int) (DB::table('bank_account_types')->value('id') ?? 1);
                $routingParts = array_filter([
                    ! empty($payload['routing_code']) ? 'Routing: ' . trim((string) $payload['routing_code']) : null,
                    ! empty($payload['branch_address']) ? 'Branch: ' . trim((string) $payload['branch_address']) : null,
                ]);

                DB::table('employee_bank_accounts')
                    ->where('employment_id', $empId)
                    ->whereNull('deleted_at')
                    ->update(['is_primary' => false, 'updated_at' => $now]);

                $newId = DB::table('employee_bank_accounts')->insertGetId([
                    'uuid' => (string) Str::uuid(),
                    'employment_id' => $empId,
                    'bank_id' => $bankId,
                    'bank_account_type_id' => $bankTypeId,
                    'currency_id' => $entityCurrencyId,
                    'account_holder_name' => trim((string) ($payload['account_holder_name'] ?? '')),
                    'encrypted_account_number' => Crypt::encryptString($rawAccount),
                    'account_number_hash' => hash('sha256', $rawAccount),
                    'masked_account_number' => $masked,
                    'swift_bic' => $swift,
                    'country_routing_details' => $routingParts !== [] ? json_encode(['info' => implode(' | ', $routingParts)]) : null,
                    'is_primary' => true,
                    'verification_status' => $isApprovedFlow ? 'verified' : 'pending',
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                DB::table('bank_account_change_history')->insert([
                    'employee_bank_account_id' => $newId,
                    'changed_by_user_id' => $actorUserId,
                    'change_type' => 'created',
                    'previous_masked_account' => null,
                    'new_masked_account' => $masked,
                    'reason' => $isApprovedFlow ? "Approved ESS primary bank account ({$bankName})" : "Added primary account ({$bankName}) via ESS",
                    'changed_at' => $now,
                ]);

                return;
            }

            if ($actionType === 'edit_bank') {
                $bankAccountId = (int) ($payload['bank_account_id'] ?? 0);
                $account = DB::table('employee_bank_accounts')
                    ->where('id', $bankAccountId)
                    ->where('employment_id', $empId)
                    ->whereNull('deleted_at')
                    ->first();
                if ($account === null) {
                    return;
                }

                $bankName = trim((string) ($payload['bank_name'] ?? 'Bank Account'));
                $swift = ! empty($payload['swift_bic']) ? strtoupper(trim((string) $payload['swift_bic'])) : null;
                $bankId = $this->resolveOrCreateBankId($bankName, $entityCountryId, $swift, $now);

                $routingParts = array_filter([
                    ! empty($payload['routing_code']) ? 'Routing: ' . trim((string) $payload['routing_code']) : null,
                    ! empty($payload['branch_address']) ? 'Branch: ' . trim((string) $payload['branch_address']) : null,
                ]);

                $updates = [
                    'bank_id' => $bankId,
                    'account_holder_name' => trim((string) ($payload['account_holder_name'] ?? $account->account_holder_name)),
                    'swift_bic' => $swift,
                    'country_routing_details' => $routingParts !== [] ? json_encode(['info' => implode(' | ', $routingParts)]) : $account->country_routing_details,
                    'verification_status' => $isApprovedFlow ? 'verified' : 'pending',
                    'updated_at' => $now,
                ];

                $previousMasked = (string) $account->masked_account_number;
                $masked = $previousMasked;
                $rawAccount = $this->extractAccountNumber($payload);
                if ($rawAccount !== '') {
                    $masked = strlen($rawAccount) > 4
                        ? str_repeat('*', max(4, strlen($rawAccount) - 4)) . substr($rawAccount, -4)
                        : $rawAccount;
                    $updates['encrypted_account_number'] = Crypt::encryptString($rawAccount);
                    $updates['account_number_hash'] = hash('sha256', $rawAccount);
                    $updates['masked_account_number'] = $masked;
                }

                DB::table('employee_bank_accounts')->where('id', $bankAccountId)->update($updates);

                DB::table('bank_account_change_history')->insert([
                    'employee_bank_account_id' => $bankAccountId,
                    'changed_by_user_id' => $actorUserId,
                    'change_type' => 'updated',
                    'previous_masked_account' => $previousMasked,
                    'new_masked_account' => $masked,
                    'reason' => $isApprovedFlow ? "Approved ESS bank update ({$bankName})" : "Updated bank details ({$bankName}) via ESS",
                    'changed_at' => $now,
                ]);

                return;
            }

            if ($actionType === 'set_primary_bank') {
                $bankAccountId = (int) ($payload['bank_account_id'] ?? 0);
                $account = DB::table('employee_bank_accounts')
                    ->where('id', $bankAccountId)
                    ->where('employment_id', $empId)
                    ->whereNull('deleted_at')
                    ->first();
                if ($account === null) {
                    return;
                }

                DB::table('employee_bank_accounts')
                    ->where('employment_id', $empId)
                    ->whereNull('deleted_at')
                    ->update(['is_primary' => false, 'updated_at' => $now]);

                DB::table('employee_bank_accounts')
                    ->where('id', $bankAccountId)
                    ->update(['is_primary' => true, 'updated_at' => $now]);

                DB::table('bank_account_change_history')->insert([
                    'employee_bank_account_id' => $bankAccountId,
                    'changed_by_user_id' => $actorUserId,
                    'change_type' => 'activated',
                    'previous_masked_account' => null,
                    'new_masked_account' => (string) $account->masked_account_number,
                    'reason' => $isApprovedFlow ? 'Approved ESS primary payroll bank switch' : 'Set as primary payroll bank account via ESS',
                    'changed_at' => $now,
                ]);

                return;
            }

            if ($actionType === 'delete_bank') {
                $bankAccountId = (int) ($payload['bank_account_id'] ?? 0);
                $account = DB::table('employee_bank_accounts')
                    ->where('id', $bankAccountId)
                    ->where('employment_id', $empId)
                    ->whereNull('deleted_at')
                    ->first();
                if ($account === null) {
                    return;
                }

                DB::table('employee_bank_accounts')->where('id', $bankAccountId)->update([
                    'is_primary' => false,
                    'is_active' => false,
                    'deleted_at' => $now,
                    'updated_at' => $now,
                ]);

                $hasPrimary = DB::table('employee_bank_accounts')
                    ->where('employment_id', $empId)
                    ->whereNull('deleted_at')
                    ->where('is_primary', true)
                    ->exists();

                if (! $hasPrimary) {
                    $nextId = DB::table('employee_bank_accounts')
                        ->where('employment_id', $empId)
                        ->whereNull('deleted_at')
                        ->orderByDesc('id')
                        ->value('id');
                    if ($nextId !== null) {
                        DB::table('employee_bank_accounts')->where('id', (int) $nextId)->update(['is_primary' => true, 'updated_at' => $now]);
                    }
                }

                DB::table('bank_account_change_history')->insert([
                    'employee_bank_account_id' => $bankAccountId,
                    'changed_by_user_id' => $actorUserId,
                    'change_type' => 'deactivated',
                    'previous_masked_account' => (string) $account->masked_account_number,
                    'new_masked_account' => null,
                    'reason' => $isApprovedFlow ? 'Approved ESS bank account removal' : 'Archived / removed by employee via ESS',
                    'changed_at' => $now,
                ]);

                return;
            }

            if ($actionType === 'add_emergency') {
                DB::table('emergency_contacts')->insert([
                    'person_id' => $personId,
                    'name' => trim((string) ($payload['name'] ?? '')),
                    'relationship_id' => (int) ($payload['relationship_id'] ?? 1),
                    'phone' => trim((string) ($payload['phone'] ?? '')),
                    'is_primary' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                return;
            }

            if ($actionType === 'add_dependent') {
                DB::table('dependents')->insert([
                    'person_id' => $personId,
                    'full_name' => trim((string) ($payload['name'] ?? '')),
                    'relationship_id' => (int) ($payload['relationship_id'] ?? 1),
                    'date_of_birth' => ! empty($payload['date_of_birth']) ? $payload['date_of_birth'] : null,
                    'is_insurance_beneficiary' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                return;
            }

            if ($actionType === 'delete_emergency') {
                DB::table('emergency_contacts')
                    ->where('id', (int) ($payload['record_id'] ?? 0))
                    ->where('person_id', $personId)
                    ->delete();

                return;
            }

            if ($actionType === 'delete_dependent') {
                DB::table('dependents')
                    ->where('id', (int) ($payload['record_id'] ?? 0))
                    ->where('person_id', $personId)
                    ->delete();
            }
        });
    }

    /**
     * Format an ess_change_requests DB row cleanly for UI display.
     *
     * @return array<string, mixed>
     */
    public function formatRequestForUi(object $row): array
    {
        $decoded = json_decode((string) ($row->payload_json ?? '{}'), true);
        $decoded = is_array($decoded) ? $decoded : [];

        $meta = is_array($decoded['_meta'] ?? null) ? $decoded['_meta'] : [];
        $data = is_array($decoded['data'] ?? null) ? $decoded['data'] : $decoded;

        $ref = (string) ($meta['request_number'] ?? $this->settingsService->formatDocumentNumber('ESS', (int) $row->id));
        $displayFields = is_array($meta['display_fields'] ?? null) ? $meta['display_fields'] : [];

        if ($displayFields === []) {
            foreach ($data as $k => $v) {
                if (in_array($k, ['encrypted_account_number', 'account_number', '_meta', 'present_country_id', 'permanent_country_id', 'relationship_id', 'bank_account_id', 'record_id'], true)) {
                    continue;
                }
                if ($v !== null && trim((string) $v) !== '') {
                    $displayFields[Str::headline((string) $k)] = (string) $v;
                }
            }
        }

        return [
            'id' => (int) $row->id,
            'uuid' => (string) $row->uuid,
            'request_number' => $ref,
            'employment_id' => (int) $row->employment_id,
            'employment_uuid' => (string) ($row->employment_uuid ?? ''),
            'employee_number' => (string) ($row->employee_number ?? ''),
            'employee_name' => trim(((string) ($row->first_name ?? '')) . ' ' . ((string) ($row->last_name ?? ''))),
            'legal_entity_code' => (string) ($row->legal_entity_code ?? ''),
            'category' => (string) $row->category,
            'action_type' => (string) $row->action_type,
            'summary' => (string) $row->summary,
            'status' => (string) $row->status,
            'rejection_reason' => $row->rejection_reason ? (string) $row->rejection_reason : null,
            'reviewed_by_name' => $row->reviewed_by_name ?? null,
            'reviewed_at' => $row->reviewed_at ? (string) $row->reviewed_at : null,
            'created_at' => $row->created_at ? (string) $row->created_at : null,
            'changes' => $displayFields,
            'staged_photo_url' => (! empty($data['staged_photo_path']) && Storage::disk('local')->exists((string) $data['staged_photo_path']))
                ? "/ess/change-requests/{$row->uuid}/staged-photo"
                : null,
        ];
    }

    private function resolveOrCreateBankId(string $bankName, int $countryId, ?string $swift, mixed $now): int
    {
        $existing = DB::table('banks')
            ->whereRaw('LOWER(TRIM(name)) = ?', [strtolower(trim($bankName))])
            ->value('id');

        if ($existing !== null) {
            return (int) $existing;
        }

        $baseCode = strtoupper(Str::slug($bankName, '_')) ?: 'BANK';
        $code = substr($baseCode, 0, 32);
        if (DB::table('banks')->where('code', $code)->exists()) {
            $code = substr($baseCode, 0, 24) . '_' . strtoupper(Str::random(4));
        }

        return (int) DB::table('banks')->insertGetId([
            'country_id' => $countryId,
            'code' => $code,
            'name' => $bankName,
            'swift_bic' => $swift,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /**
     * @return array{user_id:int|null,email:string|null}
     */
    private function resolveManager(object $employment): array
    {
        try {
            $managerEmpId = DB::table('assignment_managers as am')
                ->join('employee_assignments as ea', 'ea.id', '=', 'am.employee_assignment_id')
                ->where('ea.employment_id', (int) $employment->id)
                ->where('ea.is_primary', true)
                ->whereNull('ea.effective_to')
                ->whereNull('am.effective_to')
                ->orderByRaw("CASE WHEN am.reporting_type = 'primary' THEN 0 ELSE 1 END")
                ->value('am.manager_employment_id');

            if (! $managerEmpId) {
                return ['user_id' => null, 'email' => null];
            }

            $personId = DB::table('employments')
                ->where('id', (int) $managerEmpId)
                ->whereNull('deleted_at')
                ->value('person_id');

            if (! $personId) {
                return ['user_id' => null, 'email' => null];
            }

            $user = DB::table('users')
                ->where('person_id', (int) $personId)
                ->where('is_active', true)
                ->whereNull('deleted_at')
                ->first(['id', 'email']);

            return [
                'user_id' => $user ? (int) $user->id : null,
                'email' => $user ? (string) $user->email : null,
            ];
        } catch (Throwable) {
            return ['user_id' => null, 'email' => null];
        }
    }

    /**
     * @param  array<string, string>  $displayFields
     */
    private function recordInAppNotifications(
        User $actor,
        object $employment,
        string $requestNumber,
        string $category,
        string $summary,
        array $displayFields,
        ?int $managerUserId,
    ): void {
        if (! Schema::hasTable('notification_logs')) {
            return;
        }

        try {
            $person = DB::table('persons')->where('id', (int) $employment->person_id)->first();
            $fullName = trim(((string) ($person->first_name ?? '')) . ' ' . ((string) ($person->last_name ?? ''))) ?: $actor->name;
            $empNumber = (string) ($employment->employee_number ?? 'N/A');

            $recipientUserIds = DB::table('users')
                ->join('user_roles', 'user_roles.user_id', '=', 'users.id')
                ->join('roles', 'roles.id', '=', 'user_roles.role_id')
                ->whereIn('roles.code', ['global_super_admin', 'global_hr_admin', 'country_hr_manager', 'branch_hr_manager'])
                ->where('users.is_active', true)
                ->whereNull('users.deleted_at')
                ->whereNull('user_roles.effective_to')
                ->pluck('users.id')
                ->map(static fn($id): int => (int) $id)
                ->all();

            if ($managerUserId !== null && $managerUserId > 0) {
                $recipientUserIds[] = $managerUserId;
            }

            $recipientUserIds = array_values(array_unique(array_filter(
                $recipientUserIds,
                static fn(int $uid): bool => $uid > 0 && $uid !== (int) $actor->id
            )));

            $detailText = [];
            foreach ($displayFields as $k => $v) {
                if (trim((string) $v) !== '') {
                    $detailText[] = "{$k}: {$v}";
                }
            }

            $now = now('UTC');
            $title = "[{$requestNumber}] ESS Approval Required: {$summary} — {$fullName} ({$empNumber})";
            $body = $detailText !== []
                ? implode(' | ', $detailText)
                : "Submitted by {$fullName} ({$empNumber}) under category " . strtoupper($category) . '.';

            foreach ($recipientUserIds as $uid) {
                DB::table('notification_logs')->insert([
                    'uuid' => (string) Str::uuid(),
                    'recipient_user_id' => $uid,
                    'template_code' => 'ess_change_approval_pending',
                    'channel' => 'in_app',
                    'title' => substr($title, 0, 255),
                    'body' => $body,
                    'data_payload' => (string) json_encode([
                        'request_number' => $requestNumber,
                        'employment_id' => (int) $employment->id,
                        'category' => $category,
                    ]),
                    'sent_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        } catch (Throwable) {
            // Never block request submission if notification insert fails
        }
    }

    /**
     * @param  array<string, string>  $displayFields
     */
    private function sendApprovalEmail(
        User $actor,
        object $employment,
        string $requestNumber,
        string $category,
        string $summary,
        array $displayFields,
        ?string $managerEmail,
    ): void {
        $cfg = $this->settingsService->allSettings();
        $recipients = array_values(array_unique(array_filter(
            array_map('trim', preg_split('/[,;\s]+/', (string) ($cfg['admin_notification_emails'] ?? '')) ?: []),
            static fn(string $e): bool => $e !== '' && filter_var($e, FILTER_VALIDATE_EMAIL) !== false
        )));

        if (($cfg['ess_notify_manager_on_change'] ?? '1') === '1' && $managerEmail && filter_var($managerEmail, FILTER_VALIDATE_EMAIL)) {
            $recipients[] = $managerEmail;
        }
        $recipients = array_values(array_unique($recipients));

        if ($recipients === []) {
            return;
        }

        try {
            $this->mailerService->configureFromSettings();
            $person = DB::table('persons')->where('id', (int) $employment->person_id)->first();
            $fullName = trim(((string) ($person->first_name ?? '')) . ' ' . ((string) ($person->last_name ?? ''))) ?: $actor->name;
            $empNumber = (string) ($employment->employee_number ?? 'N/A');
            $prefix = trim((string) ($cfg['admin_alert_subject_prefix'] ?? '[HRMS Approval Required]'));
            $subject = "{$prefix} [PENDING APPROVAL] [{$requestNumber}] {$summary} — {$fullName} ({$empNumber})";

            $detailLines = [" - Reference ID: {$requestNumber}"];
            foreach ($displayFields as $k => $v) {
                if (trim((string) $v) !== '') {
                    $detailLines[] = " - {$k}: {$v}";
                }
            }
            $rendered = app(EmailTemplateService::class)->render('ess_approval_request', [
                'prefix' => $prefix,
                'category' => strtoupper($category),
                'summary' => "[{$requestNumber}] {$summary}",
                'employee_name' => $fullName,
                'employee_number' => $empNumber,
                'details_block' => implode("\n", $detailLines) . "\n",
                'portal_url' => url('/approvals'),
            ], true);
            $subject = $rendered['subject'] !== '' ? $rendered['subject'] : $subject;

            Mail::mailer('smtp')->raw($rendered['body'], static function ($msg) use ($recipients, $subject): void {
                $msg->to($recipients)->subject($subject);
            });
        } catch (Throwable) {
            // Never block submission if SMTP is temporarily unreachable
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function extractAccountNumber(array $payload): string
    {
        if (! empty($payload['encrypted_account_number'])) {
            try {
                $raw = trim(Crypt::decryptString((string) $payload['encrypted_account_number']));
                if (preg_match('/^s:\d+:"(.*)";$/s', $raw, $m)) {
                    $raw = trim($m[1]);
                }

                return $raw;
            } catch (Throwable) {
                // fallback below
            }
        }

        return preg_replace('/\s+/', '', trim((string) ($payload['account_number'] ?? ''))) ?? '';
    }
}
