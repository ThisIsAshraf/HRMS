<?php

declare(strict_types=1);

namespace App\Domains\Attendance\Models;

use Illuminate\Database\Eloquent\Model;

class Shift extends Model
{
    protected $table = 'shifts';

    protected $fillable = [
        'legal_entity_id',
        'code',
        'name',
        'start_time',
        'end_time',
        'break_duration_minutes',
        'grace_late_minutes',
        'grace_early_minutes',
        'is_overnight',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'break_duration_minutes' => 'integer',
            'grace_late_minutes' => 'integer',
            'grace_early_minutes' => 'integer',
            'is_overnight' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
