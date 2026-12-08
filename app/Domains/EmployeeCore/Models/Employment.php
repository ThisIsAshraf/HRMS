<?php

declare(strict_types=1);

namespace App\Domains\EmployeeCore\Models;

use App\Domains\Identity\Models\Person;
use App\Domains\Organization\Models\LegalEntity;
use App\Domains\Shared\Models\BaseDomainModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Employment extends BaseDomainModel
{
    use SoftDeletes;

    protected $table = 'employments';

    protected $fillable = [
        'uuid',
        'person_id',
        'legal_entity_id',
        'employee_number',
        'employment_type_id',
        'employment_status_id',
        'hire_date',
        'employment_start_date',
        'employment_end_date',
        'work_timezone',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'hire_date' => 'date',
            'employment_start_date' => 'date',
            'employment_end_date' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Person, $this>
     */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'person_id');
    }

    /**
     * @return BelongsTo<LegalEntity, $this>
     */
    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class, 'legal_entity_id');
    }

    /**
     * @return HasMany<EmployeeAssignment, $this>
     */
    public function assignments(): HasMany
    {
        return $this->hasMany(EmployeeAssignment::class, 'employment_id');
    }

    /**
     * @return HasOne<EmployeeAssignment, $this>
     */
    public function currentPrimaryAssignment(): HasOne
    {
        return $this->hasOne(EmployeeAssignment::class, 'employment_id')
            ->where('is_primary', true)
            ->whereNull('effective_to')
            ->latest('effective_from');
    }

    /**
     * @return HasMany<ProbationPeriod, $this>
     */
    public function probations(): HasMany
    {
        return $this->hasMany(ProbationPeriod::class, 'employment_id');
    }
}
