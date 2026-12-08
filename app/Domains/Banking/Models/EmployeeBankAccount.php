<?php

declare(strict_types=1);

namespace App\Domains\Banking\Models;

use App\Domains\EmployeeCore\Models\Employment;
use App\Domains\Shared\Models\BaseDomainModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class EmployeeBankAccount extends BaseDomainModel
{
    use SoftDeletes;

    protected $table = 'employee_bank_accounts';

    /** @var array<int, string> */
    protected array $auditMaskedFields = ['encrypted_account_number', 'encrypted_iban'];

    protected $fillable = [
        'uuid',
        'employment_id',
        'bank_id',
        'bank_branch_id',
        'bank_account_type_id',
        'currency_id',
        'account_holder_name',
        'encrypted_account_number',
        'account_number_hash',
        'masked_account_number',
        'encrypted_iban',
        'swift_bic',
        'country_routing_details',
        'is_primary',
        'verification_status',
        'is_active',
    ];

    protected $hidden = [
        'encrypted_account_number',
        'account_number_hash',
        'encrypted_iban',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'encrypted_account_number' => 'encrypted',
            'encrypted_iban' => 'encrypted',
            'country_routing_details' => 'array',
            'is_primary' => 'boolean',
            'is_active' => 'boolean',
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
     * @return BelongsTo<Bank, $this>
     */
    public function bank(): BelongsTo
    {
        return $this->belongsTo(Bank::class, 'bank_id');
    }

    /**
     * @return BelongsTo<BankBranch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(BankBranch::class, 'bank_branch_id');
    }
}
