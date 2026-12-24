<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DataTransferController;
use App\Http\Controllers\Api\V1\DepartmentController;
use App\Http\Controllers\Api\V1\EmployeeController;
use App\Http\Controllers\Api\V1\EmployeeTransferController;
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
