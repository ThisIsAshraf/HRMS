<?php

declare(strict_types=1);

namespace App\Domains\Workflow\Models;

use App\Domains\Shared\Models\BaseDomainModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Workflow extends BaseDomainModel
{
    protected $table = 'workflows';

    protected $fillable = [
        'uuid',
        'organization_group_id',
        'legal_entity_id',
        'code',
        'name',
        'module',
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
     * @return HasMany<WorkflowVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(WorkflowVersion::class, 'workflow_id');
    }
}
