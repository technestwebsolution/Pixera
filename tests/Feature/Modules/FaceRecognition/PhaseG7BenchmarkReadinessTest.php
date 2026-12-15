<?php

declare(strict_types=1);

use App\Modules\FaceRecognition\Contracts\BiometricExclusionPolicy;
use App\Modules\FaceRecognition\Contracts\ConsentLifecycle;
use App\Modules\FaceRecognition\Contracts\FaceCollectionRepository;
use App\Modules\FaceRecognition\Contracts\FaceIndexingRepository;
use App\Modules\FaceRecognition\Contracts\FaceRecognitionProvider;
use App\Modules\FaceRecognition\Contracts\FaceSearchSessionRepository;
use App\Modules\FaceRecognition\Contracts\ProviderUsageRepository;
use App\Modules\FaceRecognition\DTOs\FaceMatchCandidate;
use App\Modules\FaceRecognition\DTOs\ProviderCollectionRef;
use App\Modules\FaceRecognition\DTOs\ProviderPhotoInput;
use App\Modules\FaceRecognition\Enums\AssetIndexStatus;
use App\Modules\FaceRecognition\Enums\FaceSearchReason;
use App\Modules\FaceRecognition\Enums\FaceSearchStatus;
use App\Modules\FaceRecognition\Exceptions\BiometricAuthorizationException;
use App\Modules\FaceRecognition\Models\FaceAssetIndexState;
use App\Modules\FaceRecognition\Models\FaceSearchSession;
use App\Modules\FaceRecognition\Providers\FaceRecognitionServiceProvider;
use App\Modules\FaceRecognition\Services\BoundedSandboxGuard;
use App\Modules\FaceRecognition\Services\FaceCollectionManager;
use App\Modules\FaceRecognition\Services\FaceIndexingService;
use App\Modules\FaceRecognition\Services\FaceProviderConcurrencyGovernor;
use App\Modules\FaceRecognition\Services\GalleryFaceSearchService;
use App\Modules\FaceRecognition\Services\Providers\SightRadarAdapter;
use App\Modules\FaceRecognition\Services\SelfiePreparationService;
use App\Modules\IdentityAndOrganizations\Models\Agency;
use App\Modules\MediaAndGalleries\Contracts\AssetRegistrationRepository;
use App\Modules\MediaAndGalleries\Contracts\GalleryAccess;
use App\Modules\MediaAndGalleries\Contracts\StorageConnectionRepository;
use App\Modules\MediaAndGalleries\Enums\GalleryAccessMode;
use App\Modules\MediaAndGalleries\Models\Gallery;
use App\Modules\MediaAndGalleries\Models\GalleryAsset;
use App\Modules\MediaAndGalleries\Models\GallerySubject;
use App\Modules\MediaAndGalleries\Models\StorageObject;
use App\Modules\MediaAndGalleries\Models\StorageObjectVersion;
use App\Modules\MediaAndGalleries\Repositories\EloquentGalleryAccess;
use GuzzleHttp\Psr7\Request as Psr7Request;
use GuzzleHttp\TransferStats;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\UsesIsolatedIdentityDatabase;

uses(UsesIsolatedIdentityDatabase::class);

function phaseG7EnableSightRadar(): void
{
    config([
        'identity.runtime_enabled' => true,
        'identity.administration_enabled' => true,
        'media.google_drive.enabled' => true,
        'face_recognition.enabled' => true,
        'face_recognition.provider' => 'sightradar',
        'services.sightradar.base_url' => 'https://api.sightradar.test',
        'services.sightradar.api_key' => 'synthetic-g7-credential',
    ]);

    app()->forgetInstance(FaceRecognitionProvider::class);
    app()->forgetInstance(SightRadarAdapter::class);
    app()->forgetInstance(FaceCollectionManager::class);
    app()->forgetInstance(FaceIndexingService::class);
    app()->forgetInstance(GalleryFaceSearchService::class);
    app()->forgetInstance(SelfiePreparationService::class);
    (new FaceRecognitionServiceProvider(app()))->register();
    Route::middleware(['api', 'web'])->prefix('api/v1')->group(app_path('Modules/FaceRecognition/Routes/api.php'));
}

