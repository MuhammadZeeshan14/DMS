<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Sanctum stateful middleware for cookie/session-based auth on web routes
        $middleware->statefulApi();

        // Register custom middleware aliases
        $middleware->alias([
            'permission'      => \App\Http\Middleware\CheckPermission::class,
            'employee.active' => \App\Http\Middleware\EnsureEmployeeIsActive::class,
            'admin'           => \App\Http\Middleware\EnsureAdmin::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
