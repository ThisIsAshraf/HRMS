<?php

declare(strict_types=1);

namespace App\Http\Controllers\Organization;

use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Identity\Models\User;
use App\Domains\Organization\Models\Branch;
use App\Domains\Organization\Models\CostCentre;
use App\Domains\Organization\Models\Department;
use App\Domains\Organization\Models\JobPosition;
use App\Domains\Organization\Models\Team;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class OrganizationController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'org.view');

        $allowedEntityIds = $this->scopeService->allowedLegalEntityIds($user);

        $legalEntities = DB::table('legal_entities')
            ->join('countries', 'countries.id', '=', 'legal_entities.country_id')
            ->join('currencies', 'currencies.id', '=', 'legal_entities.base_currency_id')
            ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('legal_entities.id', $allowedEntityIds))
            ->select([
                'legal_entities.id',
                'legal_entities.uuid',
                'legal_entities.code',
                'legal_entities.legal_name',
                'legal_entities.timezone',
                'countries.name as country_name',
                'currencies.code as currency_code',
            ])
            ->orderBy('legal_entities.id')
            ->get();

        $branches = DB::table('branches')
            ->join('legal_entities', 'legal_entities.id', '=', 'branches.legal_entity_id')
            ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('branches.legal_entity_id', $allowedEntityIds))
            ->whereNull('branches.deleted_at')
            ->select([
                'branches.id',
                'branches.uuid',
                'branches.legal_entity_id',
                'branches.code',
                'branches.name',
                'branches.timezone',
                'branches.is_head_office',
                'legal_entities.code as legal_entity_code',
            ])
            ->orderBy('branches.id')
            ->get();

        $departments = DB::table('departments')
            ->join('legal_entities', 'legal_entities.id', '=', 'departments.legal_entity_id')
            ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('departments.legal_entity_id', $allowedEntityIds))
            ->whereNull('departments.deleted_at')
            ->select([
                'departments.id',
                'departments.uuid',
                'departments.legal_entity_id',
                'departments.branch_id',
                'departments.code',
                'departments.name',
                'legal_entities.code as legal_entity_code',
            ])
            ->orderBy('departments.id')
            ->get();

        $teams = DB::table('teams')
            ->join('departments', 'departments.id', '=', 'teams.department_id')
            ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('departments.legal_entity_id', $allowedEntityIds))
            ->whereNull('teams.deleted_at')
            ->select([
                'teams.id',
                'teams.department_id',
                'teams.code',
                'teams.name',
                'departments.name as department_name',
            ])
            ->orderBy('teams.id')
            ->get();

        $costCentres = DB::table('cost_centres')
            ->join('legal_entities', 'legal_entities.id', '=', 'cost_centres.legal_entity_id')
            ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('cost_centres.legal_entity_id', $allowedEntityIds))
            ->select([
                'cost_centres.id',
                'cost_centres.legal_entity_id',
                'cost_centres.code',
                'cost_centres.name',
                'legal_entities.code as legal_entity_code',
            ])
            ->orderBy('cost_centres.id')
            ->get();

        $jobGrades = DB::table('job_grades')
            ->orderBy('level_order')
            ->get();

        $positions = DB::table('job_positions')
            ->join('legal_entities', 'legal_entities.id', '=', 'job_positions.legal_entity_id')
            ->leftJoin('departments', 'departments.id', '=', 'job_positions.department_id')
            ->leftJoin('job_grades', 'job_grades.id', '=', 'job_positions.job_grade_id')
            ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('job_positions.legal_entity_id', $allowedEntityIds))
            ->whereNull('job_positions.deleted_at')
            ->select([
                'job_positions.id',
                'job_positions.uuid',
                'job_positions.legal_entity_id',
                'job_positions.department_id',
                'job_positions.code',
                'job_positions.title',
                'job_positions.budgeted_headcount',
                'legal_entities.code as legal_entity_code',
                'departments.name as department_name',
                'job_grades.code as grade_code',
            ])
            ->orderBy('job_positions.id')
            ->get();

        return Inertia::render('Organization/Index', [
            'legalEntities' => $legalEntities,
            'branches' => $branches,
            'departments' => $departments,
            'teams' => $teams,
            'costCentres' => $costCentres,
            'jobGrades' => $jobGrades,
            'positions' => $positions,
        ]);
    }

    public function storeBranch(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validate([
            'legal_entity_id' => ['required', 'integer', 'exists:legal_entities,id'],
            'code' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:150'],
            'timezone' => ['nullable', 'string', 'max:64'],
            'is_head_office' => ['boolean'],
        ]);

        $entityId = (int) $validated['legal_entity_id'];
        $this->scopeService->authorizePermission($user, 'org.manage', $entityId);

        $entity = DB::table('legal_entities')->where('id', $entityId)->first();

        Branch::create([
            'legal_entity_id' => $entityId,
            'country_id' => $entity?->country_id,
            'code' => $validated['code'],
            'name' => $validated['name'],
            'timezone' => $validated['timezone'] ?? ($entity?->timezone ?? 'UTC'),
            'is_head_office' => (bool) ($validated['is_head_office'] ?? false),
            'status' => 'active',
        ]);

        return redirect()->back()->with('success', 'Branch created successfully.');
    }

    public function storeDepartment(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validate([
            'legal_entity_id' => ['required', 'integer', 'exists:legal_entities,id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'code' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:150'],
        ]);

        $entityId = (int) $validated['legal_entity_id'];
        $this->scopeService->authorizePermission($user, 'org.manage', $entityId);

        Department::create([
            'legal_entity_id' => $entityId,
            'branch_id' => $validated['branch_id'] ?? null,
            'code' => $validated['code'],
            'name' => $validated['name'],
            'status' => 'active',
        ]);

        return redirect()->back()->with('success', 'Department created successfully.');
    }

    public function storeTeam(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validate([
            'department_id' => ['required', 'integer', 'exists:departments,id'],
            'code' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:150'],
        ]);

        $dept = Department::findOrFail((int) $validated['department_id']);
        $this->scopeService->authorizePermission($user, 'org.manage', $dept->legal_entity_id);

        Team::create([
            'department_id' => $dept->id,
            'code' => $validated['code'],
            'name' => $validated['name'],
            'status' => 'active',
        ]);

        return redirect()->back()->with('success', 'Team created successfully.');
    }

    public function storeCostCentre(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validate([
            'legal_entity_id' => ['required', 'integer', 'exists:legal_entities,id'],
            'code' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:150'],
        ]);

        $entityId = (int) $validated['legal_entity_id'];
        $this->scopeService->authorizePermission($user, 'org.manage', $entityId);

        CostCentre::create([
            'legal_entity_id' => $entityId,
            'code' => $validated['code'],
            'name' => $validated['name'],
            'status' => 'active',
        ]);

        return redirect()->back()->with('success', 'Cost Centre created successfully.');
    }

    public function storeJobGrade(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'org.manage');

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:120'],
            'level_order' => ['required', 'integer', 'min:1', 'max:50'],
        ]);

        $orgGroupId = (int) DB::table('organization_groups')->value('id');

        DB::table('job_grades')->updateOrInsert(
            ['organization_group_id' => $orgGroupId, 'code' => $validated['code']],
            [
                'uuid' => (string) Str::uuid(),
                'name' => $validated['name'],
                'level_order' => (int) $validated['level_order'],
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]
        );

        return redirect()->back()->with('success', 'Job Grade saved.');
    }

    public function storeJobPosition(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validate([
            'legal_entity_id' => ['required', 'integer', 'exists:legal_entities,id'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'job_grade_id' => ['nullable', 'integer', 'exists:job_grades,id'],
            'code' => ['required', 'string', 'max:50'],
            'title' => ['required', 'string', 'max:150'],
            'budgeted_headcount' => ['nullable', 'integer', 'min:1'],
        ]);

        $entityId = (int) $validated['legal_entity_id'];
        $this->scopeService->authorizePermission($user, 'org.manage', $entityId);

        JobPosition::create([
            'legal_entity_id' => $entityId,
            'department_id' => $validated['department_id'] ?? null,
            'job_grade_id' => $validated['job_grade_id'] ?? null,
            'code' => $validated['code'],
            'title' => $validated['title'],
            'budgeted_headcount' => (int) ($validated['budgeted_headcount'] ?? 1),
            'is_active' => true,
        ]);

        return redirect()->back()->with('success', 'Job Position created successfully.');
    }
}
