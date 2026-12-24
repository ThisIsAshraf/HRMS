<?php

declare(strict_types=1);

namespace App\Domains\EmployeeCore\Services;

use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Administration\Services\SystemSettingsService;
use App\Domains\Identity\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ExistingPersonLookupService
{
    public function __construct(
        private readonly SystemSettingsService $settingsService,
        private readonly ScopeAuthorizationService $scopeService,
    ) {}

    /**
     * @return array{
     *   org_prefix:string,
     *   allow_link_existing_person:bool,
     *   require_active_workforce:bool,
     *   per_page:int,
     *   show_auto_create_login:bool,
     *   default_auto_create_login:bool,
     *   orphaned_deleted_persons_count:int
     * }
     */
    public function settings(): array
    {
        $all = $this->settingsService->allSettings();
        $prefix = strtoupper(trim((string) ($all['org_prefix'] ?? 'NSG'))) ?: 'NSG';
        $prefix = preg_replace('/[^A-Z0-9]/', '', $prefix) ?: 'NSG';
        $defaultPerPage = max(5, min(50, (int) ($all['hire_existing_person_per_page'] ?? $all['per_page'] ?? 10)));
        $showAutoLogin = ($all['hire_show_auto_create_login'] ?? '0') === '1';

        $orphanCount = 0;
        if (Schema::hasTable('persons') && Schema::hasTable('employments') && Schema::hasColumn('persons', 'deleted_at')) {
            $orphanCount = DB::table('persons')
                ->whereNull('persons.deleted_at')
                ->whereExists(static function ($q): void {
                    $q->select(DB::raw(1))
                        ->from('employments')
                        ->whereColumn('employments.person_id', 'persons.id')
                        ->whereNotNull('employments.deleted_at');
                })
                ->whereNotExists(static function ($q): void {
                    $q->select(DB::raw(1))
                        ->from('employments')
                        ->whereColumn('employments.person_id', 'persons.id')
                        ->whereNull('employments.deleted_at');
                })
                ->count();
        }

        return [
            'org_prefix' => $prefix,
            'allow_link_existing_person' => ($all['hire_allow_link_existing_person'] ?? '1') === '1',
            'require_active_workforce' => ($all['hire_existing_person_require_active'] ?? '1') === '1',
            'per_page' => $defaultPerPage,
            'show_auto_create_login' => $showAutoLogin,
            'default_auto_create_login' => $showAutoLogin && ($all['hire_default_auto_create_login'] ?? '0') === '1',
            'orphaned_deleted_persons_count' => $orphanCount,
        ];
    }

    public function allowAutoCreateLogin(): bool
    {
        return ($this->settingsService->allSettings()['hire_show_auto_create_login'] ?? '0') === '1';
    }

    public function defaultAutoCreateLogin(): bool
    {
        $all = $this->settingsService->allSettings();

        return ($all['hire_show_auto_create_login'] ?? '0') === '1'
            && ($all['hire_default_auto_create_login'] ?? '0') === '1';
    }

    /**
     * Search & paginate non-deleted persons who hold active employments in the actor's legal-entity scope.
     *
     * @return array{
     *   data:list<array<string,mixed>>,
     *   current_page:int,
     *   last_page:int,
     *   per_page:int,
     *   total:int,
     *   from:int,
     *   to:int
     * }
     */
    public function paginateLinkablePersons(User $user, string $search = '', int $page = 1, ?int $perPage = null): array
    {
        $cfg = $this->settings();
        $allowedEntityIds = $this->scopeService->allowedLegalEntityIds($user);
        $limit = max(5, min(50, $perPage ?? $cfg['per_page']));
        $page = max(1, $page);
        $cleanSearch = trim($search);

        // Latest non-deleted employment per person within allowed scope
        $latestEmpSub = DB::table('employments')
            ->select('person_id', DB::raw('MAX(id) as latest_emp_id'), DB::raw('COUNT(*) as active_emp_count'))
            ->whereNull('deleted_at')
            ->when($allowedEntityIds !== null, fn($q) => $q->whereIn('legal_entity_id', $allowedEntityIds !== [] ? $allowedEntityIds : [0]))
            ->groupBy('person_id');

        $query = DB::table('persons as p')
            ->joinSub($latestEmpSub, 'lemp', static function ($join): void {
                $join->on('lemp.person_id', '=', 'p.id');
            })
            ->join('employments as e', 'e.id', '=', 'lemp.latest_emp_id')
            ->join('legal_entities as le', 'le.id', '=', 'e.legal_entity_id')
            ->leftJoin('employment_statuses as es', 'es.id', '=', 'e.employment_status_id')
            ->whereNull('p.deleted_at')
            ->whereNull('e.deleted_at');

        if ($cfg['require_active_workforce']) {
            $query->where(static function ($q): void {
                $q->whereNull('es.id')
                    ->orWhere('es.is_active_workforce', '=', 1);
            });
        }

        if ($cleanSearch !== '') {
            $like = '%' . $cleanSearch . '%';
            $query->where(static function ($q) use ($like): void {
                $q->where('p.first_name', 'like', $like)
                    ->orWhere('p.last_name', 'like', $like)
                    ->orWhere('p.preferred_name', 'like', $like)
                    ->orWhereRaw("CONCAT_WS(' ', p.first_name, p.middle_name, p.last_name) LIKE ?", [$like])
                    ->orWhere('e.employee_number', 'like', $like)
                    ->orWhere('le.code', 'like', $like)
                    ->orWhereExists(static function ($sub) use ($like): void {
                        $sub->select(DB::raw(1))
                            ->from('person_contact_details as pcd')
                            ->whereColumn('pcd.person_id', 'p.id')
                            ->where('pcd.value', 'like', $like);
                    });
            });
        }

        $total = (clone $query)->count();
        $lastPage = max(1, (int) ceil($total / $limit));
        $safePage = min($page, $lastPage);
        $offset = ($safePage - 1) * $limit;

        $rows = $query
            ->select([
                'p.id',
                'p.uuid',
                'p.first_name',
                'p.middle_name',
                'p.last_name',
                'p.preferred_name',
                'e.employee_number',
                'le.code as legal_entity_code',
                'le.legal_name as legal_entity_name',
                'lemp.active_emp_count',
                DB::raw("COALESCE(es.name, 'Active') as status_name"),
                DB::raw("(SELECT pcd.value FROM person_contact_details pcd JOIN contact_types ct ON ct.id = pcd.contact_type_id WHERE pcd.person_id = p.id AND ct.code IN ('work_email', 'personal_email') ORDER BY CASE WHEN ct.code = 'work_email' THEN 0 ELSE 1 END, pcd.id DESC LIMIT 1) as email"),
            ])
            ->orderBy('p.first_name')
            ->orderBy('p.last_name')
            ->offset($offset)
            ->limit($limit)
            ->get();

        $prefix = $cfg['org_prefix'];
        $items = [];
        foreach ($rows as $r) {
            $fullName = trim(implode(' ', array_filter([
                trim((string) ($r->first_name ?? '')),
                trim((string) ($r->middle_name ?? '')),
                trim((string) ($r->last_name ?? '')),
            ])));

            $items[] = [
                'id' => (int) $r->id,
                'uuid' => (string) $r->uuid,
                'person_ref' => sprintf('%s-PER-%04d', $prefix, (int) $r->id),
                'first_name' => (string) $r->first_name,
                'last_name' => $r->last_name !== null ? (string) $r->last_name : '',
                'preferred_name' => $r->preferred_name !== null ? (string) $r->preferred_name : '',
                'full_name' => $fullName !== '' ? $fullName : 'Employee',
                'employee_number' => (string) $r->employee_number,
                'legal_entity_code' => (string) $r->legal_entity_code,
                'legal_entity_name' => (string) $r->legal_entity_name,
                'email' => (string) ($r->email ?? ''),
                'status_name' => (string) $r->status_name,
                'active_employments_count' => (int) $r->active_emp_count,
            ];
        }

        return [
            'data' => $items,
            'current_page' => $safePage,
            'last_page' => $lastPage,
            'per_page' => $limit,
            'total' => $total,
            'from' => $total === 0 ? 0 : $offset + 1,
            'to' => min($total, $offset + count($items)),
        ];
    }
}
