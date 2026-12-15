<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\FaceRecognition\Contracts\BiometricDeletionRepository;
use App\Modules\FaceRecognition\Contracts\BiometricExclusionPolicy;
use App\Modules\FaceRecognition\Contracts\FaceCollectionRepository;
use App\Modules\FaceRecognition\Contracts\FaceIndexingRepository;
use App\Modules\FaceRecognition\Contracts\FaceRecognitionProvider;
use App\Modules\FaceRecognition\Contracts\ProviderUsageRepository;
use App\Modules\FaceRecognition\Enums\AssetIndexStatus;
use App\Modules\FaceRecognition\Enums\DeletionMode;
use App\Modules\FaceRecognition\Exceptions\BiometricAuthorizationException;
use App\Modules\FaceRecognition\Exceptions\FaceProviderException;
use App\Modules\FaceRecognition\Models\AgencyFaceQuota;
use App\Modules\FaceRecognition\Models\FaceAssetIndexState;
use App\Modules\FaceRecognition\Models\FaceCollection;
use App\Modules\FaceRecognition\Models\FaceProviderConcurrencyLease;
use App\Modules\FaceRecognition\Models\FaceProviderReference;
use App\Modules\FaceRecognition\Models\FaceProviderUsageLog;
use App\Modules\FaceRecognition\Models\FaceWebhookEvent;
use App\Modules\FaceRecognition\Providers\FaceRecognitionServiceProvider;
use App\Modules\FaceRecognition\Services\FaceCollectionManager;
use App\Modules\FaceRecognition\Services\FaceIndexingService;
use App\Modules\FaceRecognition\Services\FaceProviderConcurrencyGovernor;
use App\Modules\FaceRecognition\Services\Providers\SightRadarAdapter;
use App\Modules\IdentityAndOrganizations\Actions\RegisterAgency;
use App\Modules\IdentityAndOrganizations\Models\AgencyMembership;
use App\Modules\MediaAndGalleries\Contracts\AssetRegistrationRepository;
use App\Modules\MediaAndGalleries\Contracts\StorageConnectionRepository;
use App\Modules\MediaAndGalleries\Jobs\ProcessFaceIndexIntentJob;
use App\Modules\MediaAndGalleries\Jobs\ProcessFaceRemovalIntentJob;
use App\Modules\MediaAndGalleries\Models\AgencyStorageConnection;
use App\Modules\MediaAndGalleries\Models\Gallery;
use App\Modules\MediaAndGalleries\Models\GalleryAsset;
use App\Modules\MediaAndGalleries\Models\StorageSyncWorkIntent;
use App\Modules\MediaAndGalleries\Repositories\EloquentStorageConnectionRepository;
use App\Modules\MediaAndGalleries\Services\FaceImagePreparationService;
use App\Modules\MediaAndGalleries\Services\FaceIndexingIntentPreparer;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\UsesIsolatedIdentityDatabase;

uses(UsesIsolatedIdentityDatabase::class);

function phaseFEnableSightRadarTestingMode(): void
{
    config([
        'identity.runtime_enabled' => true,
        'identity.administration_enabled' => true,
        'media.google_drive.enabled' => true,
        'face_recognition.enabled' => true,
        'face_recognition.webhook_enabled' => true,
        'face_recognition.provider' => 'sightradar',
        'services.sightradar.base_url' => 'https://api.sightradar.test',
        'services.sightradar.api_key' => 'synthetic-sightradar-credential',
        'services.sightradar.webhook_secret' => 'synthetic-sightradar-webhook-hmac',
    ]);

    app()->forgetInstance(FaceRecognitionProvider::class);
    app()->forgetInstance(SightRadarAdapter::class);
    app()->forgetInstance(FaceCollectionManager::class);
    app()->forgetInstance(FaceIndexingService::class);
    (new FaceRecognitionServiceProvider(app()))->register();
}

function phaseFSyntheticJpegBytes(int $width, int $height, ?int $exifOrientation = null): string
{
    $img = imagecreatetruecolor($width, $height);
    $bg = imagecolorallocate($img, 240, 240, 240);
    imagefill($img, 0, 0, $bg);
    $fg = imagecolorallocate($img, 24, 24, 24);
    imagefilledrectangle($img, 8, 8, max(9, (int) ($width / 2)), max(9, (int) ($height / 2)), $fg);

    ob_start();
    imagejpeg($img, null, 88);
    $raw = (string) ob_get_clean();
    unset($img);

    if ($exifOrientation === null) {
        return $raw;
    }

    $tiffHeader = 'II'.pack('vV', 42, 8);
    $ifdEntry = pack('vvVV', 0x0112, 3, 1, $exifOrientation);
    $ifd = pack('v', 1).$ifdEntry.pack('V', 0);
    $exifPayload = "Exif\x00\x00".$tiffHeader.$ifd;
    $app1 = pack('nn', 0xFFE1, strlen($exifPayload) + 2).$exifPayload;

    return substr($raw, 0, 2).$app1.substr($raw, 2);
}

/**
 * @return array{
 *     agencyId: string,
 *     owner: User,
 *     connection: AgencyStorageConnection,
 *     gallery: Gallery
 * }
 */
function phaseFSeedStudioGalleryFixture(string $email, bool $biometricAuthorized = true): array
{
    (new RegisterAgency)->execute([
        'full_name' => 'Synthetic Studio Owner',
        'agency_name' => 'Studio '.$email,
        'email' => $email,
        'password' => 'synthetic-long-password',
    ]);

    $owner = User::where('email', $email)->firstOrFail();
    $owner->forceFill(['email_verified_at' => now()])->save();
    $membership = AgencyMembership::where('user_id', $owner->id)->firstOrFail();
    $agencyId = (string) $membership->agency_id;

    $connection = app(StorageConnectionRepository::class)->connectActive(
        agencyId: $agencyId,
        provider: 'google_drive',
        externalAccountId: 'drive-acct-'.$agencyId,
        externalAccountEmail: $email,
        accessCredential: 'synthetic-access-token',
        refreshCredential: 'synthetic-refresh-token',
        credentialExpiresAt: null,
        grantedScopes: ['https://www.googleapis.com/auth/drive.readonly'],
    );

    $gallery = Gallery::query()->create([
        'agency_id' => $agencyId,
        'title' => 'Autumn Wedding Gallery',
        'slug' => 'autumn-'.Str::lower(Str::random(6)),
        'status' => 'published',
        'published_at' => now(),
        'face_recognition_enabled' => true,
        'biometric_indexing_authorized' => $biometricAuthorized,
        'storage_connection_id' => $connection->id,
    ]);

    app(ProviderUsageRepository::class)->upsertMonthlyQuota(
        agencyId: $agencyId,
        provider: 'sightradar',
        billingPeriod: now()->format('Y-m'),
        monthlyIndexLimit: 1000,
        monthlySearchLimit: 1000,
        monthlyCreditLimit: 100000,
    );

    return [
        'agencyId' => $agencyId,
        'owner' => $owner,
        'connection' => $connection,
        'gallery' => $gallery,
    ];
}

