<?php

declare(strict_types=1);

namespace App\Domains\Compensation\Models;

use App\Domains\Shared\Models\BaseDomainModel;

class SalaryStructure extends BaseDomainModel
{
    protected $table = 'salary_structures';

    protected $fillable = [
        'uuid',
        'legal_entity_id',
        'pay_frequency_id',
        'currency_id',
        'code',
        'name',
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
}
