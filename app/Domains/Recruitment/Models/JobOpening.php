<?php

declare(strict_types=1);

namespace App\Domains\Recruitment\Models;

use App\Domains\Shared\Models\BaseDomainModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JobOpening extends BaseDomainModel
{
    protected $table = 'job_openings';

    protected $fillable = [
        'uuid',
        'job_requisition_id',
        'title',
        'slug',
        'description',
        'visibility',
        'status',
        'published_at',
        'closes_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'published_at' => 'date',
            'closes_at' => 'date',
        ];
    }

    /**
     * @return BelongsTo<JobRequisition, $this>
     */
    public function requisition(): BelongsTo
    {
        return $this->belongsTo(JobRequisition::class, 'job_requisition_id');
    }

    /**
     * @return HasMany<Application, $this>
     */
    public function applications(): HasMany
    {
        return $this->hasMany(Application::class, 'job_opening_id');
    }
}
