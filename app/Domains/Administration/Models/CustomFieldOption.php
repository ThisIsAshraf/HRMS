<?php

declare(strict_types=1);

namespace App\Domains\Administration\Models;

use Illuminate\Database\Eloquent\Model;

class CustomFieldOption extends Model
{
    protected $table = 'custom_field_options';

    protected $fillable = [
        'custom_field_definition_id',
        'value',
        'label',
        'sort_order',
    ];
}
