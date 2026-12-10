<?php

declare(strict_types=1);

namespace App\Domains\Recruitment\Models;

use App\Domains\Shared\Models\BaseDomainModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JobRequisition extends BaseDomainModel
{
    protected $table = 'job_requisitions';

    protected $fillable = [
        'uuid',
        'legal_entity_id',
        'branch_id',
        'department_id',
        'job_position_id',
        'requisition_code',
        'headcount_requested',
        'target_hire_date',
        'justification',
        'status',
        'requested_by_user_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'headcount_requested' => 'integer',
            'target_hire_date' => 'date',
        ];
    }

    /**
     * @return HasMany<JobOpening, $this>
     */
    public function openings(): HasMany
    {
        return $this->hasMany(JobOpening::class, 'job_requisition_id');
    }
}
