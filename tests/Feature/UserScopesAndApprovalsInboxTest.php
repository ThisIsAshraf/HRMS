<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Identity\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UserScopesAndApprovalsInboxTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_admin_can_provision_scoped_hr_manager_and_build_multi_step_workflow(): void
    {
        /** @var User $admin */
        $admin = User::where('email', 'admin@noorstaffing.com')->firstOrFail();
        $bdEntity = DB::table('legal_entities')->where('code', 'LE-BD-01')->first();
        $hrRoleId = (int) DB::table('roles')->where('code', 'hr_manager')->value('id');

        // 1. Provision Bangladesh HR Manager via UserAccessController
        $this->actingAs($admin)->post('/administration/users', [
            'name' => 'Tahmid Rahman',
            'email' => 'tahmid.hr@noorstaffing.com',
            'password' => 'SecurePass@2026!',
            'timezone' => 'Asia/Dhaka',
            'role_id' => $hrRoleId,
            'scope_type' => 'legal_entity',
            'scope_id' => $bdEntity->id,
            'include_children' => true,
        ])->assertRedirect();

        $createdUser = User::where('email', 'tahmid.hr@noorstaffing.com')->firstOrFail();
        $this->assertEquals([$bdEntity->id], $createdUser->allowedLegalEntityIds());

        // 2. Publish workflow + append conditional Step 2
        $this->actingAs($admin)->post('/administration/workflows', [
            'code' => 'WF-MULTI-LEAVE',
            'name' => 'Multi-Step Leave Workflow',
            'module' => 'leave',
            'step_name' => 'Line Manager Approval',
            'assignee_type' => 'reporting_manager',
        ])->assertRedirect();

        $versionId = (int) DB::table('workflow_versions')->orderByDesc('id')->value('id');

        $this->actingAs($admin)->post("/administration/workflows/versions/{$versionId}/steps", [
            'name' => 'HR Director Escalation',
            'assignee_type' => 'role',
            'condition_field' => 'total_days',
            'condition_operator' => '>',
            'condition_value' => '3',
        ])->assertRedirect();

        $this->assertEquals(2, DB::table('workflow_steps')->where('workflow_version_id', $versionId)->count());

        // 3. Unified Approvals Inbox renders cleanly
        $this->actingAs($admin)->get('/approvals')->assertOk();
    }
}
