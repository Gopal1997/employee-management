<?php

namespace Tests;

use App\Enums\PermissionType;
use App\Enums\RoleType;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Tests using RefreshDatabase start with the roles and the default role
     * permissions, exactly like a freshly seeded installation.
     */
    protected bool $seed = true;

    protected string $seeder = PermissionSeeder::class;

    /**
     * The permission keys a role gets by default, sorted like the API returns them.
     *
     * @return list<string>
     */
    protected function defaultPermissionKeys(RoleType $role): array
    {
        $keys = array_values(array_map(
            fn (PermissionType $permission) => $permission->value,
            array_filter(PermissionType::cases(), fn (PermissionType $p) => in_array($role, $p->defaultRoles(), true)),
        ));
        sort($keys);

        return $keys;
    }
}
