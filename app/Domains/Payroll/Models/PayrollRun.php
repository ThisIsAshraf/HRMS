<?php

declare(strict_types=1);

namespace App\Domains\Payroll\Models;

use App\Domains\Shared\Models\BaseDomainModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayrollRun extends BaseDomainModel
{
    protected $table = 'payroll_runs';

    protected $fillable = [
        'uuid',
        'legal_entity_id',
        'payroll_period_id',
        'currency_id',
        'run_number',
        'run_type',
        'status',
        'total_gross_amount',
        'total_deductions_amount',
        'total_net_amount',
        'total_employer_cost_amount',
        'rule_versions_snapshot',
        'calculated_by_user_id',
        'calculated_at',
        'approved_by_user_id',
        'approved_at',
        'finalized_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'total_gross_amount' => 'decimal:4',
            'total_deductions_amount' => 'decimal:4',
            'total_net_amount' => 'decimal:4',
            'total_employer_cost_amount' => 'decimal:4',
            'rule_versions_snapshot' => 'array',
            'calculated_at' => 'datetime',
            'approved_at' => 'datetime',
            'finalized_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<PayrollPeriod, $this>
     */
    public function period(): BelongsTo
    {
        return $this->belongsTo(PayrollPeriod::class, 'payroll_period_id');
    }

    /**
     * @return HasMany<PayrollRunEmployee, $this>
     */
    public function employees(): HasMany
    {
        return $this->hasMany(PayrollRunEmployee::class, 'payroll_run_id');
    }
}
