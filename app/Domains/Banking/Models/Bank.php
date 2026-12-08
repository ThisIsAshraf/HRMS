<?php

declare(strict_types=1);

namespace App\Domains\Banking\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Bank extends Model
{
    protected $table = 'banks';

    protected $fillable = [
        'country_id',
        'code',
        'name',
        'swift_bic',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<BankBranch, $this>
     */
    public function branches(): HasMany
    {
        return $this->hasMany(BankBranch::class, 'bank_id');
    }
}
