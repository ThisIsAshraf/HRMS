<?php

declare(strict_types=1);

namespace App\Domains\Identity\Models;

use App\Domains\Administration\Models\Role;
use App\Domains\Administration\Models\UserScopeAssignment;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

class User extends Authenticatable
{
    use Notifiable;
    use SoftDeletes;

    protected $table = 'users';

    protected $fillable = [
        'uuid',
        'person_id',
        'name',
        'email',
        'email_verified_at',
        'password',
        'preferred_locale',
        'timezone',
        'is_active',
        'mfa_enabled',
        'last_login_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'is_active' => 'boolean',
            'mfa_enabled' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $user): void {
            if (empty($user->uuid)) {
                $user->uuid = (string) Str::uuid();
            }
            if (! empty($user->email)) {
                $user->email = strtolower(trim((string) $user->email));
            }
        });

        static::saving(function (self $user): void {
            if (! empty($user->email)) {
                $user->email = strtolower(trim((string) $user->email));
            }
        });
    }

    /**
     * @return BelongsTo<Person, $this>
     */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'person_id');
    }

    /**
     * @return BelongsToMany<Role, $this>
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_roles', 'user_id', 'role_id')
            ->withPivot(['effective_from', 'effective_to'])
            ->withTimestamps();
    }

    /**
     * @return HasMany<UserScopeAssignment, $this>
     */
    public function scopeAssignments(): HasMany
    {
        return $this->hasMany(UserScopeAssignment::class, 'user_id');
    }

    /**
     * @return HasMany<UserIdentity, $this>
     */
    public function externalIdentities(): HasMany
    {
        return $this->hasMany(UserIdentity::class, 'user_id');
    }

    /**
     * @return HasMany<MfaMethod, $this>
     */
    public function mfaMethods(): HasMany
    {
        return $this->hasMany(MfaMethod::class, 'user_id');
    }

    public function hasPermission(string $permissionCode): bool
    {
        return $this->roles()
            ->whereNull('user_roles.effective_to')
            ->whereHas('permissions', fn ($q) => $q->where('code', $permissionCode))
            ->exists();
    }

    public function hasRole(string $roleCode): bool
    {
        return $this->roles()
            ->whereNull('user_roles.effective_to')
            ->where('code', $roleCode)
            ->exists();
    }
}
