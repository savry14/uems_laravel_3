<?php

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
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
            'api.auth' => \App\Http\Middleware\AuthenticateApiToken::class,
            'api.admin' => \App\Http\Middleware\EnsureAdmin::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (Throwable $e, Request $request) {
            if (! ($request->is('api/*') || $request->expectsJson())) {
                return null;
            }

            $formatError = static fn (string $message, int $status, array $errors = []) => response()->json([
                'success' => false,
                'message' => $message,
                'errors' => $errors === [] ? (object) [] : $errors,
            ], $status);

            if ($e instanceof ValidationException) {
                return $formatError($e->getMessage(), $e->status, $e->errors());
            }

            if ($e instanceof AuthorizationException || $e instanceof AccessDeniedHttpException) {
                return $formatError($e->getMessage() ?: 'Forbidden', 403);
            }

            if ($e instanceof ModelNotFoundException || $e instanceof NotFoundHttpException) {
                return $formatError('Resource not found', 404);
            }

            if ($e instanceof MethodNotAllowedHttpException) {
                return $formatError('Method not allowed', 405);
            }

            if ($e instanceof ThrottleRequestsException) {
                return $formatError('Too many requests', 429);
            }

            if ($e instanceof HttpExceptionInterface) {
                return $formatError($e->getMessage() ?: 'Request error', $e->getStatusCode());
            }

            return $formatError('Internal server error', 500);
        });
    })->create();
