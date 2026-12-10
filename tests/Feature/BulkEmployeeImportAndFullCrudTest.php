<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Identity\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BulkEmployeeImportAndFullCrudTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_bulk_employee_csv_import_timesheets_and_excel_custom_column_export(): void
    {
        /** @var User $admin */
        $admin = User::where('email', 'admin@noorstaffing.com')->firstOrFail();

        // 1. Download Bulk Template & Import 2 Employees in Bulk
        $this->actingAs($admin)->get('/employees/bulk-template')->assertOk();

        $csvContent = implode("\n", [
            'employee_number,first_name,last_name,preferred_name,gender_code,marital_status,blood_group,work_email,personal_phone,legal_entity_code,branch_code,department_code,position_code,hire_date,basic_salary,gross_salary,address_line_1,emergency_name,emergency_phone,dependent_name',
            'BULK-101,Nadia,Islam,Nadia,female,single,A+,nadia@noorstaffing.com,+8801700000101,LE-BD-01,BR-DHK-HQ,ENG,SWE,2026-04-01,50000,85000,Dhanmondi Dhaka,Karim Islam,+8801700000102,',
            'BULK-102,Marcus,Vance,Marc,male,married,O+,marcus@noorstaffing.com,+12125550199,LE-US-01,BR-NYC-HQ,ENG,SWE,2026-04-01,8000,12000,5th Ave NYC,Julia Vance,+12125550188,Leo Vance',
        ]);

        $file = UploadedFile::fake()->createWithContent('employees_bulk.csv', $csvContent);

        $this->actingAs($admin)->post('/employees/bulk-import', [
            'file' => $file,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseHas('employments', ['employee_number' => 'BULK-101']);
        $this->assertDatabaseHas('employments', ['employee_number' => 'BULK-102']);
        $this->assertDatabaseHas('employee_compensations', ['gross_salary_amount' => 85000]);

        // 2. Submit & Approve Weekly Timesheet
        $empId = (int) DB::table('employments')->where('employee_number', 'BULK-101')->value('id');
        $this->actingAs($admin)->post('/leave-attendance/timesheets', [
            'employment_id' => $empId,
            'period_start_date' => '2026-04-06',
            'period_end_date' => '2026-04-12',
            'total_regular_hours' => 40,
            'total_overtime_hours' => 4.5,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $tsUuid = (string) DB::table('timesheets')->where('employment_id', $empId)->value('uuid');
        $this->actingAs($admin)->post("/leave-attendance/timesheets/{$tsUuid}/approve")
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertDatabaseHas('timesheets', ['uuid' => $tsUuid, 'status' => 'approved']);

        // 3. Filtered Custom-Column Excel (.xls) Export
        $this->actingAs($admin)
            ->get('/reports/export-excel/employees?search=BULK&columns=employee_number,first_name,legal_entity')
            ->assertOk();

        // 4. Delete Employee
        $empUuid = (string) DB::table('employments')->where('employee_number', 'BULK-102')->value('uuid');
        $this->actingAs($admin)->delete("/employees/{$empUuid}")
            ->assertSessionHasNoErrors()
            ->assertRedirect();
    }
}
