<?php

use App\Modules\CRM\Http\Controllers\LeadController;
use App\Modules\CRM\Http\LeadAccess;
use App\Modules\IdentityAndOrganizations\Http\Middleware\RequireAgencyContext;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\AuthenticateSession;

Route::middleware(['auth:sanctum', AuthenticateSession::class, RequireAgencyContext::class, LeadAccess::class, 'throttle:120,1'])
    ->group(function (): void {
        foreach ([
            ['', 'index'], ['duplicates', 'duplicates'], ['summary', 'summary'], ['board', 'board'], ['options', 'options'],
            ['follow-ups', 'followUps'], ['{lead}', 'show'], ['{lead}/activities', 'activities'],
        ] as [$path, $operation]) {
            Route::get($path, [LeadController::class, 'read'])->whereUuid('lead')->defaults('operation', $operation);
        }
        foreach ([
            ['post', '', 'create'], ['patch', '{lead}', 'update'], ['patch', '{lead}/stage', 'stage'],
            ['patch', '{lead}/assignment', 'assignment'], ['post', '{lead}/archive', 'archive'],
            ['post', '{lead}/restore', 'restore'], ['post', '{lead}/notes', 'note'],
            ['post', '{lead}/follow-ups', 'schedule'], ['patch', '{lead}/follow-ups/{followUp}', 'reschedule'],
            ['post', '{lead}/follow-ups/{followUp}/complete', 'complete'], ['post', '{lead}/follow-ups/{followUp}/cancel', 'cancel'],
        ] as [$method, $path, $operation]) {
            Route::$method($path, [LeadController::class, 'write'])->whereUuid(['lead', 'followUp'])->defaults('operation', $operation);
        }
    });
