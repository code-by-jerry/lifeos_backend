<?php

declare(strict_types=1);

use App\Http\Middleware\Idempotency;
use App\Http\Middleware\SetUserTimezone;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'idempotency' => Idempotency::class,
            'user.timezone' => SetUserTimezone::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request): bool => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (Throwable $e, Request $request): ?JsonResponse {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            return match (true) {
                $e instanceof ValidationException => response()->json([
                    'error' => [
                        'code' => 'validation_failed',
                        'message' => 'The given data was invalid.',
                        'fields' => $e->errors(),
                    ],
                ], 422),
                $e instanceof AuthenticationException => response()->json([
                    'error' => [
                        'code' => 'unauthenticated',
                        'message' => 'Authentication is required.',
                    ],
                ], 401),
                $e instanceof AuthorizationException => response()->json([
                    'error' => [
                        'code' => 'forbidden',
                        'message' => 'You are not authorized to perform this action.',
                    ],
                ], 403),
                $e instanceof ModelNotFoundException, $e instanceof NotFoundHttpException => response()->json([
                    'error' => [
                        'code' => 'not_found',
                        'message' => 'The requested resource was not found.',
                    ],
                ], 404),
                $e instanceof ThrottleRequestsException => response()->json([
                    'error' => [
                        'code' => 'rate_limited',
                        'message' => 'Too many requests. Please try again later.',
                    ],
                ], 429, $e->getHeaders()),
                $e instanceof HttpExceptionInterface && $e->getStatusCode() === 409 => response()->json([
                    'error' => [
                        'code' => 'conflict',
                        'message' => $e->getMessage() !== '' ? $e->getMessage() : 'The request conflicts with the current state.',
                    ],
                ], 409),
                default => response()->json([
                    'error' => [
                        'code' => 'server_error',
                        'message' => config('app.debug') ? $e->getMessage() : 'An unexpected error occurred.',
                    ],
                ], $e instanceof HttpExceptionInterface ? $e->getStatusCode() : 500),
            };
        });
    })->create();
