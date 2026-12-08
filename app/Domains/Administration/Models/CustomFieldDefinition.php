<?php

declare(strict_types=1);

namespace App\Domains\Administration\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CustomFieldDefinition extends Model
{
    protected $table = 'custom_field_definitions';

    protected $fillable = [
        'organization_group_id',
        'country_id',
        'legal_entity_id',
        'target_entity_type',
        'field_key',
        'label',
        'data_type',
        'is_required',
        'is_confidential',
        'validation_rules',
        'sort_order',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_required' => 'boolean',
            'is_confidential' => 'boolean',
            'validation_rules' => 'array',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<CustomFieldOption, $this>
     */
    public function options(): HasMany
    {
        return $this->hasMany(CustomFieldOption::class, 'custom_field_definition_id')->orderBy('sort_order');
    }
}