function phaseG7JpegBytes(int $width = 240, int $height = 240): string
{
    $img = imagecreatetruecolor($width, $height);
    $bg = imagecolorallocate($img, 215, 215, 215);
    imagefill($img, 0, 0, $bg);
    $fg = imagecolorallocate($img, 32, 32, 32);
    imagefilledellipse($img, (int) ($width / 2), (int) ($height / 2), (int) ($width / 2), (int) ($height / 2), $fg);

    ob_start();
    imagejpeg($img, null, 90);
    $raw = (string) ob_get_clean();
    unset($img);

    return $raw;
}

test('SightRadarAdapter indexPhoto exposes HTTP telemetry and recordTransferStats distinguishes cumulative, phase, and upload completion times', function (): void {
    phaseG7EnableSightRadar();
    Storage::fake('local');

    $photoPath = Storage::disk('local')->path('private/g7-index-probe.jpg');
    @mkdir(dirname($photoPath), 0777, true);
    $photoBytes = phaseG7JpegBytes(400, 400);
    file_put_contents($photoPath, $photoBytes);

    $input = new ProviderPhotoInput(
        agencyId: 'ag-g7',
        galleryId: 'gal-g7',
        assetId: 'asset-g7-1',
        assetVersion: 1,
        externalCollectionId: 'col-g7-idx',
        indexGeneration: 1,
        localFilePath: $photoPath,
        mimeType: 'image/jpeg',
        byteSize: strlen($photoBytes),
    );

    Http::preventStrayRequests();
    Http::fake([
        'https://api.sightradar.test/v1/collections/col-g7-idx/index*' => Http::response([
            'collection_id' => 'col-g7-idx',
            'photo_id' => $input->providerPhotoId,
            'detected_face_count' => 1,
            'indexed' => 1,
            'rejected_face_count' => 0,
            'faces' => [
                ['face_index' => 0, 'point_id' => 'pt-g7-1', 'det_score' => 0.99],
            ],
            'model_version' => 'sr-v2',
            'credits_remaining' => 1497579,
        ], 200, ['X-Request-Id' => 'sr-idx-req-007']),
    ]);

    $ref = new ProviderCollectionRef(
        provider: 'sightradar',
        externalCollectionId: 'col-g7-idx',
        status: 'active',
        agencyId: 'ag-g7',
        galleryId: 'gal-g7',
    );

    /** @var SightRadarAdapter $adapter */
    $adapter = app(FaceRecognitionProvider::class);
    $result = $adapter->indexPhoto($ref, $input, 'idem-g7-idx-1');

    expect($result->httpTelemetry)->toBeArray()
        ->and($result->httpTelemetry['http_status'] ?? null)->toBe(200)
        ->and($result->httpTelemetry['provider_request_id'] ?? null)->toBe('sr-idx-req-007')
        ->and($result->httpTelemetry['json_parse_ms'] ?? null)->toBeFloat()
        ->and(json_encode($result->httpTelemetry))->not->toContain('synthetic-g7-credential')
        ->not->toContain($photoPath);

    // Verify cumulative curl milestones vs non-overlapping phases and separate upload completion time via posttransfer_time_us.
    $recordMethod = new ReflectionMethod(SightRadarAdapter::class, 'recordTransferStats');
    $telemetryProp = new ReflectionProperty(SightRadarAdapter::class, 'lastHttpTelemetry');

    $statsWithPostTransfer = new TransferStats(
        new Psr7Request('POST', 'https://api.sightradar.test/v1/collections/col-g7-idx/photos'),
        null,
        2.150,
        null,
        [
            'namelookup_time_us' => 10_000,
            'connect_time_us' => 170_000,
            'appconnect_time_us' => 520_000,
            'pretransfer_time_us' => 522_000,
            'posttransfer_time_us' => 842_000,
            'starttransfer_time_us' => 2_122_000,
            'total_time_us' => 2_150_000,
            'size_upload' => 260000,
            'request_size' => 512,
            'size_download' => 640,
            'header_size' => 210,
            'http_code' => 200,
            'http_version' => '3',
        ],
    );
    $recordMethod->invoke($adapter, $statsWithPostTransfer);
    /** @var array<string, mixed> $coldStats */
    $coldStats = $telemetryProp->getValue($adapter);

    expect($coldStats['upload_completion_supported'])->toBeTrue()
        ->and($coldStats['connection_reused'])->toBeFalse()
        ->and($coldStats['cumulative_ms'])->toBe([
            'namelookup_ms' => 10.0,
            'connect_ms' => 170.0,
            'appconnect_ms' => 520.0,
            'pretransfer_ms' => 522.0,
            'posttransfer_ms' => 842.0,
            'starttransfer_ms' => 2122.0,
            'total_ms' => 2150.0,
        ])
        ->and($coldStats['phases_ms'])->toBe([
            'dns_ms' => 10.0,
            'tcp_ms' => 160.0,
            'tls_ms' => 350.0,
            'request_prep_ms' => 2.0,
            'upload_ms' => 320.0,
            'post_upload_wait_ms' => 1280.0,
            'ttfb_after_pretransfer_ms' => 1600.0,
            'response_transfer_ms' => 28.0,
            'transfer_total_ms' => 2150.0,
        ]);

    // Real libcurl omits num_connects; connect_time_us=0 & appconnect_time_us=0 identifies a reused connection cleanly.
    $warmStats = new TransferStats(
        new Psr7Request('POST', 'https://api.sightradar.test/v1/collections/col-g7-idx/photos'),
        null,
        0.910,
        null,
        [
            'namelookup_time_us' => 0,
            'connect_time_us' => 0,
            'appconnect_time_us' => 0,
            'pretransfer_time_us' => 300,
            'posttransfer_time_us' => 140_300,
            'starttransfer_time_us' => 900_300,
            'total_time_us' => 910_000,
            'http_code' => 200,
            'http_version' => '3',
        ],
    );
    $recordMethod->invoke($adapter, $warmStats);
    /** @var array<string, mixed> $reused */
    $reused = $telemetryProp->getValue($adapter);
    expect($reused['connection_reused'])->toBeTrue()
        ->and($reused['phases_ms']['upload_ms'])->toBe(140.0);
});

