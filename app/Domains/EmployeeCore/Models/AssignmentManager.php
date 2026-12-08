<?php

declare(strict_types=1);

namespace App\Domains\EmployeeCore\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssignmentManager extends Model
{
    protected $table = 'assignment_managers';

    protected $fillable = [
        'employee_assignment_id',
        'manager_employment_id',
        'reporting_type',
        'effective_from',
        'effective_to',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'effective_from' => 'date',
            'effective_to' => 'date',
        ];
    }

    /**
     * @return BelongsTo<EmployeeAssignment, $this>
     */
    public function assignment(): BelongsTo
    {
        return $this->belongsTo(EmployeeAssignment::class, 'employee_assignment_id');
    }

    /**
     * @return BelongsTo<Employment, $this>
     */
    public function managerEmployment(): BelongsTo
    {
        return $this->belongsTo(Employment::class, 'manager_employment_id');
    }
}
