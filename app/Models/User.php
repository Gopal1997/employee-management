<?php

namespace App\Models;

use App\Enums\PermissionType;
use App\Enums\RoleType;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property int $id
 * @property int|null $role_id
 * @property string $name
 * @property string $email
 * @property string $password
 * @property bool $is_active
 * @property-read Role|null $role
 * @property-read Employee|null $employee
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'role_id',
        'name',
        'email',
        'password',
        'is_active',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Role, $this>
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /**
     * The employee profile of this login (null for a login without a profile).
     *
     * @return HasOne<Employee, $this>
     */
    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class);
    }

    /**
     * @return HasMany<DataTransfer, $this>
     */
    public function dataTransfers(): HasMany
    {
        return $this->hasMany(DataTransfer::class);
    }

    /**
     * True when the user has any of the given roles.
     */
    public function hasRole(RoleType ...$roles): bool
    {
        return in_array($this->role?->slug, $roles, true);
    }

    /**
     * True when the user's role has the permission. Admin always has every permission;
     * a user without a role has none. Accepts system permissions and custom keys.
     */
    public function hasPermission(PermissionType|string $permission): bool
    {
        if (! $this->role) {
            return false;
        }

        if ($this->role->isAdmin()) {
            return true;
        }

        $key = $permission instanceof PermissionType ? $permission->value : $permission;

        return $this->role->permissions->contains('key', $key);
    }

    /**
     * Every permission key the user has, sorted (all of them for Admin).
     *
     * @return list<string>
     */
    public function permissionKeys(): array
    {
        if (! $this->role) {
            return [];
        }

        $permissions = $this->role->isAdmin() ? Permission::query()->get(['key']) : $this->role->permissions;

        return $permissions->pluck('key')->sort()->values()->all();
    }
}