test('guest search HTTP endpoint strips provider request IDs from guest browser payload while keeping them in restricted session records', function (): void {
    phaseG7EnableSightRadar();
    Storage::fake('local');

    $agency = Agency::query()->create(['id' => (string) Str::uuid(), 'name' => 'G7 Redact Studio', 'status' => 'active']);
    $agencyId = (string) $agency->id;
    $conn = app(StorageConnectionRepository::class)->connectActive($agencyId, 'google_drive', 'drv-g7', 'g7@example.test', 'synthetic-a', 'synthetic-r', null, ['https://www.googleapis.com/auth/drive.readonly']);
    $gallery = Gallery::query()->create([
        'agency_id' => $agencyId,
        'storage_connection_id' => $conn->id,
        'title' => 'G7 Redact Gallery',
        'slug' => 'g7-redact-'.Str::lower(Str::random(5)),
        'status' => 'published',
        'published_at' => now(),
        'access_policy' => 'link_only',
        'full_gallery_enabled' => true,
        'face_recognition_enabled' => true,
        'biometric_indexing_authorized' => true,
    ]);
    app(ProviderUsageRepository::class)->upsertMonthlyQuota($agencyId, 'sightradar', now()->format('Y-m'), 1000, 500, 200000);
    $collection = app(FaceCollectionRepository::class)->createOrReuseActiveCollection($agencyId, (string) $gallery->id, 'sightradar', 'sightradar-default', 'col-g7-redact');
    $collection->forceFill(['provider_verified_at' => now()])->save();
    $assetBytes = phaseG7JpegBytes(160, 160);
    $assetPath = 'media-staging/'.$agencyId.'/'.$gallery->id.'/redact.jpg';
    Storage::disk('local')->put($assetPath, $assetBytes);
    $asset = app(AssetRegistrationRepository::class)->registerExternalAsset(
        agencyId: $agencyId,
        galleryId: (string) $gallery->id,
        storageConnectionId: (string) $conn->id,
        sourceKind: 'google_drive',
        externalFileId: 'drv-g7-redact-asset',
        originalFilename: 'redact.jpg',
        mimeType: 'image/jpeg',
        byteSize: strlen($assetBytes),
        contentChecksum: hash('sha256', $assetBytes),
        width: 160,
        height: 160,
        privateStoragePath: $assetPath,
    );
    $assetState = app(FaceIndexingRepository::class)->upsertIndexState(
        $agencyId,
        (string) $gallery->id,
        (string) $collection->id,
        (string) $asset->id,
        1,
        'ph-g7-redact-asset',
    );
    app(FaceIndexingRepository::class)->markIndexed($agencyId, (string) $assetState->id, 1, ['pt-g7-redact'], 1, 0, 'sr-test');

    $subject = GallerySubject::query()->create(['agency_id' => $agencyId, 'gallery_id' => $gallery->id, 'subject_type' => 'guest', 'lifecycle_generation' => 1, 'status' => 'active']);
    $cap = 'synthetic-g7-cap-'.Str::random(10);
    /** @var EloquentGalleryAccess $access */
    $access = app(GalleryAccess::class);
    $access->issueGuestGrant($agencyId, (string) $gallery->id, (string) $subject->id, $cap, 'both');
    $ctx = $access->authorizeByCapabilityToken($agencyId, (string) $gallery->id, $cap, GalleryAccessMode::Personalized);
    app(ConsentLifecycle::class)->grantConsent($ctx, 'v1.0-draft');

    Http::fake([
        'https://api.sightradar.test/v1/collections/col-g7-redact/search' => Http::response([
            'collection_id' => 'col-g7-redact',
            'matches' => [],
            'reason' => 'no_match',
            'model_version' => 'sr-v2',
            'credits_remaining' => 1497486,
        ], 200, ['X-Request-Id' => 'restricted-provider-trace-999']),
    ]);

    $response = $this->withHeaders([
        'X-Pixera-Gallery-Token' => $cap,
        'X-Idempotency-Key' => 'idem-g7-redact-1',
    ])->post('/api/v1/gallery-access/'.$gallery->id.'/selfie-searches', [
        'agency_id' => $agencyId,
        'selfie' => UploadedFile::fake()->createWithContent('selfie.jpg', phaseG7JpegBytes(160, 160)),
    ])->assertOk();

    $payloadJson = json_encode($response->json());
    expect($payloadJson)->not->toContain('restricted-provider-trace-999')
        ->and($response->json('meta.timing_metrics'))->toBeNull()
        ->and($response->json('meta.model_version'))->toBeNull()
        ->and($response->json('meta.threshold_config_version'))->toBeNull();

    $sessionId = (string) $response->json('meta.search_session_id');
    $session = FaceSearchSession::query()->findOrFail($sessionId);
    expect($session->timing_metrics['provider_http']['provider_request_id'] ?? null)->toBe('restricted-provider-trace-999');
});

