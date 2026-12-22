<?php

declare(strict_types=1);

namespace App\Domains\EmployeeCore\Services;

use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Identity\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class EmployeeDirectorySearchService
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
    ) {}

    /**
     * Apply interactive multi-field search (full name, multi-word name, work email,
     * personal email, login email, employee ID, title, department, company/entity).
     */
    public function applySearch(Builder $query, string $rawSearch): void
    {
        $normalized = preg_replace('/\s+/', ' ', trim($rawSearch)) ?? '';
        if ($normalized === '') {
            return;
        }

        $like = '%' . $this->escapeLike($normalized) . '%';
        $tokens = array_values(array_filter(explode(' ', $normalized), static fn (string $t): bool => $t !== ''));
        $emailTypeIds = $this->emailContactTypeIds();

        $query->where(function (Builder $sub) use ($like, $tokens, $emailTypeIds): void {
            // 1. Employee ID (current & historical employment_numbers)
            $sub->where('employments.employee_number', 'like', $like)
                ->orWhereExists(static function (Builder $en) use ($like): void {
                    $en->select(DB::raw(1))
                        ->from('employment_numbers')
                        ->whereColumn('employment_numbers.employment_id', 'employments.id')
                        ->where('employment_numbers.employee_number', 'like', $like);
                })
                // 2. Single-column & concatenated full name (first + middle + last, first + last, preferred)
                ->orWhere('persons.first_name', 'like', $like)
                ->orWhere('persons.middle_name', 'like', $like)
                ->orWhere('persons.last_name', 'like', $like)
                ->orWhere('persons.preferred_name', 'like', $like)
                ->orWhereRaw(
                    "CONCAT_WS(' ', persons.first_name, NULLIF(persons.middle_name, ''), NULLIF(persons.last_name, '')) LIKE ?",
                    [$like]
                )
                ->orWhereRaw(
                    "CONCAT_WS(' ', persons.first_name, NULLIF(persons.last_name, '')) LIKE ?",
                    [$like]
                )
                // 3. Work Email & Personal Email (person_contact_details)
                ->orWhereExists(static function (Builder $pcd) use ($like, $emailTypeIds): void {
                    $pcd->select(DB::raw(1))
                        ->from('person_contact_details')
                        ->whereColumn('person_contact_details.person_id', 'persons.id')
                        ->where('person_contact_details.value', 'like', $like);
                    if ($emailTypeIds !== []) {
                        $pcd->whereIn('person_contact_details.contact_type_id', $emailTypeIds);
                    }
                })
                // 4. Linked Login Email (users.email)
                ->orWhereExists(static function (Builder $usr) use ($like): void {
                    $usr->select(DB::raw(1))
                        ->from('users')
                        ->whereColumn('users.person_id', 'persons.id')
                        ->whereNull('users.deleted_at')
                        ->where('users.email', 'like', $like);
                })
                // 5. Existing directory fields (Company, Entity, Department, Job Title)
                ->orWhere('companies.name', 'like', $like)
                ->orWhere('legal_entities.legal_name', 'like', $like)
                ->orWhere('legal_entities.code', 'like', $like)
                ->orWhere('departments.name', 'like', $like)
                ->orWhere('job_positions.title', 'like', $like);

            // 6. Multi-word smart match (e.g. "Abdulla Chowdhury" -> "Abdulla Al Nahian Chowdhury")
            if (count($tokens) >= 2 && count($tokens) <= 5) {
                $sub->orWhere(function (Builder $multi) use ($tokens, $emailTypeIds): void {
                    foreach ($tokens as $tok) {
                        $tokLike = '%' . $this->escapeLike($tok) . '%';
                        $multi->where(static function (Builder $tSub) use ($tokLike, $emailTypeIds): void {
                            $tSub->where('persons.first_name', 'like', $tokLike)
                                ->orWhere('persons.middle_name', 'like', $tokLike)
                                ->orWhere('persons.last_name', 'like', $tokLike)
                                ->orWhere('persons.preferred_name', 'like', $tokLike)
                                ->orWhere('employments.employee_number', 'like', $tokLike)
                                ->orWhereExists(static function (Builder $pcd) use ($tokLike, $emailTypeIds): void {
                                    $pcd->select(DB::raw(1))
                                        ->from('person_contact_details')
                                        ->whereColumn('person_contact_details.person_id', 'persons.id')
                                        ->where('person_contact_details.value', 'like', $tokLike);
                                    if ($emailTypeIds !== []) {
                                        $pcd->whereIn('person_contact_details.contact_type_id', $emailTypeIds);
                                    }
                                })
                                ->orWhereExists(static function (Builder $usr) use ($tokLike): void {
                                    $usr->select(DB::raw(1))
                                        ->from('users')
                                        ->whereColumn('users.person_id', 'persons.id')
                                        ->whereNull('users.deleted_at')
                                        ->where('users.email', 'like', $tokLike);
                                });
                        });
                    }
                });
            }
        });
    }

    /**
     * Non-duplicating correlated SQL expressions for work_email & personal_email.
     *
     * @return array<int, mixed>
     */
    public function emailSelectExpressions(): array
    {
        $workId = (int) (DB::table('contact_types')->where('code', 'work_email')->value('id') ?? 0);
        $personalId = (int) (DB::table('contact_types')->where('code', 'personal_email')->value('id') ?? 0);

        $workSql = $workId > 0
            ? "COALESCE((SELECT pcd.value FROM person_contact_details pcd WHERE pcd.person_id = persons.id AND pcd.contact_type_id = {$workId} ORDER BY pcd.is_primary DESC, pcd.id ASC LIMIT 1), (SELECT u.email FROM users u WHERE u.person_id = persons.id AND u.deleted_at IS NULL ORDER BY u.id ASC LIMIT 1)) as work_email"
            : "(SELECT u.email FROM users u WHERE u.person_id = persons.id AND u.deleted_at IS NULL ORDER BY u.id ASC LIMIT 1) as work_email";

        $personalSql = $personalId > 0
            ? "(SELECT pcd.value FROM person_contact_details pcd WHERE pcd.person_id = persons.id AND pcd.contact_type_id = {$personalId} ORDER BY pcd.is_primary DESC, pcd.id ASC LIMIT 1) as personal_email"
            : "NULL as personal_email";

        return [
            DB::raw($workSql),
            DB::raw($personalSql),
        ];
    }

    /**
     * Scoped instant suggestions for the live-search dropdown on /employees.
     *
     * @param  array{search?:string,role?:string,department_id?:string,legal_entity_id?:string,status?:string}  $filters
     * @return array{total:int,items:list<array<string,mixed>>}
     */
    public function suggest(User $user, array $filters, int $limit = 8): array
    {
        $search = trim((string) ($filters['search'] ?? ''));
        if ($search === '') {
            return ['total' => 0, 'items' => []];
        }

        $isManagerOnly = $this->scopeService->isManagerOnly($user);
        $managedIds = $isManagerOnly ? $this->scopeService->managedEmploymentIds($user) : [];
        $allowedEntityIds = $isManagerOnly ? null : $this->scopeService->allowedLegalEntityIds($user);

        $roleFilter = trim((string) ($filters['role'] ?? ''));
        $departmentId = trim((string) ($filters['department_id'] ?? ''));
        $entityId = trim((string) ($filters['legal_entity_id'] ?? ''));
        $statusCode = trim((string) ($filters['status'] ?? ''));

        $directReportsSub = DB::table('assignment_managers')
            ->whereNull('effective_to')
            ->select([
                'manager_employment_id',
                DB::raw('COUNT(DISTINCT employee_assignment_id) as direct_reports_count'),
            ])
            ->groupBy('manager_employment_id');

        $baseQuery = DB::table('employments')
            ->join('persons', 'persons.id', '=', 'employments.person_id')
            ->join('legal_entities', 'legal_entities.id', '=', 'employments.legal_entity_id')
            ->join('companies', 'companies.id', '=', 'legal_entities.company_id')
            ->join('employment_statuses', 'employment_statuses.id', '=', 'employments.employment_status_id')
            ->leftJoin('employee_assignments as ea', static function ($join): void {
                $join->on('ea.employment_id', '=', 'employments.id')
                    ->where('ea.is_primary', '=', true)
                    ->whereNull('ea.effective_to');
            })
            ->leftJoin('departments', 'departments.id', '=', 'ea.department_id')
            ->leftJoin('job_positions', 'job_positions.id', '=', 'ea.job_position_id')
            ->leftJoinSub($directReportsSub, 'dr', static function ($join): void {
                $join->on('dr.manager_employment_id', '=', 'employments.id');
            })
            ->whereNull('employments.deleted_at')
            ->whereNull('persons.deleted_at')
            ->when($isManagerOnly, fn (Builder $q) => $q->whereIn('employments.id', $managedIds !== [] ? $managedIds : [0]))
            ->when(! $isManagerOnly && $allowedEntityIds !== null, fn (Builder $q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds !== [] ? $allowedEntityIds : [0]))
            ->when($roleFilter === 'manager', static fn (Builder $q) => $q->whereRaw('COALESCE(dr.direct_reports_count, 0) > 0'))
            ->when($roleFilter === 'employee', static fn (Builder $q) => $q->whereRaw('COALESCE(dr.direct_reports_count, 0) = 0'))
            ->when($departmentId !== '' && ctype_digit($departmentId), static fn (Builder $q) => $q->where('ea.department_id', '=', (int) $departmentId))
            ->when($entityId !== '' && ctype_digit($entityId), static fn (Builder $q) => $q->where('employments.legal_entity_id', '=', (int) $entityId))
            ->when($statusCode !== '', static fn (Builder $q) => $q->where('employment_statuses.code', '=', $statusCode));

        $this->applySearch($baseQuery, $search);

        $total = (clone $baseQuery)->count('employments.id');

        $rows = $baseQuery
            ->select(array_merge([
                'employments.id',
                'employments.uuid',
                'employments.employee_number',
                'persons.first_name',
                'persons.middle_name',
                'persons.last_name',
                'persons.preferred_name',
                DB::raw('CASE WHEN persons.profile_photo_path IS NOT NULL AND persons.profile_photo_path != "" THEN 1 ELSE 0 END as has_photo'),
                'legal_entities.code as legal_entity_code',
                'departments.name as department_name',
                'job_positions.title as position_title',
                'employment_statuses.code as status_code',
                'employment_statuses.name as status_name',
            ], $this->emailSelectExpressions()))
            ->orderByRaw('CASE WHEN employments.employee_number = ? THEN 0 ELSE 1 END', [$search])
            ->orderBy('persons.first_name')
            ->orderBy('persons.last_name')
            ->limit(max(1, min(15, $limit)))
            ->get();

        $items = $rows->map(static function ($r): array {
            $fullName = trim(implode(' ', array_filter([
                $r->first_name,
                $r->middle_name,
                $r->last_name,
            ])));

            return [
                'id' => (int) $r->id,
                'uuid' => (string) $r->uuid,
                'employee_number' => (string) $r->employee_number,
                'full_name' => $fullName,
                'first_name' => (string) $r->first_name,
                'last_name' => $r->last_name !== null ? (string) $r->last_name : null,
                'preferred_name' => $r->preferred_name !== null ? (string) $r->preferred_name : null,
                'has_photo' => (bool) $r->has_photo,
                'work_email' => $r->work_email !== null ? (string) $r->work_email : null,
                'personal_email' => $r->personal_email !== null ? (string) $r->personal_email : null,
                'legal_entity_code' => (string) $r->legal_entity_code,
                'department_name' => $r->department_name !== null ? (string) $r->department_name : null,
                'position_title' => $r->position_title !== null ? (string) $r->position_title : null,
                'status_code' => (string) $r->status_code,
                'status_name' => (string) $r->status_name,
            ];
        })->all();

        return [
            'total' => $total,
            'items' => $items,
        ];
    }

    /**
     * @return list<int>
     */
    private function emailContactTypeIds(): array
    {
        return DB::table('contact_types')
            ->whereIn('code', ['work_email', 'personal_email'])
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
