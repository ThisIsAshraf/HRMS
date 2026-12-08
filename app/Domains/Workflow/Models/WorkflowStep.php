<?php

declare(strict_types=1);

namespace App\Domains\Workflow\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkflowStep extends Model
{
    protected $table = 'workflow_steps';

    protected $fillable = [
        'workflow_version_id',
        'step_order',
        'name',
        'approval_mode',
        'sla_hours',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'step_order' => 'integer',
            'sla_hours' => 'integer',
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
     * @return HasMany<WorkflowCondition, $this>
     */
    public function conditions(): HasMany
    {
        return $this->hasMany(WorkflowCondition::class, 'workflow_step_id');
    }

    /**
     * @return HasMany<WorkflowStepAssignee, $this>
     */
    public function assignees(): HasMany
    {
        return $this->hasMany(WorkflowStepAssignee::class, 'workflow_step_id');
    }
}
