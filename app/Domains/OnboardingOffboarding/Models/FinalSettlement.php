<?php

declare(strict_types=1);

namespace App\Domains\OnboardingOffboarding\Models;

use App\Domains\Shared\Models\BaseDomainModel;

class FinalSettlement extends BaseDomainModel
{
    protected $table = 'final_settlements';

    protected $fillable = [
        'uuid',
        'employee_offboarding_id',
        'payroll_run_id',
        'currency_id',
        'unpaid_salary_amount',
        'leave_encashment_amount',
        'severance_or_gratuity_amount',
        'deductions_amount',
        'net_settlement_amount',
        'status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'unpaid_salary_amount' => 'decimal:4',
            'leave_encashment_amount' => 'decimal:4',
            'severance_or_gratuity_amount' => 'decimal:4',
            'deductions_amount' => 'decimal:4',
            'net_settlement_amount' => 'decimal:4',
        ];
    }
}
