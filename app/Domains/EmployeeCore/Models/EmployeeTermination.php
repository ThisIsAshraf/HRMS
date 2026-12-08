<?php

declare(strict_types=1);

namespace App\Domains\EmployeeCore\Models;

use App\Domains\Shared\Models\BaseDomainModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeTermination extends BaseDomainModel
{
    protected $table = 'employee_terminations';

    protected $fillable = [
        'uuid',
        'employment_id',
        'termination_reason_id',
        'resignation_submitted_date',
        'last_working_date',
        'termination_effective_date',
        'is_eligible_for_rehire',
        'status',
        'remarks',
        'processed_by_user_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'resignation_submitted_date' => 'date',
            'last_working_date' => 'date',
            'termination_effective_date' => 'date',
            'is_eligible_for_rehire' => 'boolean',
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
