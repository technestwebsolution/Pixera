<?php

use App\Modules\IdentityAndOrganizations\Http\Middleware\RequireAgencyContext;
use App\Modules\IdentityAndOrganizations\Http\Middleware\RequireAgencyPermission;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\AuthenticateSession;

foreach ([
    '/crew' => 'crew.view',
    '/crew/one-day' => 'crew.view',
    '/crew/freelancer-requests' => 'crew.requests.view',
    '/crew/attendance' => 'attendance.view',
    '/crew/attendance/month' => 'attendance.view',
    '/crew/attendance/leave' => 'leave.view',
    '/crew/attendance/holidays' => 'holidays.view',
] as $path => $permission) {
    Route::view($path, 'app')->middleware([
        'auth:sanctum', AuthenticateSession::class, RequireAgencyContext::class,
        RequireAgencyPermission::class.':'.$permission,
    ]);
}