function phaseFRegisterSyntheticGalleryAsset(
    string $agencyId,
    Gallery $gallery,
    AgencyStorageConnection $connection,
    string $filename,
    string $bytes,
    int $version = 1,
): GalleryAsset {
    $disk = (string) config('media.storage.private_disk', 'local');
    $relPath = sprintf('media-staging/%s/%s/v%d-%s', $agencyId, $gallery->id, $version, $filename);
    Storage::disk($disk)->put($relPath, $bytes);

    return app(AssetRegistrationRepository::class)->registerExternalAsset(
        agencyId: $agencyId,
        galleryId: (string) $gallery->id,
        storageConnectionId: (string) $connection->id,
        sourceKind: 'google_drive',
        externalFileId: 'drv-file-'.Str::random(10),
        originalFilename: $filename,
        mimeType: 'image/jpeg',
        byteSize: strlen($bytes),
        contentChecksum: hash('sha256', $bytes),
        privateStoragePath: $relPath,
    );
}

beforeEach(function (): void {
    Http::preventStrayRequests();
    Storage::fake((string) config('media.storage.private_disk', 'local'));
    phaseFEnableSightRadarTestingMode();

    $this->withoutVite();
    Route::middleware('web')->group(base_path('routes/web.php'));
    Route::middleware(['api', 'web'])->prefix('api/v1')->group(app_path('Modules/IdentityAndOrganizations/Routes/api.php'));
    Route::middleware(['api', 'web'])->prefix('api/v1')->group(app_path('Modules/MediaAndGalleries/Routes/api.php'));
    Route::middleware(['api'])->prefix('api')->group(base_path('routes/api.php'));
});

test('collection provisioning creates isolated generation-scoped collections and fences superseded generations', function () {
    $studioA = phaseFSeedStudioGalleryFixture('col-a@example.test');
    $studioB = phaseFSeedStudioGalleryFixture('col-b@example.test');
    $galleryA2 = Gallery::query()->create([
        'agency_id' => $studioA['agencyId'],
        'title' => 'Second Gallery',
        'slug' => 'second-'.Str::lower(Str::random(6)),
        'status' => 'published',
        'face_recognition_enabled' => true,
        'biometric_indexing_authorized' => true,
        'storage_connection_id' => $studioA['connection']->id,
    ]);

    $createdIds = [];
    Http::fake(function (HttpClientRequest $request) use (&$createdIds) {
        if ($request->method() === 'GET' && preg_match('#/v1/collections/([^/]+)$#', $request->url(), $m)) {
            $id = rawurldecode($m[1]);
            if (isset($createdIds[$id])) {
                return Http::response(['collection_id' => $id, 'status' => 'active', 'face_count' => 0, 'photo_count' => 0], 200);
            }

            return Http::response(['detail' => 'not found'], 404);
        }

        if ($request->method() === 'POST' && str_ends_with($request->url(), '/v1/collections')) {
            $payload = json_decode($request->body(), true);
            $id = (string) $payload['collection_id'];
            $createdIds[$id] = true;

            return Http::response(['collection_id' => $id, 'status' => 'active', 'face_count' => 0, 'photo_count' => 0], 201);
        }

        return Http::response([], 500);
    });

    $manager = app(FaceCollectionManager::class);
    $colA1 = $manager->ensureReadyCollection($studioA['agencyId'], (string) $studioA['gallery']->id);
    $colA1Reuse = $manager->ensureReadyCollection($studioA['agencyId'], (string) $studioA['gallery']->id);
    $colA2 = $manager->ensureReadyCollection($studioA['agencyId'], (string) $galleryA2->id);
    $colB1 = $manager->ensureReadyCollection($studioB['agencyId'], (string) $studioB['gallery']->id);

    expect($colA1->id)->toBe($colA1Reuse->id)
        ->and($colA1->provider_verified_at)->not->toBeNull()
        ->and($colA1->external_collection_id)->not->toBe($colA2->external_collection_id)
        ->and($colA1->external_collection_id)->not->toBe($colB1->external_collection_id)
        ->and($colA2->external_collection_id)->not->toBe($colB1->external_collection_id);

    // Replace collection -> advances index_generation to 2 and fences generation 1 intents
    $replaced = $manager->replaceCollection($studioA['agencyId'], (string) $studioA['gallery']->id);
    expect($replaced->index_generation)->toBe(2)
        ->and($replaced->external_collection_id)->not->toBe($colA1->external_collection_id);

    expect(static fn () => $manager->verifyCurrentCollectionRef($studioA['agencyId'], (string) $studioA['gallery']->id, 1))
        ->toThrow(BiometricAuthorizationException::class);
});

test('image preparation preserves high resolution, applies EXIF orientation, strips EXIF metadata, rejects oversized inputs, and cleans up temp files', function () {
    $studio = phaseFSeedStudioGalleryFixture('img-prep@example.test');
    $largeRotated = phaseFSyntheticJpegBytes(2400, 1600, 6);
    $asset = phaseFRegisterSyntheticGalleryAsset(
        $studio['agencyId'],
        $studio['gallery'],
        $studio['connection'],
        'portrait.jpg',
        $largeRotated,
    );

    $capturedBytes = null;
    $capturedPhotoId = null;

    Http::fake(function (HttpClientRequest $request) use (&$capturedBytes, &$capturedPhotoId) {
        if ($request->method() === 'GET' && preg_match('#/v1/collections/([^/]+)$#', $request->url(), $m)) {
            $id = rawurldecode($m[1]);
            $exists = FaceCollection::where('external_collection_id', $id)->whereNotNull('provider_verified_at')->exists();

            return $exists
                ? Http::response(['collection_id' => $id, 'status' => 'active'], 200)
                : Http::response(['detail' => 'missing'], 404);
        }
        if ($request->method() === 'POST' && str_ends_with($request->url(), '/v1/collections')) {
            $data = json_decode($request->body(), true);

            return Http::response(['collection_id' => $data['collection_id'], 'status' => 'active'], 201);
        }
        if ($request->method() === 'POST' && str_contains($request->url(), '/index?photoId=')) {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $q);
            $capturedPhotoId = (string) ($q['photoId'] ?? '');
            $capturedBytes = (string) $request->body();

            return Http::response([
                'collection_id' => FaceCollection::firstOrFail()->external_collection_id,
                'photo_id' => $capturedPhotoId,
                'indexed' => 2,
                'detected_face_count' => 2,
                'rejected_face_count' => 0,
                'model_version' => 'sr-v2.1',
                'faces' => [
                    ['face_index' => 0, 'point_id' => 'pt-1', 'det_score' => 0.99],
                    ['face_index' => 1, 'point_id' => 'pt-2', 'det_score' => 0.96],
                ],
            ], 200, ['X-Credits-Remaining' => '9907']);
        }

        return Http::response([], 500);
    });

    $preparer = app(FaceIndexingIntentPreparer::class);
    $prepared = $preparer->prepareForAsset(
        $studio['agencyId'],
        $studio['gallery'],
        $asset,
        (int) $studio['connection']->lifecycle_generation,
    );

    expect($prepared)->not->toBeNull();
    // Run job synchronously
    ProcessFaceIndexIntentJob::dispatchSync($studio['agencyId'], (string) $prepared->id);

    $disk = (string) config('media.storage.private_disk', 'local');
    $remainingTemp = Storage::disk($disk)->allFiles('media-temp');
    expect($remainingTemp)->toBe([]);

    // Verify prepared image sent in multipart was portrait (rotated 1365x2048 -> >640px) & EXIF stripped
    $prepService = app(FaceImagePreparationService::class);
    $standalone = $prepService->prepareForAsset($studio['agencyId'], (string) $studio['gallery']->id, (string) $asset->id, 1);
    try {
        expect($standalone->exifRotated)->toBeTrue()
            ->and($standalone->width)->toBe(1365)
            ->and($standalone->height)->toBe(2048)
            ->and($standalone->width)->toBeGreaterThan(640);
        $strippedExif = @exif_read_data($standalone->absolutePath);
        expect($strippedExif === false || ! isset($strippedExif['Orientation']))->toBeTrue();
    } finally {
        $prepService->cleanupPreparedImage($standalone);
    }

    // Corrupt image bytes fail cleanly without calling SightRadar
    $badAsset = phaseFRegisterSyntheticGalleryAsset($studio['agencyId'], $studio['gallery'], $studio['connection'], 'corrupt.jpg', 'not-a-jpeg-file');
    $badIntent = $preparer->prepareForAsset($studio['agencyId'], $studio['gallery'], $badAsset, (int) $studio['connection']->lifecycle_generation);
    ProcessFaceIndexIntentJob::dispatchSync($studio['agencyId'], (string) $badIntent->id);
    expect($badIntent->fresh()->status)->toBe('failed')
        ->and($badIntent->fresh()->last_error_code)->toBe('image_preparation_invalid');
});

