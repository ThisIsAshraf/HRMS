<?php

declare(strict_types=1);

namespace App\Domains\Identity\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $person_id
 * @property int $identifier_type_id
 * @property int|null $country_id
 * @property string $encrypted_value
 * @property string $value_hash
 * @property string|null $masked_value
 * @property CarbonInterface|null $issue_date
 * @property CarbonInterface|null $expiry_date
 * @property bool $is_verified
 * @property-read IdentifierType|null $identifierType
 */
class PersonIdentifier extends Model
{
    protected $table = 'person_identifiers';

    protected $fillable = [
        'person_id',
        'identifier_type_id',
        'country_id',
        'encrypted_value',
        'value_hash',
        'masked_value',
        'issue_date',
        'expiry_date',
        'is_verified',
    ];

    protected $hidden = [
        'encrypted_value',
        'value_hash',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'encrypted_value' => 'encrypted',
            'issue_date' => 'date',
            'expiry_date' => 'date',
            'is_verified' => 'boolean',
        ];
    }

    public static function makeBlindIndex(string $rawValue): string
    {
        $normalized = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $rawValue) ?? '');

        return hash_hmac('sha256', $normalized, (string) config('app.key'));
    }

    public static function makeMaskedValue(string $rawValue): string
    {
        $clean = trim($rawValue);
        $len = strlen($clean);
        if ($len <= 4) {
            return str_repeat('*', $len);
        }

        return str_repeat('*', $len - 4).substr($clean, -4);
    }

    /**
     * @return BelongsTo<Person, $this>
     */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'person_id');
    }

    /**
     * @return BelongsTo<IdentifierType, $this>
     */
    public function identifierType(): BelongsTo
    {
        return $this->belongsTo(IdentifierType::class, 'identifier_type_id');
    }
}
