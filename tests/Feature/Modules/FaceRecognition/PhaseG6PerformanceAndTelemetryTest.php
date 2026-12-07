<?php

declare(strict_types=1);

use App\Modules\FaceRecognition\Contracts\ConsentLifecycle;
use App\Modules\FaceRecognition\Contracts\FaceCollectionRepository;
use App\Modules\FaceRecognition\Contracts\FaceIndexingRepository;
use App\Modules\FaceRecognition\Contracts\FaceRecognitionProvider;
use App\Modules\FaceRecognition\Contracts\ProviderUsageRepository;
use App\Modules\FaceRecognition\DTOs\PrivateSelfieInput;
use App\Modules\FaceRecognition\DTOs\ProviderCollectionRef;
use App\Modules\FaceRecognition\Enums\FaceSearchStatus;
use App\Modules\FaceRecognition\Exceptions\BiometricAuthorizationException;
use App\Modules\FaceRecognition\Models\FaceAssetIndexState;
use App\Modules\FaceRecognition\Models\FaceSearchMatch;
use App\Modules\FaceRecognition\Models\FaceSearchSession;
use App\Modules\FaceRecognition\Providers\FaceRecognitionServiceProvider;
use App\Modules\FaceRecognition\Services\BiometricApprovalPolicy;
use App\Modules\FaceRecognition\Services\FaceCollectionManager;
use App\Modules\FaceRecognition\Services\FaceIndexingService;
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
use App\Modules\MediaAndGalleries\Repositories\EloquentGalleryAccess;
use GuzzleHttp\Psr7\Request as Psr7Request;
use GuzzleHttp\TransferStats;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\UsesIsolatedIdentityDatabase;

uses(UsesIsolatedIdentityDatabase::class);

function phaseG6EnableSightRadar(): void
{
    config([
        'identity.runtime_enabled' => true,
        'identity.administration_enabled' => true,
        'media.google_drive.enabled' => true,
        'face_recognition.enabled' => true,
        'face_recognition.provider' => 'sightradar',
        'services.sightradar.base_url' => 'https://api.sightradar.test',
        'services.sightradar.api_key' => 'synthetic-g6-credential',
    ]);

    app()->forgetInstance(FaceRecognitionProvider::class);
    app()->forgetInstance(SightRadarAdapter::class);
    app()->forgetInstance(FaceCollectionManager::class);
    app()->forgetInstance(FaceIndexingService::class);
    app()->forgetInstance(GalleryFaceSearchService::class);
    app()->forgetInstance(SelfiePreparationService::class);
    (new FaceRecognitionServiceProvider(app()))->register();
}

function phaseG6HighDetailJpeg(int $width = 1600, int $height = 1600): string
{
    $img = imagecreatetruecolor($width, $height);
    for ($i = 0; $i < 120; $i++) {
        $color = imagecolorallocate($img, ($i * 37) % 255, ($i * 53) % 255, ($i * 71) % 255);
        imagefilledrectangle(
            $img,
            ($i * 19) % $width,
            ($i * 23) % $height,
            min($width - 1, (($i * 19) % $width) + 95),
            min($height - 1, (($i * 23) % $height) + 95),
            $color,
        );
    }

    ob_start();
    imagejpeg($img, null, 95);
    $raw = (string) ob_get_clean();
    unset($img);

    return $raw;
}

