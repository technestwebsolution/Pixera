<?php

use App\Modules\IdentityAndOrganizations\Http\Middleware\RequireAgencyContext;
use App\Modules\IdentityAndOrganizations\Http\Middleware\RequireAgencyPermission;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\AuthenticateSession;

Route::view('/events/{project?}/{section?}', 'app')
    ->where('project', '[a-z0-9-]+')
    ->where('section', 'overview|shoots|crew|deliverables|payments|documents|notes|activity')
    ->middleware(['auth:sanctum', AuthenticateSession::class, RequireAgencyContext::class, RequireAgencyPermission::class.':projects.view'])
    ->name('events.workspace');

Route::get('/projects/{path?}', function (Request $request, ?string $path = null): RedirectResponse {
    $target = '/events'.($path === null ? '' : '/'.$path);
    $query = $request->getQueryString();

    return redirect($target.($query === null ? '' : '?'.$query));
})->where('path', '[a-z0-9/_-]+')
    ->middleware(['auth:sanctum', AuthenticateSession::class, RequireAgencyContext::class, RequireAgencyPermission::class.':projects.view'])
    ->name('events.legacy');
