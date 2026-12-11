<?php

declare(strict_types=1);

namespace App\Http\Controllers\Organization;

use App\Domains\Administration\Services\CodeSequenceService;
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
use Throwable;

class OrganizationController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
        private readonly SystemSettingsService $settingsService,
        private readonly CodeSequenceService $sequenceService,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'org.view');

        $allowedEntityIds = $this->scopeService->allowedLegalEntityIds($user);
        $perPage = $this->settingsService->perPage();

        $allCompanies = DB::table('companies')
            ->whereNull('deleted_at')
            ->select(['id', 'code', 'name', 'company_type', 'parent_company_id'])
            ->orderByRaw("CASE WHEN company_type = 'parent' THEN 0 ELSE 1 END")
            ->orderBy('name')
            ->get();

        $companies = DB::table('companies as c')
            ->leftJoin('companies as pc', 'pc.id', '=', 'c.parent_company_id')
            ->whereNull('c.deleted_at')
            ->select([
                'c.id',
                'c.code',
                'c.name',
                'c.company_type',
                'c.parent_company_id',
                'pc.name as parent_company_name',
                DB::raw('(SELECT COUNT(*) FROM legal_entities WHERE legal_entities.company_id = c.id AND legal_entities.deleted_at IS NULL) as legal_entities_count'),
            ])
            ->orderByRaw("CASE WHEN c.company_type = 'parent' THEN 0 ELSE 1 END")
            ->orderBy('c.id')
            ->paginate($perPage, ['*'], 'companies_page')
            ->withQueryString();

        $allLegalEntities = DB::table('legal_entities')
            ->join('companies', 'companies.id', '=', 'legal_entities.company_id')
            ->join('countries', 'countries.id', '=', 'legal_entities.country_id')
            ->join('currencies', 'currencies.id', '=', 'legal_entities.base_currency_id')
            ->when($allowedEntityIds !== null, fn($q) => $q->whereIn('legal_entities.id', $allowedEntityIds))
            ->select([
                'legal_entities.id',
                'legal_entities.uuid',
                'legal_entities.company_id',
                'legal_entities.code',
                'legal_entities.legal_name',
                'legal_entities.timezone',
                'legal_entities.registration_number',
                'companies.name as company_name',
                'companies.company_type',
                'countries.name as country_name',
                'currencies.code as currency_code',
            ])
            ->orderBy('companies.id')
            ->orderBy('legal_entities.id')
            ->get();

        $legalEntities = DB::table('legal_entities')
            ->join('companies', 'companies.id', '=', 'legal_entities.company_id')
            ->join('countries', 'countries.id', '=', 'legal_entities.country_id')
            ->join('currencies', 'currencies.id', '=', 'legal_entities.base_currency_id')
            ->when($allowedEntityIds !== null, fn($q) => $q->whereIn('legal_entities.id', $allowedEntityIds))
            ->select([
                'legal_entities.id',
                'legal_entities.uuid',
                'legal_entities.company_id',
                'legal_entities.code',
                'legal_entities.legal_name',
                'legal_entities.timezone',
                'legal_entities.registration_number',
                'companies.name as company_name',
                'companies.company_type',
                'countries.name as country_name',
                'currencies.code as currency_code',
            ])
            ->orderBy('companies.id')
            ->orderBy('legal_entities.id')
            ->paginate($perPage, ['*'], 'entities_page')
            ->withQueryString();

        $branches = DB::table('branches')
            ->join('legal_entities', 'legal_entities.id', '=', 'branches.legal_entity_id')
            ->join('companies', 'companies.id', '=', 'legal_entities.company_id')
            ->when($allowedEntityIds !== null, fn($q) => $q->whereIn('branches.legal_entity_id', $allowedEntityIds))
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
                'companies.name as company_name',
            ])
            ->orderBy('branches.id')
            ->paginate($perPage, ['*'], 'branches_page')
            ->withQueryString();

        $allDepartments = DB::table('departments')
            ->join('legal_entities', 'legal_entities.id', '=', 'departments.legal_entity_id')
            ->join('companies', 'companies.id', '=', 'legal_entities.company_id')
            ->when($allowedEntityIds !== null, static function ($q) use ($allowedEntityIds): void {
                $q->where(static function ($sub) use ($allowedEntityIds): void {
                    $sub->whereIn('departments.legal_entity_id', $allowedEntityIds)
                        ->orWhere('companies.company_type', '=', 'parent');
                });
            })
            ->whereNull('departments.deleted_at')
            ->select([
                'departments.id',
                'departments.legal_entity_id',
                'departments.code',
                'departments.name',
                'legal_entities.code as legal_entity_code',
                'companies.name as company_name',
                'companies.company_type',
            ])
            ->orderByRaw("CASE WHEN companies.company_type = 'parent' THEN 0 ELSE 1 END")
            ->orderBy('companies.name')
            ->orderBy('departments.name')
            ->get();

        $departments = DB::table('departments')
            ->join('legal_entities', 'legal_entities.id', '=', 'departments.legal_entity_id')
            ->join('companies', 'companies.id', '=', 'legal_entities.company_id')
            ->when($allowedEntityIds !== null, fn($q) => $q->whereIn('departments.legal_entity_id', $allowedEntityIds))
            ->whereNull('departments.deleted_at')
            ->select([
                'departments.id',
                'departments.uuid',
                'departments.legal_entity_id',
                'departments.branch_id',
                'departments.code',
                'departments.name',
                'legal_entities.code as legal_entity_code',
                'companies.name as company_name',
            ])
            ->orderBy('companies.id')
            ->orderBy('departments.id')
            ->paginate($perPage, ['*'], 'departments_page')
            ->withQueryString();

        $teams = DB::table('teams')
            ->join('departments', 'departments.id', '=', 'teams.department_id')
            ->join('legal_entities', 'legal_entities.id', '=', 'departments.legal_entity_id')
            ->join('companies', 'companies.id', '=', 'legal_entities.company_id')
            ->when($allowedEntityIds !== null, fn($q) => $q->whereIn('departments.legal_entity_id', $allowedEntityIds))
            ->whereNull('teams.deleted_at')
            ->select([
                'teams.id',
                'teams.department_id',
                'teams.code',
                'teams.name',
                'departments.name as department_name',
                'legal_entities.code as legal_entity_code',
                'companies.name as company_name',
            ])
            ->orderBy('teams.id')
            ->paginate($perPage, ['*'], 'teams_page')
            ->withQueryString();

        $allCostCentres = DB::table('cost_centres')
            ->join('legal_entities', 'legal_entities.id', '=', 'cost_centres.legal_entity_id')
            ->when($allowedEntityIds !== null, fn($q) => $q->whereIn('cost_centres.legal_entity_id', $allowedEntityIds))
            ->select(['cost_centres.id', 'cost_centres.legal_entity_id', 'cost_centres.code', 'cost_centres.name'])
            ->orderBy('cost_centres.code')
            ->get();

        $costCentres = DB::table('cost_centres')
            ->join('legal_entities', 'legal_entities.id', '=', 'cost_centres.legal_entity_id')
            ->when($allowedEntityIds !== null, fn($q) => $q->whereIn('cost_centres.legal_entity_id', $allowedEntityIds))
            ->select([
                'cost_centres.id',
                'cost_centres.legal_entity_id',
                'cost_centres.code',
                'cost_centres.name',
                'legal_entities.code as legal_entity_code',
            ])
            ->orderBy('cost_centres.id')
            ->paginate($perPage, ['*'], 'cost_centres_page')
            ->withQueryString();

        $projects = DB::table('projects')
            ->join('legal_entities', 'legal_entities.id', '=', 'projects.legal_entity_id')
            ->leftJoin('cost_centres', 'cost_centres.id', '=', 'projects.cost_centre_id')
            ->when($allowedEntityIds !== null, fn($q) => $q->whereIn('projects.legal_entity_id', $allowedEntityIds))
            ->select([
                'projects.id',
                'projects.uuid',
                'projects.legal_entity_id',
                'projects.cost_centre_id',
                'projects.code',
                'projects.name',
                'projects.status',
                'legal_entities.code as legal_entity_code',
                'cost_centres.code as cost_centre_code',
            ])
            ->orderByDesc('projects.id')
            ->paginate($perPage, ['*'], 'projects_page')
            ->withQueryString();

        $projectAssignments = DB::table('employee_project_assignments')
            ->join('projects', 'projects.id', '=', 'employee_project_assignments.project_id')
            ->join('employments', 'employments.id', '=', 'employee_project_assignments.employment_id')
            ->join('persons', 'persons.id', '=', 'employments.person_id')
            ->when($allowedEntityIds !== null, fn($q) => $q->whereIn('projects.legal_entity_id', $allowedEntityIds))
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
            ->paginate($perPage, ['*'], 'allocations_page')
            ->withQueryString();

        $employments = DB::table('employments')
            ->join('persons', 'persons.id', '=', 'employments.person_id')
            ->when($allowedEntityIds !== null, fn($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
            ->whereNull('employments.deleted_at')
            ->select(['employments.id', 'employments.employee_number', 'persons.first_name', 'persons.last_name'])
            ->get();

        $jobGrades = DB::table('job_grades')
            ->orderBy('rank_order')
            ->get();

        $positions = DB::table('job_positions')
            ->join('legal_entities', 'legal_entities.id', '=', 'job_positions.legal_entity_id')
            ->join('companies', 'companies.id', '=', 'legal_entities.company_id')
            ->leftJoin('departments', 'departments.id', '=', 'job_positions.department_id')
            ->leftJoin('job_grades', 'job_grades.id', '=', 'job_positions.job_grade_id')
            ->when($allowedEntityIds !== null, fn($q) => $q->whereIn('job_positions.legal_entity_id', $allowedEntityIds))
            ->whereNull('job_positions.deleted_at')
            ->select([
                'job_positions.id',
                'job_positions.uuid',
                'job_positions.legal_entity_id',
                'job_positions.department_id',
                'job_positions.job_grade_id',
                'job_positions.code',
                'job_positions.title',
                'job_positions.headcount_limit as budgeted_headcount',
                'legal_entities.code as legal_entity_code',
                'companies.name as company_name',
                'departments.name as department_name',
                'job_grades.code as grade_code',
            ])
            ->orderBy('job_positions.id')
            ->paginate($perPage, ['*'], 'positions_page')
            ->withQueryString();

        return Inertia::render('Organization/Index', [
            'allCompanies' => $allCompanies,
            'companies' => $companies,
            'countries' => DB::table('countries')->select(['id', 'iso2', 'name', 'default_currency_id', 'default_timezone'])->orderBy('name')->get(),
            'currencies' => DB::table('currencies')->select(['id', 'code', 'name', 'symbol'])->orderBy('code')->get(),
            'paginatedCountries' => DB::table('countries')
                ->leftJoin('currencies', 'currencies.id', '=', 'countries.default_currency_id')
                ->select([
                    'countries.id',
                    'countries.iso2',
                    'countries.iso3',
                    'countries.name',
                    'countries.phone_code',
                    'countries.default_currency_id',
                    'countries.default_timezone',
                    'currencies.code as currency_code',
                ])
                ->orderBy('countries.name')
                ->paginate($perPage, ['*'], 'countries_page')
                ->withQueryString(),
            'paginatedCurrencies' => DB::table('currencies')
                ->select(['id', 'code', 'name', 'symbol', 'decimal_places'])
                ->orderBy('code')
                ->paginate($perPage, ['*'], 'currencies_page')
                ->withQueryString(),
            'allLegalEntities' => $allLegalEntities,
            'allDepartments' => $allDepartments,
            'allCostCentres' => $allCostCentres,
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

    public function storeLegalEntity(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'org.manage');

        $validated = $request->validate([
            'company_id' => ['nullable', 'integer', 'exists:companies,id'],
            'country_id' => ['required', 'integer', 'exists:countries,id'],
            'base_currency_id' => ['required', 'integer', 'exists:currencies,id'],
            'code' => ['nullable', 'string', 'max:50'],
            'legal_name' => ['required', 'string', 'max:255'],
            'timezone' => ['required', 'string', 'max:100'],
            'registration_number' => ['nullable', 'string', 'max:100'],
        ]);

        $companyId = (int) ($validated['company_id'] ?? 0);
        if ($companyId === 0) {
            $companyId = (int) DB::table('companies')->value('id');
        }
        if ($companyId === 0) {
            $groupId = (int) DB::table('organization_groups')->value('id');
            if ($groupId === 0) {
                $groupId = DB::table('organization_groups')->insertGetId([
                    'uuid' => (string) Str::uuid(),
                    'code' => 'NOOR-GRP',
                    'name' => 'Noor Staffing Group',
                    'default_currency_id' => (int) $validated['base_currency_id'],
                    'status' => 'active',
                    'created_at' => now('UTC'),
                    'updated_at' => now('UTC'),
                ]);
            }
            $companyId = DB::table('companies')->insertGetId([
                'uuid' => (string) Str::uuid(),
                'organization_group_id' => $groupId,
                'code' => 'NSG-HQ',
                'name' => 'Noor Staffing Group HQ',
                'company_type' => 'parent',
                'status' => 'active',
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]);
        }

        $countryIso2 = (string) (DB::table('countries')->where('id', (int) $validated['country_id'])->value('iso2') ?? 'XX');
        $code = strtoupper(trim((string) ($validated['code'] ?? '')));
        if ($code === '') {
            $code = $this->sequenceService->generateOrgUnitCode('legal_entities', 'LE-' . $countryIso2);
        }

        DB::table('legal_entities')->insert([
            'uuid' => (string) Str::uuid(),
            'company_id' => $companyId,
            'country_id' => (int) $validated['country_id'],
            'base_currency_id' => (int) $validated['base_currency_id'],
            'code' => $code,
            'legal_name' => trim($validated['legal_name']),
            'timezone' => trim($validated['timezone']),
            'registration_number' => $validated['registration_number'] ?? null,
            'status' => 'active',
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', "Legal entity ({$code}) created.");
    }

    public function updateLegalEntity(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'org.manage', $id);

        $validated = $request->validate([
            'company_id' => ['nullable', 'integer', 'exists:companies,id'],
            'code' => ['nullable', 'string', 'max:50'],
            'legal_name' => ['required', 'string', 'max:255'],
            'timezone' => ['required', 'string', 'max:100'],
            'registration_number' => ['nullable', 'string', 'max:100'],
        ]);

        $update = [
            'legal_name' => trim($validated['legal_name']),
            'timezone' => trim($validated['timezone']),
            'updated_at' => now('UTC'),
        ];
        if (! empty($validated['company_id'])) {
            $update['company_id'] = (int) $validated['company_id'];
        }
        if (! empty($validated['code'])) {
            $update['code'] = strtoupper(trim($validated['code']));
        }
        if (array_key_exists('registration_number', $validated)) {
            $update['registration_number'] = $validated['registration_number'];
        }

        DB::table('legal_entities')->where('id', $id)->update($update);

        return redirect()->back()->with('success', 'Legal entity updated.');
    }

    public function destroyLegalEntity(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'org.manage', $id);

        try {
            DB::table('legal_entities')->where('id', $id)->delete();

            return redirect()->back()->with('success', 'Legal entity deleted.');
        } catch (Throwable) {
            return redirect()->back()->with('error', 'Cannot delete legal entity while linked branches, departments, or employees exist.');
        }
    }

    public function storeBranch(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validate([
            'legal_entity_id' => ['required', 'integer', 'exists:legal_entities,id'],
            'code' => ['nullable', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:150'],
            'timezone' => ['nullable', 'string', 'max:64'],
            'is_head_office' => ['boolean'],
        ]);

        $entityId = (int) $validated['legal_entity_id'];
        $this->scopeService->authorizePermission($user, 'org.manage', $entityId);

        $entity = DB::table('legal_entities')->where('id', $entityId)->first();
        $code = strtoupper(trim((string) ($validated['code'] ?? '')));
        if ($code === '') {
            $code = $this->sequenceService->generateOrgUnitCode('branches', 'BR', $validated['name']);
        }

        Branch::create([
            'legal_entity_id' => $entityId,
            'country_id' => $entity?->country_id,
            'code' => $code,
            'name' => trim($validated['name']),
            'timezone' => trim((string) ($validated['timezone'] ?: ($entity->timezone ?? 'UTC'))),
            'is_head_office' => (bool) ($validated['is_head_office'] ?? false),
            'status' => 'active',
        ]);

        return redirect()->back()->with('success', "Branch ({$code}) created successfully.");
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
            'timezone' => ['nullable', 'string', 'max:64'],
        ]);

        $branch->update([
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'timezone' => trim((string) ($validated['timezone'] ?: $branch->timezone)),
        ]);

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

    public function storeDepartment(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validate([
            'legal_entity_id' => ['required', 'integer', 'exists:legal_entities,id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'code' => ['nullable', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:150'],
        ]);

        $entityId = (int) $validated['legal_entity_id'];
        $this->scopeService->authorizePermission($user, 'org.manage', $entityId);

        $code = strtoupper(trim((string) ($validated['code'] ?? '')));
        if ($code === '') {
            $code = $this->sequenceService->generateOrgUnitCode('departments', '', $validated['name']);
        }

        Department::create([
            'legal_entity_id' => $entityId,
            'branch_id' => $validated['branch_id'] ?? null,
            'code' => $code,
            'name' => trim($validated['name']),
            'status' => 'active',
        ]);

        return redirect()->back()->with('success', "Department ({$code}) created successfully.");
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
        $dept->update([
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
        ]);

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

    public function storeTeam(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validate([
            'department_id' => ['required', 'integer', 'exists:departments,id'],
            'code' => ['nullable', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:150'],
        ]);

        $dept = Department::findOrFail((int) $validated['department_id']);
        $this->scopeService->authorizePermission($user, 'org.manage', $dept->legal_entity_id);

        $code = strtoupper(trim((string) ($validated['code'] ?? '')));
        if ($code === '') {
            $code = $this->sequenceService->generateOrgUnitCode('teams', 'TM', $validated['name']);
        }

        Team::create([
            'department_id' => $dept->id,
            'code' => $code,
            'name' => trim($validated['name']),
            'status' => 'active',
        ]);

        return redirect()->back()->with('success', "Team ({$code}) created successfully.");
    }

    public function updateTeam(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $team = Team::findOrFail($id);
        $dept = Department::findOrFail($team->department_id);
        $this->scopeService->authorizePermission($user, 'org.manage', $dept->legal_entity_id);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:150'],
        ]);

        $team->update([
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
        ]);

        return redirect()->back()->with('success', 'Team updated.');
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

    public function storeCostCentre(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validate([
            'legal_entity_id' => ['required', 'integer', 'exists:legal_entities,id'],
            'code' => ['nullable', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:150'],
        ]);

        $entityId = (int) $validated['legal_entity_id'];
        $this->scopeService->authorizePermission($user, 'org.manage', $entityId);

        $code = strtoupper(trim((string) ($validated['code'] ?? '')));
        if ($code === '') {
            $code = $this->sequenceService->generateOrgUnitCode('cost_centres', 'CC', $validated['name']);
        }

        CostCentre::create([
            'legal_entity_id' => $entityId,
            'code' => $code,
            'name' => trim($validated['name']),
            'status' => 'active',
        ]);

        return redirect()->back()->with('success', "Cost Centre ({$code}) created successfully.");
    }

    public function updateCostCentre(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $cc = CostCentre::findOrFail($id);
        $this->scopeService->authorizePermission($user, 'org.manage', $cc->legal_entity_id);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:150'],
        ]);

        $cc->update([
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
        ]);

        return redirect()->back()->with('success', 'Cost Centre updated.');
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

    public function storeProject(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validate([
            'legal_entity_id' => ['required', 'integer', 'exists:legal_entities,id'],
            'cost_centre_id' => ['nullable', 'integer', 'exists:cost_centres,id'],
            'code' => ['nullable', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:150'],
            'start_date' => ['nullable', 'date'],
        ]);

        $entityId = (int) $validated['legal_entity_id'];
        $this->scopeService->authorizePermission($user, 'org.manage', $entityId);

        $code = strtoupper(trim((string) ($validated['code'] ?? '')));
        if ($code === '') {
            $code = $this->sequenceService->generateOrgUnitCode('projects', 'PRJ', $validated['name']);
        }

        DB::table('projects')->insert([
            'uuid' => (string) Str::uuid(),
            'legal_entity_id' => $entityId,
            'cost_centre_id' => $validated['cost_centre_id'] ?: null,
            'code' => $code,
            'name' => trim($validated['name']),
            'start_date' => $validated['start_date'] ?? now('UTC')->toDateString(),
            'status' => 'active',
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', "Project ({$code}) created successfully.");
    }

    public function updateProject(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $proj = DB::table('projects')->where('id', $id)->first();
        abort_if($proj === null, 404);
        $this->scopeService->authorizePermission($user, 'org.manage', (int) $proj->legal_entity_id);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:150'],
            'status' => ['nullable', 'in:active,completed,on_hold'],
        ]);

        DB::table('projects')->where('id', $id)->update([
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'status' => $validated['status'] ?? $proj->status,
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', 'Project updated.');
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
            'role_name' => trim($validated['role_name']),
            'allocation_percentage' => (int) $validated['allocation_percentage'],
            'effective_from' => $validated['effective_from'],
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', 'Employee assigned to project.');
    }

    public function destroyProjectAssignment(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'org.manage');

        DB::table('employee_project_assignments')->where('id', $id)->delete();

        return redirect()->back()->with('success', 'Project allocation removed.');
    }

    public function storeJobGrade(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'org.manage');

        $validated = $request->validate([
            'code' => ['nullable', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:120'],
            'rank_order' => ['required', 'integer', 'min:1', 'max:50'],
        ]);

        $orgGroupId = (int) DB::table('organization_groups')->value('id');
        if ($orgGroupId === 0) {
            $usdId = (int) (DB::table('currencies')->where('code', 'USD')->value('id') ?? DB::table('currencies')->value('id'));
            $orgGroupId = DB::table('organization_groups')->insertGetId([
                'uuid' => (string) Str::uuid(),
                'code' => 'NOOR-GRP',
                'name' => 'Noor Staffing Group',
                'default_currency_id' => $usdId,
                'status' => 'active',
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]);
        }

        $code = strtoupper(trim((string) ($validated['code'] ?? '')));
        if ($code === '') {
            $code = 'L' . (int) $validated['rank_order'];
        }

        DB::table('job_grades')->updateOrInsert(
            ['organization_group_id' => $orgGroupId, 'code' => $code],
            [
                'uuid' => (string) Str::uuid(),
                'name' => trim($validated['name']),
                'rank_order' => (int) $validated['rank_order'],
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]
        );

        return redirect()->back()->with('success', "Job Grade ({$code}) saved.");
    }

    public function updateJobGrade(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'org.manage');

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:120'],
            'rank_order' => ['required', 'integer', 'min:1', 'max:50'],
        ]);

        DB::table('job_grades')->where('id', $id)->update([
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'rank_order' => (int) $validated['rank_order'],
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', 'Job Grade updated.');
    }

    public function destroyJobGrade(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'org.manage');

        DB::table('job_grades')->where('id', $id)->delete();

        return redirect()->back()->with('success', 'Job Grade deleted.');
    }

    public function storeJobPosition(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validate([
            'legal_entity_id' => ['required', 'integer', 'exists:legal_entities,id'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'job_grade_id' => ['nullable', 'integer', 'exists:job_grades,id'],
            'code' => ['nullable', 'string', 'max:50'],
            'title' => ['required', 'string', 'max:150'],
            'budgeted_headcount' => ['nullable', 'integer', 'min:1'],
        ]);

        $entityId = (int) $validated['legal_entity_id'];
        $this->scopeService->authorizePermission($user, 'org.manage', $entityId);

        $code = strtoupper(trim((string) ($validated['code'] ?? '')));
        if ($code === '') {
            $code = $this->sequenceService->generateOrgUnitCode('job_positions', 'POS', $validated['title']);
        }

        JobPosition::create([
            'legal_entity_id' => $entityId,
            'department_id' => $validated['department_id'] ?: null,
            'job_grade_id' => $validated['job_grade_id'] ?: null,
            'code' => $code,
            'title' => trim($validated['title']),
            'headcount_limit' => (int) ($validated['budgeted_headcount'] ?? 1),
            'status' => 'active',
        ]);

        return redirect()->back()->with('success', "Job Position ({$code}) created successfully.");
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
            'budgeted_headcount' => ['nullable', 'integer', 'min:1'],
        ]);

        $pos->update([
            'code' => strtoupper(trim($validated['code'])),
            'title' => trim($validated['title']),
            'headcount_limit' => (int) ($validated['budgeted_headcount'] ?? $pos->headcount_limit),
        ]);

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
}
