<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Providers;

use App\Modules\MediaAndGalleries\Contracts\AssetRegistrationRepository;
use App\Modules\MediaAndGalleries\Contracts\AuthorizedAssetSource;
use App\Modules\MediaAndGalleries\Contracts\GalleryAccess;
use App\Modules\MediaAndGalleries\Contracts\MediaStorageProvider;
use App\Modules\MediaAndGalleries\Contracts\PrivateFileUnlinker;
use App\Modules\MediaAndGalleries\Contracts\StorageConnectionRepository;
use App\Modules\MediaAndGalleries\Repositories\EloquentAssetRegistrationRepository;
use App\Modules\MediaAndGalleries\Repositories\EloquentAuthorizedAssetSource;
use App\Modules\MediaAndGalleries\Repositories\EloquentGalleryAccess;
use App\Modules\MediaAndGalleries\Repositories\EloquentStorageConnectionRepository;
use App\Modules\MediaAndGalleries\Services\DirectUploadService;
use App\Modules\MediaAndGalleries\Services\FaceImagePreparationService;
use App\Modules\MediaAndGalleries\Services\FaceIndexingIntentPreparer;
use App\Modules\MediaAndGalleries\Services\GoogleDrive\GoogleDriveChannelService;
use App\Modules\MediaAndGalleries\Services\GoogleDrive\GoogleDriveOAuthService;
use App\Modules\MediaAndGalleries\Services\GoogleDrive\GoogleDriveSyncService;
use App\Modules\MediaAndGalleries\Services\GoogleDrive\GoogleDriveTokenManager;
use App\Modules\MediaAndGalleries\Services\GoogleDrive\GoogleHostPolicy;
use App\Modules\MediaAndGalleries\Services\GoogleDrive\StorageSyncReconciliationService;
use App\Modules\MediaAndGalleries\Services\GoogleDriveGalleryImportService;
use App\Modules\MediaAndGalleries\Services\PhysicalFileCleanupService;
use App\Modules\MediaAndGalleries\Services\PrivateMediaDeliveryService;
use App\Modules\MediaAndGalleries\Services\PrivateMediaValidator;
use App\Modules\MediaAndGalleries\Services\PrivateThumbnailService;
use App\Modules\MediaAndGalleries\Services\Providers\FakeMediaStorageProvider;
use App\Modules\MediaAndGalleries\Services\Providers\GoogleDriveAdapter;
use App\Modules\MediaAndGalleries\Services\ThumbnailCacheManager;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

final class MediaServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PrivateMediaValidator::class);
        $this->app->singleton(ThumbnailCacheManager::class);
        $this->app->singleton(PhysicalFileCleanupService::class);
        $this->app->singleton(PrivateFileUnlinker::class, PhysicalFileCleanupService::class);
        $this->app->singleton(GoogleHostPolicy::class);
        $this->app->singleton(GoogleDriveTokenManager::class);
        $this->app->singleton(GoogleDriveOAuthService::class);
        $this->app->singleton(GalleryAccess::class, EloquentGalleryAccess::class);
        $this->app->singleton(AuthorizedAssetSource::class, EloquentAuthorizedAssetSource::class);
        $this->app->singleton(StorageConnectionRepository::class, EloquentStorageConnectionRepository::class);
        $this->app->singleton(AssetRegistrationRepository::class, EloquentAssetRegistrationRepository::class);
        $this->app->singleton(FaceIndexingIntentPreparer::class);
        $this->app->singleton(FaceImagePreparationService::class, fn ($app): FaceImagePreparationService => new FaceImagePreparationService(
            storageProvider: null,
            mediaValidator: $app->make(PrivateMediaValidator::class),
        ));
        $this->app->singleton(GoogleDriveGalleryImportService::class);
        $this->app->singleton(DirectUploadService::class);
        $this->app->singleton(PrivateThumbnailService::class, fn ($app): PrivateThumbnailService => new PrivateThumbnailService(
            storageProvider: null,
            mediaValidator: $app->make(PrivateMediaValidator::class),
            cacheManager: $app->make(ThumbnailCacheManager::class),
        ));
        $this->app->singleton(PrivateMediaDeliveryService::class, fn ($app): PrivateMediaDeliveryService => new PrivateMediaDeliveryService(
            galleryAccess: $app->make(GalleryAccess::class),
            assetSource: $app->make(AuthorizedAssetSource::class),
            storageProvider: null,
            mediaValidator: $app->make(PrivateMediaValidator::class),
            thumbnails: $app->make(PrivateThumbnailService::class),
        ));
        $this->app->singleton(GoogleDriveChannelService::class);
        $this->app->singleton(GoogleDriveSyncService::class);
        $this->app->singleton(StorageSyncReconciliationService::class);

        $this->app->singleton(MediaStorageProvider::class, function ($app): MediaStorageProvider {
            $config = $app->make('config');
            $driveEnabled = $config->get('media.google_drive.enabled') === true;
            $provider = trim((string) $config->get('media.provider', ''));
            $allowLocalFake = $app->environment('local') && $config->get('media.allow_local_fake') === true;

            if ($app->environment('testing') && (! $driveEnabled || $provider === 'fake')) {
                return new FakeMediaStorageProvider;
            }

            if ($allowLocalFake && (! $driveEnabled || $provider === 'fake')) {
                return new FakeMediaStorageProvider;
            }

            if (! $driveEnabled) {
                throw new RuntimeException('Media storage integration is disabled.');
            }

            if ($provider === 'google_drive') {
                return $app->make(GoogleDriveAdapter::class);
            }

            throw new RuntimeException(sprintf('Media storage provider [%s] is unsupported or unconfigured.', $provider !== '' ? $provider : 'unconfigured'));
        });
    }

    public function boot(): void
    {
        // Live routes mount only when media.google_drive.enabled is explicitly true.
    }
}
