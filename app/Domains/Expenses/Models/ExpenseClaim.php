<?php

declare(strict_types=1);

namespace App\Domains\Expenses\Models;

use App\Domains\EmployeeCore\Models\Employment;
use App\Domains\Shared\Models\BaseDomainModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExpenseClaim extends BaseDomainModel
{
    protected $table = 'expense_claims';

    protected $fillable = [
        'uuid',
        'employment_id',
        'currency_id',
        'claim_number',
        'title',
        'total_claimed_amount',
        'total_approved_amount',
        'status',
        'submitted_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'total_claimed_amount' => 'decimal:4',
            'total_approved_amount' => 'decimal:4',
            'submitted_at' => 'datetime',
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
     * @return HasMany<ExpenseItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(ExpenseItem::class, 'expense_claim_id');
    }
}
