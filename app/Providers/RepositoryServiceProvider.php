<?php

namespace App\Providers;

use App\Repositories\Contracts\AttendanceRepositoryInterface;
use App\Repositories\Contracts\DataTransferRepositoryInterface;
use App\Repositories\Contracts\DepartmentRepositoryInterface;
use App\Repositories\Contracts\EmployeeRepositoryInterface;
use App\Repositories\Contracts\HolidayRepositoryInterface;
use App\Repositories\Contracts\LeaveBalanceRepositoryInterface;
use App\Repositories\Contracts\LeaveRequestRepositoryInterface;
use App\Repositories\Contracts\LeaveTypeRepositoryInterface;
use App\Repositories\Contracts\PermissionRepositoryInterface;
use App\Repositories\Contracts\RoleRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use App\Repositories\Eloquent\EloquentAttendanceRepository;
use App\Repositories\Eloquent\EloquentDataTransferRepository;
use App\Repositories\Eloquent\EloquentDepartmentRepository;
use App\Repositories\Eloquent\EloquentEmployeeRepository;
use App\Repositories\Eloquent\EloquentHolidayRepository;
use App\Repositories\Eloquent\EloquentLeaveBalanceRepository;
use App\Repositories\Eloquent\EloquentLeaveRequestRepository;
use App\Repositories\Eloquent\EloquentLeaveTypeRepository;
use App\Repositories\Eloquent\EloquentPermissionRepository;
use App\Repositories\Eloquent\EloquentRoleRepository;
use App\Repositories\Eloquent\EloquentUserRepository;
use Illuminate\Support\ServiceProvider;

/**
 * Binds each repository interface to its Eloquent implementation.
 *
 * Services depend only on the interfaces (Dependency Inversion), so an
 * implementation can be swapped, or mocked in unit tests, without touching them.
 */
class RepositoryServiceProvider extends ServiceProvider
{
    /**
     * @var array<class-string, class-string>
     */
    public array $bindings = [
        UserRepositoryInterface::class => EloquentUserRepository::class,
        DepartmentRepositoryInterface::class => EloquentDepartmentRepository::class,
        EmployeeRepositoryInterface::class => EloquentEmployeeRepository::class,
        DataTransferRepositoryInterface::class => EloquentDataTransferRepository::class,
        PermissionRepositoryInterface::class => EloquentPermissionRepository::class,
        RoleRepositoryInterface::class => EloquentRoleRepository::class,
        HolidayRepositoryInterface::class => EloquentHolidayRepository::class,
        LeaveTypeRepositoryInterface::class => EloquentLeaveTypeRepository::class,
        AttendanceRepositoryInterface::class => EloquentAttendanceRepository::class,
        LeaveRequestRepositoryInterface::class => EloquentLeaveRequestRepository::class,
        LeaveBalanceRepositoryInterface::class => EloquentLeaveBalanceRepository::class,
    ];
}
