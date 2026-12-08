<?php

declare(strict_types=1);

namespace App\Domains\Leave\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeavePolicyVersion extends Model
{
    protected $table = 'leave_policy_versions';

    protected $fillable = [
        'leave_policy_id',
        'version_number',
        'annual_entitlement_days',
        'accrual_frequency',
        'allow_carry_forward',
        'max_carry_forward_days',
        'carry_forward_expiry_months',
        'allow_encashment',
        'max_encashment_days',
        'allow_negative_balance',
        'min_service_days_eligibility',
        'effective_from',
        'effective_to',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version_number' => 'integer',
            'annual_entitlement_days' => 'decimal:2',
            'allow_carry_forward' => 'boolean',
            'max_carry_forward_days' => 'decimal:2',
            'allow_encashment' => 'boolean',
            'max_encashment_days' => 'decimal:2',
            'allow_negative_balance' => 'boolean',
            'effective_from' => 'date',
            'effective_to' => 'date',
        ];
    }

    /**
     * @return BelongsTo<LeavePolicy, $this>
     */
    public function policy(): BelongsTo
    {
        return $this->belongsTo(LeavePolicy::class, 'leave_policy_id');
    }
}
