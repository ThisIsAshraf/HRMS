<?php

declare(strict_types=1);

namespace App\Http\Controllers\Administration;

use App\Domains\Administration\Models\CustomFieldDefinition;
use App\Domains\Administration\Models\CustomFieldOption;
use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Identity\Models\User;
use App\Domains\Workflow\Models\Workflow;
use App\Domains\Workflow\Models\WorkflowCondition;
use App\Domains\Workflow\Models\WorkflowStep;
use App\Domains\Workflow\Models\WorkflowStepAssignee;
use App\Domains\Workflow\Models\WorkflowVersion;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class WorkflowAndConfigController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'workflows.manage');

        return Inertia::render('Administration/WorkflowsAndFields', [
            'workflows' => Workflow::with('versions.steps.conditions')->orderByDesc('id')->get(),
            'customFields' => CustomFieldDefinition::with('options')->orderBy('target_entity_type')->orderBy('sort_order')->get(),
            'countries' => DB::table('countries')->select(['id', 'iso2', 'name'])->get(),
            'legalEntities' => DB::table('legal_entities')->select(['id', 'code', 'legal_name'])->get(),
            'roles' => DB::table('roles')->select(['id', 'code', 'name'])->get(),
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

            if (! empty($validated['condition_field']) && ! empty($validated['condition_operator']) && isset($validated['condition_value'])) {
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
}
