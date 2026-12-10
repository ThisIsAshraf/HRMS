<?php

declare(strict_types=1);

namespace App\Domains\Performance\Models;

use App\Domains\Shared\Models\BaseDomainModel;

class PerformanceReview extends BaseDomainModel
{
    protected $table = 'performance_reviews';

    protected $fillable = [
        'uuid',
        'review_cycle_id',
        'employment_id',
        'review_template_id',
        'reviewer_employment_id',
        'self_rating',
        'manager_rating',
        'final_rating',
        'status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'self_rating' => 'decimal:2',
            'manager_rating' => 'decimal:2',
            'final_rating' => 'decimal:2',
        ];
    }
}
