<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Providers;

use App\Modules\FaceRecognition\Contracts\BiometricDeletionRepository;
use App\Modules\FaceRecognition\Contracts\ConsentLifecycle;
use App\Modules\FaceRecognition\Contracts\FaceCollectionRepository;
use App\Modules\FaceRecognition\Contracts\FaceIndexingRepository;
use App\Modules\FaceRecognition\Contracts\FaceRecognitionProvider;
use App\Modules\FaceRecognition\Contracts\FaceSearchSessionRepository;
use App\Modules\FaceRecognition\Contracts\ProviderUsageRepository;
use App\Modules\FaceRecognition\Contracts\WebhookEventStore;
use App\Modules\FaceRecognition\Exceptions\FaceProviderException;
use App\Modules\FaceRecognition\Repositories\DatabaseWebhookEventStore;
use App\Modules\FaceRecognition\Repositories\EloquentBiometricDeletionRepository;
use App\Modules\FaceRecognition\Repositories\EloquentConsentLifecycle;
use App\Modules\FaceRecognition\Repositories\EloquentFaceCollectionRepository;
use App\Modules\FaceRecognition\Repositories\EloquentFaceIndexingRepository;
use App\Modules\FaceRecognition\Repositories\EloquentFaceSearchSessionRepository;
use App\Modules\FaceRecognition\Repositories\EloquentProviderUsageRepository;
use App\Modules\FaceRecognition\Services\Providers\FakeFaceRecognitionAdapter;
use App\Modules\FaceRecognition\Services\Providers\SightRadarAdapter;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\ServiceProvider;

final class FaceRecognitionServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ConsentLifecycle::class, EloquentConsentLifecycle::class);
        $this->app->singleton(FaceCollectionRepository::class, EloquentFaceCollectionRepository::class);
        $this->app->singleton(FaceIndexingRepository::class, EloquentFaceIndexingRepository::class);
        $this->app->singleton(FaceSearchSessionRepository::class, EloquentFaceSearchSessionRepository::class);
        $this->app->singleton(BiometricDeletionRepository::class, EloquentBiometricDeletionRepository::class);
        $this->app->singleton(ProviderUsageRepository::class, EloquentProviderUsageRepository::class);
        $this->app->singleton(WebhookEventStore::class, DatabaseWebhookEventStore::class);

        $this->app->singleton(FaceRecognitionProvider::class, function ($app): FaceRecognitionProvider {
            $config = $app->make('config');
            $enabled = $config->get('face_recognition.enabled') === true;
            $provider = trim((string) $config->get('face_recognition.provider', ''));
            $allowLocalFake = $app->environment('local') && $config->get('face_recognition.allow_local_fake') === true;

            if ($app->environment('testing') && (! $enabled || $provider === 'fake')) {
                return new FakeFaceRecognitionAdapter;
            }

            if ($allowLocalFake && (! $enabled || $provider === 'fake')) {
                return new FakeFaceRecognitionAdapter;
            }

            if (! $enabled || $provider === '' || $provider === 'fake') {
                throw FaceProviderException::disabled($provider !== '' ? $provider : 'unconfigured');
            }

            if ($provider === 'sightradar') {
                $credential = $config->get('services.sightradar.api_key');
                $baseUrl = trim((string) $config->get('services.sightradar.base_url', ''));

                if (! is_string($credential) || trim($credential) === '') {
                    throw FaceProviderException::unauthorized();
                }

                if ($baseUrl === '') {
                    throw FaceProviderException::disabled('sightradar');
                }

                return new SightRadarAdapter(
                    http: $app->make(HttpFactory::class),
                    baseUrl: $baseUrl,
                    credential: $credential,
                    connectTimeout: (int) $config->get('services.sightradar.connect_timeout', 5),
                    timeout: (int) $config->get('services.sightradar.timeout', 30),
                );
            }

            throw FaceProviderException::disabled($provider);
        });
    }

    public function boot(): void
    {
        // Routes and runtime processing stay disabled until privacy, schema & benchmark gates are approved.
    }
}
