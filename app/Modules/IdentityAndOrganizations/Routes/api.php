<?php

use App\Modules\IdentityAndOrganizations\Http\Controllers\AgencyContextController;
use App\Modules\IdentityAndOrganizations\Http\Controllers\DashboardController;
use App\Modules\IdentityAndOrganizations\Http\Controllers\IdentityController;
use App\Modules\IdentityAndOrganizations\Http\Controllers\RegistrationController;
use App\Modules\IdentityAndOrganizations\Http\Controllers\SessionController;
use App\Modules\IdentityAndOrganizations\Http\Middleware\RequireAgencyContext;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\AuthenticateSession;

Route::post('auth/register', RegistrationController::class)->middleware('throttle:identity-registration');
Route::post('auth/session', [SessionController::class, 'store'])->middleware('throttle:identity-login');
Route::middleware(['auth:sanctum', AuthenticateSession::class])->group(function (): void {
    Route::delete('auth/session', [SessionController::class, 'destroy']);
    Route::get('me', [IdentityController::class, 'show']);
    Route::get('agencies', [IdentityController::class, 'agencies']);
    Route::put('auth/agency-context', AgencyContextController::class)->middleware('throttle:60,1');
    Route::get('dashboard', DashboardController::class)->middleware(RequireAgencyContext::class);
});
