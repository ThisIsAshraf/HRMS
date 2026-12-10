<?php

declare(strict_types=1);

namespace App\Domains\OnboardingOffboarding\Models;

use App\Domains\EmployeeCore\Models\Employment;
use App\Domains\Shared\Models\BaseDomainModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmployeeOnboarding extends BaseDomainModel
{
    protected $table = 'employee_onboarding';

    protected $fillable = [
        'uuid',
        'employment_id',
        'onboarding_template_id',
        'status',
        'started_at',
        'completed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Employment, $this>
     */
    public function employment(): BelongsTo
    {
        return $this->belongsTo(Employment::class, 'employment_id');
    }

    /**
     * @return HasMany<OnboardingTaskAssignment, $this>
     */
    public function tasks(): HasMany
    {
        return $this->hasMany(OnboardingTaskAssignment::class, 'employee_onboarding_id');
    }
}