test('SightRadarAdapter captures safe HTTP telemetry alongside Http::fake without leaking credentials or media', function (): void {
    phaseG6EnableSightRadar();
    Storage::fake('local');

    $selfiePath = Storage::disk('local')->path('private/g6-selfie-probe.jpg');
    @mkdir(dirname($selfiePath), 0777, true);
    $jpegBytes = phaseG6HighDetailJpeg(320, 320);
    file_put_contents($selfiePath, $jpegBytes);

    Http::fake([
        'https://api.sightradar.test/v1/collections/col-g6/search' => Http::response([
            'collection_id' => 'col-g6',
            'matches' => [
                ['photo_id' => 'ph-1', 'score' => 0.91],
            ],
            'model_version' => 'sr-v1',
            'credits_remaining' => 1497579,
        ], 200, ['X-Request-Id' => 'sr-req-g6-001']),
    ]);

    /** @var SightRadarAdapter $adapter */
    $adapter = app(FaceRecognitionProvider::class);
    expect($adapter)->toBeInstanceOf(SightRadarAdapter::class);

    $ref = new ProviderCollectionRef(
        provider: 'sightradar',
        externalCollectionId: 'col-g6',
        status: 'active',
        agencyId: 'ag-1',
        galleryId: 'gal-1',
    );
    $input = new PrivateSelfieInput(
        agencyId: 'ag-1',
        galleryId: 'gal-1',
        subjectId: 'sub-1',
        localFilePath: $selfiePath,
        mimeType: 'image/jpeg',
        byteSize: strlen($jpegBytes),
        maxSelfieBytes: 10485760,
    );

    $result = $adapter->searchBySelfie($ref, $input, 0.45, 50, 'idem-g6-1');

    expect($result->httpTelemetry)->toBeArray()
        ->and($result->httpTelemetry['http_status'] ?? null)->toBe(200)
        ->and($result->httpTelemetry['provider_request_id'] ?? null)->toBe('sr-req-g6-001')
        ->and($result->httpTelemetry['json_parse_ms'] ?? null)->toBeFloat()
        ->and(json_encode($result->httpTelemetry))->not->toContain('synthetic-g6-credential')
        ->not->toContain($selfiePath);

    $method = new ReflectionMethod(SightRadarAdapter::class, 'recordTransferStats');
    $stats = new TransferStats(
        new Psr7Request('POST', 'https://api.sightradar.test/v1/collections/col-g6/search'),
        null,
        1.250,
        null,
        [
            'namelookup_time' => 0.012,
            'connect_time' => 0.162,
            'appconnect_time' => 0.462,
            'pretransfer_time' => 0.463,
            'starttransfer_time' => 1.240,
            'total_time' => 1.250,
            'size_upload' => 98000,
            'request_size' => 420,
            'size_download' => 512,
            'header_size' => 190,
            'http_code' => 200,
            'num_connects' => 0,
            'http_version' => '3',
        ],
    );
    $method->invoke($adapter, $stats);

    $prop = new ReflectionProperty(SightRadarAdapter::class, 'lastHttpTelemetry');
    /** @var array<string, mixed> $captured */
    $captured = $prop->getValue($adapter);

    expect($captured['dns_ms'])->toBe(12.0)
        ->and($captured['tcp_ms'])->toBe(150.0)
        ->and($captured['tls_ms'])->toBe(300.0)
        ->and($captured['request_prep_ms'])->toBe(1.0)
        ->and($captured['ttfb_ms'])->toBe(777.0)
        ->and($captured['transfer_total_ms'])->toBe(1250.0)
        ->and($captured['request_bytes'])->toBe(98420)
        ->and($captured['response_bytes'])->toBe(702)
        ->and($captured['connection_reused'])->toBeTrue();
});

test('face:diagnose-latency runs unauthenticated readiness diagnostics without credentials and enforces official origin', function (): void {
    Http::preventStrayRequests();
    config([
        'services.sightradar.base_url' => 'https://api.sightradar.com',
        'services.sightradar.api_key' => null,
    ]);

    expect(Artisan::call('face:diagnose-latency', ['--dry-run' => true, '--requests' => 3]))->toBe(0);
    $dry = json_decode(Artisan::output(), true);
    expect($dry['mode'])->toBe('dry_run')
        ->and($dry['endpoint'])->toBe('https://api.sightradar.com/readyz')
        ->and($dry['uses_credentials'])->toBeFalse()
        ->and($dry['charges_credits'])->toBe(0);

    $seenRequests = [];
    Http::fake([
        'https://api.sightradar.com/readyz' => function (HttpClientRequest $request) use (&$seenRequests) {
            $seenRequests[] = $request;

            return Http::response(['status' => 'ok'], 200, ['X-Request-Id' => 'diag-req-'.count($seenRequests)]);
        },
    ]);

    expect(Artisan::call('face:diagnose-latency', ['--requests' => 3]))->toBe(0);
    $output = json_decode(Artisan::output(), true);
    expect($output['endpoint'])->toBe('https://api.sightradar.com/readyz')
        ->and($output['uses_credentials'])->toBeFalse()
        ->and($output['charges_credits'])->toBe(0)
        ->and($output['probes'])->toHaveCount(3)
        ->and($output['probes'][0]['connection_mode'])->toBe('cold_fresh')
        ->and($output['probes'][1]['connection_mode'])->toBe('warm_reused')
        ->and($output['probes'][2]['provider_request_id'])->toBe('diag-req-3');

    foreach ($seenRequests as $req) {
        expect($req->hasHeader('Authorization'))->toBeFalse();
    }

    config(['services.sightradar.base_url' => 'https://untrusted.sightradar.test']);
    expect(Artisan::call('face:diagnose-latency', ['--dry-run' => true]))->toBe(1);
});

