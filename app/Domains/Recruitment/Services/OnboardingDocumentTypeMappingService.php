<?php

declare(strict_types=1);

namespace App\Domains\Recruitment\Services;

use App\Domains\Administration\Services\SecurityAuditService;
use App\Domains\Administration\Services\SystemSettingsService;
use App\Domains\Identity\Models\PersonIdentifier;
use App\Domains\Identity\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class OnboardingDocumentTypeMappingService
{
    private const SETTINGS_GROUP = 'onboarding_packet';

    public const KEY_NID = 'intake_doc_type_nid_id';

    public const KEY_PASSPORT = 'intake_doc_type_passport_id';

    public const KEY_BIRTH_CERT = 'intake_doc_type_birth_certificate_id';

    public const KEY_CHECKBOOK = 'intake_doc_type_checkbook_id';

    public const KEY_FALLBACK = 'intake_doc_type_fallback_id';

    public function __construct(
        private readonly SystemSettingsService $settingsService,
        private readonly SecurityAuditService $securityAudit,
    ) {}

    /**
     * Idempotently ensure BIRTH_CERTIFICATE and BANK_CHECKBOOK exist in document_types.
     *
     * @return array<int, string> Newly created document type codes
     */
    public function ensureDefaultDocumentTypes(): array
    {
        if (! Schema::hasTable('document_types')) {
            return [];
        }

        $categoryId = $this->resolveGeneralCategoryId();
        $now = now('UTC');
        $created = [];

        $defaults = [
            [
                'code' => 'BIRTH_CERTIFICATE',
                'name' => 'Birth Certificate',
                'has_expiry' => 0,
                'is_mandatory' => 0,
                'is_confidential' => 1,
            ],
            [
                'code' => 'BANK_CHECKBOOK',
                'name' => 'Bank Checkbook / Voided Check Copy',
                'has_expiry' => 0,
                'is_mandatory' => 0,
                'is_confidential' => 1,
            ],
        ];

        foreach ($defaults as $item) {
            $exists = DB::table('document_types')
                ->whereRaw('UPPER(code) = ?', [$item['code']])
                ->exists();

            if ($exists) {
                continue;
            }

            DB::table('document_types')->insert([
                'document_category_id' => $categoryId,
                'country_id' => null,
                'code' => $item['code'],
                'name' => $item['name'],
                'has_expiry' => $item['has_expiry'],
                'is_mandatory' => $item['is_mandatory'],
                'is_confidential' => $item['is_confidential'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $created[] = $item['code'];
        }

        return $created;
    }

    /**
     * Read-only resolved mapping for Site Settings UI.
     *
     * @return array{
     *     nid_id: ?int,
     *     passport_id: ?int,
     *     birth_certificate_id: ?int,
     *     checkbook_id: ?int,
     *     fallback_id: ?int
     * }
     */
    public function mapping(): array
    {
        $all = $this->settingsService->allSettings();

        return [
            'nid_id' => $this->resolveConfiguredOrDefault($all[self::KEY_NID] ?? null, ['NATIONAL_ID'], ['nid', 'national id']),
            'passport_id' => $this->resolveConfiguredOrDefault($all[self::KEY_PASSPORT] ?? null, ['PASSPORT'], ['passport']),
            'birth_certificate_id' => $this->resolveConfiguredOrDefault($all[self::KEY_BIRTH_CERT] ?? null, ['BIRTH_CERTIFICATE', 'NATIONAL_ID'], ['birth certificate', 'birth']),
            'checkbook_id' => $this->resolveConfiguredOrDefault($all[self::KEY_CHECKBOOK] ?? null, ['BANK_CHECKBOOK', 'CHECKBOOK', 'VOIDED_CHECK'], ['checkbook', 'cheque', 'voided check']),
            'fallback_id' => $this->resolveConfiguredOrDefault($all[self::KEY_FALLBACK] ?? null, ['NATIONAL_ID'], ['national id', 'other']),
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public function updateMapping(User $actor, array $validated): void
    {
        $this->ensureDefaultDocumentTypes();

        $pairs = [
            self::KEY_NID => (string) (int) $validated['nid_id'],
            self::KEY_PASSPORT => (string) (int) $validated['passport_id'],
            self::KEY_BIRTH_CERT => (string) (int) $validated['birth_certificate_id'],
            self::KEY_CHECKBOOK => (string) (int) $validated['checkbook_id'],
            self::KEY_FALLBACK => (string) (int) $validated['fallback_id'],
        ];

        $old = $this->mapping();
        $this->settingsService->upsertMany(self::SETTINGS_GROUP, $pairs);

        try {
            $this->securityAudit->recordMutation(
                actorUserId: $actor->id,
                legalEntityId: null,
                auditableType: 'system_settings',
                auditableId: 1,
                action: 'onboarding_packet.doc_type_mapping_updated',
                oldValues: $old,
                newValues: [
                    'nid_id' => (int) $validated['nid_id'],
                    'passport_id' => (int) $validated['passport_id'],
                    'birth_certificate_id' => (int) $validated['birth_certificate_id'],
                    'checkbook_id' => (int) $validated['checkbook_id'],
                    'fallback_id' => (int) $validated['fallback_id'],
                ],
            );
        } catch (Throwable) {
            // Never block settings save on audit error
        }
    }

    public function resolveForIntakeFile(string $fileCategory, ?string $idType = null): ?int
    {
        if (! Schema::hasTable('document_types')) {
            return null;
        }

        $category = strtolower(trim($fileCategory));
        $normalizedId = strtolower(trim((string) ($idType ?? 'nid')));
        $map = $this->mapping();

        if ($category === 'checkbook_page' || str_contains($category, 'checkbook')) {
            return $map['checkbook_id'] ?? $map['fallback_id'];
        }

        if ($category === 'gov_id') {
            if ($normalizedId === 'passport' || str_contains($normalizedId, 'passport')) {
                return $map['passport_id'] ?? $map['fallback_id'];
            }
            if ($normalizedId === 'birth_certificate' || str_contains($normalizedId, 'birth')) {
                return $map['birth_certificate_id'] ?? $map['fallback_id'];
            }

            return $map['nid_id'] ?? $map['fallback_id'];
        }

        return $map['fallback_id'] ?? $map['nid_id'];
    }

    /**
     * Safely backfill document_type_id (and missing encrypted/masked ID numbers)
     * strictly for documents synced from approved Onboarding Intakes.
     *
     * @return array{
     *     created_types: array<int, string>,
     *     scanned: int,
     *     updated: int,
     *     changes: array<int, array<string, mixed>>
     * }
     */
    public function backfillExistingDocuments(bool $dryRun = true): array
    {
        $createdTypes = $dryRun ? [] : $this->ensureDefaultDocumentTypes();

        if (! Schema::hasTable('employee_documents') || ! Schema::hasTable('document_types')) {
            return ['created_types' => $createdTypes, 'scanned' => 0, 'updated' => 0, 'changes' => []];
        }

        $typesById = DB::table('document_types')->get(['id', 'code', 'name'])->keyBy('id');

        $virtualBirthId = $this->resolveExistingIdByCode(['BIRTH_CERTIFICATE']);
        $virtualCheckbookId = $this->resolveExistingIdByCode(['BANK_CHECKBOOK', 'CHECKBOOK', 'VOIDED_CHECK']);

        $hasEncCol = Schema::hasColumn('employee_documents', 'encrypted_document_number');
        $hasMaskCol = Schema::hasColumn('employee_documents', 'masked_document_number');

        $docs = DB::table('employee_documents')
            ->whereNull('deleted_at')
            ->where(static function ($q): void {
                $q->where('notes', 'like', 'Synced from approved Onboarding Intake%')
                    ->orWhere('title', 'like', 'Government ID (%')
                    ->orWhere('title', '=', 'Blank Checkbook Page Copy');
            })
            ->orderBy('id')
            ->get();

        $intakeCache = [];
        $changes = [];
        $updated = 0;

        foreach ($docs as $doc) {
            $empId = (int) $doc->employment_id;
            if (! array_key_exists($empId, $intakeCache)) {
                $intakeRow = Schema::hasTable('offer_onboarding_intakes')
                    ? DB::table('offer_onboarding_intakes')
                        ->where('employment_id', $empId)
                        ->orderByDesc('id')
                        ->first(['id', 'payload_json'])
                    : null;
                $intakeCache[$empId] = $intakeRow !== null
                    ? (json_decode((string) ($intakeRow->payload_json ?? '{}'), true) ?: [])
                    : [];
            }

            $payload = $intakeCache[$empId];
            $title = trim((string) $doc->title);
            $fileCategory = null;
            $idType = null;

            if (stripos($title, 'Checkbook') !== false || stripos((string) ($doc->notes ?? ''), 'checkbook') !== false) {
                $fileCategory = 'checkbook_page';
            } elseif (preg_match('/^Government ID\s*\(([^)]+)\)/i', $title, $m)) {
                $fileCategory = 'gov_id';
                $rawTitleType = strtolower(str_replace(' ', '_', trim($m[1])));
                $payloadIdType = strtolower(trim((string) ($payload['id_type'] ?? '')));
                $idType = in_array($rawTitleType, ['nid', 'passport', 'birth_certificate'], true)
                    ? $rawTitleType
                    : ($payloadIdType !== '' ? $payloadIdType : 'nid');
            }

            if ($fileCategory === null) {
                continue;
            }

            $targetTypeId = $this->resolveForIntakeFile($fileCategory, $idType);
            $targetLabel = null;

            if ($dryRun && $fileCategory === 'checkbook_page' && $virtualCheckbookId === null) {
                $targetLabel = 'BANK_CHECKBOOK (will be created)';
            } elseif ($dryRun && $fileCategory === 'gov_id' && $idType === 'birth_certificate' && $virtualBirthId === null) {
                $targetLabel = 'BIRTH_CERTIFICATE (will be created)';
            } elseif ($targetTypeId !== null && isset($typesById[$targetTypeId])) {
                $t = $typesById[$targetTypeId];
                $targetLabel = "{$t->code} ({$t->name})";
            }

            $currentTypeId = (int) $doc->document_type_id;
            $currentType = $typesById[$currentTypeId] ?? null;
            $currentLabel = $currentType !== null ? "{$currentType->code} ({$currentType->name})" : "id={$currentTypeId}";

            $updates = [];
            $willChangeType = ($targetTypeId !== null && $targetTypeId !== $currentTypeId)
                || ($dryRun && $targetLabel !== null && str_contains($targetLabel, 'will be created'));

            if ($targetTypeId !== null && $targetTypeId !== $currentTypeId) {
                $updates['document_type_id'] = $targetTypeId;
            }

            $willFillNumber = false;
            $rawIdNumber = $fileCategory === 'gov_id' ? trim((string) ($payload['id_number'] ?? '')) : '';
            if (
                $rawIdNumber !== ''
                && $hasEncCol
                && $hasMaskCol
                && empty($doc->encrypted_document_number)
                && empty($doc->masked_document_number)
            ) {
                $updates['encrypted_document_number'] = Crypt::encryptString($rawIdNumber);
                $updates['masked_document_number'] = PersonIdentifier::makeMaskedValue($rawIdNumber);
                $willFillNumber = true;
            }

            if (! $willChangeType && ! $willFillNumber) {
                continue;
            }

            $empNo = (string) (DB::table('employments')->where('id', $empId)->value('employee_number') ?? "emp#{$empId}");

            $changes[] = [
                'doc_id' => (int) $doc->id,
                'employee_number' => $empNo,
                'title' => $title,
                'from_type' => $currentLabel,
                'to_type' => $targetLabel ?? $currentLabel,
                'fill_masked_number' => $willFillNumber ? PersonIdentifier::makeMaskedValue($rawIdNumber) : null,
            ];

            if (! $dryRun && $updates !== []) {
                $updates['updated_at'] = now('UTC');
                DB::table('employee_documents')->where('id', (int) $doc->id)->update($updates);
                $updated++;
            }
        }

        return [
            'created_types' => $createdTypes,
            'scanned' => $docs->count(),
            'updated' => $updated,
            'changes' => $changes,
        ];
    }

    private function resolveGeneralCategoryId(): int
    {
        if (! Schema::hasTable('document_categories')) {
            return 1;
        }

        $id = DB::table('document_categories')->where('code', 'GENERAL')->value('id')
            ?? DB::table('document_categories')->orderBy('id')->value('id');

        if ($id !== null) {
            return (int) $id;
        }

        return (int) DB::table('document_categories')->insertGetId([
            'code' => 'GENERAL',
            'name' => 'Employee & HR Records',
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);
    }

    /**
     * @param  array<int, string>  $preferredCodes
     * @param  array<int, string>  $nameFragments
     */
    private function resolveConfiguredOrDefault(mixed $configuredRaw, array $preferredCodes, array $nameFragments): ?int
    {
        if (! Schema::hasTable('document_types')) {
            return null;
        }

        $configuredId = (int) ($configuredRaw ?? 0);
        if ($configuredId > 0 && DB::table('document_types')->where('id', $configuredId)->exists()) {
            return $configuredId;
        }

        $byCode = $this->resolveExistingIdByCode($preferredCodes);
        if ($byCode !== null) {
            return $byCode;
        }

        foreach ($nameFragments as $fragment) {
            $like = '%' . strtolower($fragment) . '%';
            $byName = DB::table('document_types')
                ->whereRaw('LOWER(name) LIKE ?', [$like])
                ->orderBy('id')
                ->value('id');
            if ($byName !== null) {
                return (int) $byName;
            }
        }

        $fallback = DB::table('document_types')->orderBy('id')->value('id');

        return $fallback !== null ? (int) $fallback : null;
    }

    /**
     * @param  array<int, string>  $codes
     */
    private function resolveExistingIdByCode(array $codes): ?int
    {
        foreach ($codes as $code) {
            $id = DB::table('document_types')
                ->whereRaw('UPPER(code) = ?', [strtoupper($code)])
                ->value('id');
            if ($id !== null) {
                return (int) $id;
            }
        }

        return null;
    }
}
