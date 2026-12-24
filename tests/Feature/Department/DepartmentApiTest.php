<?php

namespace Tests\Feature\Department;

use App\Enums\RoleType;
use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DepartmentApiTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/departments';

    private function actingAsRole(RoleType $role): static
    {
        return $this->actingAs(User::factory()->withRole($role)->create(), 'sanctum');
    }

    /**
     * @return array<string, array{RoleType}>
     */
    public static function allRoles(): array
    {
        return array_combine(
            array_map(fn (RoleType $role) => $role->value, RoleType::cases()),
            array_map(fn (RoleType $role) => [$role], RoleType::cases()),
        );
    }

    /**
     * @return array<string, array{RoleType}>
     */
    public static function nonAdminRoles(): array
    {
        return array_filter(self::allRoles(), fn (array $case) => $case[0] !== RoleType::Admin);
    }

    // ---- Read: every role ----------------------------------------------

    #[DataProvider('allRoles')]
    public function test_every_role_can_list_departments(RoleType $role): void
    {
        Department::factory()->count(3)->create();

        $this->actingAsRole($role)->getJson(self::URL)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Departments retrieved successfully.')
            ->assertJsonCount(3, 'data')
            ->assertJsonStructure([
                'data' => [['id', 'name', 'code', 'description', 'created_at', 'updated_at']],
                'links' => ['first', 'last', 'prev', 'next'],
                'meta' => ['current_page', 'per_page', 'total', 'last_page'],
            ]);
    }

    #[DataProvider('allRoles')]
    public function test_every_role_can_view_a_department(RoleType $role): void
    {
        $department = Department::factory()->create(['name' => 'Engineering', 'code' => 'ENG']);

        $this->actingAsRole($role)->getJson(self::URL."/{$department->id}")
            ->assertOk()
            ->assertJsonPath('data.name', 'Engineering')
            ->assertJsonPath('data.code', 'ENG');
    }

    public function test_list_is_paginated_with_per_page(): void
    {
        Department::factory()->count(5)->create();

        $this->actingAsRole(RoleType::Employee)->getJson(self::URL.'?per_page=2&page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.total', 5);
    }

    public function test_list_can_be_searched_by_name_or_code(): void
    {
        Department::factory()->create(['name' => 'Engineering', 'code' => 'ENG']);
        Department::factory()->create(['name' => 'Finance', 'code' => 'FIN']);
        Department::factory()->create(['name' => 'Sales', 'code' => 'SAL']);

        $this->actingAsRole(RoleType::Employee)->getJson(self::URL.'?search=engin')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.code', 'ENG');

        $this->getJson(self::URL.'?search=FIN')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Finance');
    }

    public function test_list_can_be_sorted(): void
    {
        Department::factory()->create(['name' => 'Beta', 'code' => 'BBB']);
        Department::factory()->create(['name' => 'Alpha', 'code' => 'CCC']);
        Department::factory()->create(['name' => 'Gamma', 'code' => 'AAA']);

        $this->actingAsRole(RoleType::Employee)->getJson(self::URL)
            ->assertJsonPath('data.0.name', 'Alpha'); // default: name asc

        $this->getJson(self::URL.'?sort=code&direction=desc')
            ->assertJsonPath('data.0.code', 'CCC');
    }

    public function test_invalid_list_parameters_return_422(): void
    {
        $this->actingAsRole(RoleType::Employee)
            ->getJson(self::URL.'?sort=password&direction=sideways&per_page=500')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['sort', 'direction', 'per_page']);
    }

    public function test_missing_department_returns_404(): void
    {
        $this->actingAsRole(RoleType::Employee)->getJson(self::URL.'/999')
            ->assertNotFound()
            ->assertExactJson(['success' => false, 'message' => 'Resource not found.']);
    }

    public function test_guest_cannot_access_departments(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
    }

    // ---- Create: Admin only --------------------------------------------

    public function test_admin_can_create_a_department(): void
    {
        $this->actingAsRole(RoleType::Admin)->postJson(self::URL, [
            'name' => '  Engineering ',
            'code' => 'eng',
            'description' => 'Builds the software.',
        ])
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Department created successfully.')
            ->assertJsonPath('data.name', 'Engineering') // trimmed
            ->assertJsonPath('data.code', 'ENG');        // upper-cased

        $this->assertDatabaseHas('departments', ['name' => 'Engineering', 'code' => 'ENG']);
    }

    #[DataProvider('nonAdminRoles')]
    public function test_non_admin_roles_cannot_create_a_department(RoleType $role): void
    {
        $this->actingAsRole($role)->postJson(self::URL, ['name' => 'Engineering', 'code' => 'ENG'])
            ->assertForbidden();

        $this->assertDatabaseCount('departments', 0);
    }

    public function test_create_requires_name_and_code(): void
    {
        $this->actingAsRole(RoleType::Admin)->postJson(self::URL, [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'code']);
    }

    public function test_create_rejects_duplicate_name_and_code(): void
    {
        Department::factory()->create(['name' => 'Engineering', 'code' => 'ENG']);

        $this->actingAsRole(RoleType::Admin)->postJson(self::URL, ['name' => 'Engineering', 'code' => 'eng'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'code']);
    }

    public function test_create_rejects_a_code_with_spaces_or_symbols(): void
    {
        $this->actingAsRole(RoleType::Admin)->postJson(self::URL, ['name' => 'Engineering', 'code' => 'EN G!'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code']);
    }

    // ---- Update: Admin only --------------------------------------------

    public function test_admin_can_partially_update_a_department(): void
    {
        $department = Department::factory()->create(['name' => 'Engineering', 'code' => 'ENG']);

        $this->actingAsRole(RoleType::Admin)->patchJson(self::URL."/{$department->id}", ['name' => 'Software Engineering'])
            ->assertOk()
            ->assertJsonPath('message', 'Department updated successfully.')
            ->assertJsonPath('data.name', 'Software Engineering')
            ->assertJsonPath('data.code', 'ENG'); // unchanged
    }

    public function test_update_can_keep_its_own_name_and_code(): void
    {
        $department = Department::factory()->create(['name' => 'Engineering', 'code' => 'ENG']);

        $this->actingAsRole(RoleType::Admin)
            ->putJson(self::URL."/{$department->id}", ['name' => 'Engineering', 'code' => 'ENG', 'description' => 'New text'])
            ->assertOk()
            ->assertJsonPath('data.description', 'New text');
    }

    public function test_update_rejects_another_departments_code(): void
    {
        Department::factory()->create(['code' => 'FIN']);
        $department = Department::factory()->create(['code' => 'ENG']);

        $this->actingAsRole(RoleType::Admin)->patchJson(self::URL."/{$department->id}", ['code' => 'fin'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code']);
    }

    #[DataProvider('nonAdminRoles')]
    public function test_non_admin_roles_cannot_update_a_department(RoleType $role): void
    {
        $department = Department::factory()->create(['name' => 'Engineering']);

        $this->actingAsRole($role)->patchJson(self::URL."/{$department->id}", ['name' => 'Hacked'])
            ->assertForbidden();

        $this->assertDatabaseHas('departments', ['id' => $department->id, 'name' => 'Engineering']);
    }

    // ---- Delete: Admin only, soft delete -------------------------------

    public function test_admin_can_soft_delete_a_department(): void
    {
        $department = Department::factory()->create();

        $this->actingAsRole(RoleType::Admin)->deleteJson(self::URL."/{$department->id}")
            ->assertOk()
            ->assertExactJson(['success' => true, 'message' => 'Department deleted successfully.']);

        $this->assertSoftDeleted($department);

        // A deleted department is no longer listed or viewable.
        $this->getJson(self::URL)->assertJsonCount(0, 'data');
        $this->getJson(self::URL."/{$department->id}")->assertNotFound();
    }

    #[DataProvider('nonAdminRoles')]
    public function test_non_admin_roles_cannot_delete_a_department(RoleType $role): void
    {
        $department = Department::factory()->create();

        $this->actingAsRole($role)->deleteJson(self::URL."/{$department->id}")->assertForbidden();

        $this->assertNotSoftDeleted($department);
    }
}
