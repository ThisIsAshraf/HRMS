<?php

declare(strict_types=1);

namespace App\Http\Controllers\Organization;

use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Administration\Services\SystemSettingsService;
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
        private readonly SystemSettingsService $settingsService,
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
            ->paginate($this->settingsService->perPage(), ['*'], 'branches_page')
            ->withQueryString();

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
            ->paginate($this->settingsService->perPage(), ['*'], 'departments_page')
            ->withQueryString();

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

        $projects = DB::table('projects')
            ->join('legal_entities', 'legal_entities.id', '=', 'projects.legal_entity_id')
            ->leftJoin('cost_centres', 'cost_centres.id', '=', 'projects.cost_centre_id')
            ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('projects.legal_entity_id', $allowedEntityIds))
            ->select([
                'projects.id',
                'projects.uuid',
                'projects.legal_entity_id',
                'projects.code',
                'projects.name',
                'projects.status',
                'legal_entities.code as legal_entity_code',
                'cost_centres.code as cost_centre_code',
            ])
            ->orderByDesc('projects.id')
            ->get();

        $projectAssignments = DB::table('employee_project_assignments')
            ->join('projects', 'projects.id', '=', 'employee_project_assignments.project_id')
            ->join('employments', 'employments.id', '=', 'employee_project_assignments.employment_id')
            ->join('persons', 'persons.id', '=', 'employments.person_id')
            ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('projects.legal_entity_id', $allowedEntityIds))
            ->select([
                'employee_project_assignments.id',
                'employee_project_assignments.role_name',
                'employee_project_assignments.allocation_percentage',
                'employee_project_assignments.effective_from',
                'projects.code as project_code',
                'projects.name as project_name',
                'employments.employee_number',
                'persons.first_name',
                'persons.last_name',
            ])
            ->orderByDesc('employee_project_assignments.id')
            ->get();

        $employments = DB::table('employments')
            ->join('persons', 'persons.id', '=', 'employments.person_id')
            ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
            ->whereNull('employments.deleted_at')
            ->select(['employments.id', 'employments.employee_number', 'persons.first_name', 'persons.last_name'])
            ->get();

        $jobGrades = DB::table('job_grades')
            ->orderBy('rank_order')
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
                'job_positions.headcount_limit as budgeted_headcount',
                'legal_entities.code as legal_entity_code',
                'departments.name as department_name',
                'job_grades.code as grade_code',
            ])
            ->orderBy('job_positions.id')
            ->paginate($this->settingsService->perPage(), ['*'], 'positions_page')
            ->withQueryString();

        return Inertia::render('Organization/Index', [
            'countries' => DB::table('countries')->select(['id', 'iso2', 'name'])->orderBy('name')->get(),
            'currencies' => DB::table('currencies')->select(['id', 'code', 'name'])->orderBy('code')->get(),
            'legalEntities' => $legalEntities,
            'branches' => $branches,
            'departments' => $departments,
            'teams' => $teams,
            'costCentres' => $costCentres,
            'projects' => $projects,
            'projectAssignments' => $projectAssignments,
            'employments' => $employments,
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
            'timezone' => $validated['timezone'] ?? ($entity->timezone ?? 'UTC'),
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

    public function storeProject(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validate([
            'legal_entity_id' => ['required', 'integer', 'exists:legal_entities,id'],
            'cost_centre_id' => ['nullable', 'integer', 'exists:cost_centres,id'],
            'code' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:150'],
            'start_date' => ['nullable', 'date'],
        ]);

        $entityId = (int) $validated['legal_entity_id'];
        $this->scopeService->authorizePermission($user, 'org.manage', $entityId);

        DB::table('projects')->insert([
            'uuid' => (string) Str::uuid(),
            'legal_entity_id' => $entityId,
            'cost_centre_id' => $validated['cost_centre_id'] ?? null,
            'code' => $validated['code'],
            'name' => $validated['name'],
            'start_date' => $validated['start_date'] ?? now('UTC')->toDateString(),
            'status' => 'active',
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', 'Project created successfully.');
    }

    public function assignProject(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validate([
            'project_id' => ['required', 'integer', 'exists:projects,id'],
            'employment_id' => ['required', 'integer', 'exists:employments,id'],
            'role_name' => ['required', 'string', 'max:100'],
            'allocation_percentage' => ['required', 'integer', 'min:5', 'max:100'],
            'effective_from' => ['required', 'date'],
        ]);

        $project = DB::table('projects')->where('id', (int) $validated['project_id'])->first();
        abort_if($project === null, 404);
        $this->scopeService->authorizePermission($user, 'org.manage', (int) $project->legal_entity_id);

        DB::table('employee_project_assignments')->insert([
            'project_id' => (int) $validated['project_id'],
            'employment_id' => (int) $validated['employment_id'],
            'role_name' => $validated['role_name'],
            'allocation_percentage' => (int) $validated['allocation_percentage'],
            'effective_from' => $validated['effective_from'],
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', 'Employee assigned to project.');
    }

    public function storeJobGrade(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'org.manage');

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:120'],
            'rank_order' => ['required', 'integer', 'min:1', 'max:50'],
        ]);

        $orgGroupId = (int) DB::table('organization_groups')->value('id');

        DB::table('job_grades')->updateOrInsert(
            ['organization_group_id' => $orgGroupId, 'code' => $validated['code']],
            [
                'uuid' => (string) Str::uuid(),
                'name' => $validated['name'],
                'rank_order' => (int) $validated['rank_order'],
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
            'headcount_limit' => (int) ($validated['budgeted_headcount'] ?? 1),
            'status' => 'active',
        ]);

        return redirect()->back()->with('success', 'Job Position created successfully.');
    }

    public function updateBranch(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $branch = Branch::findOrFail($id);
        $this->scopeService->authorizePermission($user, 'org.manage', $branch->legal_entity_id);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:150'],
        ]);
        $branch->update($validated);

        return redirect()->back()->with('success', 'Branch updated.');
    }

    public function destroyBranch(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $branch = Branch::findOrFail($id);
        $this->scopeService->authorizePermission($user, 'org.manage', $branch->legal_entity_id);
        $branch->delete();

        return redirect()->back()->with('success', 'Branch deleted.');
    }

    public function updateDepartment(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $dept = Department::findOrFail($id);
        $this->scopeService->authorizePermission($user, 'org.manage', $dept->legal_entity_id);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:150'],
        ]);
        $dept->update($validated);

        return redirect()->back()->with('success', 'Department updated.');
    }

    public function destroyDepartment(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $dept = Department::findOrFail($id);
        $this->scopeService->authorizePermission($user, 'org.manage', $dept->legal_entity_id);
        $dept->delete();

        return redirect()->back()->with('success', 'Department deleted.');
    }

    public function destroyTeam(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $team = Team::findOrFail($id);
        $dept = Department::findOrFail($team->department_id);
        $this->scopeService->authorizePermission($user, 'org.manage', $dept->legal_entity_id);
        $team->delete();

        return redirect()->back()->with('success', 'Team deleted.');
    }

    public function destroyCostCentre(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $cc = CostCentre::findOrFail($id);
        $this->scopeService->authorizePermission($user, 'org.manage', $cc->legal_entity_id);
        $cc->delete();

        return redirect()->back()->with('success', 'Cost Centre deleted.');
    }

    public function destroyProject(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $proj = DB::table('projects')->where('id', $id)->first();
        abort_if($proj === null, 404);
        $this->scopeService->authorizePermission($user, 'org.manage', (int) $proj->legal_entity_id);
        DB::table('projects')->where('id', $id)->delete();

        return redirect()->back()->with('success', 'Project deleted.');
    }

    public function updateJobPosition(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $pos = JobPosition::findOrFail($id);
        $this->scopeService->authorizePermission($user, 'org.manage', $pos->legal_entity_id);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50'],
            'title' => ['required', 'string', 'max:150'],
        ]);
        $pos->update($validated);

        return redirect()->back()->with('success', 'Job Position updated.');
    }

    public function destroyJobPosition(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $pos = JobPosition::findOrFail($id);
        $this->scopeService->authorizePermission($user, 'org.manage', $pos->legal_entity_id);
        $pos->delete();

        return redirect()->back()->with('success', 'Job Position deleted.');
    }

    public function storeLegalEntity(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'org.manage');

        $validated = $request->validate([
            'country_id' => ['required', 'integer', 'exists:countries,id'],
            'base_currency_id' => ['required', 'integer', 'exists:currencies,id'],
            'code' => ['required', 'string', 'max:50'],
            'legal_name' => ['required', 'string', 'max:255'],
            'timezone' => ['required', 'string', 'max:100'],
            'registration_number' => ['nullable', 'string', 'max:100'],
        ]);

        $companyId = (int) DB::table('companies')->value('id');

        DB::table('legal_entities')->insert([
            'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'company_id' => $companyId,
            'country_id' => (int) $validated['country_id'],
            'base_currency_id' => (int) $validated['base_currency_id'],
            'code' => strtoupper($validated['code']),
            'legal_name' => $validated['legal_name'],
            'timezone' => $validated['timezone'],
            'registration_number' => $validated['registration_number'] ?? null,
            'status' => 'active',
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', 'Legal entity / subsidiary created.');
    }

    public function updateLegalEntity(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'org.manage', $id);

        $validated = $request->validate([
            'legal_name' => ['required', 'string', 'max:255'],
            'timezone' => ['required', 'string', 'max:100'],
        ]);

        DB::table('legal_entities')->where('id', $id)->update([
            'legal_name' => $validated['legal_name'],
            'timezone' => $validated['timezone'],
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', 'Legal entity updated.');
    }
}