<?php

declare(strict_types=1);

namespace App\Domains\Performance\Services;

use App\Domains\Performance\Models\PerformanceGoal;
use App\Domains\Performance\Models\PerformanceReview;
use App\Domains\Performance\Models\ReviewCycle;
use Illuminate\Support\Facades\DB;

class PerformanceManagementService
{
    public function createCycle(int $orgGroupId, string $name, string $startDate, string $endDate): ReviewCycle
    {
        return ReviewCycle::create([
            'organization_group_id' => $orgGroupId,
            'name' => $name,
            'period_start_date' => $startDate,
            'period_end_date' => $endDate,
            'status' => 'active',
        ]);
    }

    public function assignGoal(int $employmentId, ?int $cycleId, string $title, string $weightPercentage, ?string $dueDate = null): PerformanceGoal
    {
        return PerformanceGoal::create([
            'employment_id' => $employmentId,
            'review_cycle_id' => $cycleId,
            'title' => $title,
            'weight_percentage' => $weightPercentage,
            'progress_percentage' => 0,
            'due_date' => $dueDate,
            'status' => 'active',
        ]);
    }

    public function updateGoalProgress(PerformanceGoal $goal, int $progressPercentage, int $actorUserId, ?string $notes = null): PerformanceGoal
    {
        $clamped = max(0, min(100, $progressPercentage));

        $goal->update([
            'progress_percentage' => $clamped,
            'status' => $clamped === 100 ? 'completed' : 'active',
        ]);

        DB::table('performance_goal_updates')->insert([
            'performance_goal_id' => $goal->id,
            'progress_percentage' => $clamped,
            'update_notes' => $notes,
            'updated_by_user_id' => $actorUserId,
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        return $goal->fresh() ?? $goal;
    }

    public function submitReviewRatings(
        int $cycleId,
        int $employmentId,
        int $templateId,
        ?int $reviewerEmploymentId,
        string $selfRating,
        string $managerRating,
        string $finalRating,
    ): PerformanceReview {
        return PerformanceReview::updateOrCreate(
            ['review_cycle_id' => $cycleId, 'employment_id' => $employmentId],
            [
                'review_template_id' => $templateId,
                'reviewer_employment_id' => $reviewerEmploymentId,
                'self_rating' => $selfRating,
                'manager_rating' => $managerRating,
                'final_rating' => $finalRating,
                'status' => 'completed',
            ]
        );
    }
}
