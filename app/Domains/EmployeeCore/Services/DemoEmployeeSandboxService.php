<?php

declare(strict_types=1);

namespace App\Domains\EmployeeCore\Services;

use App\Domains\Administration\Services\SecurityAuditService;
use App\Domains\Administration\Services\SystemSettingsService;
use App\Domains\Banking\Models\EmployeeBankAccount;
use App\Domains\Identity\Models\Person;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Services\SignInPolicyService;
use App\Domains\Organization\Models\LegalEntity;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class DemoEmployeeSandboxService
{
    private const SETTINGS_GROUP = 'demo_sandbox';

    private const REGISTRY_KEY = 'demo_sandbox_registry_json';

    private const SEQUENCE_KEY = 'demo_sandbox_sequence';

    private const PROTECTED_EMAILS = [
        'admin@noorstaffing.com',
        'ashihab@noorstaffing.com',
        'cmaldonado@noorstaffing.com',
    ];

    private const PROTECTED_ROLE_CODES = [
        'global_super_admin',
        'global_hr_admin',
        'regional_hr_manager',
        'country_hr_manager',
        'branch_hr_manager',
        'payroll_admin',
        'finance_officer',
        'it_admin',
        'auditor',
    ];

    public function __construct(
        private readonly SystemSettingsService $settingsService,
        private readonly EmployeeLifecycleService $lifecycleService,
        private readonly EmployeeAccountProvisioningService $accountProvisioning,
        private readonly EmployeePhotoStorageService $photoStorage,
        private readonly SecurityAuditService $securityAudit,
        private readonly SandboxRecruitmentCleanupService $recruitmentCleanup,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function policy(): array
    {
        $all = $this->settingsService->allSettings();
        $prefix = $this->normalizePrefix((string) ($all['demo_sandbox_emp_prefix'] ?? 'DEMO'));
        $domain = strtolower(trim((string) ($all['demo_sandbox_email_domain'] ?? 'noorstaffing.com')));
        if ($domain === '' || preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/', $domain) !== 1) {
            $domain = 'noorstaffing.com';
        }

        $role = (string) ($all['demo_sandbox_default_role'] ?? 'employee');
        if (! in_array($role, ['employee', 'department_manager'], true)) {
            $role = 'employee';
        }

        $signinMode = (string) ($all['demo_sandbox_default_signin_mode'] ?? SignInPolicyService::MODE_PASSWORD_SSO);
        if (! in_array($signinMode, [
            SignInPolicyService::MODE_PASSWORD_SSO,
            SignInPolicyService::MODE_PASSWORD_ONLY,
            SignInPolicyService::MODE_SSO_ONLY,
        ], true)) {
            $signinMode = SignInPolicyService::MODE_PASSWORD_SSO;
        }

        $nextSeq = $this->currentSequence() + 1;

        return [
            'enabled' => ($all['demo_sandbox_enabled'] ?? '1') === '1',
            'emp_prefix' => $prefix,
            'email_domain' => $domain,
            'default_name' => trim((string) ($all['demo_sandbox_default_name'] ?? 'Demo Employee')) ?: 'Demo Employee',
            'default_role' => $role,
            'default_signin_mode' => $signinMode,
            'default_create_login' => ($all['demo_sandbox_default_create_login'] ?? '1') === '1',
            'seed_sample_data' => ($all['demo_sandbox_seed_sample_data'] ?? '1') === '1',
            'default_legal_entity_id' => $this->nullableInt($all['demo_sandbox_default_legal_entity_id'] ?? null),
            'default_branch_id' => $this->nullableInt($all['demo_sandbox_default_branch_id'] ?? null),
            'default_department_id' => $this->nullableInt($all['demo_sandbox_default_department_id'] ?? null),
            'default_job_position_id' => $this->nullableInt($all['demo_sandbox_default_job_position_id'] ?? null),
            'default_employment_type_id' => $this->nullableInt($all['demo_sandbox_default_employment_type_id'] ?? null),
            'org_prefix' => strtoupper(trim((string) ($all['org_prefix'] ?? 'NSG'))) ?: 'NSG',
            'next_ref_preview' => $this->settingsService->formatDocumentNumber($prefix, $nextSeq),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updatePolicy(User $actor, array $data): void
    {
        $prefix = $this->normalizePrefix((string) ($data['emp_prefix'] ?? 'DEMO'));
        $domain = strtolower(trim((string) ($data['email_domain'] ?? 'noorstaffing.com')));
        $pairs = [
            'demo_sandbox_enabled' => ! empty($data['enabled']) ? '1' : '0',
            'demo_sandbox_emp_prefix' => $prefix,
            'demo_sandbox_email_domain' => $domain,
            'demo_sandbox_default_name' => trim((string) ($data['default_name'] ?? 'Demo Employee')) ?: 'Demo Employee',
            'demo_sandbox_default_role' => in_array((string) ($data['default_role'] ?? 'employee'), ['employee', 'department_manager'], true)
                ? (string) $data['default_role']
                : 'employee',
            'demo_sandbox_default_signin_mode' => in_array((string) ($data['default_signin_mode'] ?? ''), [
                SignInPolicyService::MODE_PASSWORD_SSO,
                SignInPolicyService::MODE_PASSWORD_ONLY,
                SignInPolicyService::MODE_SSO_ONLY,
            ], true)
                ? (string) $data['default_signin_mode']
                : SignInPolicyService::MODE_PASSWORD_SSO,
            'demo_sandbox_default_create_login' => ! empty($data['default_create_login']) ? '1' : '0',
            'demo_sandbox_seed_sample_data' => ! empty($data['seed_sample_data']) ? '1' : '0',
            'demo_sandbox_default_legal_entity_id' => $this->stringOrEmpty($data['default_legal_entity_id'] ?? null),
            'demo_sandbox_default_branch_id' => $this->stringOrEmpty($data['default_branch_id'] ?? null),
            'demo_sandbox_default_department_id' => $this->stringOrEmpty($data['default_department_id'] ?? null),
            'demo_sandbox_default_job_position_id' => $this->stringOrEmpty($data['default_job_position_id'] ?? null),
            'demo_sandbox_default_employment_type_id' => $this->stringOrEmpty($data['default_employment_type_id'] ?? null),
        ];

        $this->settingsService->upsertMany(self::SETTINGS_GROUP, $pairs);
        $this->recordAudit($actor->id, null, 'system_settings', 1, 'demo_sandbox.settings_updated', [], $pairs);
    }

    /**
     * @return array<string, mixed>
     */
    public function viewProps(Request $request): array
    {
        $policy = $this->policy();
        $perPage = max(5, min(50, $this->settingsService->perPage()));
        $registry = $this->readRegistry();

        $activeRecords = [];
        foreach ($registry as $entry) {
            $empId = (int) ($entry['employment_id'] ?? 0);
            $userId = (int) ($entry['user_id'] ?? 0);
            $empRow = $empId > 0
                ? DB::table('employments')->where('id', $empId)->whereNull('deleted_at')->first(['id', 'uuid', 'employee_number'])
                : null;
            $userRow = $userId > 0
                ? DB::table('users')->where('id', $userId)->whereNull('deleted_at')->first(['id', 'email', 'is_active'])
                : null;

            $activeRecords[] = [
                'uuid' => (string) ($entry['uuid'] ?? ''),
                'demo_ref' => (string) ($entry['demo_ref'] ?? $entry['employee_number'] ?? ''),
                'employee_number' => (string) ($empRow->employee_number ?? $entry['employee_number'] ?? ''),
                'employment_id' => $empId,
                'employment_uuid' => $empRow !== null ? (string) $empRow->uuid : null,
                'person_id' => (int) ($entry['person_id'] ?? 0),
                'user_id' => $userId > 0 ? $userId : null,
                'full_name' => (string) ($entry['full_name'] ?? 'Demo Employee'),
                'email' => (string) ($userRow->email ?? $entry['email'] ?? ''),
                'has_login' => $userRow !== null,
                'is_login_active' => $userRow !== null ? (bool) $userRow->is_active : false,
                'signin_mode' => (string) ($entry['signin_mode'] ?? SignInPolicyService::MODE_PASSWORD_SSO),
                'is_manager' => (bool) ($entry['is_manager'] ?? false),
                'legal_entity_code' => (string) ($entry['legal_entity_code'] ?? ''),
                'created_by_name' => (string) ($entry['created_by_name'] ?? 'Admin'),
                'created_at' => (string) ($entry['created_at'] ?? ''),
                'exists_in_db' => $empRow !== null || $userRow !== null,
            ];
        }

        usort($activeRecords, static fn (array $a, array $b): int => strcmp($b['created_at'], $a['created_at']));

        $demoPage = max(1, (int) $request->query('demo_page', 1));
        $logsPage = max(1, (int) $request->query('demo_logs_page', 1));

        $demoCollection = collect($activeRecords);
        $demoPaginator = new LengthAwarePaginator(
            $demoCollection->forPage($demoPage, $perPage)->values()->all(),
            $demoCollection->count(),
            $perPage,
            $demoPage,
            [
                'path' => '/administration/settings',
                'pageName' => 'demo_page',
            ],
        );
        $demoPaginator->appends([
            'tab' => 'demo-sandbox',
            'demo_logs_page' => $logsPage,
        ]);

        $logsPaginator = Schema::hasTable('audit_logs')
            ? DB::table('audit_logs')
                ->where('action', 'like', 'demo_sandbox.%')
                ->orderByDesc('id')
                ->paginate($perPage, ['id', 'action', 'auditable_type', 'auditable_id', 'new_values', 'occurred_at'], 'demo_logs_page', $logsPage)
                ->withPath('/administration/settings')
                ->appends([
                    'tab' => 'demo-sandbox',
                    'demo_page' => $demoPage,
                ])
                ->toArray()
            : [
                'data' => [],
                'current_page' => 1,
                'last_page' => 1,
                'per_page' => $perPage,
                'total' => 0,
                'links' => [],
            ];

        return [
            'policy' => $policy,
            'activeCount' => count($activeRecords),
            'demoEmployees' => $demoPaginator->toArray(),
            'recentLogs' => $logsPaginator,
            'options' => $this->placementOptions(),
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function createDemoEmployee(User $actor, array $input): array
    {
        $policy = $this->policy();
        if (! $policy['enabled']) {
            throw new RuntimeException('Demo Sandbox is currently disabled in Site Settings.');
        }

        $legalEntityId = (int) ($input['legal_entity_id'] ?? $policy['default_legal_entity_id'] ?? 0);
        if ($legalEntityId <= 0) {
            $legalEntityId = (int) (DB::table('legal_entities')->orderBy('id')->value('id') ?? 0);
        }
        $legalEntity = LegalEntity::find($legalEntityId);
        if ($legalEntity === null) {
            throw new RuntimeException('No active Legal Entity found. Configure one under Organization & Entities first.');
        }

        $branchId = $this->resolveEntityScopedId('branches', $legalEntityId, $input['branch_id'] ?? $policy['default_branch_id'] ?? null, true);
        $departmentId = $this->resolveEntityScopedId('departments', $legalEntityId, $input['department_id'] ?? $policy['default_department_id'] ?? null, true);
        $jobPositionId = $this->resolveEntityScopedId('job_positions', $legalEntityId, $input['job_position_id'] ?? $policy['default_job_position_id'] ?? null, true);
        $employmentTypeId = (int) ($input['employment_type_id'] ?? $policy['default_employment_type_id'] ?? 0);
        if ($employmentTypeId <= 0 || ! DB::table('employment_types')->where('id', $employmentTypeId)->exists()) {
            $employmentTypeId = (int) (DB::table('employment_types')->where('code', 'full_time')->value('id')
                ?? DB::table('employment_types')->orderBy('id')->value('id')
                ?? 0);
        }

        if ($branchId <= 0 || $departmentId <= 0 || $jobPositionId <= 0 || $employmentTypeId <= 0) {
            throw new RuntimeException('Please ensure at least one Branch, Department, Job Position, and Employment Type exist before creating a demo employee.');
        }

        $createLogin = array_key_exists('create_login', $input) ? (bool) $input['create_login'] : (bool) $policy['default_create_login'];
        $seedSample = array_key_exists('seed_sample_data', $input) ? (bool) $input['seed_sample_data'] : (bool) $policy['seed_sample_data'];
        $roleCode = (string) ($input['role_code'] ?? $policy['default_role']);
        $isManager = $roleCode === 'department_manager';
        $signinMode = (string) ($input['signin_mode'] ?? $policy['default_signin_mode']);
        if (! in_array($signinMode, [
            SignInPolicyService::MODE_PASSWORD_SSO,
            SignInPolicyService::MODE_PASSWORD_ONLY,
            SignInPolicyService::MODE_SSO_ONLY,
        ], true)) {
            $signinMode = SignInPolicyService::MODE_PASSWORD_SSO;
        }

        $fullName = trim((string) ($input['full_name'] ?? $policy['default_name']));
        if ($fullName === '') {
            $fullName = 'Demo Employee';
        }
        $nameParts = preg_split('/\s+/', $fullName, 2) ?: [$fullName];
        $firstName = $nameParts[0];
        $lastName = isset($nameParts[1]) && trim($nameParts[1]) !== '' ? trim($nameParts[1]) : 'Demo';

        $seq = $this->nextAvailableSequence($policy['emp_prefix']);
        $demoRef = $this->settingsService->formatDocumentNumber($policy['emp_prefix'], $seq);

        $customEmail = strtolower(trim((string) ($input['email'] ?? '')));
        $email = $customEmail !== ''
            ? $customEmail
            : $this->nextAvailableEmail($policy['emp_prefix'], $policy['email_domain'], $seq);

        if (in_array($email, self::PROTECTED_EMAILS, true)) {
            throw new RuntimeException("Protected administrator email ({$email}) cannot be used for a demo employee.");
        }

        if ($createLogin && User::withTrashed()->whereRaw('LOWER(TRIM(email)) = ?', [$email])->exists()) {
            throw new RuntimeException("A user account (active or archived) already exists with email {$email}. Choose a different email or destroy the existing demo first.");
        }

        $customPassword = trim((string) ($input['password'] ?? ''));

        $entry = DB::transaction(function () use (
            $actor, $legalEntity, $branchId, $departmentId, $jobPositionId, $employmentTypeId,
            $firstName, $lastName, $fullName, $email, $demoRef, $seq, $isManager,
            $createLogin, $seedSample, $signinMode, $customPassword
        ): array {
            $employment = $this->lifecycleService->hireEmployee([
                'first_name' => $firstName,
                'last_name' => $lastName,
                'work_email' => $email,
                'personal_email' => $seedSample ? $email : null,
                'create_user_account' => false,
                'is_manager' => $isManager,
                'legal_entity_id' => (int) $legalEntity->id,
                'employee_number' => $demoRef,
                'employment_type_id' => $employmentTypeId,
                'hire_date' => now('UTC')->toDateString(),
                'branch_id' => $branchId,
                'department_id' => $departmentId,
                'job_position_id' => $jobPositionId,
                'work_timezone' => (string) ($legalEntity->timezone ?: 'UTC'),
            ], $actor->id);

            $person = Person::findOrFail((int) $employment->person_id);

            if ($seedSample) {
                $this->seedSampleProfileData($person, $employment, $legalEntity, $email, $fullName, $actor->id);
            }

            $userId = null;
            if ($createLogin) {
                $user = $this->accountProvisioning->provisionAccount(
                    person: $person,
                    legalEntity: $legalEntity,
                    loginEmail: $email,
                    isManager: $isManager,
                    timezone: (string) ($employment->work_timezone ?: $legalEntity->timezone ?: 'UTC'),
                    customPassword: $customPassword !== '' ? $customPassword : null,
                    resetExistingPassword: true,
                );
                $userId = (int) $user->id;

                $this->settingsService->upsertMany('user_auth', [
                    "user_{$userId}_signin" => $signinMode,
                ]);
            }

            $newEntry = [
                'uuid' => (string) Str::uuid(),
                'demo_ref' => $demoRef,
                'employee_number' => $demoRef,
                'employment_id' => (int) $employment->id,
                'person_id' => (int) $person->id,
                'user_id' => $userId,
                'full_name' => $fullName,
                'email' => $email,
                'signin_mode' => $signinMode,
                'is_manager' => $isManager,
                'legal_entity_code' => (string) $legalEntity->code,
                'created_by_user_id' => (int) $actor->id,
                'created_by_name' => (string) $actor->name,
                'created_at' => now('UTC')->toIso8601String(),
            ];

            $registry = $this->readRegistry();
            $registry[] = $newEntry;
            $this->saveRegistry($registry);
            $this->saveSequence($seq);

            return $newEntry;
        });

        $this->recordAudit(
            $actor->id,
            (int) $legalEntity->id,
            'employment',
            (int) $entry['employment_id'],
            'demo_sandbox.created',
            [],
            [
                'demo_ref' => $entry['demo_ref'],
                'email' => $entry['email'],
                'has_login' => $entry['user_id'] !== null,
                'signin_mode' => $entry['signin_mode'],
                'seed_sample_data' => $seedSample,
            ],
        );

        return $entry;
    }

    /**
     * @return array<string, mixed>
     */
    public function destroyByUuid(User $actor, string $demoUuid): array
    {
        $registry = $this->readRegistry();
        $target = null;
        $remaining = [];

        foreach ($registry as $entry) {
            if ((string) ($entry['uuid'] ?? '') === $demoUuid) {
                $target = $entry;
            } else {
                $remaining[] = $entry;
            }
        }

        if ($target === null) {
            throw new RuntimeException('Demo employee not found in sandbox registry. Only sandbox-tracked demo employees can be destroyed.');
        }

        $filesToRemove = [];
        $summary = DB::transaction(function () use ($target, $remaining, &$filesToRemove): array {
            $stats = $this->purgeSingleEntry($target, $filesToRemove);
            $this->saveRegistry($remaining);

            return $stats;
        });

        $this->deleteFilesAfterCommit($filesToRemove);

        $this->recordAudit(
            $actor->id,
            null,
            'demo_sandbox',
            (int) ($target['employment_id'] ?? 0),
            'demo_sandbox.destroyed',
            ['demo_ref' => (string) ($target['demo_ref'] ?? ''), 'email' => (string) ($target['email'] ?? '')],
            ['rows_deleted' => $summary['rows_deleted'], 'files_deleted' => count($filesToRemove)],
        );

        return [
            'demo_ref' => (string) ($target['demo_ref'] ?? ''),
            'rows_deleted' => $summary['rows_deleted'],
            'files_deleted' => count($filesToRemove),
        ];
    }

    /**
     * @return array{demos_removed:int,rows_deleted:int,files_deleted:int}
     */
    public function destroyAll(User $actor): array
    {
        $registry = $this->readRegistry();
        if ($registry === []) {
            return ['demos_removed' => 0, 'rows_deleted' => 0, 'files_deleted' => 0];
        }

        $filesToRemove = [];
        $totalRows = 0;

        DB::transaction(function () use ($registry, &$filesToRemove, &$totalRows): void {
            foreach ($registry as $entry) {
                $res = $this->purgeSingleEntry($entry, $filesToRemove);
                $totalRows += $res['rows_deleted'];
            }
            $this->saveRegistry([]);
        });

        $this->deleteFilesAfterCommit($filesToRemove);

        $this->recordAudit(
            $actor->id,
            null,
            'demo_sandbox',
            0,
            'demo_sandbox.destroyed_all',
            ['demos_removed' => count($registry)],
            ['rows_deleted' => $totalRows, 'files_deleted' => count($filesToRemove)],
        );

        return [
            'demos_removed' => count($registry),
            'rows_deleted' => $totalRows,
            'files_deleted' => count($filesToRemove),
        ];
    }

    /**
     * @param  array<string, mixed>  $entry
     * @param  array<int, array{0:string,1:string}>  $filesToRemove
     * @return array{rows_deleted:int}
     */
    private function purgeSingleEntry(array $entry, array &$filesToRemove): array
    {
        $empId = (int) ($entry['employment_id'] ?? 0);
        $personId = (int) ($entry['person_id'] ?? 0);
        $userId = (int) ($entry['user_id'] ?? 0);
        $demoRef = (string) ($entry['demo_ref'] ?? '');

        $empIds = $empId > 0 ? [$empId] : [];
        $userIds = $userId > 0 ? [$userId] : [];

        // Safety guard: never wipe a protected admin email or role even if someone edited the registry/user
        if ($userIds !== []) {
            $userRow = DB::table('users')->where('id', $userId)->first(['id', 'email']);
            if ($userRow !== null) {
                $userEmail = strtolower(trim((string) $userRow->email));
                if (in_array($userEmail, self::PROTECTED_EMAILS, true)) {
                    throw new RuntimeException("Safety abort: {$demoRef} is linked to protected email {$userEmail}.");
                }
                if (Schema::hasTable('user_roles') && Schema::hasTable('roles')) {
                    $hasProtectedRole = DB::table('user_roles')
                        ->join('roles', 'roles.id', '=', 'user_roles.role_id')
                        ->where('user_roles.user_id', $userId)
                        ->whereIn('roles.code', self::PROTECTED_ROLE_CODES)
                        ->exists();
                    if ($hasProtectedRole) {
                        throw new RuntimeException("Safety abort: {$demoRef} holds a protected administrator role and cannot be auto-destroyed.");
                    }
                }
            }
        }

        $safePersonIds = [];
        if ($personId > 0) {
            $otherEmp = DB::table('employments')
                ->where('person_id', $personId)
                ->when($empIds !== [], fn ($q) => $q->whereNotIn('id', $empIds))
                ->exists();
            $otherUser = DB::table('users')
                ->where('person_id', $personId)
                ->when($userIds !== [], fn ($q) => $q->whereNotIn('id', $userIds))
                ->exists();
            if (! $otherEmp && ! $otherUser) {
                $safePersonIds[] = $personId;
            }
        }

        $assignmentIds = ($empIds !== [] && Schema::hasTable('employee_assignments'))
            ? DB::table('employee_assignments')->whereIn('employment_id', $empIds)->pluck('id')->map(fn ($v): int => (int) $v)->all()
            : [];
        $bankAccountIds = ($empIds !== [] && Schema::hasTable('employee_bank_accounts'))
            ? DB::table('employee_bank_accounts')->whereIn('employment_id', $empIds)->pluck('id')->map(fn ($v): int => (int) $v)->all()
            : [];
        $documentIds = ($empIds !== [] && Schema::hasTable('employee_documents'))
            ? DB::table('employee_documents')->whereIn('employment_id', $empIds)->pluck('id')->map(fn ($v): int => (int) $v)->all()
            : [];

        // Gather files before removing database rows
        if ($userIds !== [] && Schema::hasTable('system_settings')) {
            $avatarKeys = array_map(static fn (int $id): string => "user_{$id}_avatar", $userIds);
            foreach (DB::table('system_settings')->whereIn('key', $avatarKeys)->pluck('value') as $val) {
                $clean = ltrim(trim((string) $val), '/');
                if ($clean !== '') {
                    $filesToRemove[] = ['public', $clean];
                }
            }
        }
        if ($safePersonIds !== [] && Schema::hasTable('persons')) {
            foreach (DB::table('persons')->whereIn('id', $safePersonIds)->pluck('profile_photo_path') as $p) {
                $clean = ltrim(trim((string) $p), '/');
                if ($clean !== '') {
                    $filesToRemove[] = ['local', $clean];
                }
            }
        }
        if ($documentIds !== [] && Schema::hasTable('document_versions')) {
            foreach (DB::table('document_versions')->whereIn('employee_document_id', $documentIds)->get(['disk', 'storage_key']) as $dv) {
                $clean = ltrim(trim((string) $dv->storage_key), '/');
                if ($clean !== '') {
                    $filesToRemove[] = [(string) ($dv->disk ?: 'local'), $clean];
                }
            }
        }
        if ($safePersonIds !== []) {
            foreach (['emergency_contacts', 'dependents'] as $ft) {
                if (Schema::hasTable($ft) && Schema::hasColumn($ft, 'photo_path')) {
                    foreach (DB::table($ft)->whereIn('person_id', $safePersonIds)->pluck('photo_path') as $fp) {
                        $clean = ltrim(trim((string) $fp), '/');
                        if ($clean !== '') {
                            $filesToRemove[] = ['local', $clean];
                        }
                    }
                }
            }
        }
        if (($empIds !== [] || $userIds !== []) && Schema::hasTable('ess_change_requests')) {
            $reqRows = DB::table('ess_change_requests')
                ->where(static function ($q) use ($empIds, $userIds): void {
                    if ($empIds !== []) {
                        $q->orWhereIn('employment_id', $empIds);
                    }
                    if ($userIds !== []) {
                        $q->orWhereIn('requested_by_user_id', $userIds);
                    }
                })
                ->get(['payload_json']);
            foreach ($reqRows as $r) {
                $dec = json_decode((string) $r->payload_json, true);
                $staged = trim((string) ($dec['data']['staged_photo_path'] ?? $dec['staged_photo_path'] ?? ''));
                if ($staged !== '' && str_starts_with($staged, 'ess_staged_photos/')) {
                    $filesToRemove[] = ['local', $staged];
                }
            }
        }

        $rowsDeleted = 0;
        $del = static function (string $table, string $column, array $ids) use (&$rowsDeleted): void {
            if ($ids === [] || ! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
                return;
            }
            $rowsDeleted += DB::table($table)->whereIn($column, $ids)->delete();
        };

        $del('assignment_managers', 'employee_assignment_id', $assignmentIds);
        $del('assignment_managers', 'manager_employment_id', $empIds);
        $del('employee_assignments', 'employment_id', $empIds);
        $del('probation_periods', 'employment_id', $empIds);
        $del('employee_status_history', 'employment_id', $empIds);
        $del('employment_numbers', 'employment_id', $empIds);
        $del('bank_account_change_history', 'employee_bank_account_id', $bankAccountIds);
        $del('employee_bank_accounts', 'employment_id', $empIds);
        $del('document_versions', 'employee_document_id', $documentIds);
        $del('employee_documents', 'employment_id', $empIds);
        $del('ess_change_requests', 'employment_id', $empIds);
        $del('hr_service_requests', 'employment_id', $empIds);
        $del('attendance_records', 'employment_id', $empIds);
        $del('leave_entitlements', 'employment_id', $empIds);
        $del('leave_requests', 'employment_id', $empIds);
        $del('payslips', 'employment_id', $empIds);
        $del('payroll_items', 'employment_id', $empIds);
        $del('employee_contracts', 'employment_id', $empIds);
        $del('employee_onboardings', 'employment_id', $empIds);
        $del('employee_offboardings', 'employment_id', $empIds);
        $del('employee_certifications', 'employment_id', $empIds);
        $del('expense_claims', 'employment_id', $empIds);
        $del('project_assignments', 'employment_id', $empIds);
        $del('person_references', 'employment_id', $empIds);

        if (Schema::hasTable('offer_onboarding_intakes') && ($empIds !== [] || $safePersonIds !== [])) {
            DB::table('offer_onboarding_intakes')
                ->where(static function ($sub) use ($empIds, $safePersonIds): void {
                    if ($empIds !== []) {
                        $sub->orWhereIn('employment_id', $empIds);
                    }
                    if ($safePersonIds !== []) {
                        $sub->orWhereIn('person_id', $safePersonIds);
                    }
                })
                ->update(['employment_id' => null, 'person_id' => null, 'updated_at' => now('UTC')]);
        }

        $rowsDeleted += $this->recruitmentCleanup->collectAndPurgeForDemoEntry($entry, $filesToRemove);

        $del('ess_change_requests', 'requested_by_user_id', $userIds);
        $del('user_roles', 'user_id', $userIds);
        $del('user_scope_assignments', 'user_id', $userIds);
        $del('user_entity_scopes', 'user_id', $userIds);
        $del('user_identities', 'user_id', $userIds);
        $del('sessions', 'user_id', $userIds);
        $del('personal_access_tokens', 'tokenable_id', $userIds);
        $del('notification_logs', 'recipient_user_id', $userIds);

        if ($userIds !== [] && Schema::hasTable('system_settings')) {
            $keys = [];
            foreach ($userIds as $uid) {
                $keys[] = "user_{$uid}_avatar";
                $keys[] = "user_{$uid}_signin";
            }
            $rowsDeleted += DB::table('system_settings')->whereIn('key', $keys)->delete();
        }

        $del('employments', 'id', $empIds);
        $del('users', 'id', $userIds);
        $del('person_contact_details', 'person_id', $safePersonIds);
        $del('person_addresses', 'person_id', $safePersonIds);
        $del('person_identifiers', 'person_id', $safePersonIds);
        $del('emergency_contacts', 'person_id', $safePersonIds);
        $del('dependents', 'person_id', $safePersonIds);
        $del('person_references', 'person_id', $safePersonIds);
        $del('persons', 'id', $safePersonIds);

        return ['rows_deleted' => $rowsDeleted];
    }

    /**
     * Populate realistic sample contact, address, bank, emergency contact & reference
     * using existing master lookup rows only (never mutates master tables).
     */
    private function seedSampleProfileData(
        Person $person,
        object $employment,
        LegalEntity $legalEntity,
        string $email,
        string $fullName,
        int $actorUserId,
    ): void {
        $now = now('UTC');

        $mobileTypeId = DB::table('contact_types')->where('code', 'mobile')->value('id')
            ?? DB::table('contact_types')->whereIn('code', ['mobile_phone', 'personal_mobile', 'phone'])->value('id');
        if ($mobileTypeId !== null) {
            DB::table('person_contact_details')->insert([
                'person_id' => $person->id,
                'contact_type_id' => (int) $mobileTypeId,
                'value' => '+1-555-0199',
                'is_primary' => true,
                'is_verified' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $personalEmailTypeId = DB::table('contact_types')->where('code', 'personal_email')->value('id');
        if ($personalEmailTypeId !== null) {
            DB::table('person_contact_details')->insert([
                'person_id' => $person->id,
                'contact_type_id' => (int) $personalEmailTypeId,
                'value' => $email,
                'is_primary' => false,
                'is_verified' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $presentAddrTypeId = DB::table('address_types')->where('code', 'present')->value('id')
            ?? DB::table('address_types')->orderBy('id')->value('id');
        if ($presentAddrTypeId !== null) {
            DB::table('person_addresses')->insert([
                'person_id' => $person->id,
                'address_type_id' => (int) $presentAddrTypeId,
                'country_id' => (int) $legalEntity->country_id,
                'address_line_1' => '100 Demo Plaza',
                'address_line_2' => 'Suite 200 (Sandbox)',
                'postal_code' => '00000',
                'is_primary' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        if (Schema::hasTable('banks') && Schema::hasTable('bank_account_types') && Schema::hasTable('employee_bank_accounts')) {
            $bankId = DB::table('banks')->where('country_id', (int) $legalEntity->country_id)->value('id')
                ?? DB::table('banks')->orderBy('id')->value('id');
            $acctTypeId = DB::table('bank_account_types')->where('code', 'checking')->value('id')
                ?? DB::table('bank_account_types')->orderBy('id')->value('id');
            if ($bankId !== null && $acctTypeId !== null) {
                $sampleAcct = '000012345678';
                EmployeeBankAccount::create([
                    'uuid' => (string) Str::uuid(),
                    'employment_id' => (int) $employment->id,
                    'bank_id' => (int) $bankId,
                    'bank_account_type_id' => (int) $acctTypeId,
                    'currency_id' => (int) $legalEntity->base_currency_id,
                    'account_holder_name' => $fullName,
                    'encrypted_account_number' => $sampleAcct,
                    'account_number_hash' => hash('sha256', $sampleAcct),
                    'masked_account_number' => '********5678',
                    'swift_bic' => 'DEMOUS33',
                    'is_primary' => true,
                    'verification_status' => 'verified',
                    'is_active' => true,
                ]);
            }
        }

        if (Schema::hasTable('emergency_contacts') && Schema::hasTable('relationships')) {
            $relId = DB::table('relationships')->orderBy('id')->value('id');
            if ($relId !== null) {
                $ec = [
                    'person_id' => $person->id,
                    'name' => 'Demo Emergency Contact',
                    'relationship_id' => (int) $relId,
                    'phone' => '+1-555-0144',
                    'address' => '100 Demo Plaza',
                    'is_primary' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                if (Schema::hasColumn('emergency_contacts', 'record_code')) {
                    $ec['record_code'] = app(EmployeeFamilyRecordService::class)->generateNextRecordCode('emergency');
                }
                DB::table('emergency_contacts')->insert($ec);
            }
        }

        if (Schema::hasTable('person_references')) {
            $refCode = app(EmployeeReferenceService::class)->generateNextReferenceCode();
            DB::table('person_references')->insert([
                'uuid' => (string) Str::uuid(),
                'reference_code' => $refCode,
                'person_id' => $person->id,
                'employment_id' => (int) $employment->id,
                'full_name' => 'Demo Reference Contact',
                'relationship_type' => 'colleague',
                'company_organization' => 'Demo Corp',
                'job_title' => 'Senior Manager',
                'email' => 'reference@example.com',
                'phone' => '+1-555-0177',
                'known_duration' => '2 years',
                'verification_status' => 'pending',
                'notes' => 'Auto-generated sandbox reference',
                'created_by_user_id' => $actorUserId > 0 ? $actorUserId : null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    /**
     * @return array<string, array<int, array<string, mixed>>>
     */
    private function placementOptions(): array
    {
        return [
            'legalEntities' => DB::table('legal_entities')
                ->select(['id', 'code', 'legal_name', 'timezone'])
                ->orderBy('id')
                ->get()
                ->map(static fn ($r): array => (array) $r)
                ->all(),
            'branches' => DB::table('branches')
                ->whereNull('deleted_at')
                ->select(['id', 'legal_entity_id', 'code', 'name'])
                ->orderBy('name')
                ->get()
                ->map(static fn ($r): array => (array) $r)
                ->all(),
            'departments' => DB::table('departments')
                ->whereNull('deleted_at')
                ->select(['id', 'legal_entity_id', 'code', 'name'])
                ->orderBy('name')
                ->get()
                ->map(static fn ($r): array => (array) $r)
                ->all(),
            'jobPositions' => DB::table('job_positions')
                ->whereNull('deleted_at')
                ->select(['id', 'legal_entity_id', 'title'])
                ->orderBy('title')
                ->get()
                ->map(static fn ($r): array => (array) $r)
                ->all(),
            'employmentTypes' => DB::table('employment_types')
                ->select(['id', 'code', 'name'])
                ->orderBy('id')
                ->get()
                ->map(static fn ($r): array => (array) $r)
                ->all(),
        ];
    }

    private function resolveEntityScopedId(string $table, int $legalEntityId, mixed $preferred, bool $hasSoftDeletes): int
    {
        $prefId = (int) ($preferred ?? 0);
        if ($prefId > 0) {
            $exists = DB::table($table)
                ->where('id', $prefId)
                ->when($hasSoftDeletes && Schema::hasColumn($table, 'deleted_at'), fn ($q) => $q->whereNull('deleted_at'))
                ->exists();
            if ($exists) {
                return $prefId;
            }
        }

        $scoped = DB::table($table)
            ->where('legal_entity_id', $legalEntityId)
            ->when($hasSoftDeletes && Schema::hasColumn($table, 'deleted_at'), fn ($q) => $q->whereNull('deleted_at'))
            ->orderBy('id')
            ->value('id');

        if ($scoped !== null) {
            return (int) $scoped;
        }

        return (int) (DB::table($table)
            ->when($hasSoftDeletes && Schema::hasColumn($table, 'deleted_at'), fn ($q) => $q->whereNull('deleted_at'))
            ->orderBy('id')
            ->value('id') ?? 0);
    }

    private function nextAvailableSequence(string $prefix): int
    {
        $seq = $this->currentSequence() + 1;
        for ($i = 0; $i < 200; $i++) {
            $candidate = $this->settingsService->formatDocumentNumber($prefix, $seq);
            $existsEmp = DB::table('employments')->where('employee_number', $candidate)->exists();
            $existsNum = Schema::hasTable('employment_numbers')
                && DB::table('employment_numbers')->where('employee_number', $candidate)->exists();
            if (! $existsEmp && ! $existsNum) {
                return $seq;
            }
            $seq++;
        }

        return $seq;
    }

    private function nextAvailableEmail(string $prefix, string $domain, int $startSeq): string
    {
        $slug = strtolower(preg_replace('/[^a-z0-9]/i', '', $prefix) ?: 'demo');
        for ($offset = 0; $offset < 200; $offset++) {
            $candidate = sprintf('%s%04d@%s', $slug, $startSeq + $offset, $domain);
            if (! User::withTrashed()->whereRaw('LOWER(TRIM(email)) = ?', [$candidate])->exists()) {
                return $candidate;
            }
        }

        return sprintf('%s%s@%s', $slug, strtolower(Str::random(6)), $domain);
    }

    /**
     * @param  array<int, array{0:string,1:string}>  $filesToRemove
     */
    private function deleteFilesAfterCommit(array $filesToRemove): void
    {
        foreach ($filesToRemove as [$disk, $path]) {
            try {
                if ($disk === 'local') {
                    $this->photoStorage->deleteStoredPhoto($path);
                } elseif (Storage::disk($disk)->exists($path)) {
                    Storage::disk($disk)->delete($path);
                }
            } catch (Throwable) {
                // Non-blocking cleanup
            }
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function readRegistry(): array
    {
        if (! Schema::hasTable('system_settings')) {
            return [];
        }

        $raw = (string) (DB::table('system_settings')->where('key', self::REGISTRY_KEY)->value('value') ?? '[]');
        $decoded = json_decode($raw, true);

        return is_array($decoded) ? array_values(array_filter($decoded, 'is_array')) : [];
    }

    /**
     * @param  array<int, array<string, mixed>>  $entries
     */
    private function saveRegistry(array $entries): void
    {
        $this->settingsService->upsertMany(self::SETTINGS_GROUP, [
            self::REGISTRY_KEY => (string) json_encode(array_values($entries)),
        ]);
    }

    private function currentSequence(): int
    {
        if (! Schema::hasTable('system_settings')) {
            return 0;
        }

        return max(0, (int) (DB::table('system_settings')->where('key', self::SEQUENCE_KEY)->value('value') ?? 0));
    }

    private function saveSequence(int $seq): void
    {
        $this->settingsService->upsertMany(self::SETTINGS_GROUP, [
            self::SEQUENCE_KEY => (string) max(0, $seq),
        ]);
    }

    private function normalizePrefix(string $raw): string
    {
        $clean = strtoupper(preg_replace('/[^A-Z0-9]/i', '', trim($raw)) ?? '');

        return substr($clean !== '' ? $clean : 'DEMO', 0, 10);
    }

    private function nullableInt(mixed $val): ?int
    {
        $n = (int) ($val ?? 0);

        return $n > 0 ? $n : null;
    }

    private function stringOrEmpty(mixed $val): string
    {
        $n = (int) ($val ?? 0);

        return $n > 0 ? (string) $n : '';
    }

    /**
     * @param  array<string, mixed>  $oldValues
     * @param  array<string, mixed>  $newValues
     */
    private function recordAudit(
        int $actorUserId,
        ?int $legalEntityId,
        string $auditableType,
        int $auditableId,
        string $action,
        array $oldValues,
        array $newValues,
    ): void {
        try {
            $this->securityAudit->recordMutation(
                actorUserId: $actorUserId,
                legalEntityId: $legalEntityId,
                auditableType: $auditableType,
                auditableId: $auditableId,
                action: $action,
                oldValues: $oldValues,
                newValues: $newValues,
            );
        } catch (Throwable) {
            // Never block sandbox operations on audit failure
        }
    }
}
