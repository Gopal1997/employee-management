<?php

namespace App\Models;

use App\Enums\RoleType;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property RoleType $slug
 * @property-read Collection<int, Permission> $permissions
 */
class Role extends Model
{
    protected $fillable = [
        'name',
        'slug',
    ];

    protected function casts(): array
    {
        return [
            'slug' => RoleType::class,
        ];
    }

    /**
     * Find the role row for a role type, creating it if missing.
     * Used by seeders and factories so the roles table is always complete.
     */
    public static function findOrCreateFor(RoleType $type): self
    {
        return static::firstOrCreate(['slug' => $type], ['name' => $type->label()]);
    }

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * The permissions given to this role. Admin needs none: it always has every permission.
     *
     * @return BelongsToMany<Permission, $this>
     */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class);
    }

    public function isAdmin(): bool
    {
        return $this->slug === RoleType::Admin;
    }
}
