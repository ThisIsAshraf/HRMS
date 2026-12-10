<?php

declare(strict_types=1);

namespace App\Domains\Training\Models;

use App\Domains\Shared\Models\BaseDomainModel;

class EmployeeCertification extends BaseDomainModel
{
    protected $table = 'employee_certifications';

    protected $fillable = [
        'uuid',
        'employment_id',
        'certification_name',
        'issuing_authority',
        'credential_number',
        'issued_date',
        'expiry_date',
        'certificate_storage_key',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'issued_date' => 'date',
            'expiry_date' => 'date',
        ];
    }
}
