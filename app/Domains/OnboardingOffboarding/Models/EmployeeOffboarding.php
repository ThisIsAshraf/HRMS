<?php

declare(strict_types=1);

namespace App\Domains\OnboardingOffboarding\Models;

use App\Domains\EmployeeCore\Models\Employment;
use App\Domains\Shared\Models\BaseDomainModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class EmployeeOffboarding extends BaseDomainModel
{
    protected $table = 'employee_offboarding';

    protected $fillable = [
        'uuid',
        'employment_id',
        'employee_termination_id',
        'offboarding_template_id',
        'status',
    ];

    /**
     * @return BelongsTo<Employment, $this>
     */
    public function employment(): BelongsTo
    {
        return $this->belongsTo(Employment::class, 'employment_id');
    }

    /**
     * @return HasMany<ExitClearance, $this>
     */
    public function clearances(): HasMany
    {
        return $this->hasMany(ExitClearance::class, 'employee_offboarding_id');
    }

    /**
     * @return HasOne<FinalSettlement, $this>
     */
    public function finalSettlement(): HasOne
    {
        return $this->hasOne(FinalSettlement::class, 'employee_offboarding_id');
    }
}
