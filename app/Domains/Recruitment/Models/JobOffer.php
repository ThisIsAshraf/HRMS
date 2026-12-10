<?php

declare(strict_types=1);

namespace App\Domains\Recruitment\Models;

use App\Domains\Shared\Models\BaseDomainModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobOffer extends BaseDomainModel
{
    protected $table = 'job_offers';

    protected $fillable = [
        'uuid',
        'application_id',
        'currency_id',
        'offered_gross_salary',
        'proposed_joining_date',
        'offer_expiry_date',
        'status',
        'offer_letter_storage_key',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'offered_gross_salary' => 'decimal:4',
            'proposed_joining_date' => 'date',
            'offer_expiry_date' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Application, $this>
     */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class, 'application_id');
    }
}
