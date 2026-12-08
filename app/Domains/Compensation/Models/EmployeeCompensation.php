<?php

declare(strict_types=1);

namespace App\Domains\Compensation\Models;

use App\Domains\EmployeeCore\Models\Employment;
use App\Domains\Shared\Models\BaseDomainModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeCompensation extends BaseDomainModel
{
    protected $table = 'employee_compensations';

    protected $fillable = [
        'uuid',
        'employment_id',
        'legal_entity_id',
        'salary_structure_id',
        'pay_grade_id',
        'pay_frequency_id',
        'currency_id',
        'basic_salary_amount',
        'gross_salary_amount',
        'effective_from',
        'effective_to',
        'status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'basic_salary_amount' => 'decimal:4',
            'gross_salary_amount' => 'decimal:4',
            'effective_from' => 'date',
            'effective_to' => 'date',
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
