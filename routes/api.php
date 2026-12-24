<?php

use App\Http\Controllers\Api\V1\AuthController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes, version 1
|--------------------------------------------------------------------------
| Loaded with the "api" prefix by bootstrap/app.php, so every route below
| is served under /api/v1/...
*/

Route::prefix('v1')->name('v1.')->group(function () {

    // Authentication
    Route::prefix('auth')->name('auth.')->controller(AuthController::class)->group(function () {
        Route::post('login', 'login')->middleware('throttle:login')->name('login');

        Route::middleware('auth:sanctum')->group(function () {
            Route::post('logout', 'logout')->name('logout');
            Route::get('me', 'me')->name('me');
        });
    });

});
