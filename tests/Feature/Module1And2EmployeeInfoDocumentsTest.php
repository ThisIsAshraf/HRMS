<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\EmployeeCore\Services\EmployeeLifecycleService;
use App\Domains\Identity\Models\User;
use App\Domains\Organization\Models\Branch;
use App\Domains\Organization\Models\Department;
use App\Domains\Organization\Models\JobPosition;
use App\Domains\Organization\Models\LegalEntity;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Module1And2EmployeeInfoDocumentsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_module1_photo_contacts_addresses_status_and_module2_document_expiry_versions(): void
    {
        Storage::fake('local');

        /** @var User $admin */
        $admin = User::where('email', 'admin@noorstaffing.com')->firstOrFail();
        /** @var LegalEntity $bdEntity */
        $bdEntity = LegalEntity::where('code', 'LE-BD-01')->firstOrFail();
        $bdBranch = Branch::where('legal_entity_id', $bdEntity->id)->firstOrFail();

        $dept = Department::create([
            'legal_entity_id' => $bdEntity->id,
            'code' => 'MOD1-BD',
            'name' => 'Product Delivery',
            'status' => 'active',
        ]);

        $pos = JobPosition::create([
            'legal_entity_id' => $bdEntity->id,
            'department_id' => $dept->id,
            'code' => 'PM-BD',
            'title' => 'Product Manager',
        ]);

        $ftId = (int) DB::table('employment_types')->where('code', 'full_time')->value('id');
        /** @var EmployeeLifecycleService $empService */
        $empService = app(EmployeeLifecycleService::class);

        $emp = $empService->hireEmployee([
            'first_name' => 'Farhana',
            'last_name' => 'Kabir',
            'legal_entity_id' => $bdEntity->id,
            'employee_number' => 'BD-PM-01',
            'employment_type_id' => $ftId,
            'hire_date' => '2026-01-10',
            'branch_id' => $bdBranch->id,
            'department_id' => $dept->id,
            'job_position_id' => $pos->id,
        ], $admin->id);

        // Module 1: Upload Profile Photo, Personal Bio, Contact, Address & Status Transition
        $avatar = UploadedFile::fake()->image('farhana.jpg', 200, 200);
        $this->actingAs($admin)->post("/employees/{$emp->uuid}/photo", [
            'photo' => $avatar,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->actingAs($admin)->get("/employees/{$emp->uuid}/photo")->assertOk();

        $this->actingAs($admin)->post("/employees/{$emp->uuid}/personal", [
            'preferred_name' => 'Farhana',
            'blood_group' => 'B+',
            'marital_status' => 'married',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->actingAs($admin)->post("/employees/{$emp->uuid}/contacts", [
            'contact_type' => 'mobile_phone',
            'value' => '+8801711000222',
            'is_primary' => true,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->actingAs($admin)->post("/employees/{$emp->uuid}/addresses", [
            'address_type' => 'permanent',
            'country_id' => $bdEntity->country_id,
            'address_line_1' => 'House 12, Road 7, Uttara, Dhaka',
            'postal_code' => '1230',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->actingAs($admin)->post("/employees/{$emp->uuid}/status", [
            'status_code' => 'on_leave',
        ])->assertSessionHasNoErrors()->assertRedirect();

        // Module 2: Upload Passport with Expiry -> Upload Version v2 -> Verify
        $passportTypeId = (int) DB::table('document_types')->where('code', 'PASSPORT')->value('id');
        $pdfV1 = UploadedFile::fake()->create('passport_v1.pdf', 120, 'application/pdf');

        $this->actingAs($admin)->post("/employees/{$emp->uuid}/documents", [
            'document_type_id' => $passportTypeId,
            'title' => 'Bangladesh E-Passport',
            'document_number' => 'A09876543',
            'expiry_date' => '2027-01-15',
            'file' => $pdfV1,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $docUuid = (string) DB::table('employee_documents')->where('employment_id', $emp->id)->value('uuid');
        $pdfV2 = UploadedFile::fake()->create('passport_v2.pdf', 130, 'application/pdf');

        $this->actingAs($admin)->post("/documents/{$docUuid}/versions", [
            'expiry_date' => '2036-01-15',
            'file' => $pdfV2,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->actingAs($admin)->post("/documents/{$docUuid}/verify", [
            'status' => 'verified',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseHas('employee_documents', [
            'uuid' => $docUuid,
            'current_version_number' => 2,
        ]);

        $this->actingAs($admin)->get("/employees/{$emp->uuid}")->assertOk();
    }
}
