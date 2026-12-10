<?php

declare(strict_types=1);

namespace App\Domains\Expenses\Models;

use Illuminate\Database\Eloquent\Model;

class ExpenseItem extends Model
{
    protected $table = 'expense_items';

    protected $fillable = [
        'expense_claim_id',
        'expense_category_id',
        'expense_date',
        'merchant_name',
        'description',
        'claimed_amount',
        'approved_amount',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expense_date' => 'date',
            'claimed_amount' => 'decimal:4',
            'approved_amount' => 'decimal:4',
        ];
    }
}
