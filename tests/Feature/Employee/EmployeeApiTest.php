<?php

namespace Tests\Feature\Employee;

use App\Enums\EmployeeStatus;
use App\Enums\RoleType;
use App\Events\EmployeeCreated;
use App\Listeners\SendWelcomeEmail;
use App\Mail\WelcomeEmployeeMail;
use App\Models\Department;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class EmployeeApiTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/employees';

    private function employeeWithRole(RoleType $role, array $attributes = []): Employee
    {
        return Employee::factory()->withRole($role)->create($attributes);
    }

    private function actingAsEmployee(Employee $employee): static
    {
        return $this->actingAs($employee->user, 'sanctum');
    }

    /**
     * @return array<string, mixed>
     */
    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Asha Patel',
            'email' => 'Asha.Patel@Example.com',
            'department_id' => Department::factory()->create()->id,
            'designation' => 'QA Engineer',
            'phone' => '+91 98765 43210',
            'date_of_joining' => '2026-01-05',
            'salary' => 55000.50,
        ], $overrides);
    }

    // ---- List ----------------------------------------------------------

    public function test_admin_and_hr_see_every_employee(): void
    {
        $admin = $this->employeeWithRole(RoleType::Admin);
        $hr = $this->employeeWithRole(RoleType::Hr);
        Employee::factory()->count(3)->create();

        foreach ([$admin, $hr] as $actor) {
            $this->actingAsEmployee($actor)->getJson(self::URL)
                ->assertOk()
                ->assertJsonPath('success', true)
                ->assertJsonPath('message', 'Employees retrieved successfully.')
                ->assertJsonCount(5, 'data')
                ->assertJsonStructure([
                    'data' => [['id', 'employee_code', 'name', 'email', 'role', 'is_active', 'department',
                        'manager', 'designation', 'phone', 'date_of_joining', 'salary', 'status']],
                    'links', 'meta' => ['current_page', 'per_page', 'total'],
                ]);
        }
    }

    public function test_manager_sees_only_their_team_and_themself_without_salaries(): void
    {
        $manager = $this->employeeWithRole(RoleType::Manager);
        Employee::factory()->count(2)->managedBy($manager)->create();
        Employee::factory()->count(3)->create(); // other teams

        $response = $this->actingAsEmployee($manager)->getJson(self::URL)
            ->assertOk()
            ->assertJsonCount(3, 'data');

        // Only their own row carries a salary.
        foreach ($response->json('data') as $row) {
            if ($row['id'] === $manager->id) {
                $this->assertArrayHasKey('salary', $row);
            } else {
                $this->assertArrayNotHasKey('salary', $row);
            }
        }
    }

    public function test_employee_cannot_list_employees(): void
    {
        $this->actingAsEmployee($this->employeeWithRole(RoleType::Employee))
            ->getJson(self::URL)
            ->assertForbidden()
            ->assertJsonPath('success', false);
    }

    public function test_guest_cannot_list_employees(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
    }

    public function test_list_can_be_searched_and_filtered(): void
    {
        $admin = $this->employeeWithRole(RoleType::Admin);
        $engineering = Department::factory()->create();
        $match = Employee::factory()->inDepartment($engineering)->create();
        $match->user->update(['name' => 'Zara Unique']);
        Employee::factory()->inDepartment($engineering)->create(['status' => EmployeeStatus::OnLeave]);
        Employee::factory()->create();

        $this->actingAsEmployee($admin)->getJson(self::URL.'?search=Zara')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Zara Unique');

        $this->actingAsEmployee($admin)->getJson(self::URL."?department_id={$engineering->id}")
            ->assertOk()->assertJsonCount(2, 'data');

        $this->actingAsEmployee($admin)->getJson(self::URL.'?status=on_leave')
            ->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_invalid_list_parameters_return_422(): void
    {
        $this->actingAsEmployee($this->employeeWithRole(RoleType::Admin))
            ->getJson(self::URL.'?sort=salary&status=retired&per_page=500')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['sort', 'status', 'per_page']);
    }

    // ---- Show ----------------------------------------------------------

    public function test_employee_can_view_only_themself(): void
    {
        $employee = $this->employeeWithRole(RoleType::Employee);
        $other = Employee::factory()->create();

        $response = $this->actingAsEmployee($employee)->getJson(self::URL."/{$employee->id}")
            ->assertOk()
            ->assertJsonPath('data.employee_code', $employee->employee_code);
        $this->assertEquals((float) $employee->salary, $response->json('data.salary'));

        $this->actingAsEmployee($employee)->getJson(self::URL."/{$other->id}")->assertForbidden();
    }

    public function test_manager_can_view_their_team_but_not_others(): void
    {
        $manager = $this->employeeWithRole(RoleType::Manager);
        $teamMember = Employee::factory()->managedBy($manager)->create();
        $stranger = Employee::factory()->create();

        $this->actingAsEmployee($manager)->getJson(self::URL."/{$teamMember->id}")
            ->assertOk()
            ->assertJsonMissingPath('data.salary');

        $this->actingAsEmployee($manager)->getJson(self::URL."/{$stranger->id}")->assertForbidden();
    }

    public function test_missing_employee_returns_404(): void
    {
        $this->actingAsEmployee($this->employeeWithRole(RoleType::Admin))
            ->getJson(self::URL.'/999')
            ->assertNotFound()
            ->assertJsonPath('message', 'Resource not found.');
    }

    // ---- Create --------------------------------------------------------

    public function test_admin_creates_an_employee_and_a_welcome_email_is_sent(): void
    {
        Mail::fake();

        $response = $this->actingAsEmployee($this->employeeWithRole(RoleType::Admin))
            ->postJson(self::URL, $this->validPayload())
            ->assertCreated()
            ->assertJsonPath('message', 'Employee created successfully.')
            ->assertJsonPath('data.email', 'asha.patel@example.com')
            ->assertJsonPath('data.role', 'employee')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.salary', 55000.5);

        $id = $response->json('data.id');
        $this->assertSame(sprintf('EMP-%04d', $id), $response->json('data.employee_code'));

        $user = User::where('email', 'asha.patel@example.com')->firstOrFail();
        $this->assertTrue($user->hasRole(RoleType::Employee));

        Mail::assertSent(WelcomeEmployeeMail::class, function (WelcomeEmployeeMail $mail) use ($user) {
            return $mail->hasTo($user->email) && $mail->temporaryPassword !== null;
        });
    }

    public function test_the_welcome_email_is_sent_by_a_queued_listener(): void
    {
        Event::fake([EmployeeCreated::class]);

        $this->actingAsEmployee($this->employeeWithRole(RoleType::Hr))
            ->postJson(self::URL, $this->validPayload(['password' => 'Secret123!']))
            ->assertCreated();

        Event::assertDispatched(EmployeeCreated::class, fn (EmployeeCreated $e) => $e->temporaryPassword === null);
        Event::assertListening(EmployeeCreated::class, SendWelcomeEmail::class);
    }

    public function test_hr_can_create_a_manager_but_not_an_admin_or_hr(): void
    {
        $hr = $this->employeeWithRole(RoleType::Hr);

        $this->actingAsEmployee($hr)->postJson(self::URL, $this->validPayload(['role' => 'manager']))
            ->assertCreated()
            ->assertJsonPath('data.role', 'manager');

        foreach (['admin', 'hr'] as $role) {
            $this->actingAsEmployee($hr)
                ->postJson(self::URL, $this->validPayload(['email' => "{$role}2@example.com", 'role' => $role]))
                ->assertForbidden()
                ->assertJsonPath('message', 'You are not allowed to assign this role.');
        }
    }

    public function test_manager_and_employee_cannot_create_employees(): void
    {
        foreach ([RoleType::Manager, RoleType::Employee] as $role) {
            $this->actingAsEmployee($this->employeeWithRole($role))
                ->postJson(self::URL, $this->validPayload())
                ->assertForbidden();
        }
    }

    public function test_create_validates_the_input(): void
    {
        $admin = $this->employeeWithRole(RoleType::Admin);

        $this->actingAsEmployee($admin)->postJson(self::URL, [])
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors(['name', 'email', 'designation', 'date_of_joining', 'salary']);

        $this->actingAsEmployee($admin)
            ->postJson(self::URL, $this->validPayload([
                'email' => $admin->user->email,
                'date_of_joining' => '05-01-2026',
                'salary' => -1,
                'department_id' => 999,
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'date_of_joining', 'salary', 'department_id']);
    }

    public function test_the_manager_must_have_the_manager_role(): void
    {
        $plainEmployee = Employee::factory()->create();

        $this->actingAsEmployee($this->employeeWithRole(RoleType::Admin))
            ->postJson(self::URL, $this->validPayload(['manager_id' => $plainEmployee->id]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['manager_id']);
    }

    public function test_an_employee_created_as_terminated_cannot_log_in(): void
    {
        Mail::fake();

        $this->actingAsEmployee($this->employeeWithRole(RoleType::Admin))
            ->postJson(self::URL, $this->validPayload(['status' => 'terminated', 'password' => 'Secret123!']))
            ->assertCreated()
            ->assertJsonPath('data.status', 'terminated')
            ->assertJsonPath('data.is_active', false);

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/auth/login', ['email' => 'asha.patel@example.com', 'password' => 'Secret123!'])
            ->assertForbidden()
            ->assertJsonPath('message', 'Your account is inactive. Please contact HR.');
    }

    public function test_status_may_be_left_out_but_not_null(): void
    {
        Mail::fake();
        $admin = $this->employeeWithRole(RoleType::Admin);
        $employee = Employee::factory()->create();

        $this->actingAsEmployee($admin)->postJson(self::URL, $this->validPayload(['status' => null]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);

        $this->actingAsEmployee($admin)->patchJson(self::URL."/{$employee->id}", ['status' => null])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);

        $this->actingAsEmployee($admin)->postJson(self::URL, $this->validPayload())
            ->assertCreated()
            ->assertJsonPath('data.status', EmployeeStatus::Active->value)
            ->assertJsonPath('data.is_active', true);
    }

    // ---- Update --------------------------------------------------------

    public function test_hr_can_partially_update_an_employee(): void
    {
        $employee = Employee::factory()->create();

        $this->actingAsEmployee($this->employeeWithRole(RoleType::Hr))
            ->patchJson(self::URL."/{$employee->id}", ['designation' => 'Senior Engineer', 'name' => 'New Name'])
            ->assertOk()
            ->assertJsonPath('message', 'Employee updated successfully.')
            ->assertJsonPath('data.designation', 'Senior Engineer')
            ->assertJsonPath('data.name', 'New Name');
    }

    public function test_hr_cannot_edit_an_admin_or_promote_to_admin(): void
    {
        $hr = $this->employeeWithRole(RoleType::Hr);
        $admin = $this->employeeWithRole(RoleType::Admin);
        $employee = Employee::factory()->create();

        $this->actingAsEmployee($hr)->patchJson(self::URL."/{$admin->id}", ['designation' => 'X'])
            ->assertForbidden();

        $this->actingAsEmployee($hr)->patchJson(self::URL."/{$employee->id}", ['role' => 'admin'])
            ->assertForbidden();
    }

    public function test_terminating_an_employee_deactivates_and_logs_them_out(): void
    {
        $employee = Employee::factory()->create();
        $employee->user->createToken('api');

        $this->actingAsEmployee($this->employeeWithRole(RoleType::Admin))
            ->patchJson(self::URL."/{$employee->id}", ['status' => 'terminated'])
            ->assertOk()
            ->assertJsonPath('data.status', 'terminated')
            ->assertJsonPath('data.is_active', false);

        $this->assertSame(0, $employee->user->tokens()->count());
    }

    public function test_nobody_can_change_their_own_role_or_status(): void
    {
        $admin = $this->employeeWithRole(RoleType::Admin);

        $this->actingAsEmployee($admin)->patchJson(self::URL."/{$admin->id}", ['role' => 'employee', 'is_active' => false])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['role', 'is_active']);

        // Editing other own fields is fine.
        $this->actingAsEmployee($admin)->patchJson(self::URL."/{$admin->id}", ['designation' => 'CTO'])
            ->assertOk();
    }

    public function test_reporting_lines_cannot_loop(): void
    {
        $admin = $this->employeeWithRole(RoleType::Admin);
        $boss = $this->employeeWithRole(RoleType::Manager);
        $lead = $this->employeeWithRole(RoleType::Manager, ['manager_id' => $boss->id]);

        $this->actingAsEmployee($admin)->patchJson(self::URL."/{$boss->id}", ['manager_id' => $lead->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['manager_id']);

        $this->actingAsEmployee($admin)->patchJson(self::URL."/{$boss->id}", ['manager_id' => $boss->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['manager_id']);
    }

    public function test_update_can_keep_the_same_email(): void
    {
        $employee = Employee::factory()->create();

        $this->actingAsEmployee($this->employeeWithRole(RoleType::Admin))
            ->putJson(self::URL."/{$employee->id}", ['email' => $employee->user->email])
            ->assertOk();
    }

    public function test_a_demoted_manager_loses_their_team(): void
    {
        $admin = $this->employeeWithRole(RoleType::Admin);
        $manager = $this->employeeWithRole(RoleType::Manager);
        $teamMember = Employee::factory()->managedBy($manager)->create();
        LeaveRequest::factory()->create(['employee_id' => $teamMember->id, 'leave_type_id' => LeaveType::factory()->create()->id]);
        $otherManager = $this->employeeWithRole(RoleType::Manager);
        $otherTeamMember = Employee::factory()->managedBy($otherManager)->create();

        // Saving the same role keeps the team.
        $this->actingAsEmployee($admin)->patchJson(self::URL."/{$otherManager->id}", ['role' => 'manager'])->assertOk();
        $this->assertSame($otherManager->id, $otherTeamMember->refresh()->manager_id);

        $this->actingAsEmployee($admin)->patchJson(self::URL."/{$manager->id}", ['role' => 'employee'])
            ->assertOk()
            ->assertJsonPath('data.role', 'employee');

        $this->assertNull($teamMember->refresh()->manager_id);

        // Their former team's leave is no longer visible to them.
        $this->app['auth']->forgetGuards();
        $this->actingAs($manager->user->refresh(), 'sanctum')->getJson('/api/v1/leave-requests')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    // ---- Delete --------------------------------------------------------

    public function test_admin_deletes_an_employee(): void
    {
        $manager = $this->employeeWithRole(RoleType::Manager);
        $teamMember = Employee::factory()->managedBy($manager)->create();
        $manager->user->createToken('api');

        $this->actingAsEmployee($this->employeeWithRole(RoleType::Admin))
            ->deleteJson(self::URL."/{$manager->id}")
            ->assertOk()
            ->assertJsonPath('message', 'Employee deleted successfully.');

        $this->assertSoftDeleted($manager);
        $this->assertFalse($manager->user->refresh()->is_active);
        $this->assertSame(0, $manager->user->tokens()->count());
        $this->assertNull($teamMember->refresh()->manager_id);
    }

    public function test_admin_cannot_delete_themself_and_hr_cannot_delete(): void
    {
        $admin = $this->employeeWithRole(RoleType::Admin);

        $this->actingAsEmployee($admin)->deleteJson(self::URL."/{$admin->id}")
            ->assertForbidden()
            ->assertJsonPath('message', 'You cannot delete your own employee record.');

        $this->actingAsEmployee($this->employeeWithRole(RoleType::Hr))
            ->deleteJson(self::URL.'/'.Employee::factory()->create()->id)
            ->assertForbidden();
    }

    // ---- Restore -------------------------------------------------------

    public function test_admin_restores_a_deleted_employee(): void
    {
        $admin = $this->employeeWithRole(RoleType::Admin);
        $manager = $this->employeeWithRole(RoleType::Manager);
        $department = Department::factory()->create();
        $employee = Employee::factory()->managedBy($manager)->create(['department_id' => $department->id]);
        $leaveType = LeaveType::factory()->create();

        $this->actingAsEmployee($admin)->deleteJson(self::URL."/{$employee->id}")->assertOk();

        $this->actingAsEmployee($admin)->postJson(self::URL."/{$employee->id}/restore")
            ->assertOk()
            ->assertJsonPath('message', 'Employee restored successfully.')
            ->assertJsonPath('data.id', $employee->id)
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.manager.id', $manager->id)
            ->assertJsonPath('data.department.id', $department->id);

        $this->assertNotSoftDeleted($employee);
        $this->assertTrue($employee->user->refresh()->is_active);
        $this->assertDatabaseHas('leave_balances', ['employee_id' => $employee->id, 'leave_type_id' => $leaveType->id]);
    }

    public function test_restore_clears_a_manager_or_department_deleted_in_the_meantime(): void
    {
        $admin = $this->employeeWithRole(RoleType::Admin);
        $manager = $this->employeeWithRole(RoleType::Manager);
        $department = Department::factory()->create();
        $employee = Employee::factory()->managedBy($manager)->create([
            'department_id' => $department->id,
            'status' => EmployeeStatus::Terminated,
        ]);

        $employee->delete();
        $manager->delete();
        $department->delete();

        $this->actingAsEmployee($admin)->postJson(self::URL."/{$employee->id}/restore")
            ->assertOk()
            ->assertJsonPath('data.manager', null)
            ->assertJsonPath('data.department', null)
            ->assertJsonPath('data.is_active', false); // still terminated, so no login
    }

    public function test_restore_rules(): void
    {
        $admin = $this->employeeWithRole(RoleType::Admin);
        $employee = Employee::factory()->create();

        $this->actingAsEmployee($admin)->postJson(self::URL."/{$employee->id}/restore")
            ->assertConflict()
            ->assertJsonPath('message', 'This employee is not deleted.');

        $employee->delete();

        $this->actingAsEmployee($this->employeeWithRole(RoleType::Hr))
            ->postJson(self::URL."/{$employee->id}/restore")
            ->assertForbidden();

        $this->actingAsEmployee($admin)->postJson(self::URL.'/999999/restore')->assertNotFound();
    }

    public function test_a_deleted_employees_email_points_to_restore(): void
    {
        $admin = $this->employeeWithRole(RoleType::Admin);
        $employee = Employee::factory()->create();
        $this->actingAsEmployee($admin)->deleteJson(self::URL."/{$employee->id}")->assertOk();

        $this->actingAsEmployee($admin)->postJson(self::URL, $this->validPayload(['email' => strtoupper($employee->user->email)]))
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', "The email belongs to a deleted employee. Restore them with POST /api/v1/employees/{$employee->id}/restore.");

        // An email that belongs to an active employee keeps the usual message.
        $this->actingAsEmployee($admin)->postJson(self::URL, $this->validPayload(['email' => $admin->user->email]))
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'The email has already been taken.');
    }

    // ---- Related -------------------------------------------------------

    public function test_a_department_with_employees_cannot_be_deleted(): void
    {
        $department = Department::factory()->create();
        Employee::factory()->inDepartment($department)->create();

        $this->actingAsEmployee($this->employeeWithRole(RoleType::Admin))
            ->deleteJson("/api/v1/departments/{$department->id}")
            ->assertConflict()
            ->assertJsonPath('success', false);

        $this->assertNotSoftDeleted($department);
    }

    public function test_me_includes_the_employee_profile(): void
    {
        $manager = $this->employeeWithRole(RoleType::Manager);
        $employee = $this->employeeWithRole(RoleType::Employee, ['manager_id' => $manager->id]);

        $this->actingAsEmployee($employee)->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.employee.employee_code', $employee->employee_code)
            ->assertJsonPath('data.employee.manager.id', $manager->id)
            ->assertJsonPath('data.employee.department.id', $employee->department_id);
    }
}
