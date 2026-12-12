<?php

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Http\Middleware\RequireAgencyContext;
use App\Modules\IdentityAndOrganizations\Http\Middleware\RequireAgencyPermission;
use App\Modules\IdentityAndOrganizations\Http\Middleware\RequirePlatformContext;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Laravel\Sanctum\Http\Middleware\AuthenticateSession;

// Public shells never open a database-backed session or submit credentials themselves.
foreach (['/' => 'home', '/login' => 'login', '/register' => 'register'] as $path => $name) {
    Route::view($path, 'app')->name($name)
        ->withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class]);
}

Route::view('/gallery/{gallery}', 'app')
    ->whereUuid('gallery')
    ->name('gallery.guest')
    ->withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class]);

Route::view('/g/{shareReference}', 'app')
    ->where('shareReference', '[A-Za-z0-9_-]{12,64}')
    ->name('gallery.share')
    ->withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class]);
if (config('identity.runtime_enabled') === true) {
    Route::view('/agencies', 'app')->middleware(['auth:sanctum', AuthenticateSession::class])->name('agency-selection');
    Route::get('/dashboard', function (Request $request) {
        Gate::authorize('agency.dashboard', $request->attributes->get(MemberContext::class));

        return view('app');
    })->middleware(['auth:sanctum', AuthenticateSession::class, RequireAgencyContext::class]);
} else {
    Route::redirect('/agencies', '/login')->withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class]);
}

if (config('identity.runtime_enabled') === true && config('identity.administration_enabled') === true) {
    foreach ([
        '/employees' => 'employees.view',
        '/employees/create' => 'employees.create',
        '/employees/invitations' => 'employees.invite',
        '/roles' => 'roles.view',
        '/roles/create' => 'roles.create',
        '/galleries' => 'agency.settings.view',
        '/galleries/create' => 'agency.settings.update',
    ] as $path => $permission) {
        Route::view($path, 'app')->middleware(['auth:sanctum', AuthenticateSession::class, RequireAgencyContext::class, RequireAgencyPermission::class.':'.$permission]);
    }

    Route::view('/galleries/{gallery}', 'app')
        ->whereUuid('gallery')
        ->middleware(['auth:sanctum', AuthenticateSession::class, RequireAgencyContext::class, RequireAgencyPermission::class.':agency.settings.view']);
}

if (config('identity.runtime_enabled') && config('identity.administration_enabled')) {
    require app_path('Modules/IdentityAndOrganizations/Routes/settings-web.php');
}

foreach (['/forgot-password' => 'identity.forgot', '/reset-password' => 'identity.reset', '/activate' => 'identity.activate', '/accept-invitation' => 'identity.invitation', '/verify-email' => 'identity.verify-page', '/verify-email/{id}/{hash}' => 'identity.verification'] as $path => $name) {
    Route::view($path, 'app')->name($name)->withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class]);
}

Route::view('/platform/login', 'app')->withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class]);
if (config('platform.enabled') === true) {
    foreach (['dashboard' => 'platform.dashboard.view', 'agencies' => 'platform.agencies.view', 'audit' => 'platform.audit.view', 'settings' => 'platform.settings.view'] as $page => $permission) {
        Route::view('/platform/'.$page, 'app')->middleware(['auth:sanctum', AuthenticateSession::class, RequirePlatformContext::class.':'.$permission]);
    }
    Route::view('/platform/agencies/{agency}', 'app')->whereUuid('agency')->middleware(['auth:sanctum', AuthenticateSession::class, RequirePlatformContext::class.':platform.agencies.view']);
}

if (config('identity.runtime_enabled') && config('identity.administration_enabled')) {
    require app_path('Modules/Workforce/Routes/web.php');
}

if (config('identity.runtime_enabled') && config('identity.administration_enabled') && config('leads.enabled')) {
    require app_path('Modules/CRM/Routes/web.php');
}

if (config('identity.runtime_enabled') && config('identity.administration_enabled') && config('clients.enabled')) {
    Route::group([], app_path('Modules/CRM/Routes/clients-web.php'));
}

if (config('identity.runtime_enabled') && config('identity.administration_enabled')) {
    Route::group([], app_path('Modules/Finance/Routes/web.php'));
}

if (config('identity.runtime_enabled') && config('identity.administration_enabled')) {
    Route::group([], app_path('Modules/Bookings/Routes/web.php'));
}

if (config('identity.runtime_enabled') && config('identity.administration_enabled')) {
    Route::group([], app_path('Modules/Finance/Routes/payments-web.php'));
}

if (config('identity.runtime_enabled') && config('identity.administration_enabled')) {
    Route::group([], app_path('Modules/Finance/Routes/cashbook-web.php'));
}

if (config('identity.runtime_enabled') && config('identity.administration_enabled')) {
    Route::group([], app_path('Modules/Workforce/Routes/tasks-web.php'));
}
