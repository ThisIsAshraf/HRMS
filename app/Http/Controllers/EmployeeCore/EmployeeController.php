<?php

declare(strict_types=1);

namespace App\Http\Controllers\EmployeeCore;

use App\Domains\Administration\Services\CustomFieldService;
use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Administration\Services\SecurityAuditService;
use App\Domains\Banking\Models\EmployeeBankAccount;
use App\Domains\Documents\Models\EmployeeDocument;
use App\Domains\EmployeeCore\Models\Employment;
use App\Domains\EmployeeCore\Models\Person;
use App\Domains\EmployeeCore\Services\EmployeeLifecycleService;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class EmployeeController extends Controller
{
    public function __construct(
        private readonly EmployeeLifecycleService $lifecycleService,
        private readonly ScopeAuthorizationService $scopeService,
        private readonly SecurityAuditService $securityAudit,
        private readonly CustomFieldService $customFieldService,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'employee.view');

        $allowedEntityIds = $this->scopeService->allowedLegalEntityIds($user);

        $employees = DB::table('employments')
            ->join('persons', 'persons.id', '=', 'employments.person_id')
            ->join('legal_entities', 'legal_entities.id', '=', 'employments.legal_entity_id')
            ->join('countries', 'countries.id', '=', 'legal_entities.country_id')
            ->join('employment_statuses', 'employment_statuses.id', '=', 'employments.employment_status_id')
            ->join('employment_types', 'employment_types.id', '=', 'employments.employment_type_id')
            ->leftJoin('employment_assignments as ea', static function ($join): void {
                $join->on('ea.employment_id', '=', 'employments.id')
                    ->where('ea.is_current', '=', true);
            })
            ->leftJoin('departments', 'departments.id', '=', 'ea.department_id')
            ->leftJoin('job_positions', 'job_positions.id', '=', 'ea.job_position_id')
            ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
            ->whereNull('employments.deleted_at')
            ->select([
                'employments.id',
                'employments.uuid',
                'employments.employee_number',
                'employments.hire_date',
                'persons.first_name',
                'persons.last_name',
                'persons.preferred_name',
                'legal_entities.code as legal_entity_code',
                'legal_entities.legal_name as legal_entity_name',
                'countries.iso2 as country_iso2',
                'employment_statuses.code as status_code',
                'employment_statuses.name as status_name',
                'employment_types.name as type_name',
                'departments.name as department_name',
                'job_positions.title as position_title',
            ])
            ->orderByDesc('employments.id')
            ->get();

        return Inertia::render('Employees/Index', [
            'employees' => $employees,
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
            'existingPersons' => Person::select(['id', 'uuid', 'first_name', 'last_name'])->orderByDesc('id')->limit(50)->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'person_id' => ['nullable', 'integer', 'exists:persons,id'],
            'first_name' => ['required_without:person_id', 'nullable', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'preferred_name' => ['nullable', 'string', 'max:100'],
            'date_of_birth' => ['nullable', 'date'],
            'work_email' => ['nullable', 'email', 'max:191'],
            'legal_entity_id' => ['required', 'integer', 'exists:legal_entities,id'],
            'employee_number' => ['required', 'string', 'max:50'],
            'employment_type_id' => ['required', 'integer', 'exists:employment_types,id'],
            'hire_date' => ['required', 'date'],
            'probation_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'department_id' => ['required', 'integer', 'exists:departments,id'],
            'job_position_id' => ['required', 'integer', 'exists:job_positions,id'],
            'create_user_account' => ['boolean'],
        ]);

        $entityId = (int) $validated['legal_entity_id'];
        $this->scopeService->authorizePermission($user, 'employee.create', $entityId);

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
            'status',
            'type',
            'assignments.branch',
            'assignments.department',
            'assignments.jobPosition',
            'probationRecords',
            'termination',
        ])->where('uuid', $uuid)->firstOrFail();

        $this->scopeService->authorizeLegalEntity($user, $employment->legal_entity_id, 'view_employee_360');

        $canViewUnmasked = $user->hasPermission('employee.pii.unmasked');
        $canViewUnmaskedBank = $user->hasPermission('banking.view.unmasked');

        $this->securityAudit->recordSensitiveDataAccess(
            $user->id,
            $employment->person_id,
            'employee_360_profile',
            $employment->id,
            'view_masked'
        );

        /** @var Person $person */
        $person = $employment->person;

        $decryptedEmail = $this->decryptSafe($person->primary_email_encrypted);
        $decryptedPhone = $this->decryptSafe($person->primary_phone_encrypted);

        $otherEmployments = Employment::with(['legalEntity', 'status'])
            ->where('person_id', $person->id)
            ->where('id', '!=', $employment->id)
            ->get()
            ->map(static fn (Employment $emp): array => [
                'uuid' => $emp->uuid,
                'employee_number' => $emp->employee_number,
                'legal_entity_name' => $emp->legalEntity?->legal_name,
                'status_name' => $emp->status?->name,
            ]);

        $documents = EmployeeDocument::with(['documentType', 'versions'])
            ->where('employment_id', $employment->id)
            ->orderByDesc('id')
            ->get()
            ->map(static fn (EmployeeDocument $doc): array => [
                'id' => $doc->id,
                'uuid' => $doc->uuid,
                'title' => $doc->title,
                'document_type_name' => $doc->documentType?->name ?? 'General',
                'current_version' => $doc->current_version,
                'verification_status' => $doc->verification_status,
                'expiry_date' => $doc->expiry_date instanceof CarbonInterface ? $doc->expiry_date->toDateString() : $doc->expiry_date,
                'versions' => $doc->versions->map(static fn ($ver): array => [
                    'uuid' => $ver->uuid,
                    'version_number' => $ver->version_number,
                    'original_filename' => $ver->original_filename,
                    'file_size_bytes' => $ver->file_size_bytes,
                ])->values()->all(),
            ]);

        $bankAccounts = EmployeeBankAccount::with(['currency', 'country'])
            ->where('employment_id', $employment->id)
            ->orderByDesc('is_primary')
            ->get()
            ->map(static fn (EmployeeBankAccount $acc): array => [
                'id' => $acc->id,
                'uuid' => $acc->uuid,
                'bank_name' => $acc->bank_name,
                'account_holder_name' => $acc->account_holder_name,
                'account_number_masked' => $acc->account_number_masked,
                'routing_code_type' => $acc->routing_code_type,
                'routing_code' => $acc->routing_code,
                'currency_code' => $acc->currency?->code ?? 'USD',
                'is_primary' => $acc->is_primary,
                'verification_status' => $acc->verification_status,
            ]);

        $currentAssignment = $employment->assignments->firstWhere('is_current', true);
        $managers = $currentAssignment !== null
            ? DB::table('assignment_managers')
                ->join('employments as mgr_emp', 'mgr_emp.id', '=', 'assignment_managers.manager_employment_id')
                ->join('persons as mgr_person', 'mgr_person.id', '=', 'mgr_emp.person_id')
                ->where('assignment_managers.employee_assignment_id', $currentAssignment->id)
                ->select([
                    'assignment_managers.id',
                    'assignment_managers.reporting_type as manager_type',
                    'mgr_emp.employee_number',
                    'mgr_person.first_name',
                    'mgr_person.last_name',
                ])
                ->get()
            : collect();

        $splitInstructions = DB::table('employee_payment_instructions')
            ->join('employee_bank_accounts', 'employee_bank_accounts.id', '=', 'employee_payment_instructions.employee_bank_account_id')
            ->where('employee_payment_instructions.employment_id', $employment->id)
            ->select([
                'employee_payment_instructions.id',
                'employee_payment_instructions.allocation_type as split_type',
                'employee_payment_instructions.allocation_value as split_value',
                'employee_payment_instructions.priority_order',
                'employee_bank_accounts.bank_name',
                'employee_bank_accounts.account_number_masked',
            ])
            ->get();

        $emergencyContacts = DB::table('emergency_contacts')
            ->leftJoin('relationships', 'relationships.id', '=', 'emergency_contacts.relationship_id')
            ->where('emergency_contacts.person_id', $person->id)
            ->select([
                'emergency_contacts.id',
                'emergency_contacts.name as full_name',
                'relationships.name as relationship',
                'emergency_contacts.phone as phone_masked',
            ])
            ->get();

        $dependents = DB::table('dependents')
            ->leftJoin('relationships', 'relationships.id', '=', 'dependents.relationship_id')
            ->where('dependents.person_id', $person->id)
            ->select([
                'dependents.id',
                'dependents.full_name',
                'relationships.name as relationship',
                'dependents.date_of_birth',
                'dependents.is_insurance_beneficiary as is_beneficiary',
            ])
            ->get();

        $contracts = DB::table('employment_contracts')
            ->leftJoin('contract_types', 'contract_types.id', '=', 'employment_contracts.contract_type_id')
            ->where('employment_contracts.employment_id', $employment->id)
            ->select([
                'employment_contracts.id',
                'employment_contracts.contract_number',
                'contract_types.name as contract_type',
                'employment_contracts.start_date',
                'employment_contracts.end_date',
                'employment_contracts.notice_period_days',
                'employment_contracts.status',
            ])
            ->orderByDesc('employment_contracts.id')
            ->get();

        $customFields = $this->customFieldService->getFieldsWithValues(
            'employment',
            $employment->id,
            $employment->legalEntity?->country_id,
            $employment->legal_entity_id
        );

        return Inertia::render('Employees/Show', [
            'employment' => $employment,
            'person' => [
                'id' => $person->id,
                'uuid' => $person->uuid,
                'first_name' => $person->first_name,
                'middle_name' => $person->middle_name,
                'last_name' => $person->last_name,
                'preferred_name' => $person->preferred_name,
                'date_of_birth' => $person->date_of_birth instanceof CarbonInterface ? $person->date_of_birth->toDateString() : $person->date_of_birth,
                'gender' => $person->gender,
                'marital_status' => $person->marital_status,
                'primary_email_masked' => $this->maskEmail($decryptedEmail),
                'primary_email_unmasked' => $canViewUnmasked ? $decryptedEmail : null,
                'primary_phone_masked' => $this->maskPhone($decryptedPhone),
            ],
            'canViewUnmasked' => $canViewUnmasked,
            'canViewUnmaskedBank' => $canViewUnmaskedBank,
            'otherEmployments' => $otherEmployments,
            'documents' => $documents,
            'bankAccounts' => $bankAccounts,
            'splitInstructions' => $splitInstructions,
            'managers' => $managers,
            'contacts' => DB::table('person_contact_details')->where('person_id', $person->id)->get(),
            'addresses' => DB::table('person_addresses')->where('person_id', $person->id)->get(),
            'emergencyContacts' => $emergencyContacts,
            'dependents' => $dependents,
            'contracts' => $contracts,
            'customFields' => $customFields,
            'availableManagers' => DB::table('employments')
                ->join('persons', 'persons.id', '=', 'employments.person_id')
                ->where('employments.id', '!=', $employment->id)
                ->whereNull('employments.deleted_at')
                ->select(['employments.id', 'employments.employee_number', 'persons.first_name', 'persons.last_name'])
                ->get(),
            'documentTypes' => DB::table('document_types')->select(['id', 'code', 'name'])->get(),
            'currencies' => DB::table('currencies')->select(['id', 'code', 'name', 'symbol'])->get(),
            'countries' => DB::table('countries')->select(['id', 'iso2', 'name'])->get(),
            'branches' => DB::table('branches')->where('legal_entity_id', $employment->legal_entity_id)->select(['id', 'name'])->get(),
            'departments' => DB::table('departments')->where('legal_entity_id', $employment->legal_entity_id)->select(['id', 'name'])->get(),
            'jobPositions' => DB::table('job_positions')->where('legal_entity_id', $employment->legal_entity_id)->select(['id', 'title'])->get(),
            'terminationReasons' => DB::table('termination_reasons')->select(['id', 'name'])->get(),
        ]);
    }

    public function storeEmergencyContact(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $employment = Employment::where('uuid', $uuid)->firstOrFail();
        $this->scopeService->authorizePermission($user, 'employee.update', $employment->legal_entity_id);

        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:150'],
            'relationship' => ['required', 'string', 'max:60'],
            'phone' => ['required', 'string', 'max:40'],
            'is_primary' => ['boolean'],
        ]);

        $relId = $this->resolveRelationshipId($validated['relationship']);

        DB::table('emergency_contacts')->insert([
            'person_id' => $employment->person_id,
            'name' => $validated['full_name'],
            'relationship_id' => $relId,
            'phone' => $validated['phone'],
            'is_primary' => (bool) ($validated['is_primary'] ?? true),
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', 'Emergency contact saved.');
    }

    public function storeDependent(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $employment = Employment::where('uuid', $uuid)->firstOrFail();
        $this->scopeService->authorizePermission($user, 'employee.update', $employment->legal_entity_id);

        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:150'],
            'relationship' => ['required', 'string', 'max:60'],
            'date_of_birth' => ['nullable', 'date'],
            'is_beneficiary' => ['boolean'],
        ]);

        $relId = $this->resolveRelationshipId($validated['relationship']);

        DB::table('dependents')->insert([
            'person_id' => $employment->person_id,
            'full_name' => $validated['full_name'],
            'relationship_id' => $relId,
            'date_of_birth' => $validated['date_of_birth'] ?? null,
            'is_insurance_beneficiary' => (bool) ($validated['is_beneficiary'] ?? false),
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', 'Dependent added to person record.');
    }

    public function storeContract(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $employment = Employment::where('uuid', $uuid)->firstOrFail();
        $this->scopeService->authorizePermission($user, 'employee.update', $employment->legal_entity_id);

        $validated = $request->validate([
            'contract_number' => ['required', 'string', 'max:60'],
            'contract_type' => ['required', 'string', 'max:60'],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date'],
            'notice_period_days' => ['required', 'integer', 'min:0', 'max:365'],
        ]);

        $code = strtolower($validated['contract_type']);
        $contractTypeId = (int) (DB::table('contract_types')->where('code', $code)->value('id')
            ?? DB::table('contract_types')->value('id'));

        if ($contractTypeId === 0) {
            $contractTypeId = DB::table('contract_types')->insertGetId([
                'code' => $code,
                'name' => ucfirst(str_replace('_', ' ', $code)),
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]);
        }

        DB::table('employment_contracts')->insert([
            'uuid' => (string) Str::uuid(),
            'employment_id' => $employment->id,
            'contract_type_id' => $contractTypeId,
            'contract_number' => $validated['contract_number'],
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'] ?? null,
            'notice_period_days' => (int) $validated['notice_period_days'],
            'status' => 'active',
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', 'Employment contract recorded.');
    }

    public function assignManager(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $employment = Employment::with('assignments')->where('uuid', $uuid)->firstOrFail();
        $this->scopeService->authorizePermission($user, 'employee.update', $employment->legal_entity_id);

        $validated = $request->validate([
            'manager_employment_id' => ['required', 'integer', 'exists:employments,id'],
            'manager_type' => ['required', 'in:primary,dotted_line,functional'],
        ]);

        $currentAssignment = $employment->assignments->firstWhere('is_current', true);
        if ($currentAssignment !== null) {
            DB::table('assignment_managers')->updateOrInsert(
                [
                    'employee_assignment_id' => $currentAssignment->id,
                    'manager_employment_id' => (int) $validated['manager_employment_id'],
                    'reporting_type' => $validated['manager_type'],
                ],
                [
                    'effective_from' => now('UTC')->toDateString(),
                    'created_at' => now('UTC'),
                    'updated_at' => now('UTC'),
                ]
            );
        }

        return redirect()->back()->with('success', 'Reporting manager assigned.');
    }

    public function storeSplitPayment(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $employment = Employment::where('uuid', $uuid)->firstOrFail();
        $this->scopeService->authorizePermission($user, 'banking.manage', $employment->legal_entity_id);

        $validated = $request->validate([
            'employee_bank_account_id' => ['required', 'integer', 'exists:employee_bank_accounts,id'],
            'split_type' => ['required', 'in:percentage,fixed_amount,remainder'],
            'split_value' => ['required', 'numeric', 'min:0'],
            'priority_order' => ['required', 'integer', 'min:1', 'max:10'],
        ]);

        DB::table('employee_payment_instructions')->insert([
            'employment_id' => $employment->id,
            'employee_bank_account_id' => (int) $validated['employee_bank_account_id'],
            'allocation_type' => $validated['split_type'],
            'allocation_value' => $validated['split_value'],
            'priority_order' => (int) $validated['priority_order'],
            'effective_from' => now('UTC')->toDateString(),
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', 'Split payroll payment instruction saved.');
    }

    public function saveCustomFields(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $employment = Employment::where('uuid', $uuid)->firstOrFail();
        $this->scopeService->authorizePermission($user, 'employee.update', $employment->legal_entity_id);

        /** @var array<string, mixed> $values */
        $values = $request->input('values', []);
        $this->customFieldService->saveValues('employment', $employment->id, $values);

        return redirect()->back()->with('success', 'Dynamic custom fields saved.');
    }

    public function changeAssignment(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $employment = Employment::where('uuid', $uuid)->firstOrFail();
        $this->scopeService->authorizePermission($user, 'employee.update', $employment->legal_entity_id);

        $validated = $request->validate([
            'effective_from' => ['required', 'date'],
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'department_id' => ['required', 'integer', 'exists:departments,id'],
            'job_position_id' => ['required', 'integer', 'exists:job_positions,id'],
            'change_reason' => ['required', 'string', 'max:255'],
        ]);

        $this->lifecycleService->changeAssignment($employment, $validated, $user->id);

        return redirect()->back()->with('success', 'Effective-dated assignment recorded.');
    }

    public function confirmProbation(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $employment = Employment::where('uuid', $uuid)->firstOrFail();
        $this->scopeService->authorizePermission($user, 'employee.update', $employment->legal_entity_id);

        $validated = $request->validate([
            'decision' => ['required', 'in:confirmed,extended,failed'],
            'notes' => ['nullable', 'string'],
        ]);

        $this->lifecycleService->completeProbation($employment, $validated['decision'], $validated['notes'] ?? null, $user->id);

        return redirect()->back()->with('success', 'Probation status updated.');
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

        return redirect()->back()->with('success', 'Employee termination processed.');
    }

    private function resolveRelationshipId(string $label): int
    {
        $code = strtolower(trim($label));
        $existing = DB::table('relationships')->where('code', $code)->value('id');
        if ($existing !== null) {
            return (int) $existing;
        }

        return DB::table('relationships')->insertGetId([
            'code' => $code,
            'name' => ucfirst($code),
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);
    }

    private function decryptSafe(?string $cipher): ?string
    {
        if ($cipher === null || $cipher === '') {
            return null;
        }

        try {
            return Crypt::decryptString($cipher);
        } catch (Throwable) {
            return null;
        }
    }

    private function maskEmail(?string $email): string
    {
        if ($email === null || ! str_contains($email, '@')) {
            return '—';
        }

        [$local, $domain] = explode('@', $email, 2);

        return substr($local, 0, 2).'***@'.$domain;
    }

    private function maskPhone(?string $phone): string
    {
        if ($phone === null || strlen($phone) < 4) {
            return '—';
        }

        return substr($phone, 0, 3).'***'.substr($phone, -3);
    }
}