test('batched and single authorization match identically and collection replacement never hides newly authorized active photos', function (): void {
    phaseG7EnableSightRadar();
    Storage::fake('local');

    $agency = Agency::query()->create(['id' => (string) Str::uuid(), 'name' => 'G7 Auth Parity Studio', 'status' => 'active']);
    $agencyId = (string) $agency->id;
    $conn = app(StorageConnectionRepository::class)->connectActive($agencyId, 'google_drive', 'drv-g7-auth', 'auth@example.test', 'synthetic-a', 'synthetic-r', null, ['https://www.googleapis.com/auth/drive.readonly']);

    $gallery = Gallery::query()->create([
        'agency_id' => $agencyId,
        'storage_connection_id' => $conn->id,
        'title' => 'G7 Parity Gallery',
        'slug' => 'g7-parity-'.Str::lower(Str::random(5)),
        'status' => 'published',
        'published_at' => now(),
        'full_gallery_enabled' => true,
        'face_recognition_enabled' => true,
        'biometric_indexing_authorized' => true,
    ]);
    $galleryId = (string) $gallery->id;

    // Also seed a foreign tenant asset/collection to assert tenant isolation cleanly.
    $otherAgency = Agency::query()->create(['id' => (string) Str::uuid(), 'name' => 'Other Studio', 'status' => 'active']);
    $otherConn = app(StorageConnectionRepository::class)->connectActive((string) $otherAgency->id, 'google_drive', 'drv-other', 'other@example.test', 'synthetic-oa', 'synthetic-or', null, ['https://www.googleapis.com/auth/drive.readonly']);
    $otherGallery = Gallery::query()->create(['agency_id' => $otherAgency->id, 'storage_connection_id' => $otherConn->id, 'title' => 'Other', 'slug' => 'other-'.Str::lower(Str::random(5)), 'status' => 'published', 'published_at' => now(), 'face_recognition_enabled' => true, 'biometric_indexing_authorized' => true]);

    /** @var FaceCollectionRepository $collections */
    $collections = app(FaceCollectionRepository::class);
    $colGen1 = $collections->createOrReuseActiveCollection($agencyId, $galleryId, 'sightradar', 'sightradar-default', 'col-g7-gen1');

    /** @var AssetRegistrationRepository $assetsRepo */
    $assetsRepo = app(AssetRegistrationRepository::class);
    /** @var FaceIndexingRepository $indexingRepo */
    $indexingRepo = app(FaceIndexingRepository::class);
    /** @var BiometricExclusionPolicy $exclusionPolicy */
    $exclusionPolicy = app(BiometricExclusionPolicy::class);

    $makeAsset = function (string $name, bool $published = true) use ($assetsRepo, $agencyId, $galleryId, $conn): GalleryAsset {
        $bytes = phaseG7JpegBytes(180, 180);
        $asset = $assetsRepo->registerExternalAsset($agencyId, $galleryId, (string) $conn->id, 'google_drive', 'drv-'.$name, "{$name}.jpg", 'image/jpeg', strlen($bytes), hash('sha256', $bytes.$name));
        GalleryAsset::query()->where('id', $asset->id)->update(['publication_status' => $published ? 'published' : 'draft']);

        return $asset->fresh();
    };

    // Asset 1: Indexed in gen1, then gen1 row marked 'deleted' during replacement; Asset 1 v1 freshly indexed in gen2 (MUST remain visible!).
    $assetReplacedAllowed = $makeAsset('replaced-allowed');
    $s1Old = $indexingRepo->upsertIndexState($agencyId, $galleryId, (string) $colGen1->id, (string) $assetReplacedAllowed->id, 1, 'ph-gen1-old');
    $indexingRepo->markIndexed($agencyId, (string) $s1Old->id, 1, ['pt-1-old']);
    $indexingRepo->markExcludedOrDeleted($agencyId, $galleryId, (string) $assetReplacedAllowed->id, 1, AssetIndexStatus::Deleted);

    // Ordinary collection replacement -> colGen2 (status active, index_generation 2).
    $colGen2 = $collections->advanceGenerationAndReplace($agencyId, $galleryId, 'sightradar', 'sightradar-default', 'col-g7-gen2');
    $colGen2->forceFill(['provider_verified_at' => now()])->save();

    $s1New = $indexingRepo->upsertIndexState($agencyId, $galleryId, (string) $colGen2->id, (string) $assetReplacedAllowed->id, 1, 'ph-gen2-allowed');
    $indexingRepo->markIndexed($agencyId, (string) $s1New->id, 1, ['pt-1-new']);

    // Asset 2: Permanently excluded via status='excluded' even after replacement (MUST remain blocked!).
    $assetExcluded = $makeAsset('perm-excluded');
    $sExclOld = $indexingRepo->upsertIndexState($agencyId, $galleryId, (string) $colGen1->id, (string) $assetExcluded->id, 1, 'ph-excl-old');
    $indexingRepo->markExcludedOrDeleted($agencyId, $galleryId, (string) $assetExcluded->id, 1, AssetIndexStatus::Excluded);
    $sExclNew = $indexingRepo->upsertIndexState($agencyId, $galleryId, (string) $colGen2->id, (string) $assetExcluded->id, 1, 'ph-excl-new');
    FaceAssetIndexState::query()->where('id', $sExclNew->id)->update(['status' => 'indexed']);

    // Asset 3: Historical v1 deleted in colGen2, asset advanced to v2 and indexed in colGen2 (v2 MUST remain visible!).
    $assetVersioned = $makeAsset('versioned');
    $sv1 = $indexingRepo->upsertIndexState($agencyId, $galleryId, (string) $colGen2->id, (string) $assetVersioned->id, 1, 'ph-ver-v1');
    FaceAssetIndexState::query()->where('id', $sv1->id)->update(['status' => AssetIndexStatus::Deleted->value]);
    $v2Bytes = phaseG7JpegBytes(190, 190);
    StorageObjectVersion::query()->create([
        'agency_id' => $agencyId,
        'storage_object_id' => $assetVersioned->storage_object_id,
        'version_number' => 2,
        'mime_type' => 'image/jpeg',
        'byte_size' => strlen($v2Bytes),
        'width' => 190,
        'height' => 190,
        'content_checksum' => hash('sha256', $v2Bytes.'v2'),
    ]);
    $assetVersioned->forceFill(['current_version' => 2])->save();
    $sv2 = $indexingRepo->upsertIndexState($agencyId, $galleryId, (string) $colGen2->id, (string) $assetVersioned->id, 2, 'ph-ver-v2');
    $indexingRepo->markIndexed($agencyId, (string) $sv2->id, 1, ['pt-ver-v2']);

    // Asset 4: Revoked storage connection / inactive storage object (MUST be blocked!).
    $assetInactiveObj = $makeAsset('inactive-obj');
    $sInact = $indexingRepo->upsertIndexState($agencyId, $galleryId, (string) $colGen2->id, (string) $assetInactiveObj->id, 1, 'ph-inactive-obj');
    $indexingRepo->markIndexed($agencyId, (string) $sInact->id, 1, ['pt-inact']);
    StorageObject::query()->where('id', $assetInactiveObj->storage_object_id)->update(['status' => 'deleted']);

    // Foreign tenant asset (MUST NEVER resolve in $colGen2).
    $otherAsset = $assetsRepo->registerExternalAsset((string) $otherAgency->id, (string) $otherGallery->id, (string) $otherConn->id, 'google_drive', 'drv-other-1', 'o.jpg', 'image/jpeg', 1024, hash('sha256', 'other-1'));

    $probePhotoIds = [
        'ph-gen2-allowed',
        'ph-gen1-old',
        'ph-excl-new',
        'ph-ver-v1',
        'ph-ver-v2',
        'ph-inactive-obj',
        'ph-unknown-ref',
    ];

    $batched = $collections->resolveIndexedAssetMappingsBatch($colGen2, $probePhotoIds);
    $single = [];
    foreach ($probePhotoIds as $photoId) {
        $resolved = $collections->resolveIndexedAssetMapping('sightradar', 'sightradar-default', 'col-g7-gen2', $photoId);
        if ($resolved !== null) {
            $single[$photoId] = $resolved;
        }
    }

    expect(array_keys($batched))->toBe(array_keys($single))
        ->and(array_keys($batched))->toBe(['ph-gen2-allowed', 'ph-ver-v2'])
        ->and($exclusionPolicy->isAssetExcludedFromIndexing($agencyId, $galleryId, (string) $assetReplacedAllowed->id, 1))->toBeFalse()
        ->and($exclusionPolicy->isAssetExcludedFromIndexing($agencyId, $galleryId, (string) $assetReplacedAllowed->id, 1, (string) $colGen2->id))->toBeFalse()
        ->and($exclusionPolicy->isAssetExcludedFromIndexing($agencyId, $galleryId, (string) $assetExcluded->id, 1))->toBeTrue()
        ->and($exclusionPolicy->isAssetExcludedFromIndexing((string) $otherAgency->id, $galleryId, (string) $otherAsset->id, 1))->toBeFalse();

    // Verify consent withdrawal during search completion / delivery immediately blocks access.
    $subject = GallerySubject::query()->create(['agency_id' => $agencyId, 'gallery_id' => $galleryId, 'subject_type' => 'guest', 'lifecycle_generation' => 1, 'status' => 'active']);
    $cap = 'synthetic-g7-parity-'.Str::random(10);
    /** @var EloquentGalleryAccess $access */
    $access = app(GalleryAccess::class);
    $access->issueGuestGrant($agencyId, $galleryId, (string) $subject->id, $cap, 'both');
    $ctx = $access->authorizeByCapabilityToken($agencyId, $galleryId, $cap, GalleryAccessMode::Personalized);
    /** @var ConsentLifecycle $consents */
    $consents = app(ConsentLifecycle::class);
    $consents->grantConsent($ctx, 'v1.0-draft');

    /** @var FaceSearchSessionRepository $searches */
    $searches = app(FaceSearchSessionRepository::class);
    $session = $searches->createOrFindSession($ctx, (string) $colGen2->id, 'g7-parity-session');
    $searches->completeWithDeduplicatedMatches($ctx, (string) $session->id, FaceSearchStatus::Succeeded, FaceSearchReason::Matched, [
        new FaceMatchCandidate('ph-gen2-allowed', 0.94, 0),
        new FaceMatchCandidate('ph-ver-v2', 0.89, 0),
    ]);
    $page = $searches->paginateAuthorizedMatches($ctx, (string) $session->id);
    expect($page->total)->toBe(2);

    $consents->withdrawConsent($ctx);
    expect(fn () => $searches->paginateAuthorizedMatches($ctx, (string) $session->id))
        ->toThrow(BiometricAuthorizationException::class);
});

