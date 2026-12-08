<?php

declare(strict_types=1);

namespace App\Http\Controllers\EmployeeCore;

use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Administration\Services\SecurityAuditService;
use App\Domains\Banking\Models\EmployeeBankAccount;
use App\Domains\Documents\Models\DocumentVersion;
use App\Domains\Documents\Models\EmployeeDocument;
use App\Domains\EmployeeCore\Models\Employment;
use App\Domains\EmployeeCore\Services\EmployeeLifecycleService;
use App\Domains\Identity\Models\PersonIdentifier;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class EmployeeController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
        private readonly SecurityAuditService $securityAudit,
        private readonly EmployeeLifecycleService $lifecycleService,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'employee.view');

        $allowedEntityIds = $this->scopeService->allowedLegalEntityIds($user);
        $search = trim((string) $request->query('search', ''));

        $employments = DB::table('employments')
            ->join('persons', 'persons.id', '=', 'employments.person_id')
            ->join('legal_entities', 'legal_entities.id', '=', 'employments.legal_entity_id')
            ->join('countries', 'countries.id', '=', 'legal_entities.country_id')
            ->join('employment_statuses', 'employment_statuses.id', '=', 'employments.employment_status_id')
            ->join('employment_types', 'employment_types.id', '=', 'employments.employment_type_id')
            ->leftJoin('employee_assignments', function ($join): void {
                $join->on('employee_assignments.employment_id', '=', 'employments.id')
                    ->where('employee_assignments.is_primary', '=', true)
                    ->whereNull('employee_assignments.effective_to');
            })
            ->leftJoin('branches', 'branches.id', '=', 'employee_assignments.branch_id')
            ->leftJoin('departments', 'departments.id', '=', 'employee_assignments.department_id')
            ->leftJoin('job_positions', 'job_positions.id', '=', 'employee_assignments.job_position_id')
            ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($sub) use ($search): void {
                    $sub->where('employments.employee_number', 'like', "%{$search}%")
                        ->orWhere('persons.first_name', 'like', "%{$search}%")
                        ->orWhere('persons.last_name', 'like', "%{$search}%");
                });
            })
            ->whereNull('employments.deleted_at')
            ->select([
                'employments.id',
                'employments.uuid',
                'employments.employee_number',
                'employments.hire_date',
                'employments.work_timezone',
                'persons.id as person_id',
                'persons.uuid as person_uuid',
                'persons.first_name',
                'persons.last_name',
                'legal_entities.id as legal_entity_id',
                'legal_entities.code as legal_entity_code',
                'legal_entities.legal_name as legal_entity_name',
                'countries.name as country_name',
                'employment_statuses.code as status_code',
                'employment_statuses.name as status_name',
                'employment_types.name as employment_type_name',
                'branches.name as branch_name',
                'departments.name as department_name',
                'job_positions.title as position_title',
            ])
            ->orderByDesc('employments.id')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('Employees/Index', [
            'employments' => $employments,
            'filters' => ['search' => $search],
        ]);
    }

    public function create(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'employee.create');

        $allowedEntityIds = $this->scopeService->allowedLegalEntityIds($user);

        return Inertia::render('Employees/Create', [
            'legalEntities' => DB::table('legal_entities')
                ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('id', $allowedEntityIds))
                ->select(['id', 'code', 'legal_name', 'country_id', 'timezone'])
                ->get(),
            'branches' => DB::table('branches')
                ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('legal_entity_id', $allowedEntityIds))
                ->select(['id', 'legal_entity_id', 'code', 'name'])
                ->get(),
            'departments' => DB::table('departments')
                ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('legal_entity_id', $allowedEntityIds))
                ->select(['id', 'legal_entity_id', 'code', 'name'])
                ->get(),
            'jobPositions' => DB::table('job_positions')
                ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('legal_entity_id', $allowedEntityIds))
                ->select(['id', 'legal_entity_id', 'department_id', 'code', 'title'])
                ->get(),
            'employmentTypes' => DB::table('employment_types')->select(['id', 'code', 'name'])->get(),
            'identifierTypes' => DB::table('identifier_types')->select(['id', 'country_id', 'code', 'name'])->get(),
            'existingPersons' => DB::table('persons')->select(['id', 'uuid', 'first_name', 'last_name'])->orderBy('first_name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'person_id' => ['nullable', 'integer', 'exists:persons,id'],
            'first_name' => ['required_without:person_id', 'nullable', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'date_of_birth' => ['nullable', 'date'],
            'gender_code' => ['nullable', 'string', 'max:30'],
            'marital_status' => ['nullable', 'string', 'max:30'],
            'identifier_type_id' => ['nullable', 'integer', 'exists:identifier_types,id'],
            'identifier_value' => ['nullable', 'string', 'max:100'],
            'work_email' => ['nullable', 'email', 'max:255'],
            'legal_entity_id' => ['required', 'integer', 'exists:legal_entities,id'],
            'employee_number' => ['required', 'string', 'max:50'],
            'employment_type_id' => ['required', 'integer', 'exists:employment_types,id'],
            'hire_date' => ['required', 'date'],
            'employment_start_date' => ['nullable', 'date'],
            'probation_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'department_id' => ['required', 'integer', 'exists:departments,id'],
            'job_position_id' => ['required', 'integer', 'exists:job_positions,id'],
            'manager_employment_id' => ['nullable', 'integer', 'exists:employments,id'],
            'create_user_account' => ['boolean'],
        ]);

        $this->scopeService->authorizePermission($user, 'employee.create', (int) $validated['legal_entity_id']);

        $employment = $this->lifecycleService->hireEmployee($validated, $user->id);

        return redirect()
            ->route('employees.show', $employment->uuid)
            ->with('success', "Employee {$employment->employee_number} onboarded successfully.");
    }

    public function show(Request $request, string $uuid): Response
    {
        /** @var User $user */
        $user = $request->user();

        $employment = Employment::with([
            'person',
            'legalEntity',
            'assignments.branch',
            'assignments.department',
            'assignments.jobPosition',
            'assignments.managers.managerEmployment.person',
            'probations',
        ])->where('uuid', $uuid)->firstOrFail();

        $this->scopeService->authorizePermission($user, 'employee.view', $employment->legal_entity_id);

        $canViewUnmaskedPii = $user->hasPermission('employee.pii.unmasked');
        if ($canViewUnmaskedPii) {
            $this->securityAudit->recordSensitiveDataAccess(
                $user->id,
                $employment->legal_entity_id,
                'person_identifiers',
                $employment->person_id,
                'view_employee_profile_pii'
            );
        }

        $identifiers = [];
        /** @var PersonIdentifier $row */
        foreach (PersonIdentifier::with('identifierType')->where('person_id', $employment->person_id)->get() as $row) {
            $identifiers[] = [
                'id' => $row->id,
                'type_name' => $row->identifierType !== null ? $row->identifierType->name : 'Identifier',
                'display_value' => $canViewUnmaskedPii ? $row->encrypted_value : $row->masked_value,
                'expiry_date' => $row->expiry_date instanceof CarbonInterface ? $row->expiry_date->toDateString() : null,
                'is_verified' => $row->is_verified,
            ];
        }

        $canViewUnmaskedBank = $user->hasPermission('banking.view.unmasked');
        if ($canViewUnmaskedBank) {
            $this->securityAudit->recordSensitiveDataAccess(
                $user->id,
                $employment->legal_entity_id,
                'employee_bank_accounts',
                $employment->id,
                'view_unmasked_bank'
            );
        }

        $bankAccounts = [];
        /** @var EmployeeBankAccount $acct */
        foreach (EmployeeBankAccount::with(['bank', 'branch'])->where('employment_id', $employment->id)->get() as $acct) {
            $bankAccounts[] = [
                'id' => $acct->id,
                'uuid' => $acct->uuid,
                'bank_name' => $acct->bank !== null ? $acct->bank->name : 'Bank',
                'branch_name' => $acct->branch?->name,
                'account_holder_name' => $acct->account_holder_name,
                'display_account_number' => $canViewUnmaskedBank ? $acct->encrypted_account_number : $acct->masked_account_number,
                'swift_bic' => $acct->swift_bic,
                'country_routing_details' => $acct->country_routing_details,
                'is_primary' => $acct->is_primary,
                'verification_status' => $acct->verification_status,
            ];
        }

        $documents = [];
        /** @var EmployeeDocument $doc */
        foreach (EmployeeDocument::with('versions')->where('employment_id', $employment->id)->get() as $doc) {
            $versions = [];
            /** @var DocumentVersion $v */
            foreach ($doc->versions as $v) {
                $versions[] = [
                    'uuid' => $v->uuid,
                    'version_number' => $v->version_number,
                    'original_filename' => $v->original_filename,
                    'uploaded_at' => $v->uploaded_at instanceof CarbonInterface ? $v->uploaded_at->toDateTimeString() : (string) $v->uploaded_at,
                ];
            }

            $documents[] = [
                'id' => $doc->id,
                'uuid' => $doc->uuid,
                'title' => $doc->title,
                'masked_document_number' => $doc->masked_document_number,
                'expiry_date' => $doc->expiry_date instanceof CarbonInterface ? $doc->expiry_date->toDateString() : null,
                'current_version_number' => $doc->current_version_number,
                'status_code' => DB::table('document_verification_statuses')->where('id', $doc->verification_status_id)->value('code'),
                'versions' => $versions,
            ];
        }

        $personEmployments = DB::table('employments')
            ->join('legal_entities', 'legal_entities.id', '=', 'employments.legal_entity_id')
            ->join('employment_statuses', 'employment_statuses.id', '=', 'employments.employment_status_id')
            ->where('employments.person_id', $employment->person_id)
            ->select([
                'employments.uuid',
                'employments.employee_number',
                'employments.hire_date',
                'employments.employment_end_date',
                'legal_entities.code as legal_entity_code',
                'legal_entities.legal_name as legal_entity_name',
                'employment_statuses.name as status_name',
            ])
            ->get();

        return Inertia::render('Employees/Show', [
            'employment' => $employment,
            'statusName' => DB::table('employment_statuses')->where('id', $employment->employment_status_id)->value('name'),
            'statusCode' => DB::table('employment_statuses')->where('id', $employment->employment_status_id)->value('code'),
            'identifiers' => $identifiers,
            'bankAccounts' => $bankAccounts,
            'documents' => $documents,
            'documentTypes' => DB::table('document_types')->select(['id', 'code', 'name', 'has_expiry'])->get(),
            'banks' => DB::table('banks')->where('country_id', $employment->legalEntity?->country_id)->select(['id', 'code', 'name'])->get(),
            'bankAccountTypes' => DB::table('bank_account_types')->select(['id', 'code', 'name'])->get(),
            'currencies' => DB::table('currencies')->select(['id', 'code', 'symbol'])->get(),
            'personEmployments' => $personEmployments,
            'branches' => DB::table('branches')->where('legal_entity_id', $employment->legal_entity_id)->select(['id', 'name'])->get(),
            'departments' => DB::table('departments')->where('legal_entity_id', $employment->legal_entity_id)->select(['id', 'name'])->get(),
            'jobPositions' => DB::table('job_positions')->where('legal_entity_id', $employment->legal_entity_id)->select(['id', 'title'])->get(),
            'terminationReasons' => DB::table('termination_reasons')->select(['id', 'name'])->get(),
        ]);
    }

    public function changeAssignment(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $employment = Employment::where('uuid', $uuid)->firstOrFail();
        $this->scopeService->authorizePermission($user, 'employee.update', $employment->legal_entity_id);

        $validated = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'department_id' => ['required', 'integer', 'exists:departments,id'],
            'job_position_id' => ['required', 'integer', 'exists:job_positions,id'],
            'effective_from' => ['required', 'date'],
            'change_reason' => ['required', 'string', 'max:100'],
            'justification' => ['nullable', 'string'],
        ]);

        $this->lifecycleService->changeAssignment($employment, $validated, $user->id);

        return redirect()->back()->with('success', 'Effective-dated assignment updated.');
    }

    public function confirmProbation(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $employment = Employment::where('uuid', $uuid)->firstOrFail();
        $this->scopeService->authorizePermission($user, 'employee.update', $employment->legal_entity_id);

        $validated = $request->validate([
            'confirmed_date' => ['required', 'date'],
            'notes' => ['nullable', 'string'],
        ]);

        $this->lifecycleService->confirmProbation($employment, $validated['confirmed_date'], $user->id, $validated['notes'] ?? null);

        return redirect()->back()->with('success', 'Probation confirmed and employee status activated.');
    }

    public function terminate(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $employment = Employment::where('uuid', $uuid)->firstOrFail();
        $this->scopeService->authorizePermission($user, 'employee.terminate', $employment->legal_entity_id);

        $validated = $request->validate([
            'termination_reason_id' => ['required', 'integer', 'exists:termination_reasons,id'],
            'last_working_date' => ['required', 'date'],
            'termination_effective_date' => ['required', 'date'],
            'is_eligible_for_rehire' => ['boolean'],
            'remarks' => ['nullable', 'string'],
        ]);

        $this->lifecycleService->terminateEmployment($employment, $validated, $user->id);

        return redirect()->back()->with('success', 'Employment termination processed.');
    }
}
