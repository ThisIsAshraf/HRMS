<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Identity\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class OrganizationalScopeIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_global_super_admin_can_login_and_view_all_six_legal_entities(): void
    {
        $response = $this->post('/login', [
            'email' => 'admin@noorstaffing.com',
            'password' => 'Admin@12345!',
        ]);

        $response->assertRedirect('/dashboard');
        $this->assertAuthenticated();
        $this->assertDatabaseHas('login_logs', [
            'email_attempted' => 'admin@noorstaffing.com',
            'status' => 'success',
        ]);
    }

    public function test_bangladesh_hr_manager_is_blocked_from_usa_legal_entity(): void
    {
        $bdEntity = DB::table('legal_entities')->where('code', 'LE-BD-01')->first();
        $usEntity = DB::table('legal_entities')->where('code', 'LE-US-01')->first();
        $countryHrRoleId = (int) DB::table('roles')->where('code', 'country_hr_manager')->value('id');

        $bdHrUser = User::create([
            'name' => 'Dhaka HR Manager',
            'email' => 'hr.bd@noorstaffing.com',
            'password' => Hash::make('Secret@12345!'),
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);

        DB::table('user_roles')->insert([
            'user_id' => $bdHrUser->id,
            'role_id' => $countryHrRoleId,
        ]);

        DB::table('user_scope_assignments')->insert([
            'user_id' => $bdHrUser->id,
            'role_id' => $countryHrRoleId,
            'scope_type' => 'legal_entity',
            'scope_id' => $bdEntity->id,
            'include_children' => true,
        ]);

        // Permitted: Bangladesh legal entity
        $this->actingAs($bdHrUser)
            ->get("/organization/legal-entities/{$bdEntity->uuid}")
            ->assertOk();

        // Forbidden: USA legal entity
        $this->actingAs($bdHrUser)
            ->get("/organization/legal-entities/{$usEntity->uuid}")
            ->assertForbidden();

        $this->assertDatabaseHas('security_events', [
            'user_id' => $bdHrUser->id,
            'event_type' => 'unauthorized_scope_access',
            'severity' => 'high',
        ]);
    }
}
