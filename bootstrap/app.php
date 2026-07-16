<?php

use App\Http\Middleware\AssignCorrelationId;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->statefulApi();

        $middleware->append([
            AssignCorrelationId::class,
            SecurityHeaders::class,
        ]);

        $middleware->alias([
            'permission'      => \App\Http\Middleware\CheckPermission::class,
            'employee.active' => \App\Http\Middleware\EnsureEmployeeIsActive::class,
            'admin'           => \App\Http\Middleware\EnsureAdmin::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (Throwable $e, Request $request) {
            if (config('app.debug')) {
                return null;
            }

            $wantsJson = $request->expectsJson() || $request->is('api/*');

            if (! $wantsJson) {
                return null;
            }

            $correlationId = app()->bound('correlation_id')
                ? app('correlation_id')
                : $request->headers->get('X-Correlation-ID');

            Log::error('Unhandled API exception', [
                'correlation_id' => $correlationId,
                'exception'      => $e::class,
                'message'        => $e->getMessage(),
            ]);

            $status = $e instanceof HttpExceptionInterface ? $e->getStatusCode() : 500;

            if ($status >= 500) {
                return response()->json([
                    'message'        => 'An error occurred. Please contact support.',
                    'correlation_id' => $correlationId,
                ], $status);
            }

            $message = $e instanceof HttpExceptionInterface
                ? ($e->getMessage() ?: 'Request could not be completed.')
                : 'Request could not be completed.';

            return response()->json([
                'message'        => $message,
                'correlation_id' => $correlationId,
            ], $status);
        });
    })->create();
