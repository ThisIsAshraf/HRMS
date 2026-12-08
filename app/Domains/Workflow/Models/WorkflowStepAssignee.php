<?php

declare(strict_types=1);

namespace App\Domains\Workflow\Models;

use Illuminate\Database\Eloquent\Model;

class WorkflowStepAssignee extends Model
{
    protected $table = 'workflow_step_assignees';

    protected $fillable = [
        'workflow_step_id',
        'assignee_type',
        'role_id',
        'user_id',
    ];
}
