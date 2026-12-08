<?php

declare(strict_types=1);

namespace App\Domains\Workflow\Models;

use Illuminate\Database\Eloquent\Model;

class WorkflowCondition extends Model
{
    protected $table = 'workflow_conditions';

    protected $fillable = [
        'workflow_step_id',
        'field_path',
        'operator',
        'comparison_value',
    ];
}