test('selfie benchmark variants work outside production and are strictly blocked in production', function (): void {
    phaseG6EnableSightRadar();
    Storage::fake('local');

    $agency = Agency::query()->create(['id' => (string) Str::uuid(), 'name' => 'G6 Agency', 'status' => 'active']);
    $gallery = Gallery::query()->create([
        'agency_id' => $agency->id,
        'title' => 'G6 Gallery',
        'slug' => 'g6-gal-'.Str::lower(Str::random(5)),
        'status' => 'published',
        'published_at' => now(),
        'access_policy' => 'link_only',
        'full_gallery_enabled' => true,
        'face_recognition_enabled' => true,
        'biometric_indexing_authorized' => true,
    ]);
    $subject = GallerySubject::query()->create([
        'agency_id' => $agency->id,
        'gallery_id' => $gallery->id,
        'subject_type' => 'guest',
        'lifecycle_generation' => 1,
        'status' => 'active',
    ]);
    $cap = 'synthetic-g6-cap-'.Str::random(10);
    /** @var EloquentGalleryAccess $galleryAccess */
    $galleryAccess = app(GalleryAccess::class);
    $galleryAccess->issueGuestGrant((string) $agency->id, (string) $gallery->id, (string) $subject->id, $cap, 'both');
    $context = $galleryAccess->authorizeByCapabilityToken((string) $agency->id, (string) $gallery->id, $cap, GalleryAccessMode::Personalized);
    app(ConsentLifecycle::class)->grantConsent($context, 'v1.0-draft');

    $rawBytes = phaseG6HighDetailJpeg(1600, 1600);
    $sizes = [];
    foreach ([null, '1024_q90', '768_q88', '512_q85'] as $variant) {
        config(['face_recognition.search.sandbox_selfie_benchmark_variant' => $variant]);
        $tmpPath = sys_get_temp_dir().'/pixera_g6_'.Str::random(8).'.jpg';
        file_put_contents($tmpPath, $rawBytes);

        $upload = new UploadedFile($tmpPath, 'selfie.jpg', 'image/jpeg', null, true);
        /** @var SelfiePreparationService $preparer */
        $preparer = app(SelfiePreparationService::class);
        $prepared = $preparer->prepareUploadedSelfie($context, $upload);
        $key = $variant ?? 'default';
        $sizes[$key] = $prepared['input']->byteSize;

        $dims = getimagesize($prepared['input']->localFilePath());
        expect($dims)->toBeArray();
        if ($variant === '512_q85') {
            expect(max((int) $dims[0], (int) $dims[1]))->toBe(512)
                ->and($prepared['timing']['selfie_benchmark_variant'] ?? null)->toBe('512_q85');
        } elseif ($variant === '768_q88') {
            expect(max((int) $dims[0], (int) $dims[1]))->toBe(768);
        } else {
            expect(max((int) $dims[0], (int) $dims[1]))->toBe(1024);
        }

        @unlink($tmpPath);
    }

    expect($sizes['512_q85'])->toBeLessThan($sizes['768_q88'])
        ->and($sizes['768_q88'])->toBeLessThan($sizes['1024_q90']);

    config(['face_recognition.search.sandbox_selfie_benchmark_variant' => 'invalid_variant']);
    expect(fn () => app(BiometricApprovalPolicy::class)->resolveSelfieEncodingParameters())
        ->toThrow(BiometricAuthorizationException::class);

    $origEnv = app()->environment();
    app()['env'] = 'production';
    try {
        config([
            'face_recognition.search.threshold_approved' => true,
            'face_recognition.search.sandbox_selfie_benchmark_variant' => '512_q85',
        ]);
        expect(fn () => app(BiometricApprovalPolicy::class)->resolveSelfieEncodingParameters())
            ->toThrow(BiometricAuthorizationException::class);
    } finally {
        app()['env'] = $origEnv;
        config(['face_recognition.search.sandbox_selfie_benchmark_variant' => null]);
    }
});

