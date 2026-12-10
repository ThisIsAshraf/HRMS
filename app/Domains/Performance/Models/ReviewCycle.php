<?php

declare(strict_types=1);

namespace App\Domains\Performance\Models;

use App\Domains\Shared\Models\BaseDomainModel;

class ReviewCycle extends BaseDomainModel
{
    protected $table = 'review_cycles';

    protected $fillable = [
        'uuid',
        'organization_group_id',
        'name',
        'period_start_date',
        'period_end_date',
        'status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'period_start_date' => 'date',
            'period_end_date' => 'date',
        ];
    }
}
