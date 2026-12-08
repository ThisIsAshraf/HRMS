<?php

declare(strict_types=1);

namespace App\Domains\Workflow\Models;

use App\Domains\Shared\Models\BaseDomainModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkflowInstance extends BaseDomainModel
{
    protected $table = 'workflow_instances';

    protected $fillable = [
        'uuid',
        'workflow_version_id',
        'subject_type',
        'subject_id',
        'current_step_order',
        'status',
        'initiated_by_user_id',
        'completed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'current_step_order' => 'integer',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<WorkflowVersion, $this>
     */
    public function version(): BelongsTo
    {
        return $this->belongsTo(WorkflowVersion::class, 'workflow_version_id');
    }

    /**
     * @return HasMany<WorkflowInstanceStep, $this>
     */
    public function steps(): HasMany
    {
        return $this->hasMany(WorkflowInstanceStep::class, 'workflow_instance_id')->orderBy('step_order');
    }
}
