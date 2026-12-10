<?php

declare(strict_types=1);

namespace App\Domains\OnboardingOffboarding\Models;

use Illuminate\Database\Eloquent\Model;

class OnboardingTaskAssignment extends Model
{
    protected $table = 'onboarding_task_assignments';

    protected $fillable = [
        'employee_onboarding_id',
        'onboarding_task_id',
        'assigned_to_user_id',
        'due_date',
        'status',
        'completed_at',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'completed_at' => 'datetime',
        ];
    }
}
