<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Providers;

use App\Modules\FaceRecognition\Console\DiagnoseFaceProviderLatencyCommand;
use App\Modules\FaceRecognition\Console\VerifyFaceProviderConnectivityCommand;
use App\Modules\FaceRecognition\Contracts\BiometricDeletion;
use App\Modules\FaceRecognition\Contracts\BiometricDeletionRepository;
use App\Modules\FaceRecognition\Contracts\BiometricExclusionPolicy;
use App\Modules\FaceRecognition\Contracts\BiometricTempCleanup;
use App\Modules\FaceRecognition\Contracts\ConsentLifecycle;
use App\Modules\FaceRecognition\Contracts\FaceCollectionRepository;
use App\Modules\FaceRecognition\Contracts\FaceIndexingRepository;
use App\Modules\FaceRecognition\Contracts\FaceRecognitionProvider;
use App\Modules\FaceRecognition\Contracts\FaceSearchSessionRepository;
use App\Modules\FaceRecognition\Contracts\GalleryFaceSearch;
use App\Modules\FaceRecognition\Contracts\PersonalizedMatchAuthorizer;
use App\Modules\FaceRecognition\Contracts\ProviderUsageRepository;
use App\Modules\FaceRecognition\Contracts\WebhookEventStore;
use App\Modules\FaceRecognition\Exceptions\FaceProviderException;
use App\Modules\FaceRecognition\Repositories\DatabaseWebhookEventStore;
use App\Modules\FaceRecognition\Repositories\EloquentBiometricDeletionRepository;
use App\Modules\FaceRecognition\Repositories\EloquentBiometricExclusionPolicy;
use App\Modules\FaceRecognition\Repositories\EloquentConsentLifecycle;
use App\Modules\FaceRecognition\Repositories\EloquentFaceCollectionRepository;
use App\Modules\FaceRecognition\Repositories\EloquentFaceIndexingRepository;
use App\Modules\FaceRecognition\Repositories\EloquentFaceSearchSessionRepository;
use App\Modules\FaceRecognition\Repositories\EloquentProviderUsageRepository;
use App\Modules\FaceRecognition\Services\BiometricApprovalPolicy;
use App\Modules\FaceRecognition\Services\BoundedSandboxGuard;
use App\Modules\FaceRecognition\Services\EloquentBiometricDeletionService;
use App\Modules\FaceRecognition\Services\FaceCollectionManager;
use App\Modules\FaceRecognition\Services\FaceIndexingService;
use App\Modules\FaceRecognition\Services\FaceProviderConcurrencyGovernor;
use App\Modules\FaceRecognition\Services\GalleryFaceSearchService;
use App\Modules\FaceRecognition\Services\Providers\FakeFaceRecognitionAdapter;
use App\Modules\FaceRecognition\Services\Providers\SightRadarAdapter;
use App\Modules\FaceRecognition\Services\Providers\SightRadarWebhookVerifier;
use App\Modules\FaceRecognition\Services\SelfiePreparationService;
use App\Modules\FaceRecognition\Services\TemporarySelfieCleanupService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class FaceRecognitionServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ConsentLifecycle::class, EloquentConsentLifecycle::class);
        $this->app->singleton(FaceCollectionRepository::class, EloquentFaceCollectionRepository::class);
        $this->app->singleton(FaceIndexingRepository::class, EloquentFaceIndexingRepository::class);
        $this->app->singleton(FaceSearchSessionRepository::class, EloquentFaceSearchSessionRepository::class);
        $this->app->singleton(PersonalizedMatchAuthorizer::class, EloquentFaceSearchSessionRepository::class);
        $this->app->singleton(BiometricDeletionRepository::class, EloquentBiometricDeletionRepository::class);
        $this->app->singleton(BiometricDeletion::class, EloquentBiometricDeletionService::class);
        $this->app->singleton(BiometricExclusionPolicy::class, EloquentBiometricExclusionPolicy::class);
        $this->app->singleton(BiometricTempCleanup::class, TemporarySelfieCleanupService::class);
        $this->app->singleton(ProviderUsageRepository::class, EloquentProviderUsageRepository::class);
        $this->app->singleton(WebhookEventStore::class, DatabaseWebhookEventStore::class);
        $this->app->singleton(BiometricApprovalPolicy::class);
        $this->app->singleton(BoundedSandboxGuard::class);
        $this->app->singleton(FaceProviderConcurrencyGovernor::class);
        $this->app->singleton(FaceCollectionManager::class);
        $this->app->singleton(FaceIndexingService::class);
        $this->app->singleton(SelfiePreparationService::class);
        $this->app->singleton(GalleryFaceSearchService::class);
        $this->app->singleton(GalleryFaceSearch::class, GalleryFaceSearchService::class);
        $this->app->singleton(SightRadarWebhookVerifier::class);

        $this->app->singleton(FaceRecognitionProvider::class, function ($app): FaceRecognitionProvider {
            $config = $app->make('config');
            $enabled = $config->get('face_recognition.enabled') === true;
            $provider = trim((string) $config->get('face_recognition.provider', ''));
            $allowLocalFake = $app->environment('local') && $config->get('face_recognition.allow_local_fake') === true;

            $cleanupOnly = ! $enabled && $app->environment('demo', 'sandbox') && $provider === 'sightradar';

            if ($app->environment('testing') && (! $enabled || $provider === 'fake')) {
                return new FakeFaceRecognitionAdapter;
            }

            if ($allowLocalFake && (! $enabled || $provider === 'fake')) {
                return new FakeFaceRecognitionAdapter(
                    $enabled && $config->get('face_recognition.execution.mode') === 'fake-provider'
                        ? $app->make(FaceCollectionRepository::class)
                        : null,
                );
            }

            if ((! $enabled && ! $cleanupOnly) || $provider === '' || $provider === 'fake') {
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
                    enforceAuthorization: true,
                    cleanupOnly: $cleanupOnly,
                    http: $app->make(HttpFactory::class),
                    baseUrl: $baseUrl,
                    credential: $credential,
                    connectTimeout: (int) $config->get('services.sightradar.connect_timeout', 5),
                    timeout: (int) $config->get('services.sightradar.timeout', 30),
                    maxImageBytes: (int) $config->get('face_recognition.indexing.max_image_bytes', 31457280),
                    governor: $app->make(FaceProviderConcurrencyGovernor::class),
                    accountNamespace: trim((string) $config->get('face_recognition.indexing.account_namespace', 'sightradar-default')) ?: 'sightradar-default',
                );
            }

            throw FaceProviderException::disabled($provider);
        });
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                VerifyFaceProviderConnectivityCommand::class,
                DiagnoseFaceProviderLatencyCommand::class,
            ]);
        }

        RateLimiter::for('guest-face-search', static function (Request $request): array {
            $gallery = (string) $request->route('gallery', 'none');
            $token = trim((string) $request->header('X-Pixera-Gallery-Token', ''));
            $grantKey = $token !== '' ? hash('sha256', $token) : (string) $request->ip();

            return [
                Limit::perMinute(10)->by('guest-grant:'.$gallery.':'.$grantKey),
                Limit::perMinute(60)->by('gallery:'.$gallery),
            ];
        });
    }
}
