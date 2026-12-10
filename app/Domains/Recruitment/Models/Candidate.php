<?php

declare(strict_types=1);

namespace App\Domains\Recruitment\Models;

use App\Domains\Shared\Models\BaseDomainModel;
use Illuminate\Database\Eloquent\SoftDeletes;

class Candidate extends BaseDomainModel
{
    use SoftDeletes;

    protected $table = 'candidates';

    protected $fillable = [
        'uuid',
        'linked_person_id',
        'first_name',
        'last_name',
        'primary_email',
        'primary_phone',
        'source',
        'is_blacklisted',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_blacklisted' => 'boolean',
        ];
    }
}
