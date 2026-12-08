<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Administration\Models\CustomFieldDefinition;
use App\Domains\Administration\Services\CustomFieldService;
use App\Domains\Identity\Models\User;
use App\Domains\Workflow\Models\Workflow;
use App\Domains\Workflow\Models\WorkflowCondition;
use App\Domains\Workflow\Models\WorkflowStep;
use App\Domains\Workflow\Models\WorkflowVersion;
use App\Domains\Workflow\Services\WorkflowEngineService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DynamicWorkflowAndCustomFieldsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_conditional_multi_step_workflow_with_delegation(): void
    {
        /** @var User $admin */
        $admin = User::where('email', 'admin@noorstaffing.com')->firstOrFail();
        $orgGroupId = (int) DB::table('organization_groups')->value('id');

        $manager = User::create(['name' => 'Line Manager', 'email' => 'mgr@noorstaffing.com', 'password' => Hash::make('Secret@12345!'), 'is_active' => true]);
        $delegate = User::create(['name' => 'Acting Manager', 'email' => 'delegate@noorstaffing.com', 'password' => Hash::make('Secret@12345!'), 'is_active' => true]);

        // Manager delegates approvals to Acting Manager today
        DB::table('approval_delegations')->insert([
            'delegator_user_id' => $manager->id,
            'delegatee_user_id' => $delegate->id,
            'module' => 'leave',
            'start_date' => now('UTC')->subDay()->toDateString(),
            'end_date' => now('UTC')->addDay()->toDateString(),
            'is_active' => true,
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        $wf = Workflow::create([
            'organization_group_id' => $orgGroupId,
            'code' => 'WF-LEAVE-COND',
            'name' => 'Conditional Multi-Step Leave',
            'module' => 'leave',
            'is_active' => true,
        ]);

        $ver = WorkflowVersion::create([
            'workflow_id' => $wf->id,
            'version_number' => 1,
            'is_published' => true,
            'published_at' => now('UTC'),
        ]);

        // Step 1: Always required
        WorkflowStep::create([
            'workflow_version_id' => $ver->id,
            'step_order' => 1,
            'name' => 'Manager Review',
            'approval_mode' => 'any_one',
        ]);

        // Step 2: Only required when total_days > 3
        $step2 = WorkflowStep::create([
            'workflow_version_id' => $ver->id,
            'step_order' => 2,
            'name' => 'HR Director Escalation',
            'approval_mode' => 'any_one',
        ]);
        WorkflowCondition::create([
            'workflow_step_id' => $step2->id,
            'field_path' => 'total_days',
            'operator' => '>',
            'comparison_value' => '3',
        ]);

        /** @var WorkflowEngineService $engine */
        $engine = app(WorkflowEngineService::class);

        // 5-day leave triggers BOTH Step 1 and Step 2
        $instance = $engine->startWorkflow('leave', null, 'leave_request', 99, $admin->id, ['total_days' => 5]);
        $this->assertNotNull($instance);
        $this->assertEquals(2, $instance->steps()->count());

        // Step 1 approved by Acting Manager via active delegation
        $instance = $engine->actOnStep($instance, $delegate->id, 'approved', 'Approved while manager is away');
        $this->assertEquals('in_progress', $instance->status);
        $this->assertEquals(2, $instance->current_step_order);
        $this->assertDatabaseHas('workflow_actions', [
            'actor_user_id' => $delegate->id,
            'delegated_from_user_id' => $manager->id,
            'action' => 'approved',
        ]);

        // Step 2 approved by Admin -> Workflow finalized
        $instance = $engine->actOnStep($instance, $admin->id, 'approved', 'Escalation approved');
        $this->assertEquals('approved', $instance->status);
    }

    public function test_dynamic_custom_fields_save_and_resolve_without_schema_changes(): void
    {
        $orgGroupId = (int) DB::table('organization_groups')->value('id');
        $bdCountryId = (int) DB::table('countries')->where('iso2', 'BD')->value('id');

        CustomFieldDefinition::create([
            'organization_group_id' => $orgGroupId,
            'country_id' => $bdCountryId,
            'target_entity_type' => 'person',
            'field_key' => 'father_name',
            'label' => 'Father Full Name',
            'data_type' => 'text',
            'is_required' => true,
            'is_active' => true,
        ]);

        /** @var CustomFieldService $cfService */
        $cfService = app(CustomFieldService::class);
        $cfService->saveValues('person', 1, ['father_name' => 'Abdul Karim']);

        $resolved = $cfService->getFieldsWithValues('person', 1, $bdCountryId, null);
        $this->assertCount(1, $resolved);
        $this->assertEquals('Abdul Karim', $resolved[0]['value']);
    }
}
