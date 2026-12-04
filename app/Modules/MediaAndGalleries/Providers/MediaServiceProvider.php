<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Providers;

use App\Modules\MediaAndGalleries\Contracts\AssetRegistrationRepository;
use App\Modules\MediaAndGalleries\Contracts\AuthorizedAssetSource;
use App\Modules\MediaAndGalleries\Contracts\GalleryAccess;
use App\Modules\MediaAndGalleries\Contracts\MediaStorageProvider;
use App\Modules\MediaAndGalleries\Contracts\StorageConnectionRepository;
use App\Modules\MediaAndGalleries\Repositories\EloquentAssetRegistrationRepository;
use App\Modules\MediaAndGalleries\Repositories\EloquentAuthorizedAssetSource;
use App\Modules\MediaAndGalleries\Repositories\EloquentGalleryAccess;
use App\Modules\MediaAndGalleries\Repositories\EloquentStorageConnectionRepository;
use App\Modules\MediaAndGalleries\Services\PrivateMediaValidator;
use App\Modules\MediaAndGalleries\Services\Providers\FakeMediaStorageProvider;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

final class MediaServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PrivateMediaValidator::class);
        $this->app->singleton(GalleryAccess::class, EloquentGalleryAccess::class);
        $this->app->singleton(AuthorizedAssetSource::class, EloquentAuthorizedAssetSource::class);
        $this->app->singleton(StorageConnectionRepository::class, EloquentStorageConnectionRepository::class);
        $this->app->singleton(AssetRegistrationRepository::class, EloquentAssetRegistrationRepository::class);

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

            throw new RuntimeException(sprintf('Media storage provider [%s] is unsupported or unconfigured.', $provider !== '' ? $provider : 'unconfigured'));
        });
    }

    public function boot(): void
    {
        // Routes and persistence bindings remain disabled until Phase C/D authorization.
    }
}
