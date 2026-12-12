<?php

use App\Modules\Finance\Http\Controllers\PaymentController;
use App\Modules\Finance\Http\Controllers\PaymentReceiptController;
use App\Modules\IdentityAndOrganizations\Http\Middleware\RequireAgencyContext;
use App\Modules\IdentityAndOrganizations\Http\Middleware\RequireAgencyPermission;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\AuthenticateSession;

Route::middleware(['auth:sanctum', AuthenticateSession::class, RequireAgencyContext::class, RequireAgencyPermission::class.':payments.view', 'throttle:120,1'])->group(function (): void {
    Route::get('', [PaymentController::class, 'index']);
    Route::get('dashboard', [PaymentController::class, 'index'])->defaults('operation', 'dashboard');
    Route::get('events/{event}', [PaymentController::class, 'index'])->defaults('operation', 'event')->whereUuid('event');
    Route::get('clients/{client}', [PaymentController::class, 'index'])->defaults('operation', 'client')->whereUuid('client');
    Route::post('', [PaymentController::class, 'store'])->defaults('operation', 'post');
    Route::post('{payment}/adjustments', [PaymentController::class, 'adjustment'])->defaults('operation', 'adjust')->whereUuid('payment');
    Route::post('{payment}/proof', [PaymentController::class, 'upload'])->defaults('operation', 'proof')->whereUuid('payment');
    Route::get('{payment}/proof', [PaymentController::class, 'proof'])->whereUuid('payment');
    Route::post('{payment}/receipt', [PaymentReceiptController::class, 'store'])->defaults('operation', 'receipt')->whereUuid('payment');
    Route::get('receipts/{receipt}', [PaymentReceiptController::class, 'show'])->whereUuid('receipt');
    Route::get('receipts/{receipt}/download', [PaymentReceiptController::class, 'download'])->whereUuid('receipt');
});