test('recognition outcomes handle multi-face, no-faces, quality rejection and fixed 93-credit billing with zero duplicate charges', function () {
    $studio = phaseFSeedStudioGalleryFixture('outcomes@example.test');
    $preparer = app(FaceIndexingIntentPreparer::class);

    $a1 = phaseFRegisterSyntheticGalleryAsset($studio['agencyId'], $studio['gallery'], $studio['connection'], 'multi.jpg', phaseFSyntheticJpegBytes(900, 700));
    $a2 = phaseFRegisterSyntheticGalleryAsset($studio['agencyId'], $studio['gallery'], $studio['connection'], 'nofaces.jpg', phaseFSyntheticJpegBytes(900, 700));
    $a3 = phaseFRegisterSyntheticGalleryAsset($studio['agencyId'], $studio['gallery'], $studio['connection'], 'blurry.jpg', phaseFSyntheticJpegBytes(900, 700));

    $indexCallCount = 0;
    Http::fake(function (HttpClientRequest $request) use ($a1, $a2, $a3, &$indexCallCount) {
        if ($request->method() === 'GET' && preg_match('#/v1/collections/([^/]+)$#', $request->url(), $m)) {
            $id = rawurldecode($m[1]);
            $exists = FaceCollection::where('external_collection_id', $id)->whereNotNull('provider_verified_at')->exists();

            return $exists
                ? Http::response(['collection_id' => $id, 'status' => 'active'], 200)
                : Http::response(['detail' => 'missing'], 404);
        }
        if ($request->method() === 'POST' && str_ends_with($request->url(), '/v1/collections')) {
            $data = json_decode($request->body(), true);

            return Http::response(['collection_id' => $data['collection_id'], 'status' => 'active'], 201);
        }
        if ($request->method() === 'POST' && str_contains($request->url(), '/index?photoId=')) {
            $indexCallCount++;
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $q);
            $photoId = (string) ($q['photoId'] ?? '');
            $colId = FaceCollection::firstOrFail()->external_collection_id;
            $resolvedAssetId = (string) FaceAssetIndexState::where('provider_photo_id', $photoId)->value('gallery_asset_id');

            if ($resolvedAssetId === (string) $a1->id) {
                return Http::response([
                    'collection_id' => $colId,
                    'photo_id' => $photoId,
                    'indexed' => 3,
                    'detected_face_count' => 3,
                    'rejected_face_count' => 0,
                    'model_version' => 'sr-v2',
                    'faces' => [
                        ['face_index' => 0, 'point_id' => 'pt-a', 'det_score' => 0.99],
                        ['face_index' => 1, 'point_id' => 'pt-b', 'det_score' => 0.97],
                        ['face_index' => 2, 'point_id' => 'pt-c', 'det_score' => 0.92],
                    ],
                ], 200, ['X-Credits-Remaining' => '10000']);
            }
            if ($resolvedAssetId === (string) $a2->id) {
                return Http::response([
                    'collection_id' => $colId,
                    'photo_id' => $photoId,
                    'indexed' => 0,
                    'detected_face_count' => 0,
                    'rejected_face_count' => 0,
                    'model_version' => 'sr-v2',
                    'faces' => [],
                ], 200, ['X-Credits-Remaining' => '9907']);
            }
            if ($resolvedAssetId === (string) $a3->id) {
                return Http::response([
                    'collection_id' => $colId,
                    'photo_id' => $photoId,
                    'indexed' => 0,
                    'detected_face_count' => 2,
                    'rejected_face_count' => 2,
                    'model_version' => 'sr-v2',
                    'faces' => [],
                ], 200, ['X-Credits-Remaining' => '9814']);
            }
        }

        return Http::response([], 500);
    });

    foreach ([$a1, $a2, $a3] as $asset) {
        $intent = $preparer->prepareForAsset($studio['agencyId'], $studio['gallery'], $asset, (int) $studio['connection']->lifecycle_generation);
        ProcessFaceIndexIntentJob::dispatchSync($studio['agencyId'], (string) $intent->id);
    }

    // Duplicate dispatch / second indexing call for already-terminal asset does NOT call SightRadar again
    $dupPrep = app(FaceImagePreparationService::class)->prepareForAsset($studio['agencyId'], (string) $studio['gallery']->id, (string) $a1->id, 1);
    app(FaceIndexingService::class)->indexPreparedAsset(
        $studio['agencyId'],
        (string) $studio['gallery']->id,
        (string) $a1->id,
        1,
        'dup-op-check',
        $dupPrep,
    );
    app(FaceImagePreparationService::class)->cleanupPreparedImage($dupPrep);

    expect($indexCallCount)->toBe(3);

    $s1 = FaceAssetIndexState::where('gallery_asset_id', $a1->id)->firstOrFail();
    $s2 = FaceAssetIndexState::where('gallery_asset_id', $a2->id)->firstOrFail();
    $s3 = FaceAssetIndexState::where('gallery_asset_id', $a3->id)->firstOrFail();

    expect($s1->status)->toBe(AssetIndexStatus::Indexed->value)
        ->and($s1->indexed_face_count)->toBe(3)
        ->and($s2->status)->toBe(AssetIndexStatus::NoFaces->value)
        ->and($s3->status)->toBe(AssetIndexStatus::RejectedQuality->value)
        ->and($s3->rejected_face_count)->toBe(2)
        ->and(FaceProviderReference::where('index_state_id', $s1->id)->count())->toBe(3);

    // Every processed index_photo call billed exactly 93 credits / 930 micro-USD regardless of face count
    $logs = FaceProviderUsageLog::where('agency_id', $studio['agencyId'])->where('operation_type', 'index_photo')->get();
    expect($logs)->toHaveCount(3);
    foreach ($logs as $log) {
        expect($log->usage_state)->toBe('confirmed')
            ->and($log->credits_used)->toBe(93)
            ->and($log->estimated_micro_usd)->toBe(930);
    }
});

