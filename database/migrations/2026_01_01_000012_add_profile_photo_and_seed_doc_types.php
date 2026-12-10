<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('persons', 'profile_photo_path')) {
            Schema::table('persons', function (Blueprint $table): void {
                $table->string('profile_photo_path', 255)->nullable()->after('blood_group');
            });
        }

        // Ensure standard employment statuses exist
        foreach ([
            ['code' => 'active', 'name' => 'Active'],
            ['code' => 'probation', 'name' => 'Probation'],
            ['code' => 'on_leave', 'name' => 'On Leave'],
            ['code' => 'resigned', 'name' => 'Resigned'],
            ['code' => 'terminated', 'name' => 'Terminated'],
        ] as $status) {
            DB::table('employment_statuses')->updateOrInsert(
                ['code' => $status['code']],
                ['name' => $status['name'], 'created_at' => now('UTC'), 'updated_at' => now('UTC')]
            );
        }

        // Ensure standard document category & 10 core document types exist
        DB::table('document_categories')->updateOrInsert(
            ['code' => 'GENERAL'],
            ['name' => 'Employee & HR Records', 'created_at' => now('UTC'), 'updated_at' => now('UTC')]
        );
        $catId = (int) DB::table('document_categories')->where('code', 'GENERAL')->value('id');

        $docTypes = [
            ['code' => 'PASSPORT', 'name' => 'Passport', 'has_expiry' => true, 'is_confidential' => true],
            ['code' => 'NATIONAL_ID', 'name' => 'National ID / SSN / NID', 'has_expiry' => false, 'is_confidential' => true],
            ['code' => 'DRIVING_LICENCE', 'name' => 'Driving Licence', 'has_expiry' => true, 'is_confidential' => false],
            ['code' => 'CV_RESUME', 'name' => 'CV & Resume', 'has_expiry' => false, 'is_confidential' => false],
            ['code' => 'EDUCATION_CERT', 'name' => 'Educational Certificate', 'has_expiry' => false, 'is_confidential' => false],
            ['code' => 'EMPLOYMENT_CONTRACT', 'name' => 'Employment Contract', 'has_expiry' => true, 'is_confidential' => true],
            ['code' => 'OFFER_LETTER', 'name' => 'Offer Letter', 'has_expiry' => false, 'is_confidential' => true],
            ['code' => 'WORK_PERMIT_VISA', 'name' => 'Work Permit & Visa', 'has_expiry' => true, 'is_confidential' => true],
            ['code' => 'TAX_DOCUMENT', 'name' => 'Tax Document (W-2 / TIN / Form-16)', 'has_expiry' => false, 'is_confidential' => true],
            ['code' => 'EXPERIENCE_LETTER', 'name' => 'Experience & Reference Letter', 'has_expiry' => false, 'is_confidential' => false],
        ];

        foreach ($docTypes as $dt) {
            DB::table('document_types')->updateOrInsert(
                ['code' => $dt['code']],
                [
                    'document_category_id' => $catId,
                    'name' => $dt['name'],
                    'has_expiry' => $dt['has_expiry'],
                    'is_mandatory' => false,
                    'is_confidential' => $dt['is_confidential'],
                    'created_at' => now('UTC'),
                    'updated_at' => now('UTC'),
                ]
            );
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('persons', 'profile_photo_path')) {
            Schema::table('persons', function (Blueprint $table): void {
                $table->dropColumn('profile_photo_path');
            });
        }
    }
};
