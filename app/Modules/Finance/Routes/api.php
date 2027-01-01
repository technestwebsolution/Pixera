<?php

use App\Modules\Finance\Http\Controllers\QuotationController;
use App\Modules\Finance\Http\QuotationScope;
use App\Modules\IdentityAndOrganizations\Http\Middleware\RequireAgencyContext;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\AuthenticateSession;

Route::middleware(['auth:sanctum', AuthenticateSession::class, RequireAgencyContext::class, QuotationScope::class, 'throttle:120,1'])->group(function (): void {
    foreach ([['', 'index'], ['summary', 'summary'], ['options', 'options'], ['catalog', 'catalog'], ['prefill', 'prefill'], ['templates', 'templates'], ['templates/{template}', 'template'], ['documents/{document}', 'document'], ['{quotation}', 'show']] as [$path,$op]) {
        Route::get($path, [QuotationController::class, 'read'])->whereUuid(['quotation', 'template', 'document'])->defaults('operation', $op);
    }
    foreach ([['post', '', 'create'], ['post', 'calculate', 'calculate'], ['post', 'imports', 'upload'], ['post', 'documents/{document}/review', 'review'], ['patch', '{quotation}', 'update'], ['post', '{quotation}/transition', 'transition'], ['post', '{quotation}/duplicate', 'duplicate'], ['post', 'templates', 'template-create'], ['patch', 'templates/{template}', 'template-update'], ['post', 'templates/{template}/action', 'template-action']] as [$method,$path,$op]) {
        Route::$method($path, [QuotationController::class, 'write'])->whereUuid(['quotation', 'template', 'document'])->defaults('operation', $op);
    }
    Route::get('templates/{template}/pdf', [QuotationController::class, 'templatePdf'])->whereUuid('template')->middleware('throttle:20,1,quotation-pdf:');
    Route::get('{quotation}/pdf', [QuotationController::class, 'pdf'])->whereUuid('quotation')->middleware('throttle:20,1,quotation-pdf:');
    Route::get('documents/{document}/preview', [QuotationController::class, 'document'])->whereUuid('document')->defaults('operation', 'preview')->middleware('throttle:40,1');
    Route::get('documents/{document}/original', [QuotationController::class, 'document'])->whereUuid('document')->defaults('operation', 'original');
});
