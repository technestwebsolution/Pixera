<?php

use App\Modules\IdentityAndOrganizations\Http\Middleware\RequireAgencyContext;
use App\Modules\IdentityAndOrganizations\Http\Middleware\RequireAgencyPermission;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\AuthenticateSession;

Route::view('/tasks/{task?}', 'app')->whereUuid('task')->middleware(['auth:sanctum', AuthenticateSession::class, RequireAgencyContext::class, RequireAgencyPermission::class.':tasks.view'])->name('tasks.workspace');
