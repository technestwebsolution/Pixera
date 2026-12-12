<?php

use App\Modules\IdentityAndOrganizations\Http\Middleware\RequireAgencyContext;
use App\Modules\IdentityAndOrganizations\Http\Middleware\RequireAgencyPermission;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\AuthenticateSession;

foreach (['/leads', '/leads/follow-ups', '/leads/{lead}'] as $path) {
    Route::view($path, 'app')->whereUuid('lead')->middleware([
        'auth:sanctum', AuthenticateSession::class, RequireAgencyContext::class,
        RequireAgencyPermission::class.':leads.view',
    ]);
}
