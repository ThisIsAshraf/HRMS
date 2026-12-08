<?php

declare(strict_types=1);

namespace App\Domains\Organization\Models;

use App\Domains\Shared\Models\BaseDomainModel;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class OrganizationGroup extends BaseDomainModel
{
    use SoftDeletes;

    protected $table = 'organization_groups';

    protected $fillable = [
        'uuid',
        'name',
        'code',
        'registration_number',
        'default_currency_id',
        'status',
    ];

    /**
     * @return HasMany<Company, $this>
     */
    public function companies(): HasMany
    {
        return $this->hasMany(Company::class, 'organization_group_id');
    }
}
