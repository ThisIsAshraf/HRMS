<?php

declare(strict_types=1);

namespace App\Http\Controllers\Administration;

use App\Domains\Administration\Models\CustomFieldDefinition;
use App\Domains\Administration\Models\CustomFieldOption;
use App\Domains\Administration\Services\EssChangeRequestService;
use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Administration\Services\SystemSettingsService;
use App\Domains\Identity\Models\User;
use App\Domains\Recruitment\Services\OfferOnboardingIntakeService;
use App\Domains\Workflow\Models\Workflow;
use App\Domains\Workflow\Models\WorkflowCondition;
use App\Domains\Workflow\Models\WorkflowInstance;
use App\Domains\Workflow\Models\WorkflowStep;
use App\Domains\Workflow\Models\WorkflowStepAssignee;
use App\Domains\Workflow\Models\WorkflowVersion;
use App\Domains\Workflow\Services\WorkflowEngineService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class WorkflowAndConfigController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
        private readonly WorkflowEngineService $workflowEngine,
        private readonly SystemSettingsService $settingsService,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'workflows.manage');

        return Inertia::render('Administration/WorkflowsAndFields', [
            'workflows' => Workflow::with('versions.steps.conditions')->orderByDesc('id')->paginate($this->settingsService->perPage())->withQueryString(),
            'customFields' => CustomFieldDefinition::with('options')->orderBy('target_entity_type')->orderBy('sort_order')->get(),
            'countries' => DB::table('countries')->select(['id', 'iso2', 'name'])->get(),
            'legalEntities' => DB::table('legal_entities')->select(['id', 'code', 'legal_name'])->get(),
            'roles' => DB::table('roles')->select(['id', 'code', 'name'])->get(),
            'users' => DB::table('users')->where('is_active', true)->select(['id', 'name', 'email'])->get(),
            'delegations' => DB::table('approval_delegations')
                ->join('users as delegator', 'delegator.id', '=', 'approval_delegations.delegator_user_id')
                ->join('users as delegatee', 'delegatee.id', '=', 'approval_delegations.delegatee_user_id')
                ->select([
                    'approval_delegations.*',
                    'delegator.name as delegator_name',
                    'delegatee.name as delegatee_name',
                ])
                ->orderByDesc('approval_delegations.id')
                ->paginate($this->settingsService->perPage(), ['*'], 'delegations_page')
                ->withQueryString(),
        ]);
    }

    public function storeWorkflow(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'workflows.manage');

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:80'],
            'name' => ['required', 'string', 'max:150'],
            'module' => ['required', 'string', 'max:60'],
            'legal_entity_id' => ['nullable', 'integer', 'exists:legal_entities,id'],
            'step_name' => ['required', 'string', 'max:150'],
            'assignee_type' => ['required', 'in:reporting_manager,department_manager,role,specific_user'],
            'role_id' => ['nullable', 'integer', 'exists:roles,id'],
            'condition_field' => ['nullable', 'string', 'max:100'],
            'condition_operator' => ['nullable', 'string', 'max:20'],
            'condition_value' => ['nullable', 'string', 'max:255'],
        ]);

        $orgGroupId = (int) DB::table('organization_groups')->value('id');

        DB::transaction(function () use ($validated, $orgGroupId): void {
            $workflow = Workflow::create([
                'organization_group_id' => $orgGroupId,
                'legal_entity_id' => $validated['legal_entity_id'] ?? null,
                'code' => $validated['code'],
                'name' => $validated['name'],
                'module' => $validated['module'],
                'is_active' => true,
            ]);

            $version = WorkflowVersion::create([
                'workflow_id' => $workflow->id,
                'version_number' => 1,
                'is_published' => true,
                'published_at' => now('UTC'),
            ]);

            $step = WorkflowStep::create([
                'workflow_version_id' => $version->id,
                'step_order' => 1,
                'name' => $validated['step_name'],
                'approval_mode' => 'any_one',
            ]);

            WorkflowStepAssignee::create([
                'workflow_step_id' => $step->id,
                'assignee_type' => $validated['assignee_type'],
                'role_id' => $validated['role_id'] ?? null,
            ]);

            if (! empty($validated['condition_field']) && ! empty($validated['condition_operator']) && isset($validated['condition_value']) && $validated['condition_value'] !== '') {
                WorkflowCondition::create([
                    'workflow_step_id' => $step->id,
                    'field_path' => (string) $validated['condition_field'],
                    'operator' => (string) $validated['condition_operator'],
                    'comparison_value' => (string) $validated['condition_value'],
                ]);
            }
        });

        return redirect()->back()->with('success', 'Dynamic approval workflow published.');
    }

    public function addWorkflowStep(Request $request, int $workflowVersionId): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'workflows.manage');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'assignee_type' => ['required', 'in:reporting_manager,department_manager,role,specific_user'],
            'role_id' => ['nullable', 'integer', 'exists:roles,id'],
            'condition_field' => ['nullable', 'string', 'max:100'],
            'condition_operator' => ['nullable', 'string', 'max:20'],
            'condition_value' => ['nullable', 'string', 'max:255'],
        ]);

        $version = WorkflowVersion::findOrFail($workflowVersionId);
        $nextOrder = ((int) $version->steps()->max('step_order')) + 1;

        DB::transaction(function () use ($version, $nextOrder, $validated): void {
            $step = WorkflowStep::create([
                'workflow_version_id' => $version->id,
                'step_order' => $nextOrder,
                'name' => $validated['name'],
                'approval_mode' => 'any_one',
            ]);

            WorkflowStepAssignee::create([
                'workflow_step_id' => $step->id,
                'assignee_type' => $validated['assignee_type'],
                'role_id' => $validated['role_id'] ?? null,
            ]);

            if (! empty($validated['condition_field']) && ! empty($validated['condition_operator']) && isset($validated['condition_value']) && $validated['condition_value'] !== '') {
                WorkflowCondition::create([
                    'workflow_step_id' => $step->id,
                    'field_path' => (string) $validated['condition_field'],
                    'operator' => (string) $validated['condition_operator'],
                    'comparison_value' => (string) $validated['condition_value'],
                ]);
            }
        });

        return redirect()->back()->with('success', "Step #{$nextOrder} added to workflow.");
    }

    public function storeDelegation(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($this->canAccessApprovalsInbox($user), 403, 'You do not have approval permissions.');

        $validated = $request->validate([
            'delegator_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'delegatee_user_id' => ['required', 'integer', 'exists:users,id'],
            'module' => ['nullable', 'string', 'max:60'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
        ]);

        $canManageWorkflows = $this->scopeService->hasGlobalScope($user)
            || $this->userHasAnyPermission($user, ['workflows.manage']);

        $delegatorId = ($canManageWorkflows && ! empty($validated['delegator_user_id']))
            ? (int) $validated['delegator_user_id']
            : $user->id;

        abort_if($delegatorId === (int) $validated['delegatee_user_id'], 422, 'Delegatee must be different from delegator.');

        DB::table('approval_delegations')->insert([
            'delegator_user_id' => $delegatorId,
            'delegatee_user_id' => (int) $validated['delegatee_user_id'],
            'module' => ! empty($validated['module']) ? $validated['module'] : null,
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'],
            'is_active' => true,
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', 'Out-of-office approval delegation activated.');
    }

    public function approvalsInbox(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($this->canAccessApprovalsInbox($user), 403, 'You do not have permission to view the Approvals Inbox.');

        $perPage = $this->settingsService->perPage();
        $allowedEntityIds = $this->scopeService->allowedLegalEntityIds($user);

        // Distinguish Global/Entity HR Approvers from Direct-Report Line/Department Managers
        $isHrOrGlobalApprover = $this->scopeService->hasGlobalScope($user)
            || $this->userHasAnyPermission($user, [
                'employee.update',
                'workflows.manage',
                'payroll.approve',
                'expenses.approve.finance',
                'recruitment.manage',
            ]);

        // Always compute direct/delegated reports for non-global users so cross-border HR+Managers never lose their own reports
        $directManagedEmploymentIds = $allowedEntityIds === null
            ? []
            : $this->scopeService->managedEmploymentIdsWithDelegations($user);

        $managedUserIds = $directManagedEmploymentIds !== []
            ? DB::table('employments')
                ->join('users', 'users.person_id', '=', 'employments.person_id')
                ->whereIn('employments.id', $directManagedEmploymentIds)
                ->pluck('users.id')
                ->map(static fn ($id): int => (int) $id)
                ->all()
            : [];

        $instancesQuery = DB::table('workflow_instances')
            ->join('workflow_versions', 'workflow_versions.id', '=', 'workflow_instances.workflow_version_id')
            ->join('workflows', 'workflows.id', '=', 'workflow_versions.workflow_id')
            ->leftJoin('users as initiator', 'initiator.id', '=', 'workflow_instances.initiated_by_user_id')
            ->leftJoin('workflow_instance_steps as active_step', static function ($join): void {
                $join->on('active_step.workflow_instance_id', '=', 'workflow_instances.id')
                    ->where('active_step.status', '=', 'active');
            })
            ->leftJoin('workflow_steps as step_def', 'step_def.id', '=', 'active_step.workflow_step_id');

        if ($isHrOrGlobalApprover) {
            if ($allowedEntityIds !== null && Schema::hasColumn('workflow_instances', 'legal_entity_id')) {
                $instancesQuery->where(static function ($q) use ($allowedEntityIds, $managedUserIds): void {
                    $q->whereIn('workflow_instances.legal_entity_id', $allowedEntityIds !== [] ? $allowedEntityIds : [0]);
                    if ($managedUserIds !== []) {
                        $q->orWhereIn('workflow_instances.initiated_by_user_id', $managedUserIds);
                    }
                });
            }
        } else {
            $instancesQuery->whereIn('workflow_instances.initiated_by_user_id', $managedUserIds !== [] ? $managedUserIds : [0]);
        }

        $instances = $instancesQuery
            ->select([
                'workflow_instances.id',
                'workflow_instances.uuid',
                'workflow_instances.subject_type',
                'workflow_instances.subject_id',
                'workflow_instances.current_step_order',
                'workflow_instances.status',
                'workflow_instances.created_at',
                'workflows.name as workflow_name',
                'workflows.module',
                'initiator.name as initiator_name',
                'step_def.name as active_step_name',
            ])
            ->orderByDesc('workflow_instances.id')
            ->paginate($perPage, ['*'], 'instances_page')
            ->withQueryString();

        $pendingLeaves = DB::table('leave_requests')
            ->join('employments', 'employments.id', '=', 'leave_requests.employment_id')
            ->join('persons', 'persons.id', '=', 'employments.person_id')
            ->join('leave_types', 'leave_types.id', '=', 'leave_requests.leave_type_id')
            ->when($isHrOrGlobalApprover && $allowedEntityIds !== null, static function ($q) use ($allowedEntityIds, $directManagedEmploymentIds): void {
                $q->where(static function ($sub) use ($allowedEntityIds, $directManagedEmploymentIds): void {
                    $sub->whereIn('employments.legal_entity_id', $allowedEntityIds !== [] ? $allowedEntityIds : [0]);
                    if ($directManagedEmploymentIds !== []) {
                        $sub->orWhereIn('leave_requests.employment_id', $directManagedEmploymentIds);
                    }
                });
            })
            ->when(! $isHrOrGlobalApprover, fn ($q) => $q->whereIn('leave_requests.employment_id', $directManagedEmploymentIds !== [] ? $directManagedEmploymentIds : [0]))
            ->where('leave_requests.status', 'pending')
            ->select([
                'leave_requests.uuid',
                'leave_requests.start_date',
                'leave_requests.end_date',
                'leave_requests.total_days',
                'employments.employee_number',
                'persons.first_name',
                'persons.last_name',
                'leave_types.name as leave_type_name',
            ])
            ->orderByDesc('leave_requests.id')
            ->paginate($perPage, ['*'], 'leaves_page')
            ->withQueryString();

        $pendingExpenses = DB::table('expense_claims')
            ->join('employments', 'employments.id', '=', 'expense_claims.employment_id')
            ->join('persons', 'persons.id', '=', 'employments.person_id')
            ->when($isHrOrGlobalApprover && $allowedEntityIds !== null, static function ($q) use ($allowedEntityIds, $directManagedEmploymentIds): void {
                $q->where(static function ($sub) use ($allowedEntityIds, $directManagedEmploymentIds): void {
                    $sub->whereIn('employments.legal_entity_id', $allowedEntityIds !== [] ? $allowedEntityIds : [0]);
                    if ($directManagedEmploymentIds !== []) {
                        $sub->orWhereIn('expense_claims.employment_id', $directManagedEmploymentIds);
                    }
                });
            })
            ->when(! $isHrOrGlobalApprover, fn ($q) => $q->whereIn('expense_claims.employment_id', $directManagedEmploymentIds !== [] ? $directManagedEmploymentIds : [0]))
            ->where('expense_claims.status', 'submitted')
            ->select([
                'expense_claims.uuid',
                'expense_claims.claim_number',
                'expense_claims.total_claimed_amount',
                'employments.employee_number',
                'persons.first_name',
                'persons.last_name',
            ])
            ->orderByDesc('expense_claims.id')
            ->paginate($perPage, ['*'], 'expenses_page')
            ->withQueryString();

        $notifications = DB::table('notification_logs')
            ->where('recipient_user_id', $user->id)
            ->when(Schema::hasColumn('notification_logs', 'dismissed_at'), fn ($q) => $q->whereNull('dismissed_at'))
            ->orderByDesc('id')
            ->paginate($perPage, ['*'], 'notifications_page')
            ->withQueryString();

        $essStatusFilter = (string) $request->query('ess_status', 'pending');
        $essSearch = trim((string) $request->query('ess_q', ''));
        $essService = app(EssChangeRequestService::class);

        $essChangeRequests = Schema::hasTable('ess_change_requests')
            ? DB::table('ess_change_requests as ecr')
                ->join('employments', 'employments.id', '=', 'ecr.employment_id')
                ->join('persons', 'persons.id', '=', 'employments.person_id')
                ->join('legal_entities', 'legal_entities.id', '=', 'employments.legal_entity_id')
                ->leftJoin('users as reviewer', 'reviewer.id', '=', 'ecr.reviewed_by_user_id')
                ->whereNull('employments.deleted_at')
                ->when($isHrOrGlobalApprover && $allowedEntityIds !== null, static function ($q) use ($allowedEntityIds, $user, $directManagedEmploymentIds): void {
                    $q->where(static function ($sub) use ($allowedEntityIds, $user, $directManagedEmploymentIds): void {
                        $sub->whereIn('employments.legal_entity_id', $allowedEntityIds !== [] ? $allowedEntityIds : [0])
                            ->orWhere('ecr.manager_user_id', $user->id);
                        if ($directManagedEmploymentIds !== []) {
                            $sub->orWhereIn('ecr.employment_id', $directManagedEmploymentIds);
                        }
                    });
                })
                ->when(! $isHrOrGlobalApprover, static function ($q) use ($user, $directManagedEmploymentIds): void {
                    $q->where(static function ($sub) use ($user, $directManagedEmploymentIds): void {
                        $sub->where('ecr.manager_user_id', $user->id);
                        if ($directManagedEmploymentIds !== []) {
                            $sub->orWhereIn('ecr.employment_id', $directManagedEmploymentIds);
                        }
                    });
                })
                ->when($essStatusFilter !== 'all', fn ($q) => $q->where('ecr.status', $essStatusFilter))
                ->when($essSearch !== '', static function ($q) use ($essSearch): void {
                    $like = '%' . $essSearch . '%';
                    $q->where(static function ($sub) use ($like): void {
                        $sub->where('persons.first_name', 'like', $like)
                            ->orWhere('persons.last_name', 'like', $like)
                            ->orWhere('employments.employee_number', 'like', $like)
                            ->orWhere('ecr.summary', 'like', $like)
                            ->orWhere('ecr.category', 'like', $like);
                    });
                })
                ->select([
                    'ecr.*',
                    'employments.uuid as employment_uuid',
                    'employments.employee_number',
                    'persons.first_name',
                    'persons.last_name',
                    'legal_entities.code as legal_entity_code',
                    'reviewer.name as reviewed_by_name',
                ])
                ->orderByRaw("CASE WHEN ecr.status = 'pending' THEN 0 ELSE 1 END")
                ->orderByDesc('ecr.id')
                ->paginate($perPage, ['*'], 'ess_page')
                ->withQueryString()
                ->through(static fn ($row): array => $essService->formatRequestForUi($row))
            : null;

        $intakeStatusFilter = (string) $request->query('intake_status', 'submitted_for_review');
        $intakeSearch = trim((string) $request->query('intake_q', ''));
        $pendingOnboardingIntakes = Schema::hasTable('offer_onboarding_intakes')
            ? app(OfferOnboardingIntakeService::class)->paginateForApprovalsInbox($user, $intakeSearch, $intakeStatusFilter)
            : null;

        return Inertia::render('Approvals/Inbox', [
            'isHrOrGlobalApprover' => $isHrOrGlobalApprover,
            'directReportsCount' => $isHrOrGlobalApprover ? null : count($directManagedEmploymentIds),
            'essFilters' => [
                'ess_status' => $essStatusFilter,
                'ess_q' => $essSearch,
            ],
            'essChangeRequests' => $essChangeRequests,
            'intakeFilters' => [
                'intake_status' => $intakeStatusFilter,
                'intake_q' => $intakeSearch,
            ],
            'pendingOnboardingIntakes' => $pendingOnboardingIntakes,
            'instances' => $instances,
            'pendingLeaves' => $pendingLeaves,
            'pendingExpenses' => $pendingExpenses,
            'notifications' => $notifications,
        ]);
    }

    public function dismissNotification(Request $request, int $id): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->canAccessApprovalsInbox($user), 403);
        if (Schema::hasColumn('notification_logs', 'dismissed_at')) {
            DB::table('notification_logs')->where('id', $id)->where('recipient_user_id', $user->id)->whereNull('dismissed_at')->update(['dismissed_at' => now('UTC')]);
        }
        return back();
    }

    public function clearNotifications(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->canAccessApprovalsInbox($user), 403);
        if (Schema::hasColumn('notification_logs', 'dismissed_at')) {
            DB::table('notification_logs')->where('recipient_user_id', $user->id)->whereNull('dismissed_at')->update(['dismissed_at' => now('UTC')]);
        }
        return back();
    }

    public function actOnApproval(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($this->canAccessApprovalsInbox($user), 403, 'You do not have approval permissions.');

        $validated = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'comments' => ['nullable', 'string', 'max:500'],
        ]);

        $instance = WorkflowInstance::where('uuid', $uuid)->firstOrFail();

        $isHrOrGlobalApprover = $this->scopeService->hasGlobalScope($user)
            || $this->userHasAnyPermission($user, [
                'employee.update',
                'workflows.manage',
                'payroll.approve',
                'expenses.approve.finance',
            ]);

        if (! $isHrOrGlobalApprover) {
            $managedEmploymentIds = $this->scopeService->managedEmploymentIdsWithDelegations($user);
            $managedUserIds = $managedEmploymentIds !== []
                ? DB::table('employments')
                    ->join('users', 'users.person_id', '=', 'employments.person_id')
                    ->whereIn('employments.id', $managedEmploymentIds)
                    ->pluck('users.id')
                    ->map(static fn ($id): int => (int) $id)
                    ->all()
                : [];
            abort_unless(in_array((int) $instance->initiated_by_user_id, $managedUserIds, true), 403, 'You can only action approval workflows for your direct reports.');
        }

        $this->workflowEngine->actOnStep($instance, $user->id, $validated['decision'], $validated['comments'] ?? null);

        return redirect()->back()->with('success', "Approval step {$validated['decision']}.");
    }

    public function storeCustomField(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'forms.manage');

        $validated = $request->validate([
            'target_entity_type' => ['required', 'in:person,employment,job_position,expense_claim'],
            'field_key' => ['required', 'string', 'max:80', 'alpha_dash'],
            'label' => ['required', 'string', 'max:150'],
            'data_type' => ['required', 'in:text,number,decimal,date,boolean,select,multi_select'],
            'country_id' => ['nullable', 'integer', 'exists:countries,id'],
            'legal_entity_id' => ['nullable', 'integer', 'exists:legal_entities,id'],
            'is_required' => ['boolean'],
            'is_confidential' => ['boolean'],
            'options_csv' => ['nullable', 'string'],
        ]);

        $orgGroupId = (int) DB::table('organization_groups')->value('id');

        DB::transaction(function () use ($validated, $orgGroupId): void {
            $def = CustomFieldDefinition::create([
                'organization_group_id' => $orgGroupId,
                'country_id' => $validated['country_id'] ?? null,
                'legal_entity_id' => $validated['legal_entity_id'] ?? null,
                'target_entity_type' => $validated['target_entity_type'],
                'field_key' => $validated['field_key'],
                'label' => $validated['label'],
                'data_type' => $validated['data_type'],
                'is_required' => (bool) ($validated['is_required'] ?? false),
                'is_confidential' => (bool) ($validated['is_confidential'] ?? false),
                'is_active' => true,
            ]);

            if (! empty($validated['options_csv']) && in_array($validated['data_type'], ['select', 'multi_select'], true)) {
                $parts = array_filter(array_map('trim', explode(',', (string) $validated['options_csv'])));
                $order = 1;
                foreach ($parts as $opt) {
                    CustomFieldOption::create([
                        'custom_field_definition_id' => $def->id,
                        'value' => strtolower(str_replace(' ', '_', $opt)),
                        'label' => $opt,
                        'sort_order' => $order++,
                    ]);
                }
            }
        });

        return redirect()->back()->with('success', 'Dynamic custom field created.');
    }

    public function updateWorkflow(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'workflows.manage');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'is_active' => ['required', 'boolean'],
        ]);

        Workflow::where('id', $id)->update($validated);

        return redirect()->back()->with('success', 'Workflow updated.');
    }

    public function destroyWorkflow(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'workflows.manage');

        Workflow::where('id', $id)->delete();

        return redirect()->back()->with('success', 'Workflow deleted.');
    }

    public function destroyDelegation(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'workflows.manage');

        DB::table('approval_delegations')->where('id', $id)->delete();

        return redirect()->back()->with('success', 'Delegation removed.');
    }

    public function destroyCustomField(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'forms.manage');

        CustomFieldDefinition::where('id', $id)->delete();

        return redirect()->back()->with('success', 'Custom field deleted.');
    }

    private function canAccessApprovalsInbox(User $user): bool
    {
        if ($this->scopeService->hasGlobalScope($user)) {
            return true;
        }

        if ($this->userHasAnyPermission($user, [
            'leave.approve',
            'attendance.approve',
            'expenses.approve.manager',
            'expenses.approve.finance',
            'payroll.approve',
            'workflows.manage',
            'employee.update',
            'recruitment.manage',
        ])) {
            return true;
        }

        return $this->scopeService->managedEmploymentIdsWithDelegations($user) !== [];
    }

    private function userHasAnyPermission(User $user, array $permissionCodes): bool
    {
        return DB::table('user_roles')
            ->join('role_permissions', 'role_permissions.role_id', '=', 'user_roles.role_id')
            ->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
            ->where('user_roles.user_id', $user->id)
            ->whereNull('user_roles.effective_to')
            ->whereIn('permissions.code', $permissionCodes)
            ->exists();
    }
}