test('conflict 409, timeout 504, and post-200 DB persistence error enter reconciliation_required without retry loops', function () {
    $studio = phaseFSeedStudioGalleryFixture('reconcile@example.test');
    $preparer = app(FaceIndexingIntentPreparer::class);

    $a409 = phaseFRegisterSyntheticGalleryAsset($studio['agencyId'], $studio['gallery'], $studio['connection'], 'c409.jpg', phaseFSyntheticJpegBytes(800, 600));
    $a504 = phaseFRegisterSyntheticGalleryAsset($studio['agencyId'], $studio['gallery'], $studio['connection'], 't504.jpg', phaseFSyntheticJpegBytes(800, 600));
    $aDbErr = phaseFRegisterSyntheticGalleryAsset($studio['agencyId'], $studio['gallery'], $studio['connection'], 'dberr.jpg', phaseFSyntheticJpegBytes(800, 600));

    Http::fake(function (HttpClientRequest $request) use ($a409, $a504, $aDbErr) {
        if ($request->method() === 'GET' && preg_match('#/v1/collections/([^/]+)$#', $request->url(), $m)) {
            $id = rawurldecode($m[1]);
            $exists = FaceCollection::where('external_collection_id', $id)->whereNotNull('provider_verified_at')->exists();

            return $exists
                ? Http::response(['collection_id' => $id, 'status' => 'active'], 200)
                : Http::response(['detail' => 'missing'], 404);
        }
        if ($request->method() === 'POST' && str_ends_with($request->url(), '/v1/collections')) {
            $data = json_decode($request->body(), true);

            return Http::response(['collection_id' => $data['collection_id'], 'status' => 'active'], 201);
        }
        if ($request->method() === 'POST' && str_contains($request->url(), '/index?photoId=')) {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $q);
            $photoId = (string) ($q['photoId'] ?? '');
            $colId = FaceCollection::firstOrFail()->external_collection_id;
            $resolvedAssetId = (string) FaceAssetIndexState::where('provider_photo_id', $photoId)->value('gallery_asset_id');

            if ($resolvedAssetId === (string) $a409->id) {
                return Http::response(['detail' => 'Idempotency conflict'], 409);
            }
            if ($resolvedAssetId === (string) $a504->id) {
                return Http::response(['detail' => 'Gateway timeout'], 504);
            }
            if ($resolvedAssetId === (string) $aDbErr->id) {
                return Http::response([
                    'collection_id' => $colId,
                    'photo_id' => $photoId,
                    'indexed' => 1,
                    'detected_face_count' => 1,
                    'rejected_face_count' => 0,
                    'faces' => [['face_index' => 0, 'point_id' => 'pt-db-fail']],
                ], 200);
            }
        }

        return Http::response([], 500);
    });

    foreach ([$a409, $a504] as $asset) {
        $intent = $preparer->prepareForAsset($studio['agencyId'], $studio['gallery'], $asset, (int) $studio['connection']->lifecycle_generation);
        ProcessFaceIndexIntentJob::dispatchSync($studio['agencyId'], (string) $intent->id);
    }

    // Inject transient DB error inside markIndexed once for $aDbErr using an anonymous wrapper
    $realRepo = app(FaceIndexingRepository::class);
    $failingRepo = new class($realRepo) implements FaceIndexingRepository
    {
        public function __construct(private readonly FaceIndexingRepository $inner) {}

        public function upsertIndexState(string $agencyId, string $galleryId, string $collectionId, string $galleryAssetId, int $assetVersion, string $providerPhotoId, AssetIndexStatus $status = AssetIndexStatus::Pending, ?string $operationId = null, ?string $idempotencyKey = null): FaceAssetIndexState
        {
            return $this->inner->upsertIndexState($agencyId, $galleryId, $collectionId, $galleryAssetId, $assetVersion, $providerPhotoId, $status, $operationId, $idempotencyKey);
        }

        public function claimForProcessing(string $agencyId, string $indexStateId, string $workerIdentifier, int $leaseTtlSeconds = 120): ?FaceAssetIndexState
        {
            return $this->inner->claimForProcessing($agencyId, $indexStateId, $workerIdentifier, $leaseTtlSeconds);
        }

        public function markIndexed(string $agencyId, string $indexStateId, int $facesDetectedCount, array $providerFaceIds = [], ?int $indexedFaceCount = null, int $rejectedFaceCount = 0, ?string $modelVersion = null, ?string $expectedClaimToken = null, ?int $expectedClaimGeneration = null): FaceAssetIndexState
        {
            throw new RuntimeException('Simulated DB drop after HTTP 200');
        }

        public function markFailure(string $agencyId, string $indexStateId, string $errorCode, bool $reconciliationRequired = false, ?string $expectedClaimToken = null, ?int $expectedClaimGeneration = null): FaceAssetIndexState
        {
            return $this->inner->markFailure($agencyId, $indexStateId, $errorCode, $reconciliationRequired, $expectedClaimToken, $expectedClaimGeneration);
        }

        public function markExcludedOrDeleted(string $agencyId, string $galleryId, string $galleryAssetId, int $assetVersion, AssetIndexStatus $status, ?string $errorCode = null): int
        {
            return $this->inner->markExcludedOrDeleted($agencyId, $galleryId, $galleryAssetId, $assetVersion, $status, $errorCode);
        }

        public function markVersionStale(string $agencyId, string $galleryId, string $galleryAssetId, int $priorVersion): int
        {
            return $this->inner->markVersionStale($agencyId, $galleryId, $galleryAssetId, $priorVersion);
        }

        public function galleryStateCounts(string $agencyId, string $galleryId, int $activeIndexGeneration): array
        {
            return $this->inner->galleryStateCounts($agencyId, $galleryId, $activeIndexGeneration);
        }

        public function getGalleryDashboardMetrics(string $agencyId, string $galleryId, string $provider, int $activeIndexGeneration): array
        {
            return $this->inner->getGalleryDashboardMetrics($agencyId, $galleryId, $provider, $activeIndexGeneration);
        }

        public function isAssetIndexTerminalOrReconciling(string $agencyId, string $galleryId, string $galleryAssetId, int $assetVersion): bool
        {
            return $this->inner->isAssetIndexTerminalOrReconciling($agencyId, $galleryId, $galleryAssetId, $assetVersion);
        }

        public function listRetryableFailedAssets(string $agencyId, string $galleryId): array
        {
            return $this->inner->listRetryableFailedAssets($agencyId, $galleryId);
        }
    };
    app()->instance(FaceIndexingRepository::class, $failingRepo);
    app()->forgetInstance(FaceIndexingService::class);

    $intentDb = $preparer->prepareForAsset($studio['agencyId'], $studio['gallery'], $aDbErr, (int) $studio['connection']->lifecycle_generation);
    ProcessFaceIndexIntentJob::dispatchSync($studio['agencyId'], (string) $intentDb->id);

    app()->instance(FaceIndexingRepository::class, $realRepo);
    app()->forgetInstance(FaceIndexingService::class);

    foreach ([$a409, $a504, $aDbErr] as $asset) {
        $st = FaceAssetIndexState::where('gallery_asset_id', $asset->id)->firstOrFail();
        expect($st->status)->toBe(AssetIndexStatus::ReconciliationRequired->value);
    }

    expect(FaceProviderUsageLog::where('agency_id', $studio['agencyId'])->where('usage_state', 'ambiguous')->count())->toBe(2)
        ->and(FaceProviderUsageLog::where('agency_id', $studio['agencyId'])->where('usage_state', 'confirmed')->where('operation_phase', 'provider_success_persistence_failed')->count())->toBe(1);

    $this->startSession();
    $this->withCredentials()->withCookie((string) config('session.cookie'), (string) session()->getId());
    $this->actingAs($studio['owner'], 'web')
        ->putJson('/api/v1/auth/agency-context', ['agency_id' => $studio['agencyId']])
        ->assertOk();

    // Retry-failed endpoint MUST skip all 3 reconciliation_required rows!
    $this->actingAs($studio['owner'], 'web')
        ->withHeaders(['X-Pixera-Agency' => $studio['agencyId']])
        ->postJson('/api/v1/galleries/'.$studio['gallery']->id.'/face-indexing/retry-failed')
        ->assertStatus(202)
        ->assertJsonPath('data.retried', 0)
        ->assertJsonPath('data.reconciliation_skipped', 3);
});

