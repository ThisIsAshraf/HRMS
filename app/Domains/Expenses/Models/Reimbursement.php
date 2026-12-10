<?php

declare(strict_types=1);

namespace App\Domains\Expenses\Models;

use App\Domains\Shared\Models\BaseDomainModel;

class Reimbursement extends BaseDomainModel
{
    protected $table = 'reimbursements';

    protected $fillable = [
        'uuid',
        'expense_claim_id',
        'payroll_item_id',
        'currency_id',
        'amount',
        'payout_channel',
        'status',
        'paid_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:4',
            'paid_at' => 'datetime',
        ];
    }
}
