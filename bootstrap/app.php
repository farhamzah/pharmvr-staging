<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use App\Http\Middleware\EnsureUserIsAdmin;
use App\Http\Middleware\EnsureUserCanAccessAdminDashboard;
use App\Http\Middleware\PermissionMiddleware;
use Illuminate\Http\Request;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'admin' => EnsureUserIsAdmin::class,
            'admin.dashboard' => EnsureUserCanAccessAdminDashboard::class,
            'permission' => PermissionMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (Throwable $e, Request $request) {
            // HTML requests retain Laravel's authentication, validation and HTTP
            // exception responses. Unexpected errors still use errors.500.
            if ($request->is('api/*') || $request->wantsJson()) {
                if ($e instanceof AuthenticationException) {
                    return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
                }
                if ($e instanceof ValidationException) {
                    return response()->json(['success' => false, 'message' => $e->getMessage(), 'errors' => $e->errors()], 422);
                }
                if ($e instanceof NotFoundHttpException || $e instanceof ModelNotFoundException) {
                    return response()->json(['success' => false, 'message' => 'Resource not found.'], 404);
                }
                if ($e instanceof HttpException) {
                    return response()->json(['success' => false, 'message' => $e->getMessage()], $e->getStatusCode());
                }

                return response()->json([
                    'success' => false,
                    'message' => 'Internal Server Error.',
                    'data'    => null,
                    'meta'    => null,
                    'errors'  => config('app.debug') ? $e->getMessage() : null,
                ], 500);
            }
        });
    })->create();