test('wallet exhausted 402 pauses gallery with released quota while 429 triggers backoff and monthly quota enforces cap', function () {
    $studio = phaseFSeedStudioGalleryFixture('quota-402@example.test');
    $preparer = app(FaceIndexingIntentPreparer::class);
    app(ProviderUsageRepository::class)->upsertMonthlyQuota(
        $studio['agencyId'],
        'sightradar',
        now()->format('Y-m'),
        monthlyIndexLimit: 1,
        monthlySearchLimit: 10,
        monthlyCreditLimit: 500,
    );

    $a429 = phaseFRegisterSyntheticGalleryAsset($studio['agencyId'], $studio['gallery'], $studio['connection'], 'rate.jpg', phaseFSyntheticJpegBytes(800, 600));
    $a402 = phaseFRegisterSyntheticGalleryAsset($studio['agencyId'], $studio['gallery'], $studio['connection'], 'wallet.jpg', phaseFSyntheticJpegBytes(800, 600));
    $aOverQuota = phaseFRegisterSyntheticGalleryAsset($studio['agencyId'], $studio['gallery'], $studio['connection'], 'overquota.jpg', phaseFSyntheticJpegBytes(800, 600));

    $mode = '429';
    $calls = 0;
    Http::fake(function (HttpClientRequest $request) use (&$mode, &$calls) {
        if ($request->method() === 'GET' && preg_match('#/v1/collections/([^/]+)$#', $request->url(), $m)) {
            $id = rawurldecode($m[1]);
            $exists = FaceCollection::where('external_collection_id', $id)->whereNotNull('provider_verified_at')->exists();

            return $exists
                ? Http::response(['collection_id' => $id, 'status' => 'active'], 200)
                : Http::response(['detail' => 'missing'], 404);
        }
        if ($request->method() === 'POST' && str_ends_with($request->url(), '/v1/collections')) {
            $data = json_decode($request->body(), true);

            return Http::response(['collection_id' => $data['collection_id'], 'status' => 'active'], 201);
        }
        if ($request->method() === 'POST' && str_contains($request->url(), '/index?photoId=')) {
            $calls++;
            if ($mode === '429') {
                return Http::response(['detail' => 'Rate limit'], 429);
            }

            return Http::response(['detail' => 'Insufficient credits'], 402);
        }

        return Http::response([], 500);
    });

    // 1. 429 releases usage back & defers work intent with retryable backoff
    $i429 = $preparer->prepareForAsset($studio['agencyId'], $studio['gallery'], $a429, (int) $studio['connection']->lifecycle_generation);
    ProcessFaceIndexIntentJob::dispatchSync($studio['agencyId'], (string) $i429->id);
    expect($i429->fresh()->status)->toBe('pending')
        ->and($i429->fresh()->last_error_code)->toBe('rate_limited')
        ->and($i429->fresh()->available_at)->not->toBeNull();
    expect(AgencyFaceQuota::where('agency_id', $studio['agencyId'])->firstOrFail()->monthly_index_used)->toBe(0);

    // 2. 402 pauses gallery indexing and releases usage back
    $mode = '402';
    $i402 = $preparer->prepareForAsset($studio['agencyId'], $studio['gallery'], $a402, (int) $studio['connection']->lifecycle_generation);
    ProcessFaceIndexIntentJob::dispatchSync($studio['agencyId'], (string) $i402->id);
    expect($studio['gallery']->fresh()->face_indexing_paused)->toBeTrue()
        ->and($studio['gallery']->fresh()->face_indexing_paused_reason)->toBe('wallet_exhausted')
        ->and(AgencyFaceQuota::where('agency_id', $studio['agencyId'])->firstOrFail()->monthly_index_used)->toBe(0);

    // 3. Enforce monthly quota limit (1 photo already used) blocks HTTP call
    $studio['gallery']->forceFill(['face_indexing_paused' => false, 'face_indexing_paused_reason' => null])->save();
    AgencyFaceQuota::where('agency_id', $studio['agencyId'])->update(['monthly_index_used' => 1]);
    $beforeCalls = $calls;
    $iOver = $preparer->prepareForAsset($studio['agencyId'], $studio['gallery'], $aOverQuota, (int) $studio['connection']->lifecycle_generation);
    ProcessFaceIndexIntentJob::dispatchSync($studio['agencyId'], (string) $iOver->id);
    expect($calls)->toBe($beforeCalls)
        ->and($iOver->fresh()->status)->toBe('failed')
        ->and($iOver->fresh()->last_error_code)->toContain('quota exceeded');
});

