<?php

declare(strict_types=1);

namespace App\Domains\Training\Models;

use App\Domains\Shared\Models\BaseDomainModel;

class TrainingSession extends BaseDomainModel
{
    protected $table = 'training_sessions';

    protected $fillable = [
        'uuid',
        'training_course_id',
        'instructor_name',
        'start_date',
        'end_date',
        'location_or_link',
        'max_participants',
        'status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'max_participants' => 'integer',
        ];
    }
}
