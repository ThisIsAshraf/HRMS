<?php

declare(strict_types=1);

namespace App\Domains\Leave\Models;

use Illuminate\Database\Eloquent\Model;

class LeaveType extends Model
{
    protected $table = 'leave_types';

    protected $fillable = [
        'country_id',
        'code',
        'name',
        'is_paid',
        'requires_attachment',
        'allow_half_day',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_paid' => 'boolean',
            'requires_attachment' => 'boolean',
            'allow_half_day' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
