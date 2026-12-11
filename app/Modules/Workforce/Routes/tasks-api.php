<?php

use App\Modules\IdentityAndOrganizations\Http\Middleware\RequireAgencyContext;
use App\Modules\IdentityAndOrganizations\Http\Middleware\RequireAgencyPermission;
use App\Modules\Workforce\Http\Controllers\TaskController;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\AuthenticateSession;

Route::middleware(['auth:sanctum', AuthenticateSession::class, RequireAgencyContext::class, RequireAgencyPermission::class.':tasks.view', 'throttle:120,1'])->group(function (): void {
    Route::get('', [TaskController::class, 'index']);
    Route::get('members', [TaskController::class, 'members']);
    Route::post('', [TaskController::class, 'store'])->defaults('operation', 'create');
    Route::get('{task}', [TaskController::class, 'show'])->whereUuid('task');
    Route::post('{task}/transition', [TaskController::class, 'transition'])->defaults('operation', 'transition')->whereUuid('task');
    Route::post('{task}/documents', [TaskController::class, 'upload'])->defaults('operation', 'upload')->whereUuid('task');
    Route::get('{task}/documents/{document}', [TaskController::class, 'download'])->whereUuid('task')->whereUuid('document');
});
