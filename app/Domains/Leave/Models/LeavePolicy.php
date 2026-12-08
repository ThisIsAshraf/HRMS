<?php

declare(strict_types=1);

namespace App\Domains\Leave\Models;

use App\Domains\Shared\Models\BaseDomainModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LeavePolicy extends BaseDomainModel
{
    protected $table = 'leave_policies';

    protected $fillable = [
        'uuid',
        'legal_entity_id',
        'leave_type_id',
        'code',
        'name',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<LeaveType, $this>
     */
    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class, 'leave_type_id');
    }

    /**
     * @return HasMany<LeavePolicyVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(LeavePolicyVersion::class, 'leave_policy_id')->orderByDesc('version_number');
    }
}
