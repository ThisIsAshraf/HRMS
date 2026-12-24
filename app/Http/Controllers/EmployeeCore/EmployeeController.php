<?php

declare(strict_types=1);

namespace App\Http\Controllers\EmployeeCore;

use App\Domains\Administration\Services\CodeSequenceService;
use App\Domains\Administration\Services\CustomFieldService;
use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Administration\Services\SecurityAuditService;
use App\Domains\Administration\Services\SystemSettingsService;
use App\Domains\Banking\Models\EmployeeBankAccount;
use App\Domains\Compensation\Models\EmployeeCompensation;
use App\Domains\Compensation\Models\SalaryStructure;
use App\Domains\Documents\Models\DocumentVersion;
use App\Domains\Documents\Models\EmployeeDocument;
use App\Domains\Documents\Services\DocumentManagementService;
use App\Domains\EmployeeCore\Models\Employment;
use App\Domains\EmployeeCore\Services\EmployeeLifecycleService;
use App\Domains\Identity\Models\Person;
use App\Domains\Identity\Models\PersonIdentifier;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use PhpOffice\PhpSpreadsheet\IOFactory;

class EmployeeController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
        private readonly EmployeeLifecycleService $lifecycleService,
        private readonly SecurityAuditService $securityAudit,
        private readonly CustomFieldService $customFieldService,
        private readonly SystemSettingsService $settingsService,
        private readonly DocumentManagementService $documentService,
        private readonly CodeSequenceService $sequenceService,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'employee.view');

        $isManagerOnly = $this->scopeService->isManagerOnly($user);
        $managedIds = $isManagerOnly ? $this->scopeService->managedEmploymentIds($user) : [];
        $allowedEntityIds = $isManagerOnly ? null : $this->scopeService->allowedLegalEntityIds($user);

        $search = trim((string) $request->query('search', ''));
        $roleFilter = trim((string) $request->query('role', ''));
        $departmentId = (string) $request->query('department_id', '');
        $entityId = (string) $request->query('legal_entity_id', '');
        $statusCode = trim((string) $request->query('status', ''));
        $perPage = max(5, min(100, (int) $request->query('per_page', $this->settingsService->perPage())));

        $directReportsSub = DB::table('assignment_managers')
            ->whereNull('effective_to')
            ->select([
                'manager_employment_id',
                DB::raw('COUNT(DISTINCT employee_assignment_id) as direct_reports_count'),
            ])
            ->groupBy('manager_employment_id');

        $employees = DB::table('employments')
            ->join('persons', 'persons.id', '=', 'employments.person_id')
            ->join('legal_entities', 'legal_entities.id', '=', 'employments.legal_entity_id')
            ->join('companies', 'companies.id', '=', 'legal_entities.company_id')
            ->join('countries', 'countries.id', '=', 'legal_entities.country_id')
            ->join('employment_statuses', 'employment_statuses.id', '=', 'employments.employment_status_id')
            ->join('employment_types', 'employment_types.id', '=', 'employments.employment_type_id')
            ->leftJoin('employee_assignments as ea', static function ($join): void {
                $join->on('ea.employment_id', '=', 'employments.id')
                    ->where('ea.is_primary', '=', true)
                    ->whereNull('ea.effective_to');
            })
            ->leftJoin('branches', 'branches.id', '=', 'ea.branch_id')
            ->leftJoin('departments', 'departments.id', '=', 'ea.department_id')
            ->leftJoin('job_positions', 'job_positions.id', '=', 'ea.job_position_id')
            ->leftJoinSub($directReportsSub, 'dr', static function ($join): void {
                $join->on('dr.manager_employment_id', '=', 'employments.id');
            })
            ->leftJoin('assignment_managers as am', static function ($join): void {
                $join->on('am.employee_assignment_id', '=', 'ea.id')
                    ->where('am.reporting_type', '=', 'primary')
                    ->whereNull('am.effective_to');
            })
            ->leftJoin('employments as mgr', 'mgr.id', '=', 'am.manager_employment_id')
            ->leftJoin('persons as mgr_person', 'mgr_person.id', '=', 'mgr.person_id')
            ->when($isManagerOnly, fn($q) => $q->whereIn('employments.id', $managedIds !== [] ? $managedIds : [0]))
            ->when(! $isManagerOnly && $allowedEntityIds !== null, fn($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
            ->when($search !== '', static function ($q) use ($search): void {
                app(\App\Domains\EmployeeCore\Services\EmployeeDirectorySearchService::class)->applySearch($q, $search);
            })
            ->when($roleFilter === 'manager', static function ($q): void {
                $q->whereRaw('COALESCE(dr.direct_reports_count, 0) > 0');
            })
            ->when($roleFilter === 'employee', static function ($q): void {
                $q->whereRaw('COALESCE(dr.direct_reports_count, 0) = 0');
            })
            ->when($departmentId !== '' && ctype_digit($departmentId), static function ($q) use ($departmentId): void {
                $q->where('ea.department_id', '=', (int) $departmentId);
            })
            ->when($entityId !== '' && ctype_digit($entityId), static function ($q) use ($entityId): void {
                $q->where('employments.legal_entity_id', '=', (int) $entityId);
            })
            ->when($statusCode !== '', static function ($q) use ($statusCode): void {
                $q->where('employment_statuses.code', '=', $statusCode);
            })
            ->whereNull('employments.deleted_at')
            ->select([
                'employments.id',
                'employments.uuid',
                'employments.employee_number',
                'employments.hire_date',
                'persons.first_name',
                'persons.middle_name',
                'persons.last_name',
                'persons.preferred_name',
                ...app(\App\Domains\EmployeeCore\Services\EmployeeDirectorySearchService::class)->emailSelectExpressions(),
                DB::raw('CASE WHEN persons.profile_photo_path IS NOT NULL AND persons.profile_photo_path != "" THEN 1 ELSE 0 END as has_photo'),
                DB::raw('(SELECT COUNT(*) FROM employee_documents WHERE employee_documents.employment_id = employments.id AND employee_documents.deleted_at IS NULL) as documents_count'),
                DB::raw('COALESCE(dr.direct_reports_count, 0) as direct_reports_count'),
                DB::raw('CASE WHEN COALESCE(dr.direct_reports_count, 0) > 0 THEN 1 ELSE 0 END as is_manager'),
                'companies.name as company_name',
                'legal_entities.code as legal_entity_code',
                'legal_entities.legal_name as legal_entity_name',
                'countries.iso2 as country_iso2',
                'countries.name as country_name',
                'employment_statuses.code as status_code',
                'employment_statuses.name as status_name',
                'employment_types.name as type_name',
                'branches.name as branch_name',
                'departments.name as department_name',
                'job_positions.title as position_title',
                'mgr.employee_number as manager_employee_number',
                'mgr_person.first_name as manager_first_name',
                'mgr_person.last_name as manager_last_name',
            ])
            ->orderByDesc('employments.id')
            ->paginate($perPage)
            ->withQueryString();

        $rawDepartments = DB::table('departments')
            ->join('legal_entities', 'legal_entities.id', '=', 'departments.legal_entity_id')
            ->whereNull('departments.deleted_at')
            ->when(! $isManagerOnly && $allowedEntityIds !== null, fn($q) => $q->whereIn('departments.legal_entity_id', $allowedEntityIds))
            ->orderBy('departments.name')
            ->orderBy('legal_entities.code')
            ->get(['departments.id', 'departments.name', 'legal_entities.code as entity_code']);

        $deptNameCounts = $rawDepartments->countBy(static fn($d): string => strtolower(trim((string) $d->name)));
        $departments = $rawDepartments->map(static fn($d): object => (object) [
            'id' => $d->id,
            'name' => ($deptNameCounts[strtolower(trim((string) $d->name))] ?? 0) > 1
                ? "{$d->name} ({$d->entity_code})"
                : $d->name,
        ]);

        $entities = DB::table('legal_entities')
            ->whereNull('deleted_at')
            ->when(! $isManagerOnly && $allowedEntityIds !== null, fn($q) => $q->whereIn('id', $allowedEntityIds))
            ->orderBy('legal_name')
            ->get(['id', 'code', 'legal_name']);

        $statuses = DB::table('employment_statuses')
            ->orderBy('name')
            ->get(['code', 'name']);

        return Inertia::render('Employees/Index', [
            'employments' => $employees,
            'perPage' => $perPage,
            'isManagerView' => $isManagerOnly,
            'filterOptions' => [
                'departments' => $departments,
                'entities' => $entities,
                'statuses' => $statuses,
            ],
            'filters' => [
                'search' => $search,
                'role' => $roleFilter,
                'department_id' => $departmentId,
                'legal_entity_id' => $entityId,
                'status' => $statusCode,
            ],
        ]);
    }

    public function downloadBulkTemplate(Request $request): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'employee.create');

        return response()->streamDownload(static function (): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fputcsv($out, [
                'employee_number',
                'first_name',
                'last_name',
                'preferred_name',
                'gender_code',
                'marital_status',
                'blood_group',
                'personal_email',
                'work_email',
                'is_manager',
                'personal_phone',
                'company_code',
                'country_iso2',
                'branch_name',
                'department_name',
                'position_title',
                'reporting_manager_emp_no',
                'hire_date',
                'basic_salary',
                'gross_salary',
                'address_line_1',
                'postal_code',
                'tax_id',
                'bank_name',
                'bank_account',
                'bank_swift_address',
                'bank_routing_code',
                'bank_street_address',
                'emergency_name',
                'emergency_phone',
                'dependent_name',
            ]);
            fputcsv($out, [
                '',
                'Sarah',
                'Connor',
                'Sarah',
                'female',
                'single',
                'O+',
                'sarah.personal@gmail.com',
                'sarah.connor@noorstaffing.com',
                'yes',
                '+12125550101',
                'SUB-CHOICEST',
                'US',
                'Choice Staffing United States Office',
                'Sales',
                'Sales Manager',
                '',
                '2026-03-01',
                '5000',
                '5500',
                '120 Broadway, New York, NY',
                '10271',
                '98-7654321',
                'JPMorgan Chase Bank',
                '440019283746',
                'CHASUS33',
                '021000021',
                '270 Park Ave, New York, NY 10017',
                'Kyle Reese',
                '+12125550102',
                'John Connor',
            ]);
            fputcsv($out, [
                '',
                'Tanvir',
                'Ahmed',
                'Tanvir',
                'male',
                'married',
                'B+',
                'tanvir.personal@gmail.com',
                'tanvir.ahmed@noorstaffing.com',
                'no',
                '+8801711000001',
                'SUB-CHOICEST',
                'BD',
                'Choice Staffing Bangladesh Office',
                'IT Enterprise',
                'Systems Engineer',
                '100001',
                '2026-03-01',
                '65000',
                '75000',
                'Sector 7, Uttara, Dhaka',
                '1230',
                '548291034812',
                'BRAC Bank PLC',
                '1501204488990001',
                'BRAKBDDH',
                '060261726',
                'Anik Tower, Tejgaon, Dhaka 1208',
                'Nusrat Ahmed',
                '+8801711000002',
                'Ayaan Ahmed',
            ]);
            fclose($out);
        }, 'noor-staffing-employee-bulk-template.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function exportEmployees(Request $request): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'employee.view');

        $allowedEntityIds = $this->scopeService->allowedLegalEntityIds($user);

        $rows = DB::table('employments')
            ->join('persons', 'persons.id', '=', 'employments.person_id')
            ->join('legal_entities', 'legal_entities.id', '=', 'employments.legal_entity_id')
            ->leftJoin('countries', 'countries.id', '=', 'legal_entities.country_id')
            ->leftJoin('employee_assignments as ea', static function ($join): void {
                $join->on('ea.employment_id', '=', 'employments.id')
                    ->where('ea.is_primary', '=', true)
                    ->whereNull('ea.effective_to');
            })
            ->leftJoin('branches', 'branches.id', '=', 'ea.branch_id')
            ->leftJoin('departments', 'departments.id', '=', 'ea.department_id')
            ->leftJoin('job_positions', 'job_positions.id', '=', 'ea.job_position_id')
            ->leftJoin('assignment_managers as am', static function ($join): void {
                $join->on('am.employee_assignment_id', '=', 'ea.id')
                    ->where('am.reporting_type', '=', 'primary')
                    ->whereNull('am.effective_to');
            })
            ->leftJoin('employments as mgr', 'mgr.id', '=', 'am.manager_employment_id')
            ->leftJoin('persons as mgr_person', 'mgr_person.id', '=', 'mgr.person_id')
            ->leftJoin('employee_assignments as mgr_ea', static function ($join): void {
                $join->on('mgr_ea.employment_id', '=', 'mgr.id')
                    ->where('mgr_ea.is_primary', '=', true)
                    ->whereNull('mgr_ea.effective_to');
            })
            ->leftJoin('departments as mgr_dept', 'mgr_dept.id', '=', 'mgr_ea.department_id')
            ->leftJoin('job_positions as mgr_pos', 'mgr_pos.id', '=', 'mgr_ea.job_position_id')
            ->whereNull('employments.deleted_at')
            ->when($allowedEntityIds !== null, fn($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
            ->select([
                'employments.id as employment_id',
                'employments.employee_number',
                'employments.person_id',
                'employments.hire_date',
                'persons.first_name',
                'persons.middle_name',
                'persons.last_name',
                'persons.preferred_name',
                ...app(\App\Domains\EmployeeCore\Services\EmployeeDirectorySearchService::class)->emailSelectExpressions(),
                'persons.gender_code',
                'persons.marital_status',
                'persons.blood_group',
                'persons.date_of_birth',
                'legal_entities.code as company_code',
                'countries.iso2 as country_code',
                'branches.name as branch_name',
                'departments.name as department_name',
                'job_positions.title as position_title',
                'mgr.id as manager_employment_id',
                'mgr.person_id as manager_person_id',
                'mgr.employee_number as manager_employee_number',
                'mgr_person.first_name as manager_first_name',
                'mgr_person.last_name as manager_last_name',
                'mgr_dept.name as manager_department_name',
                'mgr_pos.title as manager_position_title',
            ])
            ->orderBy('employments.id')
            ->get();

        $headers = [
            // --- 31 Bulk Import Template Columns ---
            'employee_number',
            'first_name',
            'last_name',
            'preferred_name',
            'gender',
            'marital_status',
            'blood_group',
            'personal_email',
            'work_email',
            'is_manager',
            'mobile_phone',
            'company_code',
            'country_code',
            'branch_name',
            'department_name',
            'job_title',
            'reporting_manager_emp_no',
            'hire_date',
            'basic_salary',
            'gross_salary',
            'address',
            'postal_code',
            'national_id_or_tin',
            'bank_name',
            'bank_account_number',
            'swift_bic',
            'routing_code',
            'bank_branch_address',
            'emergency_contact_name',
            'emergency_contact_phone',
            'dependent_name',
            // --- Extended Complete Employee & Manager Mapping Columns ---
            'date_of_birth',
            'manager_full_name',
            'manager_work_email',
            'manager_personal_email',
            'manager_job_title',
            'manager_department',
        ];

        $filename = 'employees-complete-export-' . now('UTC')->format('Y-m-d') . '.csv';

        return response()->streamDownload(function () use ($rows, $headers): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
            fputcsv($out, $headers);

            foreach ($rows as $row) {
                $empId = (int) $row->employment_id;
                $personId = (int) $row->person_id;

                $contacts = DB::table('person_contact_details')
                    ->join('contact_types', 'contact_types.id', '=', 'person_contact_details.contact_type_id')
                    ->where('person_contact_details.person_id', $personId)
                    ->pluck('person_contact_details.value', 'contact_types.code')
                    ->all();

                $mgrContacts = [];
                if (! empty($row->manager_person_id)) {
                    $mgrContacts = DB::table('person_contact_details')
                        ->join('contact_types', 'contact_types.id', '=', 'person_contact_details.contact_type_id')
                        ->where('person_contact_details.person_id', (int) $row->manager_person_id)
                        ->pluck('person_contact_details.value', 'contact_types.code')
                        ->all();
                }

                $isManager = DB::table('assignment_managers')
                    ->where('manager_employment_id', $empId)
                    ->whereNull('effective_to')
                    ->exists();

                $comp = DB::table('employee_compensations')
                    ->where('employment_id', $empId)
                    ->orderByDesc('effective_from')
                    ->first(['basic_salary_amount', 'gross_salary_amount']);

                $addr = DB::table('person_addresses')
                    ->where('person_id', $personId)
                    ->orderByDesc('is_primary')
                    ->first(['address_line_1', 'postal_code']);

                $bank = DB::table('employee_bank_accounts')
                    ->leftJoin('banks', 'banks.id', '=', 'employee_bank_accounts.bank_id')
                    ->where('employee_bank_accounts.employment_id', $empId)
                    ->whereNull('employee_bank_accounts.deleted_at')
                    ->orderByDesc('employee_bank_accounts.is_primary')
                    ->first([
                        'banks.name as bank_name',
                        'employee_bank_accounts.encrypted_account_number',
                        'employee_bank_accounts.masked_account_number',
                        'employee_bank_accounts.swift_bic',
                        'employee_bank_accounts.country_routing_details',
                    ]);

                $bankAccNum = '';
                $routingCode = '';
                $branchAddr = '';
                if ($bank !== null) {
                    if (! empty($bank->encrypted_account_number)) {
                        try {
                            $bankAccNum = (string) \Illuminate\Support\Facades\Crypt::decryptString((string) $bank->encrypted_account_number);
                        } catch (\Throwable) {
                            $bankAccNum = (string) ($bank->masked_account_number ?? '');
                        }
                    }
                    if (! empty($bank->country_routing_details)) {
                        $details = json_decode((string) $bank->country_routing_details, true) ?: [];
                        $routingCode = trim((string) ($details['routing_code'] ?? ''));
                        $branchAddr = trim((string) ($details['bank_street_address'] ?? ''));
                        if ($routingCode === '' && ! empty($details['info'])) {
                            $info = (string) $details['info'];
                            if (preg_match('/Routing:\s*([^|]+)/', $info, $m)) {
                                $routingCode = trim($m[1]);
                            }
                            if ($branchAddr === '' && preg_match('/Branch:\s*(.+)$/', $info, $m)) {
                                $branchAddr = trim($m[1]);
                            }
                        }
                    }
                }

                $emergency = DB::table('emergency_contacts')
                    ->where('person_id', $personId)
                    ->orderByDesc('is_primary')
                    ->first(['name', 'phone']);

                $dependent = DB::table('dependents')
                    ->where('person_id', $personId)
                    ->value('full_name');

                $mgrFullName = trim(((string) ($row->manager_first_name ?? '')) . ' ' . ((string) ($row->manager_last_name ?? '')));

                fputcsv($out, [
                    (string) ($row->employee_number ?? ''),
                    (string) ($row->first_name ?? ''),
                    (string) ($row->last_name ?? ''),
                    (string) ($row->preferred_name ?? ''),
                    (string) ($row->gender_code ?? ''),
                    (string) ($row->marital_status ?? ''),
                    (string) ($row->blood_group ?? ''),
                    (string) ($contacts['personal_email'] ?? ''),
                    (string) ($contacts['work_email'] ?? ''),
                    $isManager ? 'yes' : 'no',
                    (string) ($contacts['mobile'] ?? ($contacts['mobile_phone'] ?? '')),
                    (string) ($row->company_code ?? ''),
                    (string) ($row->country_code ?? ''),
                    (string) ($row->branch_name ?? ''),
                    (string) ($row->department_name ?? ''),
                    (string) ($row->position_title ?? ''),
                    (string) ($row->manager_employee_number ?? ''),
                    (string) ($row->hire_date ?? ''),
                    $comp ? (string) ($comp->basic_salary_amount ?? '') : '',
                    $comp ? (string) ($comp->gross_salary_amount ?? '') : '',
                    $addr ? (string) ($addr->address_line_1 ?? '') : '',
                    $addr ? (string) ($addr->postal_code ?? '') : '',
                    (string) (DB::table('person_identifiers')->where('person_id', $personId)->value('masked_value') ?? ''),
                    $bank ? (string) ($bank->bank_name ?? '') : '',
                    $bankAccNum,
                    $bank ? (string) ($bank->swift_bic ?? '') : '',
                    $routingCode,
                    $branchAddr,
                    $emergency ? (string) ($emergency->name ?? '') : '',
                    $emergency ? (string) ($emergency->phone ?? '') : '',
                    (string) ($dependent ?? ''),
                    // Extended details & complete manager mapping
                    (string) ($row->date_of_birth ?? ''),
                    $mgrFullName,
                    (string) ($mgrContacts['work_email'] ?? ''),
                    (string) ($mgrContacts['personal_email'] ?? ''),
                    (string) ($row->manager_position_title ?? ''),
                    (string) ($row->manager_department_name ?? ''),
                ]);
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function bulkImport(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'employee.create');

        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt,xlsx,xls', 'max:20480'],
        ]);

        /** @var UploadedFile $file */
        $file = $request->file('file');
        $rows = $this->parseSpreadsheetRows($file);

        if ($rows === []) {
            return redirect()->back()->with('error', 'Uploaded spreadsheet or CSV file is empty.');
        }

        $rawHeaders = array_shift($rows);
        if (! is_array($rawHeaders) || $rawHeaders === []) {
            return redirect()->back()->with('error', 'Spreadsheet header row is missing.');
        }

        $headers = array_map(
            fn($h): string => strtolower(trim($this->normalizeUtf8String((string) $h))),
            $rawHeaders
        );

        $ftId = (int) DB::table('employment_types')->where('code', 'full_time')->value('id');
        $monthlyFreqId = (int) DB::table('pay_frequencies')->where('code', 'monthly')->value('id');
        $workEmailTypeId = (int) (DB::table('contact_types')->where('code', 'work_email')->value('id') ?? 0);
        $personalEmailTypeId = (int) (DB::table('contact_types')->where('code', 'personal_email')->value('id') ?? 0);

        $imported = 0;
        $updated = 0;

        DB::transaction(function () use ($rows, $headers, $user, $ftId, $monthlyFreqId, $workEmailTypeId, $personalEmailTypeId, &$imported, &$updated): void {
            foreach ($rows as $row) {
                if (! is_array($row) || count($row) < 3) {
                    continue;
                }

                $data = [];
                foreach ($headers as $idx => $col) {
                    if ($col === '') {
                        continue;
                    }
                    $data[$col] = trim($this->normalizeUtf8String((string) ($row[$idx] ?? '')));
                }

                if (($data['first_name'] ?? '') === '') {
                    continue;
                }

                // Resolve Legal Entity by company_code + country_iso2, OR country_iso2 alone, OR legal_entity_code
                $entity = null;
                $countryId = ($data['country_iso2'] ?? '') !== ''
                    ? DB::table('countries')->where('iso2', strtoupper($data['country_iso2']))->value('id')
                    : null;

                if (($data['company_code'] ?? '') !== '') {
                    $companyId = DB::table('companies')
                        ->where('code', strtoupper($data['company_code']))
                        ->orWhere('name', $data['company_code'])
                        ->value('id');
                    if ($companyId !== null) {
                        $entity = DB::table('legal_entities')
                            ->where('company_id', (int) $companyId)
                            ->when($countryId !== null, fn($q) => $q->where('country_id', (int) $countryId))
                            ->first();
                    }
                }
                if ($entity === null && ($data['legal_entity_code'] ?? '') !== '') {
                    $entity = DB::table('legal_entities')->where('code', $data['legal_entity_code'])->first();
                }
                if ($entity === null && $countryId !== null) {
                    $entity = DB::table('legal_entities')
                        ->where('country_id', (int) $countryId)
                        ->orderBy('id')
                        ->first();
                }
                if ($entity === null) {
                    $entity = DB::table('legal_entities')->first();
                }
                if ($entity === null) {
                    continue;
                }

                // Resolve Branch inside this Legal Entity first, or across parent/group entities by exact code/name
                $branchInput = trim((string) ($data['branch_name'] ?? ($data['branch_code'] ?? '')));
                $branch = null;
                if ($branchInput !== '') {
                    $branch = DB::table('branches')
                        ->where('legal_entity_id', $entity->id)
                        ->whereNull('deleted_at')
                        ->where(static function ($q) use ($branchInput): void {
                            $q->where('code', $branchInput)->orWhere('name', $branchInput);
                        })
                        ->first();

                    if ($branch === null) {
                        $branch = DB::table('branches')
                            ->whereNull('deleted_at')
                            ->where(static function ($q) use ($branchInput): void {
                                $q->where('code', $branchInput)->orWhere('name', $branchInput);
                            })
                            ->first();
                    }
                }
                if ($branch === null && $branchInput === '') {
                    $branch = DB::table('branches')->where('legal_entity_id', $entity->id)->whereNull('deleted_at')->first();
                }

                if ($branch === null) {
                    $brCode = $this->sequenceService->generateOrgUnitCode('branches', 'BR', $branchInput !== '' ? $branchInput : null);
                    $brId = DB::table('branches')->insertGetId([
                        'uuid' => (string) Str::uuid(),
                        'legal_entity_id' => (int) $entity->id,
                        'country_id' => (int) $entity->country_id,
                        'code' => $brCode,
                        'name' => $branchInput !== '' ? $branchInput : $brCode,
                        'timezone' => (string) $entity->timezone,
                        'status' => 'active',
                        'created_at' => now('UTC'),
                        'updated_at' => now('UTC'),
                    ]);
                    $branch = (object) ['id' => $brId];
                }

                // Look up department inside this Legal Entity first, then fall back to Global HQ (parent company) departments
                $deptInput = trim((string) ($data['department_name'] ?? ($data['department_code'] ?? '')));
                $dept = null;
                if ($deptInput !== '') {
                    $dept = DB::table('departments')
                        ->where('legal_entity_id', $entity->id)
                        ->whereNull('deleted_at')
                        ->where(static function ($q) use ($deptInput): void {
                            $q->where('code', $deptInput)->orWhere('name', $deptInput);
                        })
                        ->first();

                    if ($dept === null) {
                        $dept = DB::table('departments')
                            ->join('legal_entities', 'legal_entities.id', '=', 'departments.legal_entity_id')
                            ->join('companies', 'companies.id', '=', 'legal_entities.company_id')
                            ->where('companies.company_type', '=', 'parent')
                            ->whereNull('departments.deleted_at')
                            ->where(static function ($q) use ($deptInput): void {
                                $q->where('departments.code', $deptInput)->orWhere('departments.name', $deptInput);
                            })
                            ->select(['departments.*'])
                            ->first();
                    }
                }
                if ($dept === null && $deptInput === '') {
                    $dept = DB::table('departments')->whereNull('deleted_at')->first();
                }

                if ($dept === null) {
                    $deptCode = $this->sequenceService->generateOrgUnitCode('departments', 'DEPT', $deptInput !== '' ? $deptInput : null);
                    $deptId = DB::table('departments')->insertGetId([
                        'uuid' => (string) Str::uuid(),
                        'legal_entity_id' => (int) $entity->id,
                        'branch_id' => (int) $branch->id,
                        'code' => $deptCode,
                        'name' => $deptInput !== '' ? $deptInput : $deptCode,
                        'status' => 'active',
                        'created_at' => now('UTC'),
                        'updated_at' => now('UTC'),
                    ]);
                    $dept = (object) ['id' => $deptId];
                }

                // Exact lookup for Job Position by title or code — NEVER fall back to an unrelated position when a title is specified!
                $posInput = trim((string) ($data['position_title'] ?? ($data['position_code'] ?? '')));
                $pos = null;
                if ($posInput !== '') {
                    $pos = DB::table('job_positions')
                        ->where('legal_entity_id', $entity->id)
                        ->whereNull('deleted_at')
                        ->where(static function ($q) use ($posInput): void {
                            $q->whereRaw('LOWER(title) = ?', [strtolower($posInput)])
                                ->orWhereRaw('LOWER(code) = ?', [strtolower($posInput)]);
                        })
                        ->first();
                } else {
                    $pos = DB::table('job_positions')
                        ->where('legal_entity_id', $entity->id)
                        ->whereNull('deleted_at')
                        ->first();
                }

                if ($pos === null) {
                    $titleToCreate = $posInput !== '' ? $posInput : 'Associate';
                    $posCode = $this->sequenceService->generateOrgUnitCode('job_positions', 'POS', $titleToCreate);
                    $posId = DB::table('job_positions')->insertGetId([
                        'uuid' => (string) Str::uuid(),
                        'legal_entity_id' => (int) $entity->id,
                        'department_id' => (int) $dept->id,
                        'code' => $posCode,
                        'title' => $titleToCreate,
                        'headcount_limit' => 200,
                        'status' => 'active',
                        'created_at' => now('UTC'),
                        'updated_at' => now('UTC'),
                    ]);
                    $pos = (object) ['id' => $posId];
                }

                $mgrEmpId = null;
                if (($data['reporting_manager_emp_no'] ?? '') !== '') {
                    $mgrEmpId = DB::table('employments')
                        ->where('employee_number', $data['reporting_manager_emp_no'])
                        ->whereNull('deleted_at')
                        ->value('id');
                }

                // Match existing employee by employee_number, work_email, or personal_email to avoid duplicates
                $rawEmpNumber = trim((string) ($data['employee_number'] ?? ''));
                $workEmail = strtolower(trim((string) ($data['work_email'] ?? '')));
                $personalEmail = strtolower(trim((string) ($data['personal_email'] ?? '')));

                $existingEmployment = null;
                if ($rawEmpNumber !== '') {
                    $existingEmployment = Employment::where('employee_number', $rawEmpNumber)
                        ->whereNull('deleted_at')
                        ->first();
                }
                if ($existingEmployment === null && $workEmail !== '') {
                    $matchedPersonId = DB::table('users')
                        ->whereRaw('LOWER(email) = ?', [$workEmail])
                        ->whereNotNull('person_id')
                        ->value('person_id');

                    if ($matchedPersonId === null && $workEmailTypeId > 0) {
                        $matchedPersonId = DB::table('person_contact_details')
                            ->where('contact_type_id', $workEmailTypeId)
                            ->whereRaw('LOWER(value) = ?', [$workEmail])
                            ->value('person_id');
                    }

                    if ($matchedPersonId !== null) {
                        $existingEmployment = Employment::where('person_id', (int) $matchedPersonId)
                            ->whereNull('deleted_at')
                            ->first();
                    }
                }
                if ($existingEmployment === null && $personalEmail !== '' && $personalEmailTypeId > 0) {
                    $matchedPersonId = DB::table('person_contact_details')
                        ->where('contact_type_id', $personalEmailTypeId)
                        ->whereRaw('LOWER(value) = ?', [$personalEmail])
                        ->value('person_id');

                    if ($matchedPersonId !== null) {
                        $existingEmployment = Employment::where('person_id', (int) $matchedPersonId)
                            ->whereNull('deleted_at')
                            ->first();
                    }
                }

                $isNew = $existingEmployment === null;

                if ($isNew) {
                    $empNumber = $rawEmpNumber !== ''
                        ? $rawEmpNumber
                        : $this->sequenceService->nextEmployeeNumber((int) $dept->id, (int) $entity->id);

                    $isManagerFlag = in_array(strtolower($data['is_manager'] ?? ''), ['1', 'true', 'yes', 'y', 'manager'], true);

                    $employment = $this->lifecycleService->hireEmployee([
                        'first_name' => $data['first_name'],
                        'last_name' => $data['last_name'] !== '' ? $data['last_name'] : null,
                        'gender_code' => $data['gender_code'] !== '' ? $data['gender_code'] : null,
                        'marital_status' => $data['marital_status'] !== '' ? $data['marital_status'] : null,
                        'personal_email' => $personalEmail !== '' ? $personalEmail : null,
                        'work_email' => $workEmail !== '' ? $workEmail : null,
                        'create_user_account' => true,
                        'is_manager' => $isManagerFlag,
                        'legal_entity_id' => (int) $entity->id,
                        'employee_number' => $empNumber,
                        'employment_type_id' => $ftId,
                        'hire_date' => $data['hire_date'] !== '' ? $data['hire_date'] : now('UTC')->toDateString(),
                        'branch_id' => (int) $branch->id,
                        'department_id' => (int) $dept->id,
                        'job_position_id' => (int) $pos->id,
                        'manager_employment_id' => $mgrEmpId !== null ? (int) $mgrEmpId : null,
                    ], $user->id);
                } else {
                    $employment = $existingEmployment;
                    $now = now('UTC');
                    $newEntityId = (int) $entity->id;

                    // Sync legal_entity_id safely across composite FK (employments -> employee_compensations / payroll_run_employees)
                    if ((int) $employment->legal_entity_id !== $newEntityId) {
                        DB::statement('SET FOREIGN_KEY_CHECKS=0');
                        try {
                            DB::table('employments')
                                ->where('id', $employment->id)
                                ->update([
                                    'legal_entity_id' => $newEntityId,
                                    'hire_date' => $data['hire_date'] !== '' ? $data['hire_date'] : $employment->hire_date,
                                    'updated_at' => $now,
                                ]);
                            DB::table('employee_compensations')
                                ->where('employment_id', $employment->id)
                                ->update(['legal_entity_id' => $newEntityId, 'updated_at' => $now]);
                            DB::table('payroll_run_employees')
                                ->where('employment_id', $employment->id)
                                ->update(['legal_entity_id' => $newEntityId, 'updated_at' => $now]);
                        } finally {
                            DB::statement('SET FOREIGN_KEY_CHECKS=1');
                        }
                        $employment->legal_entity_id = $newEntityId;
                    } elseif ($data['hire_date'] !== '') {
                        $employment->update([
                            'hire_date' => $data['hire_date'],
                        ]);
                    }

                    $activeAssignment = DB::table('employee_assignments')
                        ->where('employment_id', $employment->id)
                        ->where('is_primary', true)
                        ->whereNull('effective_to')
                        ->first();

                    if ($activeAssignment !== null) {
                        DB::table('employee_assignments')
                            ->where('id', $activeAssignment->id)
                            ->update([
                                'legal_entity_id' => $newEntityId,
                                'branch_id' => (int) $branch->id,
                                'department_id' => (int) $dept->id,
                                'job_position_id' => (int) $pos->id,
                                'updated_at' => $now,
                            ]);

                        if ($mgrEmpId !== null) {
                            DB::table('assignment_managers')->updateOrInsert(
                                ['employee_assignment_id' => $activeAssignment->id, 'reporting_type' => 'primary'],
                                ['manager_employment_id' => (int) $mgrEmpId, 'updated_at' => $now, 'created_at' => $now]
                            );
                        }
                    }
                }

                DB::table('persons')->where('id', $employment->person_id)->update([
                    'first_name' => $data['first_name'],
                    'last_name' => $data['last_name'] !== '' ? $data['last_name'] : null,
                    'preferred_name' => $data['preferred_name'] !== '' ? $data['preferred_name'] : null,
                    'gender_code' => $data['gender_code'] !== '' ? $data['gender_code'] : null,
                    'marital_status' => $data['marital_status'] !== '' ? $data['marital_status'] : null,
                    'blood_group' => $data['blood_group'] !== '' ? $data['blood_group'] : null,
                    'updated_at' => now('UTC'),
                ]);

                if ($workEmail !== '') {
                    $this->upsertPersonContact($employment->person_id, 'work_email', $workEmail, true);
                }

                if ($personalEmail !== '') {
                    $this->upsertPersonContact($employment->person_id, 'personal_email', $personalEmail, true);
                }

                if (($data['personal_phone'] ?? '') !== '') {
                    $this->upsertPersonContact($employment->person_id, 'mobile', $data['personal_phone'], true);
                }

                if (($data['tax_id'] ?? '') !== '') {
                    $this->storePersonIdentifierByCode(
                        (int) $employment->person_id,
                        (int) $entity->country_id,
                        'tax_id',
                        'Tax ID / TIN',
                        $data['tax_id']
                    );
                }

                if (($data['address_line_1'] ?? '') !== '') {
                    $addrTypeId = (int) (DB::table('address_types')->where('code', 'permanent')->value('id')
                        ?? DB::table('address_types')->insertGetId(['code' => 'permanent', 'name' => 'Permanent', 'created_at' => now('UTC'), 'updated_at' => now('UTC')]));
                    DB::table('person_addresses')->updateOrInsert(
                        ['person_id' => $employment->person_id, 'address_type_id' => $addrTypeId],
                        [
                            'country_id' => (int) $entity->country_id,
                            'address_line_1' => $data['address_line_1'],
                            'postal_code' => ($data['postal_code'] ?? '') !== '' ? $data['postal_code'] : null,
                            'is_primary' => true,
                            'created_at' => now('UTC'),
                            'updated_at' => now('UTC'),
                        ]
                    );
                }

                if (($data['bank_name'] ?? '') !== '' && ($data['bank_account'] ?? '') !== '') {
                    $rawAcct = preg_replace('/\s+/', '', trim($data['bank_account'])) ?? trim($data['bank_account']);
                    $acctHash = hash('sha256', $rawAcct);
                    $alreadyExists = DB::table('employee_bank_accounts')
                        ->where('employment_id', (int) $employment->id)
                        ->where('account_number_hash', $acctHash)
                        ->whereNull('deleted_at')
                        ->exists();

                    if (! $alreadyExists) {
                        $holderName = trim($data['first_name'] . ' ' . ($data['last_name'] ?? ''));
                        $this->storeOnboardingBankAccount(
                            (int) $employment->id,
                            (int) $entity->country_id,
                            (int) $entity->base_currency_id,
                            $holderName,
                            $data['bank_name'],
                            $data['bank_account'],
                            $data['bank_swift_address'] ?? null,
                            $data['bank_routing_code'] ?? null,
                            $data['bank_street_address'] ?? null
                        );
                    }
                }

                if (($data['gross_salary'] ?? '') !== '' && is_numeric($data['gross_salary'])) {
                    $basic = is_numeric($data['basic_salary'] ?? '') ? (float) $data['basic_salary'] : (float) $data['gross_salary'];
                    $gross = (float) $data['gross_salary'];

                    $currentComp = EmployeeCompensation::where('employment_id', $employment->id)
                        ->where('status', 'active')
                        ->first();

                    if ($currentComp === null || (float) $currentComp->gross_salary_amount !== $gross || (float) $currentComp->basic_salary_amount !== $basic) {
                        if ($currentComp !== null) {
                            $currentComp->update([
                                'effective_to' => CarbonImmutable::now('UTC')->subDay()->toDateString(),
                                'status' => 'superseded',
                            ]);
                        }

                        $structure = SalaryStructure::firstOrCreate(
                            ['legal_entity_id' => (int) $entity->id, 'code' => "STD-{$entity->code}"],
                            ['pay_frequency_id' => $monthlyFreqId, 'currency_id' => (int) $entity->base_currency_id, 'name' => "{$entity->legal_name} Standard", 'is_active' => true]
                        );
                        EmployeeCompensation::create([
                            'employment_id' => $employment->id,
                            'legal_entity_id' => (int) $entity->id,
                            'salary_structure_id' => $structure->id,
                            'pay_frequency_id' => $monthlyFreqId,
                            'currency_id' => (int) $entity->base_currency_id,
                            'basic_salary_amount' => $basic,
                            'gross_salary_amount' => $gross,
                            'effective_from' => $data['hire_date'] !== '' ? $data['hire_date'] : now('UTC')->toDateString(),
                            'status' => 'active',
                        ]);
                    }
                }

                if (($data['emergency_name'] ?? '') !== '' && ($data['emergency_phone'] ?? '') !== '') {
                    DB::table('emergency_contacts')->updateOrInsert(
                        ['person_id' => $employment->person_id, 'name' => $data['emergency_name']],
                        [
                            'relationship_id' => $this->resolveRelationshipId('Spouse'),
                            'phone' => $data['emergency_phone'],
                            'is_primary' => true,
                            'created_at' => now('UTC'),
                            'updated_at' => now('UTC'),
                        ]
                    );
                }

                if (($data['dependent_name'] ?? '') !== '') {
                    DB::table('dependents')->updateOrInsert(
                        ['person_id' => $employment->person_id, 'full_name' => $data['dependent_name']],
                        [
                            'relationship_id' => $this->resolveRelationshipId('Child'),
                            'is_insurance_beneficiary' => true,
                            'created_at' => now('UTC'),
                            'updated_at' => now('UTC'),
                        ]
                    );
                }

                if ($isNew) {
                    $imported++;
                } else {
                    $updated++;
                }
            }
        });

        app(\App\Domains\EmployeeCore\Services\EmployeeAccountProvisioningService::class)->repairExistingEmployeeAccounts();

        return redirect()->back()->with('success', "Bulk import completed without duplicates: {$imported} new employee(s) onboarded, {$updated} existing employee(s) updated with exact job titles.");
    }

    /**
     * Parse both Excel (.xlsx, .xls) and CSV (.csv, .txt) spreadsheets into rows.
     *
     * @return array<int, array<int, mixed>>
     */
    private function parseSpreadsheetRows(UploadedFile $file): array
    {
        $ext = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: '');
        $path = $file->getRealPath();
        abort_if($path === false || ! file_exists($path), 422, 'Unable to read uploaded spreadsheet file.');

        if (in_array($ext, ['xlsx', 'xls'], true)) {
            $spreadsheet = IOFactory::load($path);
            $sheet = $spreadsheet->getActiveSheet();

            return $sheet->toArray(null, true, true, false);
        }

        // For CSV/TXT: read raw bytes, strip UTF-8 BOM, convert Windows-1252/CP1252 to clean UTF-8
        $raw = (string) file_get_contents($path);
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;
        $cleanUtf8 = $this->normalizeUtf8String($raw);

        $stream = fopen('php://temp', 'r+');
        abort_if($stream === false, 422, 'Unable to open temporary CSV stream.');
        fwrite($stream, $cleanUtf8);
        rewind($stream);

        $rows = [];
        while (($row = fgetcsv($stream)) !== false) {
            $rows[] = $row;
        }
        fclose($stream);

        return $rows;
    }

    /**
     * Convert Windows-1252 / CP1252 / ISO-8859-1 bytes (such as 0x96 en-dash) into valid UTF-8.
     */
    private function normalizeUtf8String(string $value): string
    {
        if ($value === '') {
            return '';
        }

        $value = preg_replace('/^\xEF\xBB\xBF/', '', $value) ?? $value;

        if (! mb_check_encoding($value, 'UTF-8')) {
            $converted = @mb_convert_encoding($value, 'UTF-8', 'Windows-1252');
            if (is_string($converted) && $converted !== '') {
                $value = $converted;
            }
        }

        // Strip any remaining invalid UTF-8 sequences so MySQL utf8mb4 never rejects a row
        $sanitized = @iconv('UTF-8', 'UTF-8//IGNORE', $value);

        return is_string($sanitized) ? $sanitized : $value;
    }

    public function destroy(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $employment = Employment::where('uuid', $uuid)->firstOrFail();
        $this->scopeService->authorizePermission($user, 'employee.terminate', $employment->legal_entity_id);

        $employment->delete();
        app(\App\Domains\EmployeeCore\Services\EmployeeUserLifecycleSyncService::class)->syncEmployeeDeleted($employment);

        return redirect()->route('employees.index')->with('success', "Employee {$employment->employee_number} archived/deleted.");
    }

    public function deleteSubRecord(Request $request, string $uuid, string $type, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $employment = Employment::where('uuid', $uuid)->firstOrFail();
        $this->scopeService->authorizePermission($user, 'employee.update', $employment->legal_entity_id);

        match ($type) {
            'contact' => DB::table('person_contact_details')->where('id', $id)->where('person_id', $employment->person_id)->delete(),
            'address' => DB::table('person_addresses')->where('id', $id)->where('person_id', $employment->person_id)->delete(),
            'emergency' => DB::table('emergency_contacts')->where('id', $id)->where('person_id', $employment->person_id)->delete(),
            'dependent' => DB::table('dependents')->where('id', $id)->where('person_id', $employment->person_id)->delete(),
            default => abort(404),
        };

        return redirect()->back()->with('success', ucfirst($type) . ' record removed.');
    }

    public function create(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'employee.create');

        $isManagerOnly = $this->scopeService->isManagerOnly($user);
        $managedIds = $isManagerOnly ? $this->scopeService->managedEmploymentIds($user) : [];
        $allowedEntityIds = $isManagerOnly ? null : $this->scopeService->allowedLegalEntityIds($user);

        return Inertia::render('Employees/Create', [
            'nextEmployeeNumbers' => $this->sequenceService->previewMapForDepartments(),
            'legalEntities' => DB::table('legal_entities')
                ->join('companies', 'companies.id', '=', 'legal_entities.company_id')
                ->when($allowedEntityIds !== null, fn($q) => $q->whereIn('legal_entities.id', $allowedEntityIds))
                ->select(['legal_entities.id', 'legal_entities.code', 'legal_entities.legal_name', 'legal_entities.country_id', 'legal_entities.timezone', 'companies.name as company_name'])
                ->orderBy('companies.name')
                ->get(),
            'branches' => DB::table('branches')
                ->when($allowedEntityIds !== null, fn($q) => $q->whereIn('legal_entity_id', $allowedEntityIds))
                ->select(['id', 'legal_entity_id', 'code', 'name'])
                ->get(),
            'departments' => DB::table('departments')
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
                    'companies.name as company_name',
                    'companies.company_type',
                ])
                ->orderByRaw("CASE WHEN companies.company_type = 'parent' THEN 0 ELSE 1 END")
                ->orderBy('departments.name')
                ->get(),
            'jobPositions' => DB::table('job_positions')
                ->whereNull('deleted_at')
                ->select(['id', 'title'])
                ->orderBy('title')
                ->get(),
            'employmentTypes' => DB::table('employment_types')->select(['id', 'code', 'name'])->get(),
            'documentTypes' => DB::table('document_types')->select(['id', 'code', 'name', 'has_expiry'])->orderBy('name')->get(),
            'countries' => DB::table('countries')->select(['id', 'iso2', 'name'])->get(),
            'availableManagers' => $this->resolveAvailableManagers(),
            'existingPersonsPage' => ($existingPersonsPage = app(\App\Domains\EmployeeCore\Services\ExistingPersonLookupService::class)->paginateLinkablePersons($user, '', 1)),
            'hireFormPolicy' => app(\App\Domains\EmployeeCore\Services\ExistingPersonLookupService::class)->settings(),
            'existingPersons' => $existingPersonsPage['data'],
        ]);
    }

    private function resolveAvailableManagers(?int $excludeEmploymentId = null)
    {
        $managerRoleCodes = [
            'country_hr_manager',
            'branch_hr_manager',
            'department_manager',
            'reporting_manager',
        ];

        $roleManagerPersonIds = DB::table('user_roles')
            ->join('roles', 'roles.id', '=', 'user_roles.role_id')
            ->join('users', 'users.id', '=', 'user_roles.user_id')
            ->whereIn('roles.code', $managerRoleCodes)
            ->whereNull('user_roles.effective_to')
            ->whereNull('users.deleted_at')
            ->whereNotNull('users.person_id')
            ->distinct()
            ->pluck('users.person_id');

        $assignedManagerEmpIds = DB::table('assignment_managers')
            ->whereNull('effective_to')
            ->distinct()
            ->pluck('manager_employment_id');

        $query = DB::table('employments')
            ->join('persons', 'persons.id', '=', 'employments.person_id')
            ->whereNull('employments.deleted_at')
            ->when($excludeEmploymentId !== null, static function ($q) use ($excludeEmploymentId): void {
                $q->where('employments.id', '!=', $excludeEmploymentId);
            });

        if ($roleManagerPersonIds->isNotEmpty() || $assignedManagerEmpIds->isNotEmpty()) {
            $query->where(static function ($q) use ($roleManagerPersonIds, $assignedManagerEmpIds): void {
                if ($roleManagerPersonIds->isNotEmpty()) {
                    $q->whereIn('employments.person_id', $roleManagerPersonIds);
                }
                if ($assignedManagerEmpIds->isNotEmpty()) {
                    $method = $roleManagerPersonIds->isNotEmpty() ? 'orWhereIn' : 'whereIn';
                    $q->{$method}('employments.id', $assignedManagerEmpIds);
                }
            });
        }

        return $query
            ->select([
                'employments.id',
                'employments.employee_number',
                'persons.first_name',
                'persons.last_name',
            ])
            ->orderBy('employments.employee_number')
            ->get();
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
            'gender_code' => ['nullable', 'string', 'max:30'],
            'marital_status' => ['nullable', 'string', 'max:30'],
            'blood_group' => ['nullable', 'string', 'max:10'],
            'identifier_type_id' => ['nullable', 'integer', 'exists:identifier_types,id'],
            'identifier_value' => ['nullable', 'string', 'max:100'],
            'tax_id' => ['nullable', 'string', 'max:100'],
            'personal_email' => ['required_without:work_email', 'nullable', 'email', 'max:255'],
            'work_email' => ['nullable', 'email', 'max:255'],
            'personal_phone' => ['nullable', 'string', 'max:50'],
            'address_country_id' => ['nullable', 'integer', 'exists:countries,id'],
            'address_line_1' => ['nullable', 'string', 'max:255'],
            'postal_code' => ['nullable', 'string', 'max:30'],
            'bank_name' => ['nullable', 'string', 'max:150'],
            'bank_account' => ['nullable', 'string', 'max:100'],
            'bank_swift_address' => ['nullable', 'string', 'max:50'],
            'bank_routing_code' => ['nullable', 'string', 'max:60'],
            'bank_street_address' => ['nullable', 'string', 'max:255'],
            'emergency_name' => ['nullable', 'string', 'max:150'],
            'emergency_relationship' => ['nullable', 'string', 'max:60'],
            'emergency_phone' => ['nullable', 'string', 'max:40'],
            'dependent_name' => ['nullable', 'string', 'max:150'],
            'dependent_relationship' => ['nullable', 'string', 'max:60'],
            'legal_entity_id' => ['required', 'integer', 'exists:legal_entities,id'],
            'employee_number' => ['nullable', 'string', 'max:50'],
            'employment_type_id' => ['required', 'integer', 'exists:employment_types,id'],
            'hire_date' => ['required', 'date'],
            'employment_start_date' => ['nullable', 'date'],
            'probation_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'department_id' => ['required', 'integer', 'exists:departments,id'],
            'job_position_id' => ['required', 'integer', 'exists:job_positions,id'],
            'manager_employment_id' => ['nullable', 'integer', 'exists:employments,id'],
            'manager_employment_ids' => ['nullable', 'array'],
            'manager_employment_ids.*' => ['integer', 'exists:employments,id'],
            'create_user_account' => ['nullable', 'boolean'],
            'is_manager' => ['nullable', 'boolean'],
            'redirect_to_offer_letter' => ['nullable', 'boolean'],
            'photo' => ['nullable', 'image', 'max:4096'],
            'documents' => ['nullable', 'array'],
            'documents.*.document_type_id' => ['nullable', 'integer', 'exists:document_types,id'],
            'documents.*.title' => ['nullable', 'string', 'max:200'],
            'documents.*.document_number' => ['nullable', 'string', 'max:100'],
            'documents.*.expiry_date' => ['nullable', 'date'],
            'documents.*.file' => ['nullable', 'file', 'max:10240'],
        ]);

        $this->scopeService->authorizePermission($user, 'employee.create', (int) $validated['legal_entity_id']);

        if (trim((string) ($validated['employee_number'] ?? '')) === '') {
            $validated['employee_number'] = $this->sequenceService->nextEmployeeNumber((int) $validated['department_id'], (int) $validated['legal_entity_id']);
        }

        $hireFormPolicy = app(\App\Domains\EmployeeCore\Services\ExistingPersonLookupService::class)->settings();
        $validated['create_user_account'] = ! empty($hireFormPolicy['show_auto_create_login'])
            ? (array_key_exists('create_user_account', $validated)
                ? $request->boolean('create_user_account')
                : ! empty($hireFormPolicy['default_auto_create_login']))
            : false;
        $validated['is_manager'] = ! empty($validated['is_manager']);

        $employment = $this->lifecycleService->hireEmployee($validated, $user->id);
        $entityRow = DB::table('legal_entities')->where('id', (int) $validated['legal_entity_id'])->first();

        DB::table('persons')->where('id', $employment->person_id)->update([
            'preferred_name' => $validated['preferred_name'] ?? null,
            'blood_group' => $validated['blood_group'] ?? null,
            'updated_at' => now('UTC'),
        ]);

        if (! empty($validated['personal_email'])) {
            $this->upsertPersonContact($employment->person_id, 'personal_email', $validated['personal_email'], true);
        }

        if (! empty($validated['personal_phone'])) {
            $this->upsertPersonContact($employment->person_id, 'mobile', $validated['personal_phone'], true);
        }

        if (! empty($validated['identifier_value']) && $entityRow !== null) {
            $this->storePersonIdentifierByCode(
                (int) $employment->person_id,
                (int) $entityRow->country_id,
                'national_id',
                'National ID / SSN / Passport',
                $validated['identifier_value']
            );
        }

        if (! empty($validated['tax_id']) && $entityRow !== null) {
            $this->storePersonIdentifierByCode(
                (int) $employment->person_id,
                (int) $entityRow->country_id,
                'tax_id',
                'Tax ID / TIN',
                $validated['tax_id']
            );
        }

        if (! empty($validated['bank_name']) && ! empty($validated['bank_account']) && $entityRow !== null) {
            $personRow = DB::table('persons')->where('id', $employment->person_id)->first();
            $holderName = trim(($personRow->first_name ?? '') . ' ' . ($personRow->last_name ?? ''));
            $this->storeOnboardingBankAccount(
                (int) $employment->id,
                (int) $entityRow->country_id,
                (int) $entityRow->base_currency_id,
                $holderName,
                $validated['bank_name'],
                $validated['bank_account'],
                $validated['bank_swift_address'] ?? null,
                $validated['bank_routing_code'] ?? null,
                $validated['bank_street_address'] ?? null
            );
        }

        $photo = $request->file('photo');
        if ($photo instanceof UploadedFile) {
            $key = 'avatars/' . $employment->uuid . '.' . $photo->getClientOriginalExtension();
            $photo->storeAs('avatars', basename($key), 'local');
            DB::table('persons')->where('id', $employment->person_id)->update(['profile_photo_path' => $key]);
        }

        $uploadedDocsCount = 0;
        $rawDocs = $request->input('documents', []);
        if (is_array($rawDocs)) {
            foreach ($rawDocs as $idx => $docMeta) {
                $docFile = $request->file("documents.{$idx}.file");
                if (! ($docFile instanceof UploadedFile) || ! is_array($docMeta)) {
                    continue;
                }
                $docTypeId = (int) ($docMeta['document_type_id'] ?? 0);
                if ($docTypeId === 0) {
                    $docTypeId = (int) (DB::table('document_types')->value('id') ?? 1);
                }
                $docTitle = trim((string) ($docMeta['title'] ?? ''));
                if ($docTitle === '') {
                    $docTitle = pathinfo($docFile->getClientOriginalName(), PATHINFO_FILENAME);
                }

                $this->documentService->uploadDocument($employment, $docFile, [
                    'document_type_id' => $docTypeId,
                    'title' => $docTitle,
                    'document_number' => $docMeta['document_number'] ?? null,
                    'expiry_date' => $docMeta['expiry_date'] ?? null,
                ], $user->id);
                $uploadedDocsCount++;
            }
        }

        if (! empty($validated['address_line_1']) && ! empty($validated['address_country_id'])) {
            $addrTypeId = (int) (DB::table('address_types')->where('code', 'permanent')->value('id')
                ?? DB::table('address_types')->insertGetId(['code' => 'permanent', 'name' => 'Permanent', 'created_at' => now('UTC'), 'updated_at' => now('UTC')]));
            DB::table('person_addresses')->insert([
                'person_id' => $employment->person_id,
                'address_type_id' => $addrTypeId,
                'country_id' => (int) $validated['address_country_id'],
                'address_line_1' => $validated['address_line_1'],
                'postal_code' => $validated['postal_code'] ?? null,
                'is_primary' => true,
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]);
        }

        if (! empty($validated['emergency_name']) && ! empty($validated['emergency_phone'])) {
            DB::table('emergency_contacts')->insert([
                'person_id' => $employment->person_id,
                'name' => $validated['emergency_name'],
                'relationship_id' => $this->resolveRelationshipId($validated['emergency_relationship'] ?? 'Spouse'),
                'phone' => $validated['emergency_phone'],
                'is_primary' => true,
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]);
        }

        if (! empty($validated['dependent_name'])) {
            DB::table('dependents')->insert([
                'person_id' => $employment->person_id,
                'full_name' => $validated['dependent_name'],
                'relationship_id' => $this->resolveRelationshipId($validated['dependent_relationship'] ?? 'Child'),
                'is_insurance_beneficiary' => true,
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]);
        }

        $loginEmail = trim((string) ($validated['work_email'] ?? '')) ?: trim((string) ($validated['personal_email'] ?? ''));
        $defaultPwd = $validated['is_manager'] ? '654321' : '123456';
        $roleLabel = $validated['is_manager'] ? 'Manager + ESS' : 'Employee ESS';
        $loginNote = ($validated['create_user_account'] && $loginEmail !== '')
            ? " · Dashboard Login ({$roleLabel}): {$loginEmail} / Password: {$defaultPwd}"
            : '';
        $docMsg = $uploadedDocsCount > 0 ? " with {$uploadedDocsCount} encrypted document(s)" : '';

        if (! empty($validated['redirect_to_offer_letter'])) {
            return redirect()
                ->route('recruitment.index', ['employment_id' => $employment->id])
                ->with('success', "Employee {$employment->employee_number} onboarded{$docMsg}{$loginNote}.");
        }

        return redirect()
            ->route('employees.show', $employment->uuid)
            ->with('success', "Employee {$employment->employee_number} onboarded{$docMsg}{$loginNote}.");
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

        $isDirectOrIndirectReport = $this->scopeService->isManagerOnly($user) && in_array((int) $employment->id, $this->scopeService->managedEmploymentIds($user), true);
        if ($isDirectOrIndirectReport) {
            $this->scopeService->authorizePermission($user, 'employee.view');
        } else {
            $isManagedReport = $this->scopeService->isManagerOnly($user) && in_array((int) $employment->id, $this->scopeService->managedEmploymentIds($user), true);
            if ($isManagedReport) {
                $this->scopeService->authorizePermission($user, 'employee.view');
            } else {
                $this->scopeService->authorizePermission($user, 'employee.view', $employment->legal_entity_id);
            }
        }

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
                'display_value' => (static function () use ($canViewUnmaskedPii, $row): ?string {
                    if (! $canViewUnmaskedPii) {
                        return $row->masked_value;
                    }
                    try {
                        return $row->encrypted_value;
                    } catch (\Throwable) {
                        return $row->masked_value;
                    }
                })(),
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
                'account_number_masked' => (static function () use ($canViewUnmaskedBank, $acct): ?string {
                    if (! $canViewUnmaskedBank) {
                        return $acct->masked_account_number;
                    }
                    try {
                        return $acct->encrypted_account_number;
                    } catch (\Throwable) {
                        return $acct->masked_account_number;
                    }
                })(),
                'routing_code' => $acct->swift_bic,
                'currency_code' => 'LOCAL',
                'is_primary' => $acct->is_primary,
                'verification_status' => $acct->verification_status,
            ];
        }

        $today = CarbonImmutable::now('UTC')->startOfDay();
        $documents = [];
        /** @var EmployeeDocument $doc */
        foreach (EmployeeDocument::with('versions')->where('employment_id', $employment->id)->orderByDesc('id')->get() as $doc) {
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

            $expiryStr = $doc->expiry_date instanceof CarbonInterface ? $doc->expiry_date->toDateString() : null;
            $daysLeft = $expiryStr !== null ? (int) $today->diffInDays(CarbonImmutable::parse($expiryStr), false) : 9999;

            $documents[] = [
                'id' => $doc->id,
                'uuid' => $doc->uuid,
                'title' => $doc->title,
                'document_type_name' => (string) (DB::table('document_types')->where('id', $doc->document_type_id)->value('name') ?? 'Document'),
                'masked_document_number' => $doc->masked_document_number,
                'current_version' => $doc->current_version_number,
                'verification_status' => (string) (DB::table('document_verification_statuses')->where('id', $doc->verification_status_id)->value('code') ?? 'pending'),
                'expiry_date' => $expiryStr,
                'days_until_expiry' => $expiryStr !== null ? $daysLeft : null,
                'is_expiring_soon' => $expiryStr !== null && $daysLeft <= 60,
                'versions' => $versions,
            ];
        }

        $currentAssignment = $employment->assignments->first(
            static fn($a): bool => (bool) $a->is_primary && $a->effective_to === null
        ) ?? $employment->assignments->first();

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
            ->leftJoin('banks', 'banks.id', '=', 'employee_bank_accounts.bank_id')
            ->where('employee_payment_instructions.employment_id', $employment->id)
            ->select([
                'employee_payment_instructions.id',
                'employee_payment_instructions.allocation_type as split_type',
                'employee_payment_instructions.allocation_value as split_value',
                'employee_payment_instructions.priority_order',
                DB::raw("COALESCE(banks.name, 'Bank') as bank_name"),
                'employee_bank_accounts.masked_account_number as account_number_masked',
            ])
            ->get();

        $person = $employment->person;
        $legalEntity = $employment->legalEntity;
        $statusName = (string) (DB::table('employment_statuses')->where('id', $employment->employment_status_id)->value('name') ?? 'Active');
        $statusCode = (string) (DB::table('employment_statuses')->where('id', $employment->employment_status_id)->value('code') ?? 'active');
        $typeName = (string) (DB::table('employment_types')->where('id', $employment->employment_type_id)->value('name') ?? 'Full Time');

        $customFields = $this->customFieldService->getFieldsWithValues(
            'employment',
            $employment->id,
            $legalEntity !== null ? $legalEntity->country_id : null,
            $employment->legal_entity_id
        );

        $photoPath = DB::table('persons')->where('id', $employment->person_id)->value('profile_photo_path');

        $contactRows = DB::table('person_contact_details')
            ->leftJoin('contact_types', 'contact_types.id', '=', 'person_contact_details.contact_type_id')
            ->where('person_contact_details.person_id', $employment->person_id)
            ->select([
                'person_contact_details.id',
                'contact_types.code as contact_code',
                'contact_types.name as contact_type',
                'person_contact_details.value',
                'person_contact_details.is_primary',
            ])
            ->get();

        $personalEmail = (string) ($contactRows->firstWhere('contact_code', 'personal_email')?->value ?? '');
        $workEmail = (string) ($contactRows->firstWhere('contact_code', 'work_email')?->value ?? '');
        $primaryEmailRaw = $personalEmail !== '' ? $personalEmail : $workEmail;

        $banks = DB::table('banks')
            ->join('countries', 'countries.id', '=', 'banks.country_id')
            ->select(['banks.id', 'banks.name', 'banks.code', 'countries.iso2 as country_iso2'])
            ->orderBy('banks.name')
            ->get();
        $bankAccountTypes = DB::table('bank_account_types')
            ->select(['id', 'code', 'name'])
            ->orderBy('id')
            ->get();

        return Inertia::render('Employees/Show', [
            'banks' => $banks,
            'bankAccountTypes' => $bankAccountTypes,
            'employment' => [
                'id' => $employment->id,
                'uuid' => $employment->uuid,
                'employee_number' => $employment->employee_number,
                'hire_date' => $employment->hire_date instanceof CarbonInterface ? $employment->hire_date->toDateString() : (string) $employment->hire_date,
                'work_timezone' => $employment->work_timezone,
                'legal_entity' => [
                    'id' => $employment->legal_entity_id,
                    'code' => $legalEntity !== null ? $legalEntity->code : '',
                    'legal_name' => $legalEntity !== null ? $legalEntity->legal_name : '',
                ],
                'status' => ['code' => $statusCode, 'name' => $statusName],
                'type' => ['name' => $typeName],
                'assignments' => $employment->assignments->map(static fn($a): array => [
                    'id' => $a->id,
                    'branch_id' => $a->branch_id,
                    'department_id' => $a->department_id,
                    'job_position_id' => $a->job_position_id,
                    'effective_from' => $a->effective_from instanceof CarbonInterface ? $a->effective_from->toDateString() : (string) $a->effective_from,
                    'effective_to' => $a->effective_to instanceof CarbonInterface ? $a->effective_to->toDateString() : $a->effective_to,
                    'is_current' => (bool) $a->is_primary && $a->effective_to === null,
                    'change_reason' => $a->change_reason,
                    'branch' => $a->branch !== null ? ['name' => $a->branch->name] : null,
                    'department' => $a->department !== null ? ['name' => $a->department->name] : null,
                    'job_position' => $a->jobPosition !== null ? ['title' => $a->jobPosition->title] : null,
                ])->values()->all(),
            ],
            'person' => [
                'id' => $person !== null ? $person->id : 0,
                'uuid' => $person !== null ? $person->uuid : '',
                'first_name' => $person !== null ? $person->first_name : '',
                'middle_name' => $person?->middle_name,
                'last_name' => $person?->last_name,
                'preferred_name' => $person?->preferred_name,
                'date_of_birth' => $person?->date_of_birth instanceof CarbonInterface ? $person->date_of_birth->toDateString() : null,
                'gender_code' => $person?->gender_code,
                'marital_status' => $person?->marital_status,
                'blood_group' => $person?->blood_group,
                'has_photo' => ! empty($photoPath),
                'primary_email_masked' => $primaryEmailRaw !== '' ? preg_replace('/(^.).*(@.*$)/', '$1***$2', $primaryEmailRaw) : '***@personal',
                'primary_email_unmasked' => $canViewUnmaskedPii ? $primaryEmailRaw : null,
                'primary_phone_masked' => '***-****',
            ],
            'canViewUnmasked' => $canViewUnmaskedPii,
            'identifiers' => $identifiers,
            'documents' => $documents,
            'bankAccounts' => $bankAccounts,
            'splitInstructions' => $splitInstructions,
            'bankHistory' => DB::table('bank_account_change_history')
                ->join('employee_bank_accounts', 'employee_bank_accounts.id', '=', 'bank_account_change_history.employee_bank_account_id')
                ->where('employee_bank_accounts.employment_id', $employment->id)
                ->select(['bank_account_change_history.*'])
                ->orderByDesc('bank_account_change_history.id')
                ->get(),
            'managers' => $managers,
            'contacts' => $contactRows,
            'addresses' => DB::table('person_addresses')
                ->leftJoin('address_types', 'address_types.id', '=', 'person_addresses.address_type_id')
                ->leftJoin('countries', 'countries.id', '=', 'person_addresses.country_id')
                ->where('person_addresses.person_id', $employment->person_id)
                ->select([
                    'person_addresses.id',
                    'address_types.name as address_type',
                    'person_addresses.address_line_1',
                    'person_addresses.postal_code',
                    'countries.name as country_name',
                    'person_addresses.is_primary',
                ])
                ->get(),
            'emergencyContacts' => app(\App\Domains\EmployeeCore\Services\EmployeeFamilyRecordService::class)->listEmergencyContacts((int) $employment->person_id, (string) $employment->uuid),
            'dependents' => app(\App\Domains\EmployeeCore\Services\EmployeeFamilyRecordService::class)->listDependents((int) $employment->person_id, (string) $employment->uuid),
            'references' => app(\App\Domains\EmployeeCore\Services\EmployeeReferenceService::class)->listForPerson((int) $employment->person_id),
            'contracts' => DB::table('employment_contracts')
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
                ->get(),
            'customFields' => $customFields,
            'availableManagers' => $this->resolveAvailableManagers((int) $employment->id),
            'employmentStatuses' => DB::table('employment_statuses')->select(['id', 'code', 'name'])->get(),
            'documentTypes' => DB::table('document_types')->select(['id', 'code', 'name', 'has_expiry'])->get(),
            'currencies' => DB::table('currencies')->select(['id', 'code'])->get(),
            'countries' => DB::table('countries')->select(['id', 'iso2', 'name'])->get(),
            'branches' => DB::table('branches')
                ->whereNull('deleted_at')
                ->where(static function ($q) use ($employment, $currentAssignment): void {
                    $q->where('legal_entity_id', $employment->legal_entity_id);
                    if ($currentAssignment !== null && $currentAssignment->branch_id !== null) {
                        $q->orWhere('id', (int) $currentAssignment->branch_id);
                    }
                })
                ->select(['id', 'name'])
                ->orderBy('name')
                ->get(),
            'departments' => DB::table('departments')
                ->join('legal_entities', 'legal_entities.id', '=', 'departments.legal_entity_id')
                ->join('companies', 'companies.id', '=', 'legal_entities.company_id')
                ->whereNull('departments.deleted_at')
                ->where(static function ($q) use ($employment): void {
                    $q->where('departments.legal_entity_id', $employment->legal_entity_id)
                        ->orWhere('companies.company_type', '=', 'parent');
                })
                ->select([
                    'departments.id',
                    DB::raw("CASE WHEN companies.company_type = 'parent' THEN CONCAT('[Global HQ] ', departments.name) ELSE departments.name END as name"),
                ])
                ->orderByRaw("CASE WHEN companies.company_type = 'parent' THEN 0 ELSE 1 END")
                ->orderBy('departments.name')
                ->get(),
            'jobPositions' => DB::table('job_positions')
                ->whereNull('deleted_at')
                ->where(static function ($q) use ($employment, $currentAssignment): void {
                    $q->where('legal_entity_id', $employment->legal_entity_id);
                    if ($currentAssignment !== null && $currentAssignment->job_position_id !== null) {
                        $q->orWhere('id', (int) $currentAssignment->job_position_id);
                    }
                })
                ->select(['id', 'title'])
                ->orderBy('title')
                ->get(),
            'terminationReasons' => DB::table('termination_reasons')->select(['id', 'name'])->get(),
        ]);
    }

    public function uploadPhoto(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $employment = Employment::where('uuid', $uuid)->firstOrFail();
        $this->scopeService->authorizePermission($user, 'employee.update', $employment->legal_entity_id);

        $request->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ]);

        $personUuid = (string) (DB::table('persons')->where('id', $employment->person_id)->value('uuid') ?? $employment->uuid);

        /** @var UploadedFile $photo */
        $photo = $request->file('photo');
        app(\App\Domains\EmployeeCore\Services\EmployeePhotoStorageService::class)
            ->storeUploadedForPerson((int) $employment->person_id, $photo, $personUuid);

        return redirect()->back()->with('success', 'Employee profile photograph updated across Admin and ESS.');
    }

    public function showPhoto(Request $request, string $uuid): BinaryFileResponse
    {
        /** @var User $user */
        $user = $request->user();
        $employment = Employment::where('uuid', $uuid)->firstOrFail();

        $isSelf = $user->person_id !== null && (int) $user->person_id === (int) $employment->person_id;
        if (! $isSelf) {
            $managedIds = method_exists($this->scopeService, 'managedEmploymentIdsWithDelegations')
                ? $this->scopeService->managedEmploymentIdsWithDelegations($user)
                : $this->scopeService->managedEmploymentIds($user);
            $isDirectOrIndirectReport = $this->scopeService->isManagerOnly($user) && in_array((int) $employment->id, $managedIds, true);
            if ($isDirectOrIndirectReport) {
                $this->scopeService->authorizePermission($user, 'employee.view');
            } else {
                $this->scopeService->authorizePermission($user, 'employee.view', $employment->legal_entity_id);
            }
        }

        $path = (string) (DB::table('persons')->where('id', $employment->person_id)->value('profile_photo_path') ?? '');
        $resolved = app(\App\Domains\EmployeeCore\Services\EmployeePhotoStorageService::class)->resolveFile($path);
        abort_if($resolved === null, 404);

        return response()->file($resolved['full_path'], [
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    public function updatePersonal(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $employment = Employment::where('uuid', $uuid)->firstOrFail();
        $this->scopeService->authorizePermission($user, 'employee.update', $employment->legal_entity_id);

        $validated = $request->validate([
            'preferred_name' => ['nullable', 'string', 'max:100'],
            'date_of_birth' => ['nullable', 'date'],
            'gender_code' => ['nullable', 'string', 'max:30'],
            'marital_status' => ['nullable', 'string', 'max:30'],
            'blood_group' => ['nullable', 'string', 'max:10'],
        ]);

        DB::table('persons')->where('id', $employment->person_id)->update([
            'preferred_name' => $validated['preferred_name'] ?? null,
            'date_of_birth' => $validated['date_of_birth'] ?? null,
            'gender_code' => $validated['gender_code'] ?? null,
            'marital_status' => $validated['marital_status'] ?? null,
            'blood_group' => $validated['blood_group'] ?? null,
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', 'Personal details updated.');
    }

    public function storeContact(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $employment = Employment::where('uuid', $uuid)->firstOrFail();
        $this->scopeService->authorizePermission($user, 'employee.update', $employment->legal_entity_id);

        $validated = $request->validate([
            'contact_type' => ['required', 'string', 'max:40'],
            'value' => ['required', 'string', 'max:191'],
            'is_primary' => ['boolean'],
        ]);

        $this->upsertPersonContact(
            $employment->person_id,
            $validated['contact_type'],
            $validated['value'],
            (bool) ($validated['is_primary'] ?? true)
        );

        return redirect()->back()->with('success', 'Contact detail added.');
    }

    public function storeAddress(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $employment = Employment::where('uuid', $uuid)->firstOrFail();
        $this->scopeService->authorizePermission($user, 'employee.update', $employment->legal_entity_id);

        $validated = $request->validate([
            'address_type' => ['required', 'string', 'max:40'],
            'country_id' => ['required', 'integer', 'exists:countries,id'],
            'address_line_1' => ['required', 'string', 'max:255'],
            'postal_code' => ['nullable', 'string', 'max:30'],
        ]);

        $code = strtolower(trim($validated['address_type']));
        $typeId = (int) (DB::table('address_types')->where('code', $code)->value('id') ?? 0);
        if ($typeId === 0) {
            $typeId = DB::table('address_types')->insertGetId([
                'code' => $code,
                'name' => ucfirst(str_replace('_', ' ', $code)),
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]);
        }

        DB::table('person_addresses')->insert([
            'person_id' => $employment->person_id,
            'address_type_id' => $typeId,
            'country_id' => (int) $validated['country_id'],
            'address_line_1' => $validated['address_line_1'],
            'postal_code' => $validated['postal_code'] ?? null,
            'is_primary' => true,
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', 'Address saved.');
    }

    public function updateStatus(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $employment = Employment::where('uuid', $uuid)->firstOrFail();
        $this->scopeService->authorizePermission($user, 'employee.update', $employment->legal_entity_id);

        $validated = $request->validate([
            'status_code' => ['required', 'string', 'exists:employment_statuses,code'],
        ]);

        $statusId = (int) DB::table('employment_statuses')->where('code', $validated['status_code'])->value('id');
        $employment->update(['employment_status_id' => $statusId]);
        app(\App\Domains\EmployeeCore\Services\EmployeeUserLifecycleSyncService::class)->syncEmployeeStatusChanged($employment, $validated['status_code']);

        return redirect()->back()->with('success', "Employment status updated to {$validated['status_code']}.");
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

        DB::table('emergency_contacts')->insert([
            'person_id' => $employment->person_id,
            'name' => $validated['full_name'],
            'relationship_id' => $this->resolveRelationshipId($validated['relationship']),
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

        DB::table('dependents')->insert([
            'person_id' => $employment->person_id,
            'full_name' => $validated['full_name'],
            'relationship_id' => $this->resolveRelationshipId($validated['relationship']),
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

        $currentAssignment = $employment->assignments->first(
            static fn($a): bool => (bool) $a->is_primary && $a->effective_to === null
        ) ?? $employment->assignments->first();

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
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'department_id' => ['required', 'integer', 'exists:departments,id'],
            'job_position_id' => ['nullable', 'integer', 'exists:job_positions,id'],
            'custom_job_title' => ['nullable', 'string', 'max:150'],
            'effective_from' => ['required', 'date'],
            'change_reason' => ['nullable', 'string', 'max:100'],
            'justification' => ['nullable', 'string'],
            'event_type' => ['nullable', 'in:transfer,promotion,title_change'],
            'include_salary_raise' => ['nullable', 'boolean'],
            'new_basic_salary' => ['nullable', 'numeric', 'min:0'],
            'new_gross_salary' => ['nullable', 'numeric', 'min:0'],
        ]);

        $customTitle = trim((string) ($validated['custom_job_title'] ?? ''));
        if ($customTitle !== '') {
            $existingPosId = DB::table('job_positions')
                ->whereNull('deleted_at')
                ->whereRaw('LOWER(title) = ?', [strtolower($customTitle)])
                ->value('id');
            $validated['job_position_id'] = $existingPosId !== null
                ? (int) $existingPosId
                : (int) DB::table('job_positions')->insertGetId([
                    'uuid' => (string) Str::uuid(),
                    'legal_entity_id' => (int) $employment->legal_entity_id,
                    'department_id' => (int) $validated['department_id'],
                    'code' => 'POS-' . strtoupper(Str::random(6)),
                    'title' => $customTitle,
                    'headcount_limit' => 100,
                    'status' => 'active',
                    'created_at' => now('UTC'),
                    'updated_at' => now('UTC'),
                ]);
        }
        if (empty($validated['job_position_id'])) {
            return redirect()->back()->with('error', 'Please select or enter a Job Title.');
        }
        $validated['change_reason'] = trim((string) ($validated['change_reason'] ?? '')) ?: 'Title / Assignment Update';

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
        app(\App\Domains\EmployeeCore\Services\EmployeeUserLifecycleSyncService::class)->syncEmployeeStatusChanged($employment, 'terminated');

        return redirect()->back()->with('success', 'Employee termination processed.');
    }

    private function storePersonIdentifierByCode(int $personId, int $countryId, string $code, string $label, string $rawValue): void
    {
        $cleanValue = trim($rawValue);
        if ($cleanValue === '') {
            return;
        }

        $typeId = (int) (DB::table('identifier_types')->where('code', $code)->value('id') ?? 0);
        if ($typeId === 0) {
            $typeId = DB::table('identifier_types')->insertGetId([
                'country_id' => $countryId,
                'code' => $code,
                'name' => $label,
                'is_sensitive' => true,
                'is_active' => true,
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]);
        }

        PersonIdentifier::updateOrCreate(
            [
                'person_id' => $personId,
                'identifier_type_id' => $typeId,
            ],
            [
                'country_id' => $countryId,
                'encrypted_value' => $cleanValue,
                'value_hash' => PersonIdentifier::makeBlindIndex($cleanValue),
                'masked_value' => PersonIdentifier::makeMaskedValue($cleanValue),
                'is_verified' => true,
            ]
        );
    }

    private function storeOnboardingBankAccount(
        int $employmentId,
        int $countryId,
        int $currencyId,
        string $holderName,
        string $bankName,
        string $accountNumber,
        ?string $swiftBic = null,
        ?string $routingCode = null,
        ?string $streetAddress = null
    ): void {
        $cleanBankName = trim($bankName);
        $cleanAccount = trim($accountNumber);
        if ($cleanBankName === '' || $cleanAccount === '') {
            return;
        }

        $cleanSwift = $swiftBic !== null && trim($swiftBic) !== '' ? strtoupper(trim($swiftBic)) : null;
        $cleanRouting = $routingCode !== null && trim($routingCode) !== '' ? trim($routingCode) : null;
        $cleanAddress = $streetAddress !== null && trim($streetAddress) !== '' ? trim($streetAddress) : null;

        $bankRow = DB::table('banks')
            ->where('country_id', $countryId)
            ->where('name', $cleanBankName)
            ->first();

        if ($bankRow === null) {
            $bankCode = strtoupper(substr((string) preg_replace('/[^A-Za-z0-9]/', '', $cleanBankName), 0, 8)) . '-' . random_int(100, 999);
            $bankId = DB::table('banks')->insertGetId([
                'country_id' => $countryId,
                'code' => $bankCode,
                'name' => $cleanBankName,
                'swift_bic' => $cleanSwift,
                'is_active' => true,
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]);
        } else {
            $bankId = (int) $bankRow->id;
            if ($cleanSwift !== null && empty($bankRow->swift_bic)) {
                DB::table('banks')->where('id', $bankId)->update(['swift_bic' => $cleanSwift, 'updated_at' => now('UTC')]);
            }
        }

        $branchId = null;
        if ($cleanRouting !== null || $cleanAddress !== null) {
            $branchCode = $cleanRouting ?? ('BR-' . random_int(1000, 9999));
            $existingBranch = DB::table('bank_branches')
                ->where('bank_id', $bankId)
                ->where('branch_code', $branchCode)
                ->first();

            if ($existingBranch === null) {
                $branchId = DB::table('bank_branches')->insertGetId([
                    'bank_id' => $bankId,
                    'branch_code' => $branchCode,
                    'name' => $cleanRouting ? "Routing {$cleanRouting}" : "{$cleanBankName} Branch",
                    'address' => $cleanAddress,
                    'is_active' => true,
                    'created_at' => now('UTC'),
                    'updated_at' => now('UTC'),
                ]);
            } else {
                $branchId = (int) $existingBranch->id;
                if ($cleanAddress !== null) {
                    DB::table('bank_branches')->where('id', $branchId)->update(['address' => $cleanAddress, 'updated_at' => now('UTC')]);
                }
            }
        }

        $acctTypeId = (int) (DB::table('bank_account_types')->where('code', 'checking')->value('id')
            ?? DB::table('bank_account_types')->value('id')
            ?? DB::table('bank_account_types')->insertGetId(['code' => 'checking', 'name' => 'Checking / Current', 'created_at' => now('UTC'), 'updated_at' => now('UTC')]));

        $masked = strlen($cleanAccount) > 4
            ? str_repeat('*', max(4, strlen($cleanAccount) - 4)) . substr($cleanAccount, -4)
            : '****' . $cleanAccount;

        EmployeeBankAccount::create([
            'uuid' => (string) Str::uuid(),
            'employment_id' => $employmentId,
            'bank_id' => $bankId,
            'bank_branch_id' => $branchId,
            'bank_account_type_id' => $acctTypeId,
            'currency_id' => $currencyId,
            'account_holder_name' => $holderName !== '' ? $holderName : 'Employee',
            'encrypted_account_number' => $cleanAccount,
            'account_number_hash' => hash('sha256', $cleanAccount),
            'masked_account_number' => $masked,
            'swift_bic' => $cleanSwift,
            'country_routing_details' => array_filter([
                'routing_code' => $cleanRouting,
                'bank_street_address' => $cleanAddress,
            ]),
            'is_primary' => true,
            'verification_status' => 'verified',
            'is_active' => true,
        ]);
    }

    private function upsertPersonContact(int $personId, string $contactCode, string $value, bool $isPrimary = true): void
    {
        $code = strtolower(trim($contactCode));
        $typeId = (int) (DB::table('contact_types')->where('code', $code)->value('id') ?? 0);
        if ($typeId === 0) {
            $typeId = DB::table('contact_types')->insertGetId([
                'code' => $code,
                'name' => ucfirst(str_replace('_', ' ', $code)),
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]);
        }

        $trimmedVal = trim($value);
        if (preg_match('/^\+?(\d+)\.0+$/', $trimmedVal, $m)) {
            $trimmedVal = (str_starts_with($trimmedVal, '+') ? '+' : '') . $m[1];
        }
        $normalizedVal = in_array($code, ['work_email', 'personal_email'], true)
            ? strtolower($trimmedVal)
            : $trimmedVal;

        DB::table('person_contact_details')->updateOrInsert(
            [
                'person_id' => $personId,
                'contact_type_id' => $typeId,
            ],
            [
                'value' => $normalizedVal,
                'is_primary' => $isPrimary,
                'is_verified' => true,
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]
        );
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

    public function updateSubRecord(Request $request, string $uuid, string $type, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $employment = Employment::where('uuid', $uuid)->firstOrFail();
        $this->scopeService->authorizePermission($user, 'employee.update', $employment->legal_entity_id);

        $now = now('UTC');
        $personId = (int) $employment->person_id;

        match ($type) {
            'contact' => (function () use ($request, $personId, $id, $now): void {
                $validated = $request->validate([
                    'value' => ['required', 'string', 'max:255'],
                    'is_primary' => ['nullable', 'boolean'],
                ]);
                $row = DB::table('person_contact_details')->where('id', $id)->where('person_id', $personId)->first();
                abort_if($row === null, 404);
                $typeCode = (string) (DB::table('contact_types')->where('id', (int) $row->contact_type_id)->value('code') ?? '');
                $raw = trim($validated['value']);
                if (preg_match('/^\+?(\d+)\.0+$/', $raw, $m)) {
                    $raw = (str_starts_with($raw, '+') ? '+' : '') . $m[1];
                }
                $normalized = in_array($typeCode, ['work_email', 'personal_email'], true) ? strtolower($raw) : $raw;
                $duplicate = DB::table('person_contact_details')
                    ->where('person_id', $personId)
                    ->where('contact_type_id', (int) $row->contact_type_id)
                    ->where('id', '!=', $id)
                    ->whereRaw('LOWER(TRIM(value)) = ?', [strtolower($normalized)])
                    ->exists();
                if ($duplicate) {
                    DB::table('person_contact_details')->where('id', $id)->delete();
                    return;
                }
                $update = ['value' => $normalized, 'updated_at' => $now];
                if (array_key_exists('is_primary', $validated)) {
                    $update['is_primary'] = (bool) $validated['is_primary'];
                }
                DB::table('person_contact_details')->where('id', $id)->update($update);
            })(),
            'address' => (function () use ($request, $personId, $id, $now): void {
                $validated = $request->validate([
                    'country_id' => ['required', 'integer', 'exists:countries,id'],
                    'address_line_1' => ['required', 'string', 'max:255'],
                    'postal_code' => ['nullable', 'string', 'max:40'],
                ]);
                $exists = DB::table('person_addresses')->where('id', $id)->where('person_id', $personId)->exists();
                abort_if(! $exists, 404);
                DB::table('person_addresses')->where('id', $id)->update([
                    'country_id' => (int) $validated['country_id'],
                    'address_line_1' => trim($validated['address_line_1']),
                    'postal_code' => isset($validated['postal_code']) ? trim((string) $validated['postal_code']) : null,
                    'updated_at' => $now,
                ]);
            })(),
            'emergency' => (function () use ($request, $personId, $id, $now): void {
                $validated = $request->validate([
                    'name' => ['required', 'string', 'max:150'],
                    'relationship' => ['nullable', 'string', 'max:80'],
                    'phone' => ['required', 'string', 'max:50'],
                ]);
                $exists = DB::table('emergency_contacts')->where('id', $id)->where('person_id', $personId)->exists();
                abort_if(! $exists, 404);
                $phone = trim($validated['phone']);
                if (preg_match('/^\+?(\d+)\.0+$/', $phone, $m)) {
                    $phone = (str_starts_with($phone, '+') ? '+' : '') . $m[1];
                }
                DB::table('emergency_contacts')->where('id', $id)->update([
                    'name' => trim($validated['name']),
                    'relationship' => isset($validated['relationship']) ? trim((string) $validated['relationship']) : null,
                    'phone' => $phone,
                    'updated_at' => $now,
                ]);
            })(),
            'dependent' => (function () use ($request, $personId, $id, $now): void {
                $validated = $request->validate([
                    'full_name' => ['required', 'string', 'max:150'],
                    'date_of_birth' => ['nullable', 'date'],
                ]);
                $exists = DB::table('dependents')->where('id', $id)->where('person_id', $personId)->exists();
                abort_if(! $exists, 404);
                DB::table('dependents')->where('id', $id)->update([
                    'full_name' => trim($validated['full_name']),
                    'date_of_birth' => $validated['date_of_birth'] ?? null,
                    'updated_at' => $now,
                ]);
            })(),
            default => abort(404),
        };

        return redirect()->back()->with('success', ucfirst($type) . ' record updated.');
    }
}
