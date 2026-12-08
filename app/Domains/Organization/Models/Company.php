<?php

declare(strict_types=1);

namespace App\Domains\Organization\Models;

use App\Domains\Shared\Models\BaseDomainModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Company extends BaseDomainModel
{
    use SoftDeletes;

    protected $table = 'companies';

    protected $fillable = [
        'organization_group_id',
        'parent_company_id',
        'uuid',
        'name',
        'code',
        'company_type',
        'status',
    ];

    /**
     * @return BelongsTo<OrganizationGroup, $this>
     */
    public function organizationGroup(): BelongsTo
    {
        return $this->belongsTo(OrganizationGroup::class, 'organization_group_id');
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function parentCompany(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_company_id');
    }

    /**
     * @return HasMany<LegalEntity, $this>
     */
    public function legalEntities(): HasMany
    {
        return $this->hasMany(LegalEntity::class, 'company_id');
    }
}
