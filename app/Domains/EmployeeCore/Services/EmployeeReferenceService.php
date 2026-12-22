<?php

declare(strict_types=1);

namespace App\Domains\EmployeeCore\Services;

use App\Domains\Administration\Services\SystemSettingsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class EmployeeReferenceService
{
    /** @var list<string> */
    public const VERIFICATION_STATUSES = [
        'pending',
        'contacted',
        'verified',
        'flagged',
        'declined',
    ];

    public function __construct(
        private readonly SystemSettingsService $settingsService,
    ) {}

    /**
     * @return list<array{code:string,name:string,is_active:bool}>
     */
    public static function defaultTypes(): array
    {
        return [
            ['code' => 'former_manager', 'name' => 'Former Manager / Supervisor', 'is_active' => true],
            ['code' => 'colleague', 'name' => 'Professional / Colleague', 'is_active' => true],
            ['code' => 'client', 'name' => 'Client / Stakeholder', 'is_active' => true],
            ['code' => 'academic', 'name' => 'Academic / Professor', 'is_active' => true],
            ['code' => 'personal', 'name' => 'Personal / Character', 'is_active' => true],
        ];
    }

    /**
     * @return array{
     *   org_prefix:string,
     *   min_count:int,
     *   max_count:int,
     *   require_email_or_phone:bool,
     *   types:list<array{code:string,name:string,is_active:bool}>,
     *   active_types:list<array{code:string,name:string,is_active:bool}>
     * }
     */
    public function settings(): array
    {
        $all = $this->settingsService->allSettings();
        $prefix = strtoupper(trim((string) ($all['org_prefix'] ?? 'NSG'))) ?: 'NSG';
        $prefix = preg_replace('/[^A-Z0-9]/', '', $prefix) ?: 'NSG';

        $min = max(0, min(20, (int) ($all['reference_min_count'] ?? 2)));
        $max = max(0, min(50, (int) ($all['reference_max_count'] ?? 10)));
        if ($max > 0 && $max < $min) {
            $max = $min;
        }

        $requireContact = ($all['reference_require_email_or_phone'] ?? '1') === '1';

        $rawJson = (string) ($all['reference_types_json'] ?? '');
        $decoded = $rawJson !== '' ? json_decode($rawJson, true) : null;
        $types = $this->normalizeTypes(is_array($decoded) ? $decoded : self::defaultTypes());
        if ($types === []) {
            $types = self::defaultTypes();
        }

        $activeTypes = array_values(array_filter(
            $types,
            static fn (array $t): bool => $t['is_active'],
        ));

        return [
            'org_prefix' => $prefix,
            'min_count' => $min,
            'max_count' => $max,
            'require_email_or_phone' => $requireContact,
            'types' => $types,
            'active_types' => $activeTypes !== [] ? $activeTypes : $types,
        ];
    }

    /**
     * @param  array<int, mixed>  $rawList
     * @return list<array{code:string,name:string,is_active:bool}>
     */
    public function normalizeTypes(array $rawList): array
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
            $code = substr($code, 0, 80);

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
     * @return list<array<string, mixed>>
     */
    public function listForPerson(int $personId): array
    {
        if (! Schema::hasTable('person_references') || $personId <= 0) {
            return [];
        }

        $typeMap = [];
        foreach ($this->settings()['types'] as $t) {
            $typeMap[$t['code']] = $t['name'];
        }

        return DB::table('person_references as pr')
            ->leftJoin('users as vu', 'vu.id', '=', 'pr.verified_by_user_id')
            ->where('pr.person_id', $personId)
            ->whereNull('pr.deleted_at')
            ->orderByDesc('pr.id')
            ->get([
                'pr.id',
                'pr.uuid',
                'pr.reference_code',
                'pr.full_name',
                'pr.relationship_type',
                'pr.company_organization',
                'pr.job_title',
                'pr.email',
                'pr.phone',
                'pr.known_duration',
                'pr.verification_status',
                'pr.verified_at',
                'pr.notes',
                'pr.created_at',
                'pr.updated_at',
                'vu.name as verified_by_name',
            ])
            ->map(static function (object $row) use ($typeMap): array {
                $code = (string) $row->relationship_type;

                return [
                    'id' => (int) $row->id,
                    'uuid' => (string) $row->uuid,
                    'reference_code' => (string) $row->reference_code,
                    'full_name' => (string) $row->full_name,
                    'relationship_type' => $code,
                    'relationship_label' => $typeMap[$code] ?? ucwords(str_replace('_', ' ', $code)),
                    'company_organization' => $row->company_organization !== null ? (string) $row->company_organization : '',
                    'job_title' => $row->job_title !== null ? (string) $row->job_title : '',
                    'email' => $row->email !== null ? (string) $row->email : '',
                    'phone' => $row->phone !== null ? (string) $row->phone : '',
                    'known_duration' => $row->known_duration !== null ? (string) $row->known_duration : '',
                    'verification_status' => (string) ($row->verification_status ?: 'pending'),
                    'verified_at' => $row->verified_at ? (string) $row->verified_at : null,
                    'verified_by_name' => $row->verified_by_name ? (string) $row->verified_by_name : null,
                    'notes' => $row->notes !== null ? (string) $row->notes : '',
                    'created_at' => $row->created_at ? (string) $row->created_at : null,
                    'updated_at' => $row->updated_at ? (string) $row->updated_at : null,
                ];
            })
            ->all();
    }

    /**
     * Generate a unique reference code matching the Admin Panel configured org_prefix (e.g. NSG-REF-0001).
     */
    public function generateNextReferenceCode(): string
    {
        $prefix = $this->settings()['org_prefix'];
        $stem = "{$prefix}-REF-";

        $existingCodes = DB::table('person_references')
            ->where('reference_code', 'like', "{$stem}%")
            ->pluck('reference_code');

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
            if (! DB::table('person_references')->where('reference_code', $candidate)->exists()) {
                return $candidate;
            }
            $next++;
        }
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public function snapshotRow(object $row): array
    {
        return [
            'reference_code' => (string) ($row->reference_code ?? ''),
            'full_name' => (string) ($row->full_name ?? ''),
            'relationship_type' => (string) ($row->relationship_type ?? ''),
            'company_organization' => $row->company_organization ?? null,
            'job_title' => $row->job_title ?? null,
            'email' => $row->email ?? null,
            'phone' => $row->phone ?? null,
            'known_duration' => $row->known_duration ?? null,
            'verification_status' => (string) ($row->verification_status ?? 'pending'),
            'notes' => $row->notes ?? null,
        ];
    }

    /**
     * @return list<string>
     */
    public function allowedTypeCodesForUpdate(?string $keepExistingCode = null): array
    {
        $codes = array_map(
            static fn (array $t): string => $t['code'],
            $this->settings()['active_types'],
        );

        if ($keepExistingCode !== null && $keepExistingCode !== '' && ! in_array($keepExistingCode, $codes, true)) {
            $codes[] = $keepExistingCode;
        }

        return $codes;
    }

    /**
     * Recent reference type rule changes for Admin UI audit table.
     *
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
            ->where('al.action', 'settings.reference_rules.updated')
            ->orderByDesc('al.id')
            ->limit(100)
            ->get([
                'al.id',
                'al.new_values',
                'al.ip_address',
                'al.occurred_at',
                'u.name as actor_name',
                'u.email as actor_email',
            ])
            ->map(static function (object $r) use ($prefix): array {
                $new = is_string($r->new_values) ? (json_decode($r->new_values, true) ?: []) : [];

                return [
                    'id' => (int) $r->id,
                    'ref_code' => sprintf('%s-REFCFG-%04d', $prefix, (int) $r->id),
                    'actor_name' => (string) ($r->actor_name ?: 'System Admin'),
                    'actor_email' => (string) ($r->actor_email ?: ''),
                    'ip_address' => (string) ($r->ip_address ?: '-'),
                    'occurred_at' => (string) ($r->occurred_at ?: ''),
                    'summary' => (string) ($new['summary'] ?? 'Updated reference types & rules'),
                ];
            })
            ->all();
    }
}
