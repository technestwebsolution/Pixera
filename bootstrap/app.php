<?php

use App\Http\Middleware\TenantRequestLifecycle;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [TenantRequestLifecycle::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['token', 'verification_url']);
        $exceptions->render(function (Throwable $exception, Request $request) {
            if (! $request->is('api/v1/*')) {
                return null;
            }
            if ($exception instanceof ValidationException) {
                $errors = $exception->errors();

                return response()->json(['message' => collect($errors)->flatten()->first() ?? 'Check the highlighted fields.', 'errors' => $errors], $exception->status);
            }
            if ($exception instanceof AuthenticationException) {
                return response()->json(['message' => 'Authentication is required or the credentials could not be accepted.'], 401);
            }
            if ($exception instanceof HttpExceptionInterface) {
                $status = $exception->getStatusCode();
                $message = match ($status) {
                    403 => 'Access is not permitted.', 404 => 'The requested resource is unavailable.',
                    405 => 'The requested method is unavailable.', 409 => 'Your studio context changed. Reload before saving.', 419 => 'Your session expired. Please try again.',
                    422 => 'Check the entered values and any linked records before trying again.',
                    429 => 'Too many attempts. Please try again later.', default => 'Refresh the page and try again. If the problem continues, contact your studio administrator.',
                };

                return response()->json(['message' => $message], $status, $exception->getHeaders());
            }

            return response()->json(['message' => 'The service is temporarily unavailable. Please try again later.'], 503);
        });
        $exceptions->report(function (QueryException $exception) {
            if (request()->is('api/v1/*')) {
                Log::error('Identity database operation failed.', ['type' => $exception::class]);

                return false;
            }
        });
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
