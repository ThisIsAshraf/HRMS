<?php

declare(strict_types=1);

namespace App\Domains\Documents\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class DocumentVersion extends Model
{
    public $timestamps = false;

    protected $table = 'document_versions';

    protected $fillable = [
        'uuid',
        'employee_document_id',
        'version_number',
        'disk',
        'storage_key',
        'original_filename',
        'mime_type',
        'file_size_bytes',
        'checksum_sha256',
        'uploaded_by_user_id',
        'uploaded_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version_number' => 'integer',
            'file_size_bytes' => 'integer',
            'uploaded_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $version): void {
            if (empty($version->uuid)) {
                $version->uuid = (string) Str::uuid();
            }
        });
    }

    /**
     * @return BelongsTo<EmployeeDocument, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(EmployeeDocument::class, 'employee_document_id');
    }
}
