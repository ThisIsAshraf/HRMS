<?php

declare(strict_types=1);

namespace App\Domains\Administration\Services;

use App\Domains\Administration\Models\CustomFieldDefinition;
use Illuminate\Support\Facades\DB;

class CustomFieldService
{
    /**
     * Resolve applicable custom field definitions and saved values for a target record.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getFieldsWithValues(
        string $targetEntityType,
        int $entityId,
        ?int $countryId = null,
        ?int $legalEntityId = null,
    ): array {
        $definitions = CustomFieldDefinition::with('options')
            ->where('target_entity_type', $targetEntityType)
            ->where('is_active', true)
            ->where(function ($q) use ($countryId): void {
                $q->whereNull('country_id');
                if ($countryId !== null) {
                    $q->orWhere('country_id', $countryId);
                }
            })
            ->where(function ($q) use ($legalEntityId): void {
                $q->whereNull('legal_entity_id');
                if ($legalEntityId !== null) {
                    $q->orWhere('legal_entity_id', $legalEntityId);
                }
            })
            ->orderBy('sort_order')
            ->get();

        $values = DB::table('custom_field_values')
            ->where('entity_type', $targetEntityType)
            ->where('entity_id', $entityId)
            ->pluck('value', 'custom_field_definition_id');

        $result = [];
        /** @var CustomFieldDefinition $def */
        foreach ($definitions as $def) {
            $result[] = [
                'id' => $def->id,
                'field_key' => $def->field_key,
                'label' => $def->label,
                'data_type' => $def->data_type,
                'is_required' => $def->is_required,
                'is_confidential' => $def->is_confidential,
                'value' => $values[$def->id] ?? null,
                'options' => $def->options->map(static fn ($o): array => ['value' => $o->value, 'label' => $o->label])->all(),
            ];
        }

        return $result;
    }

    /**
     * Save custom field values keyed by field_key for a target record.
     *
     * @param  array<string, mixed>  $keyedValues
     */
    public function saveValues(string $targetEntityType, int $entityId, array $keyedValues): void
    {
        if ($keyedValues === []) {
            return;
        }

        $definitions = CustomFieldDefinition::where('target_entity_type', $targetEntityType)
            ->whereIn('field_key', array_keys($keyedValues))
            ->get()
            ->keyBy('field_key');

        foreach ($keyedValues as $key => $val) {
            $def = $definitions->get($key);
            if ($def === null) {
                continue;
            }

            $serialized = is_array($val) ? json_encode($val) : ($val !== null ? (string) $val : null);

            DB::table('custom_field_values')->updateOrInsert(
                [
                    'custom_field_definition_id' => $def->id,
                    'entity_type' => $targetEntityType,
                    'entity_id' => $entityId,
                ],
                [
                    'value' => $serialized,
                    'updated_at' => now('UTC'),
                    'created_at' => now('UTC'),
                ]
            );
        }
    }
}
