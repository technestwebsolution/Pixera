<?php

use App\Modules\CRM\Http\ClientAccess;
use App\Modules\CRM\Http\Controllers\ClientController;
use App\Modules\FaceRecognition\Http\Controllers\SightRadarWebhookController;
use App\Modules\IdentityAndOrganizations\Http\Middleware\RequireAgencyContext;
use App\Modules\MediaAndGalleries\Http\Controllers\GoogleDriveWebhookController;
use App\Modules\MediaAndGalleries\Http\Middleware\ResolveMediaTenant;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\AuthenticateSession;

// The starter /api/user route is superseded by the versioned identity resource.
// Do not enable identity endpoints before the exact database activation is approved.
if (config('identity.runtime_enabled') === true) {
    Route::middleware('web')->prefix('v1')->group(app_path('Modules/IdentityAndOrganizations/Routes/api.php'));
}

if (config('platform.enabled') === true) {
    Route::middleware('web')->prefix('v1/platform')->group(app_path('Modules/IdentityAndOrganizations/Routes/platform.php'));
}

if (config('identity.runtime_enabled') && config('identity.administration_enabled') && config('workforce.enabled')) {
    Route::middleware('web')->prefix('v1/workforce')->group(app_path('Modules/Workforce/Routes/api.php'));
}

if (config('identity.runtime_enabled') && config('identity.administration_enabled') && config('leads.enabled')) {
    Route::middleware('web')->prefix('v1/leads')->group(app_path('Modules/CRM/Routes/api.php'));
}

if (config('identity.runtime_enabled') && config('identity.administration_enabled') && config('clients.enabled')) {
    Route::middleware('web')->prefix('v1/clients')->group(app_path('Modules/CRM/Routes/clients-api.php'));
    Route::post('v1/leads/{lead}/convert', [ClientController::class, 'write'])->whereUuid('lead')->defaults('operation', 'convert')->middleware(['web', 'auth:sanctum', AuthenticateSession::class, RequireAgencyContext::class, ClientAccess::class, 'throttle:120,1']);
}

if (config('identity.runtime_enabled') && config('identity.administration_enabled') && config('quotations.enabled')) {
    Route::middleware('web')->prefix('v1/quotations')->group(app_path('Modules/Finance/Routes/api.php'));
}

if (config('media.google_drive.enabled') === true || config('face_recognition.enabled') === true || config('identity.runtime_enabled') === true) {
    Route::middleware('web')->prefix('v1')->group(app_path('Modules/MediaAndGalleries/Routes/api.php'));
}

if (config('media.google_drive.enabled') === true || config('face_recognition.enabled') === true) {
    Route::middleware('web')->prefix('v1')->group(app_path('Modules/FaceRecognition/Routes/api.php'));
}

if (config('media.google_drive.enabled') === true && config('media.google_drive.webhook_enabled') === true) {
    Route::post('v1/webhooks/google-drive', [
        GoogleDriveWebhookController::class,
        'receive',
    ])->middleware(['throttle:120,1', ResolveMediaTenant::class.':drive_channel']);
}

if (config('face_recognition.enabled') === true && config('face_recognition.webhook_enabled') === true) {
    Route::post('v1/webhooks/sightradar', [
        SightRadarWebhookController::class,
        'receive',
    ])->middleware('throttle:120,1');
}

if (config('identity.runtime_enabled') && config('identity.administration_enabled') && config('bookings.enabled')) {
    Route::middleware('web')->prefix('v1/projects')->group(app_path('Modules/Bookings/Routes/api.php'));
}

if (config('identity.runtime_enabled') && config('identity.administration_enabled') && config('payments.enabled')) {
    Route::middleware('web')->prefix('v1/payments')->group(app_path('Modules/Finance/Routes/payments-api.php'));
}

if (config('identity.runtime_enabled') && config('identity.administration_enabled') && config('cashbook.enabled')) {
    Route::middleware('web')->prefix('v1/cashbook')->group(app_path('Modules/Finance/Routes/cashbook-api.php'));
}

if (config('identity.runtime_enabled') && config('identity.administration_enabled') && config('tasks.enabled')) {
    Route::middleware('web')->prefix('v1/tasks')->group(app_path('Modules/Workforce/Routes/tasks-api.php'));
}
