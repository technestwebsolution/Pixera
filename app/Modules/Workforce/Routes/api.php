<?php

use App\Modules\IdentityAndOrganizations\Http\Middleware\RequireAgencyContext;
use App\Modules\IdentityAndOrganizations\Http\Middleware\RequireAgencyPermission;
use App\Modules\Workforce\Http\Controllers\WorkforceController;
use App\Modules\Workforce\Http\RequireWorkforceScope;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\AuthenticateSession;

Route::middleware(['auth:sanctum', AuthenticateSession::class, RequireAgencyContext::class, RequireWorkforceScope::class, 'throttle:120,1'])
    ->group(function (): void {
        foreach ([
            ['get', 'crew/schedule', 'schedule', 'schedule', 'crew.view'],
            ['get', 'crew/day', 'schedule', 'day', 'crew.view'],
            ['get', 'crew/requests', 'requests', 'requests', 'crew.requests.view'],
            ['get', 'attendance/today', 'today', 'today', 'attendance.view'],
            ['get', 'attendance/month', 'month', 'month', 'attendance.view'],
            ['post', 'attendance/in', 'clock', 'in', 'attendance.record'],
            ['post', 'attendance/out', 'clock', 'out', 'attendance.record'],
            ['get', 'leave', 'leave', 'leave', 'leave.view'],
            ['post', 'leave', 'ask', 'ask', 'leave.view'],
            ['patch', 'leave/{record}', 'decide', 'decide', 'leave.view'],
            ['get', 'holidays', 'holidays', 'holidays', 'holidays.view'],
            ['post', 'holidays', 'changeHoliday', 'addHoliday', 'holidays.manage'],
            ['patch', 'holidays/{record}', 'changeHoliday', 'editHoliday', 'holidays.manage'],
            ['delete', 'holidays/{record}', 'changeHoliday', 'archiveHoliday', 'holidays.manage'],
        ] as [$method, $path, $action, $operation, $permission]) {
            Route::$method($path, [WorkforceController::class, $action])->whereUuid('record')
                ->defaults('operation', $operation)->middleware(RequireAgencyPermission::class.':'.$permission);
        }
    });
