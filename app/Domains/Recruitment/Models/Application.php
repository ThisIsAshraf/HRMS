<?php

declare(strict_types=1);

namespace App\Domains\Recruitment\Models;

use App\Domains\Shared\Models\BaseDomainModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Application extends BaseDomainModel
{
    protected $table = 'applications';

    protected $fillable = [
        'uuid',
        'job_opening_id',
        'candidate_id',
        'current_stage_id',
        'status',
        'applied_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'applied_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<JobOpening, $this>
     */
    public function opening(): BelongsTo
    {
        return $this->belongsTo(JobOpening::class, 'job_opening_id');
    }

    /**
     * @return BelongsTo<Candidate, $this>
     */
    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Candidate::class, 'candidate_id');
    }
}
