<?php

declare(strict_types=1);

namespace App\Domains\EmployeeCore\Services;

use App\Domains\Administration\Services\SystemSettingsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class EmployeeFamilyRecordService
{
    public function __construct(
        private readonly SystemSettingsService $settingsService,
    ) {}

    /**
     * @return list<array{code:string,name:string,is_active:bool}>
     */
    public static function defaultIdentifierTypes(): array
    {
        return [
            ['code' => 'nid', 'name' => 'National ID (NID)', 'is_active' => true],
            ['code' => 'smart_nid', 'name' => 'Smart NID Card', 'is_active' => true],
            ['code' => 'birth_certificate', 'name' => 'Birth Certificate', 'is_active' => true],
            ['code' => 'passport', 'name' => 'Passport', 'is_active' => true],
            ['code' => 'driving_license', 'name' => 'Driving License', 'is_active' => true],
            ['code' => 'ssn_tin', 'name' => 'SSN / Tax ID (TIN)', 'is_active' => true],
            ['code' => 'other_gov_id', 'name' => 'Other Government ID', 'is_active' => true],
        ];
    }

    /**
     * @return array{
     *   org_prefix:string,
     *   ec_max_count:int,
     *   dep_max_count:int,
     *   require_address:bool,
     *   require_identifier:bool,
     *   require_dependent_phone:bool,
     *   require_photo:bool,
     *   max_photo_mb:int,
     *   identifier_types:list<array{code:string,name:string,is_active:bool}>,
     *   active_identifier_types:list<array{code:string,name:string,is_active:bool}>,
     *   relationships:list<array{id:int,code:string,name:string,usage_count:int}>
     * }
     */
    public function settings(): array
    {
        $all = $this->settingsService->allSettings();
        $prefix = strtoupper(trim((string) ($all['org_prefix'] ?? 'NSG'))) ?: 'NSG';
        $prefix = preg_replace('/[^A-Z0-9]/', '', $prefix) ?: 'NSG';

        $ecMax = max(0, min(50, (int) ($all['family_ec_max_count'] ?? 5)));
        $depMax = max(0, min(50, (int) ($all['family_dep_max_count'] ?? 10)));
        $maxPhotoMb = max(1, min(15, (int) ($all['family_max_photo_mb'] ?? 5)));

        $rawIdTypes = (string) ($all['family_identifier_types_json'] ?? '');
        $decoded = $rawIdTypes !== '' ? json_decode($rawIdTypes, true) : null;
        $idTypes = $this->normalizeIdentifierTypes(is_array($decoded) ? $decoded : self::defaultIdentifierTypes());
        if ($idTypes === []) {
            $idTypes = self::defaultIdentifierTypes();
        }

        $activeIdTypes = array_values(array_filter(
            $idTypes,
            static fn (array $t): bool => $t['is_active'],
        ));

        return [
            'org_prefix' => $prefix,
            'ec_max_count' => $ecMax,
            'dep_max_count' => $depMax,
            'require_address' => ($all['family_require_address'] ?? '0') === '1',
            'require_identifier' => ($all['family_require_identifier'] ?? '0') === '1',
            'require_dependent_phone' => ($all['family_require_dependent_phone'] ?? '0') === '1',
            'require_photo' => ($all['family_require_photo'] ?? '0') === '1',
            'max_photo_mb' => $maxPhotoMb,
            'identifier_types' => $idTypes,
            'active_identifier_types' => $activeIdTypes !== [] ? $activeIdTypes : $idTypes,
            'relationships' => $this->listRelationships(),
        ];
    }

    /**
     * @param  array<int, mixed>  $rawList
     * @return list<array{code:string,name:string,is_active:bool}>
     */
    public function normalizeIdentifierTypes(array $rawList): array
    {
        $normalized = [];
        $seen = [];

        foreach ($rawList as $item) {
            if (! is_array($item)) {
                continue;
            }

            $name = trim((string) ($item['name'] ?? ''));
            if ($name === '') {
                continue;
            }

            $rawCode = trim((string) ($item['code'] ?? ''));
            $code = Str::slug($rawCode !== '' ? $rawCode : $name, '_');
            if ($code === '') {
                continue;
            }
            $code = substr($code, 0, 60);

            if (isset($seen[$code])) {
                continue;
            }
            $seen[$code] = true;

            $normalized[] = [
                'code' => $code,
                'name' => mb_substr($name, 0, 100),
                'is_active' => array_key_exists('is_active', $item)
                    ? (bool) $item['is_active']
                    : true,
            ];
        }

        return $normalized;
    }

    /**
     * @return list<array{id:int,code:string,name:string,usage_count:int}>
     */
    public function listRelationships(): array
    {
        if (! Schema::hasTable('relationships')) {
            return [
                ['id' => 1, 'code' => 'spouse', 'name' => 'Spouse', 'usage_count' => 0],
                ['id' => 2, 'code' => 'child', 'name' => 'Child', 'usage_count' => 0],
                ['id' => 3, 'code' => 'parent', 'name' => 'Parent', 'usage_count' => 0],
                ['id' => 4, 'code' => 'sibling', 'name' => 'Sibling', 'usage_count' => 0],
            ];
        }

        $ecCounts = Schema::hasTable('emergency_contacts')
            ? DB::table('emergency_contacts')
                ->select('relationship_id', DB::raw('COUNT(*) as cnt'))
                ->groupBy('relationship_id')
                ->pluck('cnt', 'relationship_id')
                ->all()
            : [];

        $depCounts = Schema::hasTable('dependents')
            ? DB::table('dependents')
                ->select('relationship_id', DB::raw('COUNT(*) as cnt'))
                ->groupBy('relationship_id')
                ->pluck('cnt', 'relationship_id')
                ->all()
            : [];

        return DB::table('relationships')
            ->orderBy('id')
            ->get(['id', 'code', 'name'])
            ->map(static function (object $r) use ($ecCounts, $depCounts): array {
                $rid = (int) $r->id;
                $used = (int) ($ecCounts[$rid] ?? 0) + (int) ($depCounts[$rid] ?? 0);

                return [
                    'id' => $rid,
                    'code' => (string) $r->code,
                    'name' => (string) $r->name,
                    'usage_count' => $used,
                ];
            })
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listEmergencyContacts(int $personId, string $employmentUuid): array
    {
        if (! Schema::hasTable('emergency_contacts') || $personId <= 0) {
            return [];
        }

        $hasEnhancedCols = Schema::hasColumn('emergency_contacts', 'record_code');
        $idTypeMap = $this->identifierTypeLabelMap();

        $select = [
            'ec.id',
            'ec.name',
            'ec.phone',
            'ec.alternate_phone',
            'ec.email',
            'ec.address',
            'ec.is_primary',
            'ec.updated_at',
            'r.code as relationship_code',
            'r.name as relationship_name',
        ];

        if ($hasEnhancedCols) {
            $select[] = 'ec.record_code';
            $select[] = 'ec.identifier_type';
            $select[] = 'ec.identifier_number';
            $select[] = 'ec.photo_path';
        }

        $rows = DB::table('emergency_contacts as ec')
            ->leftJoin('relationships as r', 'r.id', '=', 'ec.relationship_id')
            ->where('ec.person_id', $personId)
            ->orderByDesc('ec.is_primary')
            ->orderByDesc('ec.id')
            ->get($select);

        $result = [];
        foreach ($rows as $row) {
            $recordCode = $hasEnhancedCols ? (string) ($row->record_code ?? '') : '';
            if ($hasEnhancedCols && $recordCode === '') {
                $recordCode = $this->generateNextRecordCode('emergency');
                DB::table('emergency_contacts')->where('id', $row->id)->update(['record_code' => $recordCode]);
            }

            $photoPath = $hasEnhancedCols ? trim((string) ($row->photo_path ?? '')) : '';
            $hasPhoto = $photoPath !== '' && Storage::disk('local')->exists($photoPath);
            $version = $row->updated_at ? strtotime((string) $row->updated_at) : time();
            $idType = $hasEnhancedCols ? (string) ($row->identifier_type ?? '') : '';

            $result[] = [
                'id' => (int) $row->id,
                'record_code' => $recordCode !== '' ? $recordCode : sprintf('EC-%04d', (int) $row->id),
                'name' => (string) $row->name,
                'full_name' => (string) $row->name,
                'relationship' => (string) ($row->relationship_name ?: 'Other'),
                'relationship_code' => (string) ($row->relationship_code ?: 'other'),
                'phone' => (string) $row->phone,
                'phone_masked' => (string) $row->phone,
                'alternate_phone' => $row->alternate_phone !== null ? (string) $row->alternate_phone : '',
                'email' => $row->email !== null ? (string) $row->email : '',
                'address' => $row->address !== null ? (string) $row->address : '',
                'identifier_type' => $idType,
                'identifier_type_label' => $idType !== '' ? ($idTypeMap[$idType] ?? strtoupper(str_replace('_', ' ', $idType))) : '',
                'identifier_number' => $hasEnhancedCols && $row->identifier_number !== null ? (string) $row->identifier_number : '',
                'is_primary' => (bool) $row->is_primary,
                'has_photo' => $hasPhoto,
                'photo_url' => $hasPhoto
                    ? "/employees/{$employmentUuid}/family-records/emergency/{$row->id}/photo?v={$version}"
                    : null,
            ];
        }

        return $result;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listDependents(int $personId, string $employmentUuid): array
    {
        if (! Schema::hasTable('dependents') || $personId <= 0) {
            return [];
        }

        $hasEnhancedCols = Schema::hasColumn('dependents', 'record_code');
        $idTypeMap = $this->identifierTypeLabelMap();

        $select = [
            'd.id',
            'd.full_name',
            'd.date_of_birth',
            'd.gender_code',
            'd.is_tax_dependent',
            'd.is_insurance_beneficiary',
            'd.updated_at',
            'r.code as relationship_code',
            'r.name as relationship_name',
        ];

        if ($hasEnhancedCols) {
            $select[] = 'd.record_code';
            $select[] = 'd.phone';
            $select[] = 'd.address';
            $select[] = 'd.identifier_type';
            $select[] = 'd.identifier_number';
            $select[] = 'd.photo_path';
        }

        $rows = DB::table('dependents as d')
            ->leftJoin('relationships as r', 'r.id', '=', 'd.relationship_id')
            ->where('d.person_id', $personId)
            ->orderByDesc('d.id')
            ->get($select);

        $result = [];
        foreach ($rows as $row) {
            $recordCode = $hasEnhancedCols ? (string) ($row->record_code ?? '') : '';
            if ($hasEnhancedCols && $recordCode === '') {
                $recordCode = $this->generateNextRecordCode('dependent');
                DB::table('dependents')->where('id', $row->id)->update(['record_code' => $recordCode]);
            }

            $photoPath = $hasEnhancedCols ? trim((string) ($row->photo_path ?? '')) : '';
            $hasPhoto = $photoPath !== '' && Storage::disk('local')->exists($photoPath);
            $version = $row->updated_at ? strtotime((string) $row->updated_at) : time();
            $idType = $hasEnhancedCols ? (string) ($row->identifier_type ?? '') : '';

            $result[] = [
                'id' => (int) $row->id,
                'record_code' => $recordCode !== '' ? $recordCode : sprintf('DEP-%04d', (int) $row->id),
                'full_name' => (string) $row->full_name,
                'relationship' => (string) ($row->relationship_name ?: 'Child'),
                'relationship_code' => (string) ($row->relationship_code ?: 'child'),
                'date_of_birth' => $row->date_of_birth ? substr((string) $row->date_of_birth, 0, 10) : null,
                'phone' => $hasEnhancedCols && $row->phone !== null ? (string) $row->phone : '',
                'address' => $hasEnhancedCols && $row->address !== null ? (string) $row->address : '',
                'identifier_type' => $idType,
                'identifier_type_label' => $idType !== '' ? ($idTypeMap[$idType] ?? strtoupper(str_replace('_', ' ', $idType))) : '',
                'identifier_number' => $hasEnhancedCols && $row->identifier_number !== null ? (string) $row->identifier_number : '',
                'is_beneficiary' => (bool) $row->is_insurance_beneficiary,
                'is_tax_dependent' => (bool) $row->is_tax_dependent,
                'has_photo' => $hasPhoto,
                'photo_url' => $hasPhoto
                    ? "/employees/{$employmentUuid}/family-records/dependent/{$row->id}/photo?v={$version}"
                    : null,
            ];
        }

        return $result;
    }

    public function generateNextRecordCode(string $kind): string
    {
        $prefix = $this->settings()['org_prefix'];
        $table = $kind === 'emergency' ? 'emergency_contacts' : 'dependents';
        $tag = $kind === 'emergency' ? 'EC' : 'DEP';
        $stem = "{$prefix}-{$tag}-";

        if (! Schema::hasColumn($table, 'record_code')) {
            return sprintf('%s%04d', $stem, random_int(1, 9999));
        }

        $existingCodes = DB::table($table)
            ->where('record_code', 'like', "{$stem}%")
            ->pluck('record_code');

        $maxSeq = 0;
        foreach ($existingCodes as $code) {
            if (preg_match('/^' . preg_quote($stem, '/') . '(\d+)$/', (string) $code, $m) === 1) {
                $num = (int) $m[1];
                if ($num > $maxSeq) {
                    $maxSeq = $num;
                }
            }
        }

        $next = $maxSeq + 1;
        while (true) {
            $candidate = sprintf('%s%04d', $stem, $next);
            if (! DB::table($table)->where('record_code', $candidate)->exists()) {
                return $candidate;
            }
            $next++;
        }
    }

    public function resolveRelationshipId(string $codeOrName): int
    {
        $clean = trim($codeOrName);
        $slug = Str::slug($clean !== '' ? $clean : 'other', '_');
        if ($slug === '') {
            $slug = 'other';
        }

        $existing = DB::table('relationships')
            ->where('code', $slug)
            ->orWhereRaw('LOWER(TRIM(name)) = ?', [strtolower($clean)])
            ->value('id');

        if ($existing !== null) {
            return (int) $existing;
        }

        return (int) DB::table('relationships')->insertGetId([
            'code' => substr($slug, 0, 50),
            'name' => mb_substr($clean !== '' ? $clean : ucwords(str_replace('_', ' ', $slug)), 0, 100),
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);
    }

    /**
     * @return list<string>
     */
    public function allowedIdentifierTypeCodes(?string $keepExisting = null): array
    {
        $codes = array_map(
            static fn (array $t): string => $t['code'],
            $this->settings()['active_identifier_types'],
        );

        if ($keepExisting !== null && $keepExisting !== '' && ! in_array($keepExisting, $codes, true)) {
            $codes[] = $keepExisting;
        }

        return $codes;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function recentSettingsLogs(): array
    {
        if (! Schema::hasTable('audit_logs')) {
            return [];
        }

        $prefix = $this->settings()['org_prefix'];

        return DB::table('audit_logs as al')
            ->leftJoin('users as u', 'u.id', '=', 'al.actor_user_id')
            ->where('al.action', 'settings.family_rules.updated')
            ->orderByDesc('al.id')
            ->limit(100)
            ->get([
                'al.id',
                'al.new_values',
                'al.ip_address',
                'al.occurred_at',
                'u.name as actor_name',
            ])
            ->map(static function (object $r) use ($prefix): array {
                $new = is_string($r->new_values) ? (json_decode($r->new_values, true) ?: []) : [];

                return [
                    'id' => (int) $r->id,
                    'ref_code' => sprintf('%s-FAMCFG-%04d', $prefix, (int) $r->id),
                    'actor_name' => (string) ($r->actor_name ?: 'System Admin'),
                    'ip_address' => (string) ($r->ip_address ?: '-'),
                    'occurred_at' => (string) ($r->occurred_at ?: ''),
                    'summary' => (string) ($new['summary'] ?? 'Updated emergency & dependent settings'),
                ];
            })
            ->all();
    }

    /**
     * @return array<string, string>
     */
    private function identifierTypeLabelMap(): array
    {
        $map = [];
        foreach ($this->settings()['identifier_types'] as $t) {
            $map[$t['code']] = $t['name'];
        }

        return $map;
    }
}
