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
                return response()->json(['message' => 'Sign in again to continue. If you are signing in, check your email and password.'], 401);
            }
            if ($exception instanceof HttpExceptionInterface) {
                $status = $exception->getStatusCode();
                $message = match ($status) {
                    400 => 'Some information is missing or invalid. Review your entries and try again.',
                    403 => 'You do not have permission for this action. Ask your studio administrator for access.',
                    404 => 'This item is unavailable. Return to the list and check that the correct studio is selected.',
                    405 => 'This action is no longer available. Refresh the page to see the current options.',
                    409 => match ($exception->getMessage()) {
                        'Refresh this studio before saving.', 'The selected agency changed. Reload before saving.' => 'Your studio changed. Refresh the page and check the selected studio before saving.',
                        'This lead changed. Reload before saving.', 'This lead changed. Select it again before saving.' => 'This lead changed. Reload it and review the latest details before saving.',
                        'This lead has been archived. Choose another lead.', 'Restore the lead before editing.' => 'This lead is archived. Restore it before making changes.',
                        'This lead already has a client. Choose another lead.' => 'This lead is already linked to a client. Open the client or select another lead.',
                        'This client changed. Reload before saving.', 'Restore this client before editing.',
                        'Reschedule or finish the current follow-up.', 'This expense has already been reversed.',
                        'The adjustment exceeds the unrefunded original amount.', 'This payment date would create an invalid historical balance.',
                        'The payment cannot be allocated to the agreed schedule.', 'Add at least one shoot before confirmation.',
                        'Select a client before confirmation.', 'Create a new revision to edit an issued quotation.',
                        'Restore this gallery before publishing.', 'This task changed. Reload it before saving.' => $exception->getMessage(),
                        default => 'This action conflicts with the current record. Refresh and review its latest status before trying again.',
                    },
                    413 => 'The upload is too large. Choose a smaller file and try again.',
                    415 => 'This file type is unsupported. Choose a supported format.',
                    419 => 'Your session expired. Refresh the page and sign in again.',
                    422 => 'Check the entered values and make sure any linked records are still active.',
                    429 => 'Too many attempts. Wait a moment before trying again.',
                    default => 'Refresh the page and try again. If the problem continues, contact your studio administrator.',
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
