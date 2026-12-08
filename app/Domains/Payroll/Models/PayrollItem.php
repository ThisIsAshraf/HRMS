<?php

declare(strict_types=1);

namespace App\Domains\Payroll\Models;

use App\Domains\Shared\Models\BaseDomainModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollItem extends BaseDomainModel
{
    protected $table = 'payroll_items';

    protected $fillable = [
        'uuid',
        'payroll_run_employee_id',
        'currency_id',
        'exchange_rate_snapshot',
        'basic_amount',
        'total_earnings_amount',
        'total_deductions_amount',
        'tax_amount',
        'statutory_employee_amount',
        'statutory_employer_amount',
        'net_pay_amount',
        'calculation_trace',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'exchange_rate_snapshot' => 'decimal:8',
            'basic_amount' => 'decimal:4',
            'total_earnings_amount' => 'decimal:4',
            'total_deductions_amount' => 'decimal:4',
            'tax_amount' => 'decimal:4',
            'statutory_employee_amount' => 'decimal:4',
            'statutory_employer_amount' => 'decimal:4',
            'net_pay_amount' => 'decimal:4',
            'calculation_trace' => 'array',
        ];
    }

    /**
     * @return BelongsTo<PayrollRunEmployee, $this>
     */
    public function runEmployee(): BelongsTo
    {
        return $this->belongsTo(PayrollRunEmployee::class, 'payroll_run_employee_id');
    }
}