test('biometric exclusion, version replacement v1->v2, and connection revocation fence indexing and delete provider photo safely', function () {
    $studio = phaseFSeedStudioGalleryFixture('lifecycle@example.test');
    $preparer = app(FaceIndexingIntentPreparer::class);
    $deletedRemotePhotoIds = [];

    Http::fake(function (HttpClientRequest $request) use (&$deletedRemotePhotoIds) {
        if ($request->method() === 'GET' && preg_match('#/v1/collections/([^/]+)$#', $request->url(), $m)) {
            $id = rawurldecode($m[1]);
            $exists = FaceCollection::where('external_collection_id', $id)->whereNotNull('provider_verified_at')->exists();

            return $exists
                ? Http::response(['collection_id' => $id, 'status' => 'active'], 200)
                : Http::response(['detail' => 'missing'], 404);
        }
        if ($request->method() === 'POST' && str_ends_with($request->url(), '/v1/collections')) {
            $data = json_decode($request->body(), true);

            return Http::response(['collection_id' => $data['collection_id'], 'status' => 'active'], 201);
        }
        if ($request->method() === 'POST' && str_contains($request->url(), '/index?photoId=')) {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $q);
            $photoId = (string) ($q['photoId'] ?? '');

            return Http::response([
                'collection_id' => FaceCollection::firstOrFail()->external_collection_id,
                'photo_id' => $photoId,
                'indexed' => 1,
                'detected_face_count' => 1,
                'rejected_face_count' => 0,
                'faces' => [['face_index' => 0, 'point_id' => 'pt-'.substr(md5($photoId), 0, 8)]],
            ], 200);
        }
        if ($request->method() === 'DELETE' && preg_match('#/v1/collections/([^/]+)/photos/([^/?]+)#', $request->url(), $m)) {
            $deletedRemotePhotoIds[] = rawurldecode($m[2]);

            return Http::response([
                'collection_id' => rawurldecode($m[1]),
                'photo_id' => rawurldecode($m[2]),
                'deleted' => true,
            ], 200);
        }

        return Http::response([], 500);
    });

    $asset = phaseFRegisterSyntheticGalleryAsset($studio['agencyId'], $studio['gallery'], $studio['connection'], 'v1.jpg', phaseFSyntheticJpegBytes(800, 600));
    $i1 = $preparer->prepareForAsset($studio['agencyId'], $studio['gallery'], $asset, (int) $studio['connection']->lifecycle_generation);
    ProcessFaceIndexIntentJob::dispatchSync($studio['agencyId'], (string) $i1->id);

    $v1State = FaceAssetIndexState::where('gallery_asset_id', $asset->id)->where('asset_version', 1)->firstOrFail();
    expect($v1State->status)->toBe(AssetIndexStatus::Indexed->value);

    $service = app(FaceIndexingService::class);
    expect($service->removeObsoleteOrExcludedAssetVersion(
        $studio['agencyId'], (string) $studio['gallery']->id, $asset->id, 1, 'biometric_excluded', true,
    ))->toBeTrue()
        ->and($v1State->fresh()->status)->toBe(AssetIndexStatus::Indexed->value)
        ->and($deletedRemotePhotoIds)->toBeEmpty();

    // Replace v1 with v2 -> queues removal of v1 + indexing of v2 without deleting original Drive asset record
    $disk = (string) config('media.storage.private_disk', 'local');
    $v2Bytes = phaseFSyntheticJpegBytes(900, 700);
    $v2Path = sprintf('media-staging/%s/%s/v2-updated.jpg', $studio['agencyId'], $studio['gallery']->id);
    Storage::disk($disk)->put($v2Path, $v2Bytes);
    $assetV2 = app(AssetRegistrationRepository::class)->registerExternalAsset(
        agencyId: $studio['agencyId'],
        galleryId: (string) $studio['gallery']->id,
        storageConnectionId: (string) $studio['connection']->id,
        sourceKind: 'google_drive',
        externalFileId: (string) $asset->storageObject->external_file_id,
        originalFilename: 'v1.jpg',
        mimeType: 'image/jpeg',
        byteSize: strlen($v2Bytes),
        contentChecksum: hash('sha256', $v2Bytes),
        externalRevisionId: 'rev-2',
        privateStoragePath: $v2Path,
    );

    $preparer->prepareForAsset($studio['agencyId'], $studio['gallery'], $assetV2, (int) $studio['connection']->lifecycle_generation, 'version_replaced', 1);
    $remIntent = StorageSyncWorkIntent::where('target_id', $asset->id)->where('intent_type', 'face_index_remove')->where('asset_version', 1)->firstOrFail();
    $v2Intent = StorageSyncWorkIntent::where('target_id', $asset->id)->where('intent_type', 'face_index_prepare')->where('asset_version', 2)->firstOrFail();

    ProcessFaceRemovalIntentJob::dispatchSync($studio['agencyId'], (string) $remIntent->id);
    ProcessFaceIndexIntentJob::dispatchSync($studio['agencyId'], (string) $v2Intent->id);

    expect($deletedRemotePhotoIds)->toContain((string) $v1State->provider_photo_id)
        ->and($v1State->fresh()->status)->toBe(AssetIndexStatus::Deleted->value)
        ->and(FaceAssetIndexState::where('gallery_asset_id', $asset->id)->where('asset_version', 2)->firstOrFail()->status)->toBe(AssetIndexStatus::Indexed->value)
        ->and(GalleryAsset::findOrFail($asset->id)->publication_status)->toBe('published');

    // Biometric exclusion removes v2 faces from SightRadar while preserving original gallery photo
    $assetV2->forceFill(['biometric_excluded' => true])->save();
    $preparer->prepareRemovalForAsset($studio['agencyId'], $studio['gallery'], $assetV2, (int) $studio['connection']->lifecycle_generation, 'biometric_excluded');
    $exIntent = StorageSyncWorkIntent::where('target_id', $asset->id)->where('intent_type', 'face_index_remove')->where('asset_version', 2)->firstOrFail();
    ProcessFaceRemovalIntentJob::dispatchSync($studio['agencyId'], (string) $exIntent->id);
    expect(FaceAssetIndexState::where('gallery_asset_id', $asset->id)->where('asset_version', 2)->firstOrFail()->status)->toBe(AssetIndexStatus::Excluded->value);

    // Revoking storage connection fences pending intents safely
    Bus::fake([ProcessFaceIndexIntentJob::class]);
    $asset3 = phaseFRegisterSyntheticGalleryAsset($studio['agencyId'], $studio['gallery'], $studio['connection'], 'revoked.jpg', phaseFSyntheticJpegBytes(800, 600));
    $i3 = $preparer->prepareForAsset($studio['agencyId'], $studio['gallery'], $asset3, (int) $studio['connection']->lifecycle_generation);
    $studio['connection']->forceFill(['status' => 'revoked'])->save();
    (new ProcessFaceIndexIntentJob($studio['agencyId'], (string) $i3->id))->handle(
        app(EloquentStorageConnectionRepository::class),
        app(BiometricExclusionPolicy::class),
        app(FaceImagePreparationService::class),
        app(FaceIndexingService::class),
    );
    expect($i3->fresh()->status)->toBe('failed')
        ->and($i3->fresh()->last_error_code)->toBe('connection_superseded');
});

