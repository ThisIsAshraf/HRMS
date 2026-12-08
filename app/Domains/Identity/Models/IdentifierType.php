<?php

declare(strict_types=1);

namespace App\Domains\Identity\Models;

use Illuminate\Database\Eloquent\Model;

class IdentifierType extends Model
{
    protected $table = 'identifier_types';

    protected $fillable = [
        'country_id',
        'code',
        'name',
        'is_sensitive',
        'is_active',
    ];
}
