<?php

declare(strict_types=1);

namespace App\Domains\Organization\Models;

use App\Domains\Shared\Models\BaseDomainModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CostCentre extends BaseDomainModel
{
    protected $table = 'cost_centres';

    protected $fillable = [
        'uuid',
        'legal_entity_id',
        'code',
        'name',
        'project_code',
        'status',
    ];

    /**
     * @return BelongsTo<LegalEntity, $this>
     */
    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class, 'legal_entity_id');
    }
}