test('connection reuse singleton scope, 10-slot concurrency governor ceiling, and bounded G8 search budget behave safely', function (): void {
    phaseG7EnableSightRadar();

    // Within a single PHP process / queue worker lifecycle, provider resolves as singleton sharing its CurlHandler pool.
    $providerA = app(FaceRecognitionProvider::class);
    $providerB = app(FaceRecognitionProvider::class);
    expect($providerA)->toBe($providerB);

    // Concurrency config preserves 2 + 6 + 2 = 10 slots and rejects 3 + 6 + 2 = 11 over-allocation.
    $concurrency = config('face_recognition.concurrency');
    expect((int) $concurrency['indexing_slots'])->toBe(2)
        ->and((int) $concurrency['search_slots'])->toBe(6)
        ->and((int) $concurrency['headroom_slots'])->toBe(2)
        ->and((int) $concurrency['indexing_slots'] + (int) $concurrency['search_slots'] + (int) $concurrency['headroom_slots'])
        ->toBe((int) $concurrency['provider_max_in_flight']);

    config(['face_recognition.concurrency.indexing_slots' => 3]);
    expect(fn () => app(FaceProviderConcurrencyGovernor::class)->acquirePermit('sightradar', 'sightradar-default', 'indexing'))
        ->toThrow(InvalidArgumentException::class);
    config(['face_recognition.concurrency.indexing_slots' => 2]);

    $benchAgency = Agency::query()->create(['id' => (string) Str::uuid(), 'name' => 'G7 Bench Studio', 'status' => 'active']);
    $benchGallery = Gallery::query()->create([
        'agency_id' => $benchAgency->id,
        'title' => 'G7 Bench Gallery',
        'slug' => 'g7-bench-'.Str::lower(Str::random(5)),
        'status' => 'published',
        'face_recognition_enabled' => true,
        'biometric_indexing_authorized' => true,
    ]);
    $benchAgencyId = (string) $benchAgency->id;
    $benchGalleryId = (string) $benchGallery->id;

    // Verify the proposed run budget: 7 indexes (651) + 3 detection/search pairs (558) = 1,209 credits.
    $sharedSelfieChecksum = hash('sha256', 'g7-fixed-source-selfie');
    $negativeChecksum = hash('sha256', 'g7-negative-selfie');
    config([
        'face_recognition.sandbox.enabled' => true,
        'face_recognition.execution.mode' => 'bounded-sandbox',
        'face_recognition.provider' => 'sightradar',
        'face_recognition.sandbox.account_namespace' => 'sightradar-default',
        'face_recognition.sandbox.expires_at' => now()->addHours(2)->toIso8601String(),
        'face_recognition.sandbox.run_id' => 'g7-dryrun-bench-001',
        'face_recognition.sandbox.authorized_run_id' => 'g7-dryrun-bench-001',
        'face_recognition.sandbox.agency_id' => $benchAgencyId,
        'face_recognition.sandbox.gallery_id' => $benchGalleryId,
        'face_recognition.sandbox.disposable_collection' => 'pixera-g7-bench-001',
        'face_recognition.sandbox.max_indexing_calls' => 10,
        'face_recognition.sandbox.max_search_calls' => 5,
        'face_recognition.sandbox.max_credits' => 1395,
        'face_recognition.sandbox.synthetic_checksum_allowlist' => [$sharedSelfieChecksum, $negativeChecksum],
    ]);

    /** @var BoundedSandboxGuard $guard */
    $guard = app(BoundedSandboxGuard::class);
    $guard->assertSyntheticImageAllowed($sharedSelfieChecksum, $sharedSelfieChecksum);
    $guard->assertSyntheticImageAllowed($negativeChecksum, $negativeChecksum);

    for ($i = 0; $i < 7; $i++) {
        $guard->reserveRunBudget('index', 93, $benchAgencyId, $benchGalleryId, 'pixera-g7-bench-001');
    }
    for ($s = 0; $s < 3; $s++) {
        $guard->reserveRunBudget('search', 186, $benchAgencyId, $benchGalleryId, 'pixera-g7-bench-001');
    }
    $budget = DB::table('face_sandbox_run_budgets')->where('run_id', 'g7-dryrun-bench-001')->first();
    expect((int) $budget->search_calls)->toBe(3)->and((int) $budget->credits_reserved)->toBe(1209);

    // Reusing deleted Phase G5 collection name fails closed cleanly when scope is pinned to G7.
    expect(fn () => $guard->assertSandboxScope($benchAgencyId, $benchGalleryId, 'pixera-g5-col-85269672'))
        ->toThrow(BiometricAuthorizationException::class);

    // A fourth search remains under the 1,395-credit hard cap; a fifth does not.
    $guard->reserveRunBudget('search', 186, $benchAgencyId, $benchGalleryId, 'pixera-g7-bench-001');
    expect(fn () => $guard->reserveRunBudget('search', 186, $benchAgencyId, $benchGalleryId, 'pixera-g7-bench-001'))
        ->toThrow(BiometricAuthorizationException::class);

    config([
        'face_recognition.sandbox.run_id' => 'g7-dryrun-search-cap-001',
        'face_recognition.sandbox.authorized_run_id' => 'g7-dryrun-search-cap-001',
    ]);
    for ($search = 0; $search < 5; $search++) {
        $guard->reserveRunBudget('search', 186, $benchAgencyId, $benchGalleryId, 'pixera-g7-bench-001');
    }
    expect(fn () => $guard->reserveRunBudget('search', 186, $benchAgencyId, $benchGalleryId, 'pixera-g7-bench-001'))
        ->toThrow(BiometricAuthorizationException::class);
});
