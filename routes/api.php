<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DepartmentController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes, version 1
|--------------------------------------------------------------------------
| Loaded with the "api" prefix by bootstrap/app.php, so every route below
| is served under /api/v1/...
|
| Protected routes use: auth:sanctum (valid token), active (account not
| deactivated) and, where needed, role:... (allowed roles).
*/

Route::prefix('v1')->name('v1.')->group(function () {

    // Authentication
    Route::prefix('auth')->name('auth.')->controller(AuthController::class)->group(function () {
        Route::post('login', 'login')->middleware('throttle:login')->name('login');

        Route::middleware(['auth:sanctum', 'active'])->group(function () {
            Route::post('logout', 'logout')->name('logout');
            Route::get('me', 'me')->name('me');
        });
    });

    Route::middleware(['auth:sanctum', 'active'])->group(function () {

        // Departments: every role can read, only Admin can change.
        Route::apiResource('departments', DepartmentController::class)->only(['index', 'show']);
        Route::apiResource('departments', DepartmentController::class)
            ->except(['index', 'show'])
            ->middleware('role:admin');

    });

});
