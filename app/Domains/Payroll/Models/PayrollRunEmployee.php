<?php

declare(strict_types=1);

namespace App\Domains\Payroll\Models;

use App\Domains\EmployeeCore\Models\Employment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PayrollRunEmployee extends Model
{
    protected $table = 'payroll_run_employees';

    protected $fillable = [
        'payroll_run_id',
        'employment_id',
        'legal_entity_id',
        'employee_compensation_id',
        'status',
        'worked_days',
        'paid_leave_days',
        'unpaid_leave_days',
        'overtime_hours',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'worked_days' => 'decimal:2',
            'paid_leave_days' => 'decimal:2',
            'unpaid_leave_days' => 'decimal:2',
            'overtime_hours' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Employment, $this>
     */
    public function employment(): BelongsTo
    {
        return $this->belongsTo(Employment::class, 'employment_id');
    }

    /**
     * @return HasOne<PayrollItem, $this>
     */
    public function item(): HasOne
    {
        return $this->hasOne(PayrollItem::class, 'payroll_run_employee_id');
    }
}
