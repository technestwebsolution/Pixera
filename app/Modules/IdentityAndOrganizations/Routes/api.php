<?php

use App\Modules\IdentityAndOrganizations\Http\Controllers\AgencyAuditController;
use App\Modules\IdentityAndOrganizations\Http\Controllers\AgencyContextController;
use App\Modules\IdentityAndOrganizations\Http\Controllers\AgencyRoleController;
use App\Modules\IdentityAndOrganizations\Http\Controllers\AgencySettingsController;
use App\Modules\IdentityAndOrganizations\Http\Controllers\DashboardController;
use App\Modules\IdentityAndOrganizations\Http\Controllers\EmployeeController;
use App\Modules\IdentityAndOrganizations\Http\Controllers\IdentityController;
use App\Modules\IdentityAndOrganizations\Http\Controllers\IdentityLifecycleController;
use App\Modules\IdentityAndOrganizations\Http\Controllers\InvitationController;
use App\Modules\IdentityAndOrganizations\Http\Controllers\RegistrationController;
use App\Modules\IdentityAndOrganizations\Http\Controllers\SessionController;
use App\Modules\IdentityAndOrganizations\Http\Middleware\RequireAgencyContext;
use App\Modules\IdentityAndOrganizations\Http\Middleware\RequireAgencyPermission;
use App\Modules\IdentityAndOrganizations\Http\Middleware\RequireIdentityProof;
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

if (config('identity.administration_enabled') === true) {
    Route::middleware(['auth:sanctum', AuthenticateSession::class, RequireAgencyContext::class, 'throttle:120,1'])->group(function (): void {
        $settings = AgencySettingsController::class;
        $employees = EmployeeController::class;
        $roles = AgencyRoleController::class;
        $invitations = InvitationController::class;
        $guard = RequireAgencyPermission::class;
        foreach ([
            ['get', 'agency/settings', $settings, 'show', 'agency.settings.view'], ['patch', 'agency/settings', $settings, 'update', 'agency.settings.update'],
            ['get', 'agency/logo', $settings, 'logo', 'agency.settings.view'], ['post', 'agency/logo', $settings, 'upload', 'agency.settings.update'], ['delete', 'agency/logo', $settings, 'remove', 'agency.settings.update'],
            ['get', 'employees', $employees, 'index', 'employees.view'], ['post', 'employees', $employees, 'store', 'employees.create'],
            ['get', 'employees/{membership}', $employees, 'show', 'employees.view'], ['patch', 'employees/{membership}', $employees, 'update', 'employees.update'],
            ['post', 'employees/{membership}/activate', $employees, 'activate', 'employees.update'], ['post', 'employees/{membership}/deactivate', $employees, 'deactivate', 'employees.deactivate'],
            ['get', 'invitations', $invitations, 'index', 'employees.invite'], ['post', 'invitations', $invitations, 'store', 'employees.invite'],
            ['post', 'invitations/{invitation}/resend', $invitations, 'resend', 'employees.invite'], ['post', 'invitations/{invitation}/revoke', $invitations, 'revoke', 'employees.invite'],
            ['get', 'roles', $roles, 'index', 'roles.view'], ['post', 'roles', $roles, 'store', 'roles.create'], ['get', 'roles/{role}', $roles, 'show', 'roles.view'],
            ['patch', 'roles/{role}', $roles, 'update', 'roles.update'], ['delete', 'roles/{role}', $roles, 'destroy', 'roles.delete'], ['get', 'permissions', $roles, 'permissions', 'roles.view'],
        ] as [$method,$path,$controller,$action,$permission]) {
            Route::$method($path, [$controller, $action])->middleware($guard.':'.$permission)->whereUuid(['membership', 'role', 'invitation']);
        }
        Route::get('agency/audit', AgencyAuditController::class)->middleware($guard.':audit.view');
        require __DIR__.'/settings.php';
    });
}

if (config('identity.lifecycle_enabled') === true) {
    $lifecycle = IdentityLifecycleController::class;
    $proof = RequireIdentityProof::class;
    Route::post('auth/password/forgot', [$lifecycle, 'forgot'])->middleware('throttle:identity-lifecycle-request');
    Route::post('auth/password/reset', [$lifecycle, 'reset'])->middleware([$proof, 'throttle:identity-lifecycle-consume']);
    Route::post('auth/activation', [$lifecycle, 'activate'])->middleware([$proof, 'throttle:identity-lifecycle-consume']);
    Route::post('auth/email/verification-notification', [$lifecycle, 'requestVerification'])->middleware('throttle:identity-lifecycle-request');
    Route::post('auth/email/verify', [$lifecycle, 'verify'])->middleware([$proof, 'throttle:identity-lifecycle-consume']);
    Route::post('auth/invitations/{invitation}/accept', [$lifecycle, 'accept'])->whereUuid('invitation')->middleware(['auth:sanctum', AuthenticateSession::class, $proof, 'throttle:identity-lifecycle-consume']);
}
