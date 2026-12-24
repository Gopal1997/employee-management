<?php

namespace Tests\Unit\Policies;

use App\Enums\PermissionType;
use App\Enums\RoleType;
use App\Models\Employee;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Policies\EmployeePolicy;
use App\Support\EmployeeCodeGenerator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Unit tests: models are built in memory, no database is used.
 */
class EmployeePolicyTest extends TestCase
{
    private EmployeePolicy $policy;

    private int $nextId = 1;

    protected function setUp(): void
    {
        parent::setUp();

        $this->policy = new EmployeePolicy;
    }

    /**
     * A user with a role (holding its default permissions, or the given ones)
     * and an employee profile, linked in memory.
     *
     * @param  list<PermissionType>|null  $permissions
     */
    private function person(RoleType $role, ?Employee $manager = null, ?array $permissions = null): Employee
    {
        $permissions ??= array_filter(PermissionType::cases(), fn (PermissionType $p) => in_array($role, $p->defaultRoles(), true));

        $roleModel = new Role(['slug' => $role]);
        $roleModel->setRelation('permissions', Permission::hydrate(
            array_map(fn (PermissionType $p) => ['key' => $p->value], array_values($permissions)),
        ));

        $user = new User;
        $user->id = $this->nextId;
        $user->setRelation('role', $roleModel);

        $employee = new Employee(['user_id' => $user->id, 'manager_id' => $manager?->id]);
        $employee->id = $this->nextId++;
        $employee->setRelation('user', $user);
        $user->setRelation('employee', $employee);

        return $employee;
    }

    public function test_admin_and_hr_can_view_anyone(): void
    {
        $target = $this->person(RoleType::Employee);

        $this->assertTrue($this->policy->view($this->person(RoleType::Admin)->user, $target));
        $this->assertTrue($this->policy->view($this->person(RoleType::Hr)->user, $target));
    }

    public function test_manager_can_view_only_their_team_and_themself(): void
    {
        $manager = $this->person(RoleType::Manager);
        $teamMember = $this->person(RoleType::Employee, $manager);
        $stranger = $this->person(RoleType::Employee);

        $this->assertTrue($this->policy->view($manager->user, $manager));
        $this->assertTrue($this->policy->view($manager->user, $teamMember));
        $this->assertFalse($this->policy->view($manager->user, $stranger));
    }

    public function test_employee_can_view_only_themself(): void
    {
        $employee = $this->person(RoleType::Employee);

        $this->assertTrue($this->policy->view($employee->user, $employee));
        $this->assertFalse($this->policy->view($employee->user, $this->person(RoleType::Employee)));
    }

    public function test_permissions_decide_what_and_scope_decides_whose(): void
    {
        $plainEmployee = $this->person(RoleType::Employee); // no employees.view by default
        $teamMember = $this->person(RoleType::Employee, $plainEmployee);
        $this->assertFalse($this->policy->view($plainEmployee->user, $teamMember));

        // Give the employee role employees.view + update: still only their own team, never Admin/HR.
        $lead = $this->person(RoleType::Employee, permissions: [PermissionType::EmployeesView, PermissionType::EmployeesUpdate]);
        $report = $this->person(RoleType::Employee, $lead);
        $hrReport = $this->person(RoleType::Hr, $lead);
        $stranger = $this->person(RoleType::Employee);

        $this->assertTrue($this->policy->view($lead->user, $report));
        $this->assertTrue($this->policy->update($lead->user, $report));
        $this->assertFalse($this->policy->update($lead->user, $hrReport));
        $this->assertFalse($this->policy->view($lead->user, $stranger));
        $this->assertFalse($this->policy->update($lead->user, $stranger));
    }

    public function test_removing_a_permission_removes_access(): void
    {
        $hrWithoutUpdate = $this->person(RoleType::Hr, permissions: [PermissionType::EmployeesView]);

        $this->assertFalse($this->policy->update($hrWithoutUpdate->user, $this->person(RoleType::Employee)));
        $this->assertTrue($this->policy->view($hrWithoutUpdate->user, $this->person(RoleType::Employee)));
    }

    public function test_hr_can_update_only_employees_and_managers(): void
    {
        $hr = $this->person(RoleType::Hr)->user;

        $this->assertTrue($this->policy->update($hr, $this->person(RoleType::Employee)));
        $this->assertTrue($this->policy->update($hr, $this->person(RoleType::Manager)));
        $this->assertFalse($this->policy->update($hr, $this->person(RoleType::Admin)));
        $this->assertFalse($this->policy->update($hr, $this->person(RoleType::Hr)));
    }

    public function test_only_admin_can_delete_and_never_themself(): void
    {
        $admin = $this->person(RoleType::Admin);

        $this->assertTrue($this->policy->delete($admin->user, $this->person(RoleType::Employee))->allowed());
        $this->assertFalse($this->policy->delete($admin->user, $admin)->allowed());
        $this->assertFalse($this->policy->delete($this->person(RoleType::Hr)->user, $this->person(RoleType::Employee))->allowed());
    }

    /**
     * @return array<string, array{RoleType, bool}>
     */
    public static function hrAssignableRoles(): array
    {
        return [
            'employee' => [RoleType::Employee, true],
            'manager' => [RoleType::Manager, true],
            'hr' => [RoleType::Hr, false],
            'admin' => [RoleType::Admin, false],
        ];
    }

    #[DataProvider('hrAssignableRoles')]
    public function test_hr_may_assign_only_employee_and_manager_roles(RoleType $role, bool $allowed): void
    {
        $this->assertSame($allowed, $this->policy->assignRole($this->person(RoleType::Hr)->user, $role));
        $this->assertTrue($this->policy->assignRole($this->person(RoleType::Admin)->user, $role));
    }

    public function test_employee_code_is_built_from_the_id(): void
    {
        $this->assertSame('EMP-0007', EmployeeCodeGenerator::fromId(7));
        $this->assertSame('EMP-12345', EmployeeCodeGenerator::fromId(12345));
    }
}
