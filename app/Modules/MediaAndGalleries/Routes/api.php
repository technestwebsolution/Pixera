<?php

declare(strict_types=1);

use App\Modules\IdentityAndOrganizations\Http\Middleware\RequireAgencyContext;
use App\Modules\IdentityAndOrganizations\Http\Middleware\RequireAgencyPermission;
use App\Modules\MediaAndGalleries\Http\Controllers\FaceIndexingController;
use App\Modules\MediaAndGalleries\Http\Controllers\GalleryLifecycleController;
use App\Modules\MediaAndGalleries\Http\Controllers\GalleryManagementController;
use App\Modules\MediaAndGalleries\Http\Controllers\GoogleDriveGalleryController;
use App\Modules\MediaAndGalleries\Http\Controllers\GoogleDriveOAuthController;
use App\Modules\MediaAndGalleries\Http\Controllers\GoogleDriveSyncController;
use App\Modules\MediaAndGalleries\Http\Controllers\GuestShareController;
use App\Modules\MediaAndGalleries\Http\Controllers\LocalGalleryUploadController;
use App\Modules\MediaAndGalleries\Http\Controllers\PrivateMediaDeliveryController;
use App\Modules\MediaAndGalleries\Http\Middleware\ProtectGalleryWrites;
use App\Modules\MediaAndGalleries\Http\Middleware\ResolveMediaTenant;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\AuthenticateSession;

if (config('identity.runtime_enabled') === true || config('media.google_drive.enabled') === true || config('face_recognition.enabled') === true) {
    Route::middleware(['auth:sanctum', AuthenticateSession::class, RequireAgencyContext::class, ProtectGalleryWrites::class, 'throttle:120,1'])->group(function (): void {
        $galleries = GalleryManagementController::class;
        Route::post('galleries/{gallery}/lifecycle', [GalleryLifecycleController::class, 'change'])->middleware(RequireAgencyPermission::class.':agency.settings.update')->whereUuid('gallery');
        $guard = RequireAgencyPermission::class;

        if (config('media.local_uploads.enabled')) {
            Route::post('galleries/{gallery}/local-uploads', [LocalGalleryUploadController::class, 'store'])->middleware($guard.':agency.settings.update')->whereUuid('gallery');
        }

        Route::get('galleries', [$galleries, 'index'])
            ->middleware($guard.':agency.settings.view');
        Route::post('galleries', [$galleries, 'store'])
            ->middleware($guard.':agency.settings.update');
        Route::get('galleries/{gallery}', [$galleries, 'show'])
            ->middleware($guard.':agency.settings.view')
            ->whereUuid('gallery');
        Route::patch('galleries/{gallery}', [$galleries, 'update'])
            ->middleware($guard.':agency.settings.update')
            ->whereUuid('gallery');
        Route::post('galleries/{gallery}/publish', [$galleries, 'publish'])
            ->middleware($guard.':agency.settings.update')
            ->whereUuid('gallery');
        Route::post('galleries/{gallery}/unpublish', [$galleries, 'unpublish'])
            ->middleware($guard.':agency.settings.update')
            ->whereUuid('gallery');
        Route::post('galleries/{gallery}/lock', [$galleries, 'lock'])
            ->middleware($guard.':agency.settings.update')
            ->whereUuid('gallery');
        Route::post('galleries/{gallery}/unlock', [$galleries, 'unlock'])
            ->middleware($guard.':agency.settings.update')
            ->whereUuid('gallery');
        Route::get('galleries/{gallery}/assets', [$galleries, 'assets'])
            ->middleware($guard.':agency.settings.view')
            ->whereUuid('gallery');
        Route::get('galleries/{gallery}/assets/{asset}/thumbnail', [$galleries, 'assetThumbnail'])
            ->middleware($guard.':agency.settings.view')
            ->whereUuid(['gallery', 'asset']);
        Route::post('galleries/{gallery}/grants', [$galleries, 'issueGrant'])
            ->middleware($guard.':agency.settings.update')
            ->whereUuid('gallery');
        Route::post('galleries/{gallery}/share-link/rotate', [$galleries, 'rotateShareLink'])
            ->middleware($guard.':agency.settings.update')
            ->whereUuid('gallery');
        Route::delete('galleries/{gallery}/grants/{grant}', [$galleries, 'revokeGrant'])
            ->middleware($guard.':agency.settings.update')
            ->whereUuid(['gallery', 'grant']);
    });

    Route::prefix('guest-shares/{shareReference}')
        ->middleware(ResolveMediaTenant::class.':gallery_share')
        ->where(['shareReference' => '[A-Za-z0-9_-]{12,64}'])
        ->group(function (): void {
            $shares = GuestShareController::class;

            Route::post('session', [$shares, 'redeemSession'])->middleware('throttle:60,1');
            Route::get('session', [$shares, 'showSession'])->middleware('throttle:120,1');
            Route::delete('session', [$shares, 'destroySession'])->middleware('throttle:60,1');

            Route::get('full', [$shares, 'showFullGallery'])->middleware('throttle:120,1');
            Route::get('assets/{asset}/thumbnail', [$shares, 'streamThumbnail'])
                ->whereUuid('asset')
                ->middleware('throttle:240,1');
            Route::get('assets/{asset}/media', [$shares, 'streamAsset'])
                ->whereUuid('asset')
                ->middleware('throttle:120,1');

            Route::post('consent', [$shares, 'grantConsent'])->middleware('throttle:60,1');
            Route::post('consent/withdraw', [$shares, 'withdrawConsent'])->middleware('throttle:60,1');
            Route::post('biometric-erasure', [$shares, 'requestErasure'])->middleware('throttle:10,1');
            Route::get('biometric-erasure', [$shares, 'erasureStatus'])->middleware('throttle:60,1');
            Route::post('selfie-searches', [$shares, 'submitSearch'])->middleware('throttle:guest-face-search');
            Route::get('selfie-searches/{searchSession}', [$shares, 'showSearchPage'])
                ->whereUuid('searchSession')
                ->middleware('throttle:120,1');
        });
}

