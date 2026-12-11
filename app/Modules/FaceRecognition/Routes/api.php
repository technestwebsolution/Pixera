<?php

declare(strict_types=1);

use App\Modules\FaceRecognition\Http\Controllers\GuestSelfieSearchController;
use App\Modules\MediaAndGalleries\Http\Middleware\ResolveMediaTenant;
use Illuminate\Support\Facades\Route;

if (config('face_recognition.enabled') === true || config('media.google_drive.enabled') === true) {
    Route::middleware(['throttle:60,1', ResolveMediaTenant::class.':gallery'])->group(function (): void {
        $controller = GuestSelfieSearchController::class;

        Route::get('gallery-access/{gallery}/context', [$controller, 'context'])
            ->whereUuid('gallery');
        Route::post('gallery-access/{gallery}/consent', [$controller, 'grantConsent'])
            ->whereUuid('gallery');
        Route::post('gallery-access/{gallery}/consent/withdraw', [$controller, 'withdrawConsent'])
            ->whereUuid('gallery');
        Route::get('gallery-access/{gallery}/selfie-searches/{searchSession}', [$controller, 'showSearchPage'])
            ->whereUuid(['gallery', 'searchSession']);
    });

    Route::post('gallery-access/{gallery}/selfie-searches', [GuestSelfieSearchController::class, 'submitSearch'])
        ->middleware(['throttle:guest-face-search', ResolveMediaTenant::class.':gallery'])
        ->whereUuid('gallery');
}
