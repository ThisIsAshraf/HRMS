<?php

declare(strict_types=1);

namespace App\Domains\Leave\Models;

use App\Domains\EmployeeCore\Models\Employment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeaveEntitlement extends Model
{
    protected $table = 'leave_entitlements';

    protected $fillable = [
        'employment_id',
        'leave_type_id',
        'leave_policy_version_id',
        'leave_year',
        'entitled_days',
        'carried_forward_days',
        'accrued_days',
        'used_days',
        'pending_days',
        'encashed_days',
        'available_balance_days',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'leave_year' => 'integer',
            'entitled_days' => 'decimal:2',
            'carried_forward_days' => 'decimal:2',
            'accrued_days' => 'decimal:2',
            'used_days' => 'decimal:2',
            'pending_days' => 'decimal:2',
            'encashed_days' => 'decimal:2',
            'available_balance_days' => 'decimal:2',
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
     * @return BelongsTo<LeaveType, $this>
     */
    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class, 'leave_type_id');
    }
}