test('gallery selfie search batches match mapping and upserts in bounded O(1) query count while preserving exclusions', function (): void {
    phaseG6EnableSightRadar();
    Storage::fake('local');

    foreach ([
        'face_search_sessions' => 'face_search_sessions_latest_auth_idx',
        'face_search_matches' => 'face_search_matches_rank_fetch_idx',
        'face_asset_index_states' => 'face_asset_index_states_excl_lookup_idx',
    ] as $table => $indexName) {
        expect(Schema::hasIndex($table, $indexName))->toBeTrue();
    }

    $agency = Agency::query()->create(['id' => (string) Str::uuid(), 'name' => 'G6 Scale Studio', 'status' => 'active']);
    $agencyId = (string) $agency->id;

    /** @var StorageConnectionRepository $connections */
    $connections = app(StorageConnectionRepository::class);
    $connection = $connections->connectActive(
        agencyId: $agencyId,
        provider: 'google_drive',
        externalAccountId: 'drive-g6-'.$agencyId,
        externalAccountEmail: 'g6@example.test',
        accessCredential: 'synthetic-access-g6',
        refreshCredential: 'synthetic-refresh-g6',
        credentialExpiresAt: null,
        grantedScopes: ['https://www.googleapis.com/auth/drive.readonly'],
    );

    $gallery = Gallery::query()->create([
        'agency_id' => $agencyId,
        'storage_connection_id' => $connection->id,
        'title' => 'G6 Scale Gallery',
        'slug' => 'g6-scale-gal-'.Str::lower(Str::random(5)),
        'status' => 'published',
        'published_at' => now(),
        'access_policy' => 'link_only',
        'full_gallery_enabled' => true,
        'face_recognition_enabled' => true,
        'biometric_indexing_authorized' => true,
    ]);

    app(ProviderUsageRepository::class)->upsertMonthlyQuota(
        agencyId: $agencyId,
        provider: 'sightradar',
        billingPeriod: now()->format('Y-m'),
        monthlyIndexLimit: 1000,
        monthlySearchLimit: 500,
        monthlyCreditLimit: 500000,
    );

    /** @var FaceCollectionRepository $collections */
    $collections = app(FaceCollectionRepository::class);
    $collection = $collections->createOrReuseActiveCollection(
        agencyId: $agencyId,
        galleryId: (string) $gallery->id,
        provider: 'sightradar',
        providerAccountNamespace: 'sightradar-default',
        externalCollectionId: 'col-g6-scale',
    );
    $collection->forceFill(['provider_verified_at' => now()])->save();

    /** @var AssetRegistrationRepository $assets */
    $assets = app(AssetRegistrationRepository::class);
    /** @var FaceIndexingRepository $indexing */
    $indexing = app(FaceIndexingRepository::class);

    $providerMatches = [];
    $assetIds = [];
    for ($i = 1; $i <= 30; $i++) {
        $asset = $assets->registerExternalAsset(
            agencyId: $agencyId,
            galleryId: (string) $gallery->id,
            storageConnectionId: (string) $connection->id,
            sourceKind: 'google_drive',
            externalFileId: 'drive-g6-'.$i,
            originalFilename: "photo-{$i}.jpg",
            mimeType: 'image/jpeg',
            byteSize: 4096,
            contentChecksum: hash('sha256', 'g6-photo-'.$i),
            width: 1200,
            height: 800,
        );
        GalleryAsset::query()->where('id', $asset->id)->update([
            'publication_status' => 'published',
            'sort_order' => $i,
        ]);
        $assetIds[] = (string) $asset->id;

        $photoId = 'sr-photo-'.$i;
        $state = $indexing->upsertIndexState(
            agencyId: $agencyId,
            galleryId: (string) $gallery->id,
            collectionId: (string) $collection->id,
            galleryAssetId: (string) $asset->id,
            assetVersion: 1,
            providerPhotoId: $photoId,
        );
        $indexing->markIndexed($agencyId, (string) $state->id, 1, ['pt-g6-'.$i], 1, 0, 'sr-v2');

        $providerMatches[] = [
            'photo_id' => $photoId,
            'score' => round(0.95 - ($i * 0.01), 4),
        ];
    }

    // Add 1 excluded asset (row 30) and 1 unknown provider photo ID to verify batch boundary handling.
    FaceAssetIndexState::query()
        ->where('agency_id', $agencyId)
        ->where('gallery_asset_id', $assetIds[29])
        ->update(['status' => 'excluded']);
    $providerMatches[] = ['photo_id' => 'sr-photo-unknown', 'score' => 0.99];

    $cap = 'synthetic-scale-cap-'.Str::random(10);
    /** @var EloquentGalleryAccess $galleryAccess */
    $galleryAccess = app(GalleryAccess::class);
    $subject = GallerySubject::query()->create([
        'agency_id' => $agencyId,
        'gallery_id' => $gallery->id,
        'subject_type' => 'guest',
        'lifecycle_generation' => 1,
        'status' => 'active',
    ]);
    $galleryAccess->issueGuestGrant($agencyId, (string) $gallery->id, (string) $subject->id, $cap, 'both');
    $context = $galleryAccess->authorizeByCapabilityToken($agencyId, (string) $gallery->id, $cap, GalleryAccessMode::Personalized);

    /** @var ConsentLifecycle $consents */
    $consents = app(ConsentLifecycle::class);
    $consents->grantConsent($context, 'v1.0-draft');

    Http::fake([
        'https://api.sightradar.test/v1/collections/col-g6-scale/search' => Http::sequence()
            ->push([
                'collection_id' => 'col-g6-scale',
                'matches' => $providerMatches,
                'model_version' => 'sr-v1',
                'credits_remaining' => 1497500,
            ], 200, ['X-Request-Id' => 'sr-scale-g6'])
            ->push([
                'collection_id' => 'col-g6-scale',
                'matches' => array_slice($providerMatches, 0, 2),
                'model_version' => 'sr-v1',
                'credits_remaining' => 1497407,
            ], 200, ['X-Request-Id' => 'sr-scale-g6-small']),
    ]);

    $selfieBytes = phaseG6HighDetailJpeg(640, 640);
    $tmpPath = sys_get_temp_dir().'/pixera_g6_search_'.Str::random(8).'.jpg';
    file_put_contents($tmpPath, $selfieBytes);
    $upload = new UploadedFile($tmpPath, 'selfie.jpg', 'image/jpeg', null, true);

    DB::flushQueryLog();
    DB::enableQueryLog();
    try {
        /** @var GalleryFaceSearchService $searchService */
        $searchService = app(GalleryFaceSearchService::class);
        $page = $searchService->executeGuestSelfieSearch($context, $upload, 'idem-g6-scale-1', 12.5);
    } finally {
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        @unlink($tmpPath);
    }

    // Previously 30 candidates executed ~350+ N+1 SQL statements; batched resolution stays strictly O(1) bounded.
    $countWith30Matches = count($queries);
    expect($countWith30Matches)->toBeLessThan(145)
        ->and($page->status)->toBe(FaceSearchStatus::Succeeded->value)
        ->and($page->total)->toBe(29)
        ->and($page->items)->toHaveCount(20)
        ->and($page->items[0]['asset']->assetId)->toBe($assetIds[0])
        ->and(FaceSearchMatch::query()->where('gallery_asset_id', $assetIds[29])->exists())->toBeFalse()
        ->and($page->timingMetrics)->toBeArray()
        ->and($page->timingMetrics['image_prep_bytes'] ?? 0)->toBeGreaterThan(0)
        ->and($page->timingMetrics['provider_http']['provider_request_id'] ?? null)->toBe('sr-scale-g6');

    $persistedSession = FaceSearchSession::query()->findOrFail($page->searchSessionId);
    expect($persistedSession->timing_metrics['provider_http']['http_status'] ?? null)->toBe(200)
        ->and(json_encode($persistedSession->timing_metrics))->not->toContain('synthetic-g6-credential');

    // Run a second fresh search with only 2 matches and prove query count stays O(1) independent of match count.
    $tmpPath2 = sys_get_temp_dir().'/pixera_g6_search2_'.Str::random(8).'.jpg';
    file_put_contents($tmpPath2, $selfieBytes);
    $upload2 = new UploadedFile($tmpPath2, 'selfie.jpg', 'image/jpeg', null, true);

    DB::flushQueryLog();
    DB::enableQueryLog();
    try {
        $smallPage = app(GalleryFaceSearchService::class)->executeGuestSelfieSearch($context, $upload2, 'idem-g6-scale-2', 5.0);
    } finally {
        $queriesSmall = DB::getQueryLog();
        DB::disableQueryLog();
        @unlink($tmpPath2);
    }

    expect($smallPage->total)->toBe(2)
        ->and(abs($countWith30Matches - count($queriesSmall)))->toBeLessThanOrEqual(4);
});
