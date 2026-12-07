<?php

use App\Modules\IdentityAndOrganizations\Http\Middleware\RequireAgencyContext;
use App\Modules\IdentityAndOrganizations\Http\Middleware\RequireAgencyPermission;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\AuthenticateSession;

Route::middleware(['auth:sanctum', AuthenticateSession::class, RequireAgencyContext::class])->group(function (): void {
    foreach ([
        'studio' => 'agency.settings.view', 'plan' => 'agency.settings.view', 'referrals' => 'agency.settings.view',
        'people' => 'employees.view', 'notifications' => null, 'watermark' => 'agency.settings.view',
        'lists' => 'agency.settings.view', 'google-drive' => 'agency.settings.view', 'import' => 'agency.settings.view',
        'ai-assistant' => 'agency.settings.view', 'activity-log' => 'audit.view',
    ] as $tab => $permission) {
        $route = Route::view('/settings/'.$tab, 'app');
        if ($permission !== null) {
            $route->middleware(RequireAgencyPermission::class.':'.$permission);
        }
    }
    foreach (['/settings', '/settings/agency'] as $alias) {
        Route::view($alias, 'app')->middleware(RequireAgencyPermission::class.':agency.settings.view');
    }
});
