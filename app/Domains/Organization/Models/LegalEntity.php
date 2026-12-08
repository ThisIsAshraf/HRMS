<?php

declare(strict_types=1);

namespace App\Domains\Organization\Models;

use App\Domains\Shared\Models\BaseDomainModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class LegalEntity extends BaseDomainModel
{
    use SoftDeletes;

    protected $table = 'legal_entities';

    protected $fillable = [
        'uuid',
        'company_id',
        'country_id',
        'code',
        'legal_name',
        'registration_number',
        'tax_registration_number',
        'base_currency_id',
        'timezone',
        'status',
    ];

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    /**
     * @return HasMany<Branch, $this>
     */
    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class, 'legal_entity_id');
    }

    /**
     * @return HasMany<Department, $this>
     */
    public function departments(): HasMany
    {
        return $this->hasMany(Department::class, 'legal_entity_id');
    }

    /**
     * @return HasMany<JobPosition, $this>
     */
    public function jobPositions(): HasMany
    {
        return $this->hasMany(JobPosition::class, 'legal_entity_id');
    }
}
