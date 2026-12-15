<?php

declare(strict_types=1);

use App\Modules\FaceRecognition\Contracts\FaceRecognitionProvider;
use App\Modules\FaceRecognition\Exceptions\BiometricAuthorizationException;
use App\Modules\FaceRecognition\Exceptions\FaceProviderException;
use App\Modules\FaceRecognition\Providers\FaceRecognitionServiceProvider;
use App\Modules\FaceRecognition\Services\BiometricApprovalPolicy;
use App\Modules\FaceRecognition\Services\Providers\FakeFaceRecognitionAdapter;
use App\Modules\MediaAndGalleries\Contracts\MediaStorageProvider;
use App\Modules\MediaAndGalleries\DTOs\AuthorizedGalleryAsset;
use App\Modules\MediaAndGalleries\DTOs\GalleryAccessRequest;
use App\Modules\MediaAndGalleries\Enums\GalleryAccessMode;
use App\Modules\MediaAndGalleries\Enums\GalleryAuthorizationKind;
use App\Modules\MediaAndGalleries\Providers\MediaServiceProvider;
use App\Modules\MediaAndGalleries\Services\GalleryBrowseService;
use App\Modules\MediaAndGalleries\Services\Providers\FakeMediaStorageProvider;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Str;
use Tests\Fakes\MediaAndGalleries\InMemoryAuthorizedAssetSource;
use Tests\Fakes\MediaAndGalleries\InMemoryGalleryAccess;

function withEnvironmentAndConfig(string $environment, array $overrides, callable $callback): void
{
    $originalEnv = app()->environment();
    $backup = [];
    foreach ($overrides as $key => $value) {
        $backup[$key] = Config::get($key);
        Config::set($key, $value);
    }

    app()->detectEnvironment(static fn (): string => $environment);
    try {
        $callback();
    } finally {
        app()->detectEnvironment(static fn (): string => $originalEnv);
        foreach ($backup as $key => $value) {
            Config::set($key, $value);
        }
    }
}

test('media and face recognition remain disabled by default and resolve fake providers in testing', function () {
    expect(config('media.google_drive.enabled'))->toBeFalse();
    expect(config('face_recognition.enabled'))->toBeFalse();
    expect(config('face_recognition.provider'))->toBe('fake');

    expect(app(MediaStorageProvider::class))->toBeInstanceOf(FakeMediaStorageProvider::class);
    expect(app(FaceRecognitionProvider::class))->toBeInstanceOf(FakeFaceRecognitionAdapter::class);
});

test('a configured SightRadar credential does not activate live SightRadar while enabled flag is false', function () {
    withEnvironmentAndConfig('testing', [
        'face_recognition.enabled' => false,
        'face_recognition.provider' => 'sightradar',
        'services.sightradar.api_key' => '<synthetic-disabled-key>',
    ], function (): void {
        app()->forgetInstance(FaceRecognitionProvider::class);
        (new FaceRecognitionServiceProvider(app()))->register();

        expect(app(FaceRecognitionProvider::class))->toBeInstanceOf(FakeFaceRecognitionAdapter::class);
    });
});

test('production fails closed when face recognition is disabled, unconfigured, missing credentials, or unsupported', function (array $overrides, string $expectedCategory) {
    withEnvironmentAndConfig('production', $overrides, function () use ($expectedCategory): void {
        app()->forgetInstance(FaceRecognitionProvider::class);
        (new FaceRecognitionServiceProvider(app()))->register();

        try {
            app(FaceRecognitionProvider::class);
            expect(false)->toBeTrue();
        } catch (FaceProviderException $e) {
            expect($e->category)->toBe($expectedCategory);
        }
    });
})->with([
    'disabled' => [['face_recognition.enabled' => false, 'face_recognition.provider' => 'sightradar'], 'disabled'],
    'missing provider' => [['face_recognition.enabled' => true, 'face_recognition.provider' => ''], 'disabled'],
    'fake disallowed in prod' => [['face_recognition.enabled' => true, 'face_recognition.provider' => 'fake'], 'disabled'],
    'unsupported provider' => [['face_recognition.enabled' => true, 'face_recognition.provider' => 'unknown_ai'], 'disabled'],
    'missing credential' => [['face_recognition.enabled' => true, 'face_recognition.provider' => 'sightradar', 'services.sightradar.api_key' => ''], 'unauthorized'],
]);

test('production fails closed for unapproved media storage provider while Full Gallery remains independent', function () {
    withEnvironmentAndConfig('production', [
        'media.google_drive.enabled' => false,
        'media.provider' => 'fake',
    ], function (): void {
        app()->forgetInstance(MediaStorageProvider::class);
        (new MediaServiceProvider(app()))->register();

        expect(fn () => app(MediaStorageProvider::class))->toThrow(RuntimeException::class);

        // Full Gallery operates independently even when FaceRecognitionProvider fails closed in production.
        $galleryAccess = new InMemoryGalleryAccess;
        $assetSource = new InMemoryAuthorizedAssetSource;
        $galleryAccess->allowGrant('ag-1', 'gal-1', 'subj-1', 'grant-1');
        $assetSource->seedPublished(new AuthorizedGalleryAsset('ag-1', 'gal-1', 'asset-1', 1, 'image/jpeg', 1200, 800, true, false));

        $context = $galleryAccess->authorize(new GalleryAccessRequest('ag-1', 'gal-1', 'subj-1', GalleryAuthorizationKind::Guest, 'grant-1', GalleryAccessMode::Full));
        $page = (new GalleryBrowseService($galleryAccess, $assetSource))->browseFullGallery($context);

        expect($page->total)->toBe(1);
    });
});

