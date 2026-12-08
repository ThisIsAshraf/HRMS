<?php

declare(strict_types=1);

namespace App\Domains\Administration\Models;

use Illuminate\Database\Eloquent\Model;

class Permission extends Model
{
    protected $table = 'permissions';

    protected $fillable = [
        'permission_group_id',
        'code',
        'name',
        'module',
        'is_field_level',
        'description',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_field_level' => 'boolean',
        ];
    }
}