if (config('media.google_drive.enabled') === true) {
    Route::middleware(['auth:sanctum', AuthenticateSession::class])->group(function (): void {
        Route::get('integrations/google-drive/callback', [GoogleDriveOAuthController::class, 'callback'])
            ->middleware(['throttle:30,1', ResolveMediaTenant::class.':drive_oauth']);
    });

    Route::middleware(['auth:sanctum', AuthenticateSession::class, RequireAgencyContext::class, 'throttle:120,1'])->group(function (): void {
        $oauth = GoogleDriveOAuthController::class;
        $gallery = GoogleDriveGalleryController::class;
        $sync = GoogleDriveSyncController::class;
        $guard = RequireAgencyPermission::class;

        Route::get('integrations/google-drive/status', [$oauth, 'status'])
            ->middleware($guard.':agency.settings.view');
        Route::get('integrations/google-drive/sync-status', [$sync, 'agencyStatus'])
            ->middleware($guard.':agency.settings.view');
        Route::post('integrations/google-drive/connect', [$oauth, 'connect'])
            ->middleware($guard.':agency.settings.update');
        Route::delete('integrations/google-drive/connection', [$oauth, 'disconnect'])
            ->middleware($guard.':agency.settings.update');

        Route::get('integrations/google-drive/folders', [$gallery, 'folders'])
            ->middleware($guard.':agency.settings.view');

        Route::post('galleries/{gallery}/drive-folder/link', [$gallery, 'linkFolder'])
            ->middleware($guard.':agency.settings.update')
            ->whereUuid('gallery');
        Route::post('galleries/{gallery}/drive-folder/create', [$gallery, 'createFolder'])
            ->middleware($guard.':agency.settings.update')
            ->whereUuid('gallery');
        Route::post('galleries/{gallery}/drive-folder/import', [$gallery, 'importFolder'])
            ->middleware($guard.':agency.settings.update')
            ->whereUuid('gallery');
        Route::post('galleries/{gallery}/upload-intents', [$gallery, 'createUploadIntent'])
            ->middleware($guard.':agency.settings.update')
            ->whereUuid('gallery');
        Route::post('galleries/{gallery}/upload-intents/{intent}/file', [$gallery, 'uploadFile'])
            ->middleware($guard.':agency.settings.update')
            ->whereUuid(['gallery', 'intent']);

        Route::get('galleries/{gallery}/drive-sync/status', [$sync, 'status'])
            ->middleware($guard.':agency.settings.view')
            ->whereUuid('gallery');
        Route::post('galleries/{gallery}/drive-sync/run', [$sync, 'trigger'])
            ->middleware($guard.':agency.settings.update')
            ->whereUuid('gallery');
    });

    Route::middleware(['throttle:120,1', ResolveMediaTenant::class.':gallery'])->group(function (): void {
        Route::get('gallery-access/{gallery}/full', [PrivateMediaDeliveryController::class, 'showFullGallery'])
            ->whereUuid('gallery');
        Route::get('gallery-access/{gallery}/assets/{asset}/media', [PrivateMediaDeliveryController::class, 'streamAsset'])
            ->whereUuid(['gallery', 'asset']);
        Route::get('gallery-access/{gallery}/assets/{asset}/thumbnail', [PrivateMediaDeliveryController::class, 'streamThumbnail'])
            ->whereUuid(['gallery', 'asset']);
    });
}

if (config('media.google_drive.enabled') === true || config('face_recognition.enabled') === true) {
    if (config('media.google_drive.enabled') !== true) {
        Route::middleware(['throttle:120,1', ResolveMediaTenant::class.':gallery'])->group(function (): void {
            Route::get('gallery-access/{gallery}/full', [PrivateMediaDeliveryController::class, 'showFullGallery'])
                ->whereUuid('gallery');
            Route::get('gallery-access/{gallery}/assets/{asset}/media', [PrivateMediaDeliveryController::class, 'streamAsset'])
                ->whereUuid(['gallery', 'asset']);
            Route::get('gallery-access/{gallery}/assets/{asset}/thumbnail', [PrivateMediaDeliveryController::class, 'streamThumbnail'])
                ->whereUuid(['gallery', 'asset']);
        });
    }
    Route::middleware(['auth:sanctum', AuthenticateSession::class, RequireAgencyContext::class, 'throttle:120,1'])->group(function (): void {
        $guard = RequireAgencyPermission::class;
        $face = FaceIndexingController::class;

        Route::get('galleries/{gallery}/face-indexing/status', [$face, 'status'])
            ->middleware($guard.':agency.settings.view')
            ->whereUuid('gallery');
        Route::post('galleries/{gallery}/face-indexing/request', [$face, 'requestIndexing'])
            ->middleware($guard.':agency.settings.update')
            ->whereUuid('gallery');
        Route::post('galleries/{gallery}/face-indexing/pause', [$face, 'pause'])
            ->middleware($guard.':agency.settings.update')
            ->whereUuid('gallery');
        Route::post('galleries/{gallery}/face-indexing/resume', [$face, 'resume'])
            ->middleware($guard.':agency.settings.update')
            ->whereUuid('gallery');
        Route::post('galleries/{gallery}/face-indexing/retry-failed', [$face, 'retryFailed'])
            ->middleware($guard.':agency.settings.update')
            ->whereUuid('gallery');
    });
}
