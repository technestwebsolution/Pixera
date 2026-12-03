<?php

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Http\Middleware\RequireAgencyContext;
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
if (config('identity.runtime_enabled') === true) {
    Route::view('/agencies', 'app')->middleware(['auth:sanctum', AuthenticateSession::class])->name('agency-selection');
    Route::get('/dashboard', function (Request $request) {
        Gate::authorize('agency.dashboard', $request->attributes->get(MemberContext::class));

        return view('app');
    })->middleware(['auth:sanctum', AuthenticateSession::class, RequireAgencyContext::class]);
} else {
    Route::redirect('/agencies', '/login')->withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class]);
}
