<?php

declare(strict_types=1);

namespace App\Domains\OnboardingOffboarding\Models;

use Illuminate\Database\Eloquent\Model;

class ExitClearance extends Model
{
    protected $table = 'exit_clearances';

    protected $fillable = [
        'employee_offboarding_id',
        'department_or_area',
        'clearance_item',
        'status',
        'cleared_by_user_id',
        'cleared_at',
        'remarks',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cleared_at' => 'datetime',
        ];
    }
}
