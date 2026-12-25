<?php

use App\Http\Controllers\Api\V1\AttendanceController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DataTransferController;
use App\Http\Controllers\Api\V1\DepartmentController;
use App\Http\Controllers\Api\V1\EmployeeController;
use App\Http\Controllers\Api\V1\EmployeeTransferController;
use App\Http\Controllers\Api\V1\HolidayController;
use App\Http\Controllers\Api\V1\LeaveBalanceController;
use App\Http\Controllers\Api\V1\LeaveRequestController;
use App\Http\Controllers\Api\V1\LeaveTypeController;
use App\Http\Controllers\Api\V1\PermissionController;
use App\Http\Controllers\Api\V1\RoleController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes, version 1
|--------------------------------------------------------------------------
| Loaded with the "api" prefix by bootstrap/app.php, so every route below
| is served under /api/v1/...
|
| Protected routes use: auth:sanctum (valid token), active (account not
| deactivated) and permission:... (the role must have that permission; the
| Admin manages role permissions, Admin itself always has every permission).
| Policies then decide which records a user may touch.
*/

Route::prefix('v1')->name('v1.')->group(function () {

    // Authentication, and the permission checks the web app uses.
    Route::prefix('auth')->name('auth.')->controller(AuthController::class)->group(function () {
        Route::post('login', 'login')->middleware('throttle:login')->name('login');

        Route::middleware(['auth:sanctum', 'active'])->group(function () {
            Route::post('logout', 'logout')->name('logout');
            Route::get('me', 'me')->name('me');
            Route::put('password', 'changePassword')->middleware('throttle:6,1')->name('password');
            Route::get('permissions', 'permissions')->name('permissions');
            Route::post('check', 'check')->name('check');
        });
    });

    Route::middleware(['auth:sanctum', 'active'])->group(function () {

        // Departments
        Route::prefix('departments')->name('departments.')->controller(DepartmentController::class)->group(function () {
            Route::get('/', 'index')->middleware('permission:departments.view')->name('index');
            Route::post('/', 'store')->middleware('permission:departments.create')->name('store');
            Route::get('{department}', 'show')->middleware('permission:departments.view')->name('show');
            Route::match(['put', 'patch'], '{department}', 'update')->middleware('permission:departments.update')->name('update');
            Route::delete('{department}', 'destroy')->middleware('permission:departments.delete')->name('destroy');
        });

        // Employees. Show has no permission: everyone may open their own record;
        // EmployeePolicy decides the rest (scope: Admin/HR everyone, others their team).
        Route::prefix('employees')->name('employees.')->controller(EmployeeController::class)->group(function () {
            Route::get('/', 'index')->middleware('permission:employees.view')->name('index');
            Route::post('/', 'store')->middleware('permission:employees.create')->name('store');
            Route::get('{employee}', 'show')->whereNumber('employee')->name('show');
            Route::match(['put', 'patch'], '{employee}', 'update')->whereNumber('employee')
                ->middleware('permission:employees.update')->name('update');
            Route::delete('{employee}', 'destroy')->whereNumber('employee')
                ->middleware('permission:employees.delete')->name('destroy');
            Route::post('{employee}/restore', 'restore')->whereNumber('employee')->withTrashed()
                ->middleware('permission:employees.delete')->name('restore');
        });

        // Employee import / export: run as background jobs, followed via data-transfers.
        Route::prefix('employees')->name('employees.')->controller(EmployeeTransferController::class)->group(function () {
            Route::get('import/template', 'template')->middleware('permission:employees.import')->name('import.template');
            Route::post('import', 'import')->middleware(['permission:employees.import', 'throttle:10,1'])->name('import');
            Route::post('export', 'export')->middleware(['permission:employees.export', 'throttle:10,1'])->name('export');
        });

        // Status and files of imports / exports. DataTransferPolicy: own transfers, or any for Admin.
        Route::prefix('data-transfers')->name('data-transfers.')->controller(DataTransferController::class)
            ->middleware('permission:data-transfers.view')
            ->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('{dataTransfer}', 'show')->whereNumber('dataTransfer')->name('show');
                Route::get('{dataTransfer}/download', 'download')->whereNumber('dataTransfer')->name('download');
            });

        // Holidays, plus a working-day counter (weekends and holidays skipped).
        Route::prefix('holidays')->name('holidays.')->controller(HolidayController::class)->group(function () {
            Route::get('/', 'index')->middleware('permission:holidays.view')->name('index');
            Route::get('working-days', 'workingDays')->middleware('permission:holidays.view')->name('working-days');
            Route::post('/', 'store')->middleware('permission:holidays.create')->name('store');
            Route::get('{holiday}', 'show')->whereNumber('holiday')->middleware('permission:holidays.view')->name('show');
            Route::match(['put', 'patch'], '{holiday}', 'update')->whereNumber('holiday')
                ->middleware('permission:holidays.update')->name('update');
            Route::delete('{holiday}', 'destroy')->whereNumber('holiday')
                ->middleware('permission:holidays.delete')->name('destroy');
        });

        // Leave types
        Route::prefix('leave-types')->name('leave-types.')->controller(LeaveTypeController::class)->group(function () {
            Route::get('/', 'index')->middleware('permission:leave-types.view')->name('index');
            Route::post('/', 'store')->middleware('permission:leave-types.create')->name('store');
            Route::get('{leaveType}', 'show')->whereNumber('leaveType')->middleware('permission:leave-types.view')->name('show');
            Route::match(['put', 'patch'], '{leaveType}', 'update')->whereNumber('leaveType')
                ->middleware('permission:leave-types.update')->name('update');
            Route::delete('{leaveType}', 'destroy')->whereNumber('leaveType')
                ->middleware('permission:leave-types.delete')->name('destroy');
        });

        // Leave balances: own by default, or an employee in scope.
        Route::get('leave-balances', [LeaveBalanceController::class, 'index'])
            ->middleware('permission:leave-balances.view')->name('leave-balances.index');

        // Leave requests. LeaveRequestPolicy: scope for viewing, reviewers for
        // approve/reject, the applicant for cancel.
        Route::prefix('leave-requests')->name('leave-requests.')->controller(LeaveRequestController::class)->group(function () {
            Route::get('/', 'index')->middleware('permission:leave-requests.view')->name('index');
            Route::post('/', 'store')->middleware('permission:leave-requests.create')->name('store');
            Route::get('{leaveRequest}', 'show')->whereNumber('leaveRequest')
                ->middleware('permission:leave-requests.view')->name('show');
            Route::patch('{leaveRequest}/approve', 'approve')->whereNumber('leaveRequest')
                ->middleware('permission:leave-requests.review')->name('approve');
            Route::patch('{leaveRequest}/reject', 'reject')->whereNumber('leaveRequest')
                ->middleware('permission:leave-requests.review')->name('reject');
            Route::patch('{leaveRequest}/cancel', 'cancel')->whereNumber('leaveRequest')
                ->middleware('permission:leave-requests.create')->name('cancel');
        });

        // Attendance. AttendancePolicy: scope for viewing; nobody corrects their own record.
        Route::prefix('attendance')->name('attendance.')->controller(AttendanceController::class)->group(function () {
            Route::post('check-in', 'checkIn')->middleware('permission:attendance.mark')->name('check-in');
            Route::post('check-out', 'checkOut')->middleware('permission:attendance.mark')->name('check-out');
            Route::get('/', 'index')->middleware('permission:attendance.view')->name('index');
            Route::get('summary', 'summary')->middleware('permission:attendance.view')->name('summary');
            Route::put('{attendance}', 'update')->whereNumber('attendance')
                ->middleware('permission:attendance.update')->name('update');
        });

        // Roles & permissions management. Fixed to the Admin role on purpose: if it
        // were a permission, whoever held it could grant themselves everything.
        Route::middleware('role:admin')->group(function () {
            Route::apiResource('permissions', PermissionController::class)->where(['permission' => '[0-9]+']);

            Route::prefix('roles')->name('roles.')->controller(RoleController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('{role:slug}', 'show')->name('show');
                Route::put('{role:slug}/permissions', 'updatePermissions')->name('permissions.update');
            });
        });

    });

});
