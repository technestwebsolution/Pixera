<?php

declare(strict_types=1);

use App\Modules\FaceRecognition\Contracts\FaceRecognitionProvider;
use App\Modules\FaceRecognition\Exceptions\FaceProviderException;
use App\Modules\FaceRecognition\Providers\FaceRecognitionServiceProvider;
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