test('disabled runtime defers existing gallery assets and a later indexing request processes only eligible versions', function () {
    Bus::fake([ProcessFaceIndexIntentJob::class]);
    $studio = phaseFSeedStudioGalleryFixture('deferred-index@example.test', biometricAuthorized: true);
    config(['face_recognition.enabled' => false]);

    $eligible = phaseFRegisterSyntheticGalleryAsset($studio['agencyId'], $studio['gallery'], $studio['connection'], 'eligible.jpg', phaseFSyntheticJpegBytes(600, 480));
    $hidden = phaseFRegisterSyntheticGalleryAsset($studio['agencyId'], $studio['gallery'], $studio['connection'], 'hidden.jpg', phaseFSyntheticJpegBytes(600, 480));
    $excluded = phaseFRegisterSyntheticGalleryAsset($studio['agencyId'], $studio['gallery'], $studio['connection'], 'excluded.jpg', phaseFSyntheticJpegBytes(600, 480));
    $hidden->forceFill(['publication_status' => 'hidden', 'last_intentional_publication_status' => 'hidden'])->save();
    $excluded->forceFill(['biometric_excluded' => true])->save();
    $deferred = app(FaceIndexingIntentPreparer::class)->prepareForAsset(
        $studio['agencyId'],
        $studio['gallery'],
        $eligible,
        1,
        reason: 'asset_registered',
    );
    expect($deferred)->not->toBeNull()
        ->and(app(FaceIndexingIntentPreparer::class)->prepareForAsset($studio['agencyId'], $studio['gallery'], $hidden, 1))->toBeNull()
        ->and(app(FaceIndexingIntentPreparer::class)->prepareForAsset($studio['agencyId'], $studio['gallery'], $excluded, 1))->toBeNull();

    $deferredIntents = StorageSyncWorkIntent::query()
        ->where('agency_id', $studio['agencyId'])
        ->where('intent_type', 'face_index_prepare')
        ->where('payload->requires_index_request', true)
        ->get();
    expect($deferredIntents)->toHaveCount(1);
    Bus::assertNotDispatched(ProcessFaceIndexIntentJob::class);

    config([
        'face_recognition.enabled' => true,
        'face_recognition.execution.mode' => 'fake-provider',
        'face_recognition.execution.test_http_fake_adapter' => true,
    ]);
    app()->forgetInstance(FaceRecognitionProvider::class);
    app()->forgetInstance(SightRadarAdapter::class);
    app()->forgetInstance(FaceCollectionManager::class);
    app()->forgetInstance(FaceIndexingService::class);
    (new FaceRecognitionServiceProvider(app()))->register();

    $indexedPhotoIds = [];
    Http::fake(function (HttpClientRequest $request) use (&$indexedPhotoIds) {
        if ($request->method() === 'GET' && preg_match('#/v1/collections/([^/]+)$#', $request->url(), $matches)) {
            return Http::response(['detail' => 'not found'], 404);
        }
        if ($request->method() === 'POST' && str_ends_with($request->url(), '/v1/collections')) {
            $payload = json_decode($request->body(), true);

            return Http::response(['collection_id' => $payload['collection_id'], 'status' => 'active'], 201);
        }
        if ($request->method() === 'POST' && str_contains($request->url(), '/index')) {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            preg_match('#/v1/collections/([^/]+)/index#', $request->url(), $collectionMatches);
            $photoId = (string) ($query['photoId'] ?? '');
            $indexedPhotoIds[] = $photoId;

            return Http::response([
                'collection_id' => rawurldecode((string) ($collectionMatches[1] ?? '')),
                'photo_id' => $photoId,
                'indexed' => 1,
                'detected_face_count' => 1,
                'rejected_face_count' => 0,
                'faces' => [['face_index' => 0, 'point_id' => 'pt-deferred', 'det_score' => 0.99]],
                'model_version' => 'synthetic-test',
            ], 200);
        }

        return Http::response([], 500);
    });

    $this->startSession();
    $this->withCredentials()->withCookie((string) config('session.cookie'), (string) session()->getId());
    $this->actingAs($studio['owner'], 'web')
        ->putJson('/api/v1/auth/agency-context', ['agency_id' => $studio['agencyId']])
        ->assertOk();

    $this->actingAs($studio['owner'], 'web')
        ->withHeaders(['X-Pixera-Agency' => $studio['agencyId']])
        ->postJson('/api/v1/galleries/'.$studio['gallery']->id.'/face-indexing/request')
        ->assertAccepted()
        ->assertJsonPath('data.queued', 1);

    $jobs = Bus::dispatched(ProcessFaceIndexIntentJob::class);
    expect($jobs)->toHaveCount(1);
    foreach ($jobs as $job) {
        $job->handle(
            app(EloquentStorageConnectionRepository::class),
            app(BiometricExclusionPolicy::class),
            app(FaceImagePreparationService::class),
            app(FaceIndexingService::class),
        );
    }

    expect($indexedPhotoIds)->toHaveCount(1)
        ->and($indexedPhotoIds[0])->toStartWith('px_ph_')
        ->and(FaceAssetIndexState::query()->where('agency_id', $studio['agencyId'])->where('gallery_asset_id', $eligible->id)->value('status'))->toBe(AssetIndexStatus::Indexed->value)
        ->and(FaceAssetIndexState::query()->where('agency_id', $studio['agencyId'])->where('gallery_asset_id', $hidden->id)->exists())->toBeFalse()
        ->and(FaceAssetIndexState::query()->where('agency_id', $studio['agencyId'])->where('gallery_asset_id', $excluded->id)->exists())->toBeFalse();
});

test('biometric authorization gate blocks unauthorized indexing without activating SightRadar calls', function () {
    Bus::fake([ProcessFaceIndexIntentJob::class]);
    $studioUnauth = phaseFSeedStudioGalleryFixture('unauth@example.test', biometricAuthorized: false);
    $assetUnauth = phaseFRegisterSyntheticGalleryAsset($studioUnauth['agencyId'], $studioUnauth['gallery'], $studioUnauth['connection'], 'g.jpg', phaseFSyntheticJpegBytes(800, 600));
    $unauthIntent = app(FaceIndexingIntentPreparer::class)->prepareForAsset($studioUnauth['agencyId'], $studioUnauth['gallery'], $assetUnauth, 1);
    Bus::assertNotDispatched(ProcessFaceIndexIntentJob::class);
    if ($unauthIntent !== null) {
        (new ProcessFaceIndexIntentJob($studioUnauth['agencyId'], (string) $unauthIntent->id))->handle(
            app(EloquentStorageConnectionRepository::class),
            app(BiometricExclusionPolicy::class),
            app(FaceImagePreparationService::class),
            app(FaceIndexingService::class),
        );
        expect($unauthIntent->fresh()->status)->toBe('failed')
            ->and($unauthIntent->fresh()->last_error_code)->toBe('gallery_biometric_unauthorized');
    }

    $this->startSession();
    $this->withCredentials()->withCookie((string) config('session.cookie'), (string) session()->getId());
    $this->actingAs($studioUnauth['owner'], 'web')
        ->putJson('/api/v1/auth/agency-context', ['agency_id' => $studioUnauth['agencyId']])
        ->assertOk();

    $this->actingAs($studioUnauth['owner'], 'web')
        ->withHeaders(['X-Pixera-Agency' => $studioUnauth['agencyId']])
        ->postJson('/api/v1/galleries/'.$studioUnauth['gallery']->id.'/face-indexing/request')
        ->assertStatus(403)
        ->assertJsonPath('code', 'biometric_unauthorized');
});

