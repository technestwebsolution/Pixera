<?php

use App\Modules\FaceRecognition\Http\Controllers\SightRadarWebhookController;
use App\Modules\MediaAndGalleries\Http\Controllers\GoogleDriveWebhookController;
use Illuminate\Support\Facades\Route;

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
    ])->middleware('throttle:120,1');
}

if (config('face_recognition.enabled') === true && config('face_recognition.webhook_enabled') === true) {
    Route::post('v1/webhooks/sightradar', [
        SightRadarWebhookController::class,
        'receive',
    ])->middleware('throttle:120,1');
}
