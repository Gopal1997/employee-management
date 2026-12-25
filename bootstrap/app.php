<?php

use App\Exceptions\ApiExceptionRenderer;
use App\Http\Middleware\AddSecurityHeaders;
use App\Http\Middleware\EnsureUserHasPermission;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Global rate limit for every API route (the "api" limiter is defined in AppServiceProvider).
        $middleware->throttleApi();

        // nosniff, frame and referrer headers on every response (errors included).
        $middleware->append(AddSecurityHeaders::class);

        $middleware->alias([
            EnsureUserHasRole::ALIAS => EnsureUserHasRole::class,   // role:admin,hr
            EnsureUserHasPermission::ALIAS => EnsureUserHasPermission::class, // permission:employees.create
            EnsureUserIsActive::ALIAS => EnsureUserIsActive::class, // blocks deactivated users
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // One place that formats every API error as JSON in the standard format.
        $exceptions->render(
            fn (Throwable $e, Request $request) => app(ApiExceptionRenderer::class)($e, $request)
        );
    })->create();
