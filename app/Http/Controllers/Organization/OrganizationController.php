<?php

declare(strict_types=1);

namespace App\Http\Controllers\Organization;

use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Identity\Models\User;
use App\Domains\Organization\Models\Branch;
use App\Domains\Organization\Models\CostCentre;
use App\Domains\Organization\Models\Department;
use App\Domains\Organization\Models\JobPosition;
use App\Domains\Organization\Models\LegalEntity;
use App\Domains\Organization\Models\Team;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
                'branches.*',
                'legal_entities.code as legal_entity_code',
                'legal_entities.legal_name as legal_entity_name',
            ])
            ->orderBy('branches.id')
            ->get();

        $departments = DB::table('departments')
            ->join('legal_entities', 'legal_entities.id', '=', 'departments.legal_entity_id')
            ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('departments.legal_entity_id', $allowedEntityIds))
            ->whereNull('departments.deleted_at')
            ->select([
                'departments.*',
                'legal_entities.code as legal_entity_code',
            ])
            ->orderBy('departments.id')
            ->get();

        $jobPositions = DB::table('job_positions')
            ->join('legal_entities', 'legal_entities.id', '=', 'job_positions.legal_entity_id')
            ->leftJoin('departments', 'departments.id', '=', 'job_positions.department_id')
            ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('job_positions.legal_entity_id', $allowedEntityIds))
            ->whereNull('job_positions.deleted_at')
            ->select([
                'job_positions.*',
                'legal_entities.code as legal_entity_code',
                'departments.name as department_name',
            ])
            ->orderBy('job_positions.id')
            ->get();

        return Inertia::render('Organization/Index', [
            'legalEntities' => $legalEntities,
            'branches' => $branches,
            'departments' => $departments,
            'jobPositions' => $jobPositions,
        ]);
    }

    public function storeBranch(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'legal_entity_id' => ['required', 'integer', 'exists:legal_entities,id'],
            'code' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:200'],
            'timezone' => ['nullable', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:1000'],
            'is_head_office' => ['boolean'],
        ]);

        $entity = LegalEntity::findOrFail((int) $validated['legal_entity_id']);
        $this->scopeService->authorizePermission($user, 'org.manage', $entity->id);

        Branch::create([
            'legal_entity_id' => $entity->id,
            'country_id' => $entity->country_id,
            'code' => $validated['code'],
            'name' => $validated['name'],
            'timezone' => $validated['timezone'] ?: $entity->timezone,
            'address' => $validated['address'] ?? null,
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
            'parent_department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'code' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:200'],
        ]);

        $this->scopeService->authorizePermission($user, 'org.manage', (int) $validated['legal_entity_id']);

        Department::create([
            'legal_entity_id' => (int) $validated['legal_entity_id'],
            'branch_id' => $validated['branch_id'] ?? null,
            'parent_department_id' => $validated['parent_department_id'] ?? null,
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
            'name' => ['required', 'string', 'max:200'],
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
            'name' => ['required', 'string', 'max:200'],
            'project_code' => ['nullable', 'string', 'max:50'],
        ]);

        $this->scopeService->authorizePermission($user, 'org.manage', (int) $validated['legal_entity_id']);

        CostCentre::create([
            'legal_entity_id' => (int) $validated['legal_entity_id'],
            'code' => $validated['code'],
            'name' => $validated['name'],
            'project_code' => $validated['project_code'] ?? null,
            'status' => 'active',
        ]);

        return redirect()->back()->with('success', 'Cost centre created successfully.');
    }

    public function storeJobPosition(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'legal_entity_id' => ['required', 'integer', 'exists:legal_entities,id'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'code' => ['required', 'string', 'max:50'],
            'title' => ['required', 'string', 'max:200'],
            'headcount_limit' => ['integer', 'min:1'],
            'description' => ['nullable', 'string'],
        ]);

        $this->scopeService->authorizePermission($user, 'org.manage', (int) $validated['legal_entity_id']);

        JobPosition::create([
            'legal_entity_id' => (int) $validated['legal_entity_id'],
            'department_id' => $validated['department_id'] ?? null,
            'code' => $validated['code'],
            'title' => $validated['title'],
            'headcount_limit' => (int) ($validated['headcount_limit'] ?? 1),
            'description' => $validated['description'] ?? null,
            'status' => 'active',
        ]);

        return redirect()->back()->with('success', 'Job position created successfully.');
    }
}
