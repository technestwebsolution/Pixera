<?php

use App\Modules\Bookings\Http\Controllers\ProjectController;
use App\Modules\Bookings\Http\Controllers\ProjectOperationsController;
use App\Modules\IdentityAndOrganizations\Http\Middleware\RequireAgencyContext;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\AuthenticateSession;

Route::middleware(['auth:sanctum', AuthenticateSession::class, RequireAgencyContext::class, 'throttle:120,1'])->group(function (): void {
    Route::get('', [ProjectController::class, 'index']);
    Route::post('', [ProjectController::class, 'store']);
});

Route::middleware(['auth:sanctum', AuthenticateSession::class, RequireAgencyContext::class, 'throttle:120,1'])->group(function (): void {
    $controller = ProjectOperationsController::class;
    Route::get('options', [$controller, 'read'])->defaults('section', 'options');
    Route::get('dashboard', [$controller, 'read'])->defaults('section', 'dashboard');
    Route::get('members', [$controller, 'read'])->defaults('section', 'members');
    Route::get('calendar', [$controller, 'read'])->defaults('section', 'calendar');
    foreach (['overview', 'shoots', 'crew', 'deliverables', 'payments', 'documents', 'notes', 'activity'] as $section) {
        Route::get('{project}/'.$section, [$controller, 'read'])->whereUuid('project')->defaults('section', $section);
    }
    Route::patch('{project}', [$controller, 'update'])->whereUuid('project');
    Route::post('{project}/lifecycle', [$controller, 'lifecycle'])->whereUuid('project');
    Route::post('{project}/shoots', [$controller, 'shoot'])->whereUuid('project');
    Route::patch('{project}/shoots/{record}', [$controller, 'shoot'])->whereUuid(['project', 'record']);
    Route::post('{project}/shoots/{record}/status', [$controller, 'shoot'])->whereUuid(['project', 'record'])->defaults('action', 'status');
    Route::post('{project}/shoots/{record}/assign', [$controller, 'assign'])->whereUuid(['project', 'record']);
    Route::post('{project}/assignments/{record}/remove', [$controller, 'remove'])->whereUuid(['project', 'record']);
    foreach (['notes', 'deliverables'] as $kind) {
        Route::post('{project}/'.$kind, [$controller, 'content'])->whereUuid('project')->defaults('kind', $kind);
        Route::patch('{project}/'.$kind.'/{record}', [$controller, 'content'])->whereUuid(['project', 'record'])->defaults('kind', $kind);
    }
    Route::post('{project}/documents', [$controller, 'document'])->whereUuid('project');
    Route::patch('{project}/documents/{record}', [$controller, 'document'])->whereUuid(['project', 'record']);
    Route::get('{project}/documents/{record}/download', [$controller, 'document'])->whereUuid(['project', 'record']);
    Route::get('quotations/{quote}/conversion', [$controller, 'conversion'])->whereUuid('quote');
    Route::post('quotations/{quote}/conversion', [$controller, 'conversion'])->whereUuid('quote');
});
