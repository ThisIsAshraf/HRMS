<?php

declare(strict_types=1);

namespace App\Domains\Documents\Models;

use App\Domains\EmployeeCore\Models\Employment;
use App\Domains\Shared\Models\BaseDomainModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class EmployeeDocument extends BaseDomainModel
{
    use SoftDeletes;

    protected $table = 'employee_documents';

    /** @var array<int, string> */
    protected array $auditMaskedFields = ['encrypted_document_number'];

    protected $fillable = [
        'uuid',
        'employment_id',
        'document_type_id',
        'verification_status_id',
        'title',
        'encrypted_document_number',
        'masked_document_number',
        'issuing_country_id',
        'issue_date',
        'expiry_date',
        'current_version_number',
        'notes',
    ];

    protected $hidden = [
        'encrypted_document_number',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'encrypted_document_number' => 'encrypted',
            'issue_date' => 'date',
            'expiry_date' => 'date',
            'current_version_number' => 'integer',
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
     * @return HasMany<DocumentVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(DocumentVersion::class, 'employee_document_id')->orderByDesc('version_number');
    }
}
