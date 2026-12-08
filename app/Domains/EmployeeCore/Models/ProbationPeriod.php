<?php

declare(strict_types=1);

namespace App\Domains\EmployeeCore\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProbationPeriod extends Model
{
    protected $table = 'probation_periods';

    protected $fillable = [
        'employment_id',
        'start_date',
        'initial_end_date',
        'extended_end_date',
        'confirmed_date',
        'outcome',
        'reviewed_by_user_id',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'initial_end_date' => 'date',
            'extended_end_date' => 'date',
            'confirmed_date' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Employment, $this>
     */
    public function employment(): BelongsTo
    {
        return $this->belongsTo(Employment::class, 'employment_id');
    }
}
