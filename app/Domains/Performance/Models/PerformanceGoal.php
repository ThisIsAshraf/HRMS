<?php

declare(strict_types=1);

namespace App\Domains\Performance\Models;

use App\Domains\Shared\Models\BaseDomainModel;

class PerformanceGoal extends BaseDomainModel
{
    protected $table = 'performance_goals';

    protected $fillable = [
        'uuid',
        'employment_id',
        'review_cycle_id',
        'title',
        'description',
        'weight_percentage',
        'progress_percentage',
        'due_date',
        'status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'weight_percentage' => 'decimal:2',
            'progress_percentage' => 'integer',
            'due_date' => 'date',
        ];
    }
}
