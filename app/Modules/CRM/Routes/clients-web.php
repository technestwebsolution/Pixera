<?php

use App\Modules\CRM\Http\ClientAccess;
use App\Modules\IdentityAndOrganizations\Http\Middleware\RequireAgencyContext;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\AuthenticateSession;

foreach (['/clients', '/clients/{client}'] as $path) {
    Route::view($path, 'app')->whereUuid('client')->middleware(['auth:sanctum', AuthenticateSession::class, RequireAgencyContext::class, ClientAccess::class]);
}
