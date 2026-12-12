<?php

use App\Modules\IdentityAndOrganizations\Http\Middleware\RequireAgencyContext;
use App\Modules\IdentityAndOrganizations\Http\Middleware\RequireAgencyPermission;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\AuthenticateSession;

Route::view('/payments/{section?}', 'app')->where('section', 'overview|all|pending|overdue|receipts')->middleware(['auth:sanctum', AuthenticateSession::class, RequireAgencyContext::class, RequireAgencyPermission::class.':payments.view'])->name('payments.workspace');