test('recognition execution policy keeps local and demo runtimes disabled and permits only isolated testing modes', function () {
    $policy = app(BiometricApprovalPolicy::class);

    foreach (['local', 'demo', 'sandbox'] as $environment) {
        withEnvironmentAndConfig($environment, [
            'face_recognition.enabled' => false,
            'face_recognition.execution.mode' => 'disabled',
            'face_recognition.provider' => 'sightradar',
        ], function () use ($policy): void {
            expect(fn () => $policy->assertBiometricExecutionApproved())
                ->toThrow(BiometricAuthorizationException::class, 'Face recognition is disabled.');
        });
    }

    withEnvironmentAndConfig('testing', [
        'face_recognition.enabled' => true,
        'face_recognition.execution.mode' => 'fake-provider',
        'face_recognition.provider' => 'sightradar',
        'face_recognition.execution.test_http_fake_adapter' => true,
        'face_recognition.sandbox.enabled' => false,
    ], function () use ($policy): void {
        $policy->assertBiometricExecutionApproved();
    });

    withEnvironmentAndConfig('local', [
        'face_recognition.enabled' => true,
        'face_recognition.execution.mode' => 'fake-provider',
        'face_recognition.provider' => 'fake',
        'face_recognition.allow_local_fake' => true,
        'face_recognition.sandbox.enabled' => false,
    ], function () use ($policy): void {
        $policy->assertBiometricExecutionApproved();
    });

    withEnvironmentAndConfig('demo', [
        'face_recognition.enabled' => true,
        'face_recognition.execution.mode' => 'fake-provider',
        'face_recognition.provider' => 'fake',
        'face_recognition.allow_local_fake' => false,
    ], function () use ($policy): void {
        expect(fn () => $policy->assertBiometricExecutionApproved())
            ->toThrow(BiometricAuthorizationException::class, 'limited to automated tests');
    });
});

test('bounded sandbox approval requires a unique scoped run and staging or production live approval explicitly', function () {
    $policy = app(BiometricApprovalPolicy::class);
    $agencyId = (string) Str::uuid();
    $galleryId = (string) Str::uuid();
    $sandbox = [
        'face_recognition.enabled' => true,
        'face_recognition.provider' => 'sightradar',
        'face_recognition.execution.mode' => 'bounded-sandbox',
        'face_recognition.indexing.account_namespace' => 'test-provider-account',
        'face_recognition.sandbox.enabled' => true,
        'face_recognition.sandbox.run_id' => 'g8-sandbox-run-1',
        'face_recognition.sandbox.authorized_run_id' => 'g8-sandbox-run-1',
        'face_recognition.sandbox.account_namespace' => 'test-provider-account',
        'face_recognition.sandbox.agency_id' => $agencyId,
        'face_recognition.sandbox.gallery_id' => $galleryId,
        'face_recognition.sandbox.disposable_collection' => 'pixera-g8-disposable',
        'face_recognition.sandbox.expires_at' => now()->addHour()->toIso8601String(),
        'face_recognition.sandbox.synthetic_checksum_allowlist' => [str_repeat('a', 64)],
        'face_recognition.sandbox.max_indexing_calls' => 7,
        'face_recognition.sandbox.max_search_calls' => 3,
        'face_recognition.sandbox.max_credits' => 930,
    ];

    withEnvironmentAndConfig('sandbox', $sandbox, function () use ($policy, $agencyId, $galleryId): void {
        $policy->assertBiometricExecutionApproved(true);
        expect($policy->canDispatchForGallery($agencyId, $galleryId))->toBeTrue()
            ->and($policy->canDispatchForGallery((string) Str::uuid(), $galleryId))->toBeFalse();
    });

    foreach (['staging', 'production'] as $environment) {
        $live = [
            'face_recognition.enabled' => true,
            'face_recognition.provider' => 'sightradar',
            'face_recognition.execution.mode' => 'approved-live',
            'face_recognition.execution.live_approved' => true,
            'face_recognition.execution.live_approval_reference' => 'privacy-review-G8-approved',
            'face_recognition.sandbox.enabled' => false,
            'face_recognition.search.threshold_approved' => true,
            'face_recognition.search.sandbox_threshold_override' => null,
            'face_recognition.search.sandbox_selfie_benchmark_variant' => null,
        ];

        withEnvironmentAndConfig($environment, $live, function () use ($policy): void {
            $policy->assertBiometricExecutionApproved();
        });

        $live['face_recognition.search.threshold_approved'] = false;
        withEnvironmentAndConfig($environment, $live, function () use ($policy): void {
            expect(fn () => $policy->assertBiometricExecutionApproved())
                ->toThrow(BiometricAuthorizationException::class, 'threshold has not been approved');
        });
    }
});
