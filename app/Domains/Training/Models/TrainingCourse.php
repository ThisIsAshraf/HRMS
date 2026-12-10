<?php

declare(strict_types=1);

namespace App\Domains\Training\Models;

use App\Domains\Shared\Models\BaseDomainModel;

class TrainingCourse extends BaseDomainModel
{
    protected $table = 'training_courses';

    protected $fillable = [
        'uuid',
        'training_category_id',
        'code',
        'title',
        'description',
        'duration_hours',
        'is_mandatory',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'duration_hours' => 'decimal:2',
            'is_mandatory' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