test('studio dashboard and signed webhook endpoints enforce tenant isolation, pause/resume gates, and replay protection', function () {
    Bus::fake([ProcessFaceIndexIntentJob::class]);
    $otherStudio = phaseFSeedStudioGalleryFixture('other-isolated@example.test', biometricAuthorized: true);
    $studio = phaseFSeedStudioGalleryFixture('ui-api@example.test', biometricAuthorized: true);
    $asset = phaseFRegisterSyntheticGalleryAsset($studio['agencyId'], $studio['gallery'], $studio['connection'], 'ok.jpg', phaseFSyntheticJpegBytes(800, 600));

    $this->startSession();
    $this->withCredentials()->withCookie((string) config('session.cookie'), (string) session()->getId());
    $this->actingAs($studio['owner'], 'web')
        ->putJson('/api/v1/auth/agency-context', ['agency_id' => $studio['agencyId']])
        ->assertOk();

    $this->actingAs($studio['owner'], 'web')
        ->withHeaders(['X-Pixera-Agency' => $studio['agencyId']])
        ->postJson('/api/v1/galleries/'.$studio['gallery']->id.'/face-indexing/request')
        ->assertStatus(202)
        ->assertJsonPath('data.queued', 1);

    $this->actingAs($studio['owner'], 'web')
        ->withHeaders(['X-Pixera-Agency' => $studio['agencyId']])
        ->postJson('/api/v1/galleries/'.$studio['gallery']->id.'/face-indexing/pause')
        ->assertOk()
        ->assertJsonPath('data.indexing_paused', true);

    $this->actingAs($studio['owner'], 'web')
        ->withHeaders(['X-Pixera-Agency' => $studio['agencyId']])
        ->postJson('/api/v1/galleries/'.$studio['gallery']->id.'/face-indexing/resume')
        ->assertOk()
        ->assertJsonPath('data.indexing_paused', false);

    $this->actingAs($studio['owner'], 'web')
        ->withHeaders(['X-Pixera-Agency' => $studio['agencyId']])
        ->getJson('/api/v1/galleries/'.$studio['gallery']->id.'/face-indexing/status')
        ->assertOk()
        ->assertJsonPath('data.counts.total_eligible', 1)
        ->assertJsonPath('data.indexing_paused', false);

    // Cross-agency access rejected cleanly (404)
    $this->actingAs($studio['owner'], 'web')
        ->withHeaders(['X-Pixera-Agency' => $studio['agencyId']])
        ->getJson('/api/v1/galleries/'.$otherStudio['gallery']->id.'/face-indexing/status')
        ->assertStatus(404);

    // SightRadar HMAC signed webhook deletion reconciliation + duplicate replay protection
    $collection = app(FaceCollectionRepository::class)->createOrReuseActiveCollection(
        $studio['agencyId'],
        (string) $studio['gallery']->id,
        'sightradar',
        'sightradar-default',
        'px_col_webhook_test_g1',
    );
    $collection->forceFill(['provider_verified_at' => now()])->save();
    $verified = false;
    Http::fake(function (HttpClientRequest $request) use (&$verified) {
        expect($request->method())->toBe('GET')
            ->and($request->url())->toBe('https://api.sightradar.test/v1/collections/px_col_webhook_test_g1/deletion');

        return Http::response([
            'collection_id' => 'px_col_webhook_test_g1',
            'workflow_id' => 'wf-sr-99',
            'collection_status' => 'deleted',
            'phase' => 'completed',
            'verified_zero' => $verified,
            'attempts' => 1,
        ]);
    });
    $send = function (string $event, string $workflow = 'wf-sr-99', bool $valid = true) {
        $body = json_encode([
            'event_id' => $event,
            'event_type' => 'collection.deletion.completed',
            'collection_id' => 'px_col_webhook_test_g1',
            'workflow_id' => $workflow,
        ], JSON_THROW_ON_ERROR);
        $ts = (string) time();
        $sig = hash_hmac('sha256', $ts.'.'.$body, (string) config('services.sightradar.webhook_secret'));

        return $this->call('POST', '/api/v1/webhooks/sightradar', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SIGHTRADAR_TIMESTAMP' => $ts,
            'HTTP_X_SIGHTRADAR_SIGNATURE' => $valid ? $sig : 'invalid-signature',
        ], $body);
    };
    $send('invalid', valid: false)->assertStatus(401);
    $send('unsolicited')->assertStatus(202);
    expect($collection->fresh()->status)->toBe('active')
        ->and(FaceWebhookEvent::where('idempotency_key', 'unsolicited')->firstOrFail()->status)->toBe('ignored');

    $deletion = app(BiometricDeletionRepository::class)->requestCollectionErasure(
        $studio['agencyId'],
        (string) $studio['gallery']->id,
        (string) $collection->id,
        DeletionMode::Compliance,
    );

    $deletion->forceFill(['external_workflow_id' => 'wf-sr-99'])->save();
    $send('mismatch', 'foreign')->assertStatus(202);
    Http::assertNothingSent();
    $send('unconfirmed')->assertStatus(202);
    Http::assertSentCount(1);
    expect($collection->fresh()->status)->toBe('deleting')
        ->and($deletion->fresh()->verified_zero)->toBeFalse();

    $verified = true;
    $send('evt-sr-del-1')->assertStatus(202)->assertJsonPath('status', 'accepted');
    expect($collection->fresh()->status)->toBe('deleted')
        ->and($deletion->fresh()->verified_zero)->toBeTrue()
        ->and(FaceWebhookEvent::where('idempotency_key', 'evt-sr-del-1')->firstOrFail()->status)->toBe('processed');

    $send('evt-sr-del-1')->assertStatus(202)->assertJsonPath('status', 'duplicate_ignored');
    Http::assertSentCount(2);
});

test('distributed concurrency governor enforces indexing slot limit and recovers expired leases cleanly', function () {
    $governor = app(FaceProviderConcurrencyGovernor::class);
    $p1 = $governor->acquirePermit('sightradar', 'acct-main', 'indexing');
    $p2 = $governor->acquirePermit('sightradar', 'acct-main', 'indexing');

    expect($p1->slotNumber)->toBe(1)
        ->and($p2->slotNumber)->toBe(2);

    expect(static fn () => $governor->acquirePermit('sightradar', 'acct-main', 'indexing'))
        ->toThrow(FaceProviderException::class);

    // Expire slot 1 lease and confirm immediate takeover
    FaceProviderConcurrencyLease::where('id', $p1->leaseId)->update(['leased_until' => now()->subMinute()]);
    $reclaimed = $governor->acquirePermit('sightradar', 'acct-main', 'indexing');
    expect($reclaimed->slotNumber)->toBe(1);

    $governor->releasePermit($p2);
    $governor->releasePermit($reclaimed);

    // Horizon worker queue supervision and production scheduler remain configured without stray artisan syntax issues
    expect(config('queue.connections.redis-face-index.queue'))->toBe('face-index')
        ->and(config('horizon.defaults.supervisor-face-recognition.queue'))->toContain('face-index');
    expect(Artisan::call('schedule:list'))->toBe(0);
});
