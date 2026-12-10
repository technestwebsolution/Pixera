<?php

use App\Modules\IdentityAndOrganizations\Http\Controllers\PlatformAgencyController as Agency;
use App\Modules\IdentityAndOrganizations\Http\Controllers\PlatformOverviewController as Overview;
use App\Modules\IdentityAndOrganizations\Http\Controllers\PlatformSessionController as Session;
use App\Modules\IdentityAndOrganizations\Http\Controllers\TenantOperationsController;
use App\Modules\IdentityAndOrganizations\Http\Middleware\RequirePlatformContext;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\AuthenticateSession;

if (config('platform.enabled') !== true) {
    return;
}
Route::post('auth/session', [Session::class, 'store'])->middleware('throttle:platform-login');
Route::middleware(['auth:sanctum', AuthenticateSession::class])->group(function () {
    Route::delete('auth/session', [Session::class, 'destroy']);
    $p = RequirePlatformContext::class;
    Route::get('me', [Session::class, 'show'])->middleware($p.':platform.session');
    Route::get('dashboard', [Overview::class, 'dashboard'])->middleware($p.':platform.dashboard.view');
    Route::get('agencies', [Agency::class, 'index'])->middleware($p.':platform.agencies.view');
    Route::get('agencies/{agency}', [Agency::class, 'show'])->whereUuid('agency')->middleware($p.':platform.agencies.view');
    Route::post('agencies/{agency}/tenant/retry', [TenantOperationsController::class, 'retry'])->whereUuid('agency')->middleware($p.':platform.agencies.update');
    Route::patch('agencies/{agency}', [Agency::class, 'update'])->whereUuid('agency')->middleware($p.':platform.agencies.update');
    foreach (['suspend', 'reactivate'] as $op) {
        Route::post('agencies/{agency}/'.$op, [Agency::class, $op])->whereUuid('agency')->middleware($p.':platform.agencies.'.$op);
    }
    Route::get('agencies/{agency}/memberships', [Agency::class, 'memberships'])->whereUuid('agency')->middleware($p.':platform.memberships.view');
    Route::get('agencies/{agency}/memberships/{membership}', [Agency::class, 'membership'])->whereUuid('agency')->whereUuid('membership')->middleware($p.':platform.memberships.view');
    Route::patch('agencies/{agency}/memberships/{membership}', [Agency::class, 'updateMembership'])->whereUuid('agency')->whereUuid('membership')->middleware($p.':platform.memberships.update');
    foreach (['activate', 'deactivate'] as $op) {
        Route::post('agencies/{agency}/memberships/{membership}/'.$op, [Agency::class, $op])->whereUuid('agency')->whereUuid('membership')->middleware($p.':platform.memberships.status');
    }
    Route::get('audit-events', [Overview::class, 'audit'])->middleware($p.':platform.audit.view');
    Route::get('settings', [Overview::class, 'settings'])->middleware($p.':platform.settings.view');
    Route::patch('settings', [Overview::class, 'saveSettings'])->middleware($p.':platform.settings.update');
});
