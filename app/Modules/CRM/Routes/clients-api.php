<?php

use App\Modules\CRM\Http\ClientAccess;
use App\Modules\CRM\Http\Controllers\ClientController;
use App\Modules\IdentityAndOrganizations\Http\Middleware\RequireAgencyContext;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\AuthenticateSession;

Route::middleware(['auth:sanctum', AuthenticateSession::class, RequireAgencyContext::class, ClientAccess::class, 'throttle:120,1'])->group(function (): void {
    Route::get('lead-options', [ClientController::class, 'leadOptions'])->defaults('operation', 'lead-options');
    foreach ([['', 'index'], ['summary', 'summary'], ['duplicates', 'duplicates'], ['{client}', 'show'], ['{client}/leads', 'leads'], ['{client}/activity', 'activity']] as [$path,$operation]) {
        Route::get($path, [ClientController::class, 'read'])->whereUuid('client')->defaults('operation', $operation);
    }
    foreach ([['post', '', 'create'], ['patch', '{client}', 'update'], ['post', '{client}/archive', 'archive'], ['post', '{client}/restore', 'restore']] as [$method,$path,$operation]) {
        Route::$method($path, [ClientController::class, 'write'])->whereUuid('client')->defaults('operation', $operation);
    }
});
