<?php

use App\Modules\Finance\Http\Controllers\CashBookController;
use App\Modules\IdentityAndOrganizations\Http\Middleware\RequireAgencyContext;
use App\Modules\IdentityAndOrganizations\Http\Middleware\RequireAgencyPermission;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\AuthenticateSession;

Route::middleware(['auth:sanctum', AuthenticateSession::class, RequireAgencyContext::class, RequireAgencyPermission::class.':cashbook.view', 'throttle:120,1'])->group(function (): void {
    Route::post('expenses/{expense}/document', [CashBookController::class, 'upload'])->defaults('operation', 'document')->whereUuid('expense');
    Route::get('expenses/{expense}/document', [CashBookController::class, 'document'])->whereUuid('expense');
    Route::get('', [CashBookController::class, 'index']);
    Route::post('expenses', [CashBookController::class, 'store'])->defaults('operation', 'post');
    Route::post('expenses/{expense}/reverse', [CashBookController::class, 'store'])->defaults('operation', 'reverse')->whereUuid('expense');
});
