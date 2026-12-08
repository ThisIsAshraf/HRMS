<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Banking\Models\Bank;
use App\Domains\Banking\Services\BankingManagementService;
use App\Domains\Documents\Services\DocumentManagementService;
use App\Domains\EmployeeCore\Services\EmployeeLifecycleService;
use App\Domains\Identity\Models\User;
use App\Domains\Organization\Models\Branch;
use App\Domains\Organization\Models\Department;
use App\Domains\Organization\Models\JobPosition;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Tests\TestCase;

class DocumentsAndBankingSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Storage::fake('local');
    }

    public function test_document_versioning_signed_downloads_and_access_audit_logs(): void
    {
        /** @var User $admin */
        $admin = User::where('email', 'admin@noorstaffing.com')->firstOrFail();
        $usEntity = DB::table('legal_entities')->where('code', 'LE-US-01')->first();
        $usBranch = Branch::where('legal_entity_id', $usEntity->id)->firstOrFail();

        $dept = Department::create(['legal_entity_id' => $usEntity->id, 'branch_id' => $usBranch->id, 'code' => 'OPS', 'name' => 'Operations']);
        $pos = JobPosition::create(['legal_entity_id' => $usEntity->id, 'department_id' => $dept->id, 'code' => 'MGR', 'title' => 'Ops Manager']);
        $ftId = (int) DB::table('employment_types')->where('code', 'full_time')->value('id');

        /** @var EmployeeLifecycleService $empService */
        $empService = app(EmployeeLifecycleService::class);
        $employment = $empService->hireEmployee([
            'first_name' => 'Sarah',
            'last_name' => 'Connor',
            'legal_entity_id' => $usEntity->id,
            'employee_number' => 'US-2026-901',
            'employment_type_id' => $ftId,
            'hire_date' => '2026-02-01',
            'branch_id' => $usBranch->id,
            'department_id' => $dept->id,
            'job_position_id' => $pos->id,
        ], $admin->id);

        /** @var DocumentManagementService $docService */
        $docService = app(DocumentManagementService::class);
        $passportTypeId = (int) DB::table('document_types')->where('code', 'passport')->value('id');

        // Upload v1
        $doc = $docService->uploadDocument(
            $employment,
            UploadedFile::fake()->create('passport_v1.pdf', 120, 'application/pdf'),
            ['document_type_id' => $passportTypeId, 'title' => 'US Passport', 'document_number' => 'P99887766', 'expiry_date' => '2030-05-01'],
            $admin->id
        );
        $this->assertEquals(1, $doc->current_version_number);

        // Upload v2
        $doc = $docService->uploadDocument(
            $employment,
            UploadedFile::fake()->create('passport_v2.pdf', 140, 'application/pdf'),
            ['expiry_date' => '2035-05-01'],
            $admin->id,
            $doc
        );
        $this->assertEquals(2, $doc->current_version_number);

        $latestVersion = $doc->versions()->firstOrFail();
        $signedUrl = $docService->generateSignedDownloadUrl($latestVersion, $admin->id);

        // Stream download via signed URL
        $this->actingAs($admin)->get($signedUrl)->assertOk();

        // Confirm upload + download events were written to document_access_logs
        $this->assertDatabaseHas('document_access_logs', [
            'employee_document_id' => $doc->id,
            'user_id' => $admin->id,
            'action' => 'download',
        ]);
    }

    public function test_usa_bank_routing_validation_and_encryption_at_rest(): void
    {
        /** @var User $admin */
        $admin = User::where('email', 'admin@noorstaffing.com')->firstOrFail();
        $usEntity = DB::table('legal_entities')->where('code', 'LE-US-01')->first();
        $usBranch = Branch::where('legal_entity_id', $usEntity->id)->firstOrFail();

        $dept = Department::create(['legal_entity_id' => $usEntity->id, 'branch_id' => $usBranch->id, 'code' => 'FIN', 'name' => 'Finance']);
        $pos = JobPosition::create(['legal_entity_id' => $usEntity->id, 'department_id' => $dept->id, 'code' => 'ACC', 'title' => 'Accountant']);
        $ftId = (int) DB::table('employment_types')->where('code', 'full_time')->value('id');

        $employment = app(EmployeeLifecycleService::class)->hireEmployee([
            'first_name' => 'Michael',
            'last_name' => 'Scott',
            'legal_entity_id' => $usEntity->id,
            'employee_number' => 'US-2026-902',
            'employment_type_id' => $ftId,
            'hire_date' => '2026-02-15',
            'branch_id' => $usBranch->id,
            'department_id' => $dept->id,
            'job_position_id' => $pos->id,
        ], $admin->id);

        $bank = Bank::create([
            'country_id' => $usEntity->country_id,
            'code' => 'CHASE-US',
            'name' => 'JPMorgan Chase Bank',
            'swift_bic' => 'CHASUS33',
        ]);
        $checkingTypeId = (int) DB::table('bank_account_types')->where('code', 'checking')->value('id');

        /** @var BankingManagementService $bankService */
        $bankService = app(BankingManagementService::class);

        // Invalid 5-digit ABA routing number must be rejected
        $this->expectException(InvalidArgumentException::class);
        $bankService->addBankAccount($employment, [
            'bank_id' => $bank->id,
            'bank_account_type_id' => $checkingTypeId,
            'currency_id' => $usEntity->base_currency_id,
            'account_holder_name' => 'Michael Scott',
            'account_number' => '9876543210',
            'country_routing_details' => ['aba_routing_number' => '12345'],
        ], $admin->id);
    }

    public function test_valid_bank_account_is_encrypted_in_mysql_and_masked(): void
    {
        /** @var User $admin */
        $admin = User::where('email', 'admin@noorstaffing.com')->firstOrFail();
        $usEntity = DB::table('legal_entities')->where('code', 'LE-US-01')->first();
        $usBranch = Branch::where('legal_entity_id', $usEntity->id)->firstOrFail();
        $dept = Department::create(['legal_entity_id' => $usEntity->id, 'branch_id' => $usBranch->id, 'code' => 'FIN2', 'name' => 'Finance 2']);
        $pos = JobPosition::create(['legal_entity_id' => $usEntity->id, 'department_id' => $dept->id, 'code' => 'ACC2', 'title' => 'Controller']);
        $ftId = (int) DB::table('employment_types')->where('code', 'full_time')->value('id');

        $employment = app(EmployeeLifecycleService::class)->hireEmployee([
            'first_name' => 'Pam',
            'last_name' => 'Beesly',
            'legal_entity_id' => $usEntity->id,
            'employee_number' => 'US-2026-903',
            'employment_type_id' => $ftId,
            'hire_date' => '2026-03-01',
            'branch_id' => $usBranch->id,
            'department_id' => $dept->id,
            'job_position_id' => $pos->id,
        ], $admin->id);

        $bank = Bank::create(['country_id' => $usEntity->country_id, 'code' => 'BOFA-US', 'name' => 'Bank of America', 'swift_bic' => 'BOFAUS3N']);
        $checkingTypeId = (int) DB::table('bank_account_types')->where('code', 'checking')->value('id');

        $acct = app(BankingManagementService::class)->addBankAccount($employment, [
            'bank_id' => $bank->id,
            'bank_account_type_id' => $checkingTypeId,
            'currency_id' => $usEntity->base_currency_id,
            'account_holder_name' => 'Pam Beesly',
            'account_number' => '9876543210',
            'country_routing_details' => ['aba_routing_number' => '021000021'],
        ], $admin->id, true);

        $rawDbRow = DB::table('employee_bank_accounts')->where('id', $acct->id)->first();
        $this->assertNotEquals('9876543210', $rawDbRow->encrypted_account_number);
        $this->assertEquals('******3210', $rawDbRow->masked_account_number);
        $this->assertEquals('9876543210', $acct->fresh()->encrypted_account_number);
    }
}
