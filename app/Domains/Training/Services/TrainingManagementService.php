<?php

declare(strict_types=1);

namespace App\Domains\Training\Services;

use App\Domains\Training\Models\EmployeeCertification;
use App\Domains\Training\Models\TrainingCourse;
use App\Domains\Training\Models\TrainingSession;
use Illuminate\Support\Facades\DB;

class TrainingManagementService
{
    public function createCourseAndSession(
        string $categoryCode,
        string $categoryName,
        string $courseCode,
        string $title,
        string $durationHours,
        string $startDate,
        string $endDate,
        bool $isMandatory = false,
    ): TrainingSession {
        return DB::transaction(function () use ($categoryCode, $categoryName, $courseCode, $title, $durationHours, $startDate, $endDate, $isMandatory): TrainingSession {
            DB::table('training_categories')->updateOrInsert(
                ['code' => $categoryCode],
                ['name' => $categoryName, 'created_at' => now('UTC'), 'updated_at' => now('UTC')]
            );
            $catId = (int) DB::table('training_categories')->where('code', $categoryCode)->value('id');

            $course = TrainingCourse::firstOrCreate(
                ['code' => $courseCode],
                [
                    'training_category_id' => $catId,
                    'title' => $title,
                    'duration_hours' => $durationHours,
                    'is_mandatory' => $isMandatory,
                    'is_active' => true,
                ]
            );

            return TrainingSession::create([
                'training_course_id' => $course->id,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'status' => 'scheduled',
            ]);
        });
    }

    public function enrollAndComplete(TrainingSession $session, int $employmentId, string $score = '95.00'): int
    {
        return DB::transaction(function () use ($session, $employmentId, $score): int {
            $enrollmentId = DB::table('training_enrollments')->insertGetId([
                'training_session_id' => $session->id,
                'employment_id' => $employmentId,
                'status' => 'completed',
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]);

            DB::table('training_assessments')->insert([
                'training_enrollment_id' => $enrollmentId,
                'score' => $score,
                'passed' => (float) $score >= 70.0,
                'evaluated_at' => now('UTC'),
            ]);

            return $enrollmentId;
        });
    }

    public function recordCertification(
        int $employmentId,
        string $certName,
        string $authority,
        ?string $credentialNumber,
        string $issuedDate,
        ?string $expiryDate = null,
    ): EmployeeCertification {
        return EmployeeCertification::create([
            'employment_id' => $employmentId,
            'certification_name' => $certName,
            'issuing_authority' => $authority,
            'credential_number' => $credentialNumber,
            'issued_date' => $issuedDate,
            'expiry_date' => $expiryDate,
        ]);
    }
}
