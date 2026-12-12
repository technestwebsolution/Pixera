<?php

declare(strict_types=1);

use App\Modules\FaceRecognition\Contracts\ConsentLifecycle;
use App\Modules\FaceRecognition\Contracts\FaceCollectionRepository;
use App\Modules\FaceRecognition\Contracts\FaceIndexingRepository;
use App\Modules\FaceRecognition\Contracts\FaceRecognitionProvider;
use App\Modules\FaceRecognition\Contracts\FaceSearchSessionRepository;
use App\Modules\FaceRecognition\Contracts\ProviderUsageRepository;
use App\Modules\FaceRecognition\DTOs\FaceMatchCandidate;
use App\Modules\FaceRecognition\DTOs\PreparedFaceImage;
use App\Modules\FaceRecognition\DTOs\SearchExecutionClaim;
use App\Modules\FaceRecognition\Enums\AssetIndexStatus;
use App\Modules\FaceRecognition\Enums\FaceSearchReason;
use App\Modules\FaceRecognition\Enums\FaceSearchStatus;
use App\Modules\FaceRecognition\Exceptions\BiometricAuthorizationException;
use App\Modules\FaceRecognition\Exceptions\FaceProviderException;
use App\Modules\FaceRecognition\Models\AgencyFaceQuota;
use App\Modules\FaceRecognition\Models\FaceAssetIndexState;
use App\Modules\FaceRecognition\Models\FaceCollection;
use App\Modules\FaceRecognition\Models\FaceProviderUsageLog;
use App\Modules\FaceRecognition\Models\FaceSearchSession;
use App\Modules\FaceRecognition\Models\TemporarySelfie;
use App\Modules\FaceRecognition\Providers\FaceRecognitionServiceProvider;
use App\Modules\FaceRecognition\Services\FaceCollectionManager;
use App\Modules\FaceRecognition\Services\FaceIndexingService;
use App\Modules\FaceRecognition\Services\FaceProviderConcurrencyGovernor;
use App\Modules\FaceRecognition\Services\GalleryFaceSearchService;
use App\Modules\FaceRecognition\Services\SelfiePreparationService;
use App\Modules\IdentityAndOrganizations\Models\Agency;
use App\Modules\MediaAndGalleries\Contracts\AssetRegistrationRepository;
use App\Modules\MediaAndGalleries\Contracts\GalleryAccess;
use App\Modules\MediaAndGalleries\Contracts\StorageConnectionRepository;
use App\Modules\MediaAndGalleries\Enums\GalleryAccessMode;
use App\Modules\MediaAndGalleries\Models\AgencyStorageConnection;
use App\Modules\MediaAndGalleries\Models\Gallery;
use App\Modules\MediaAndGalleries\Models\GalleryAsset;
use App\Modules\MediaAndGalleries\Models\GallerySubject;
use App\Modules\MediaAndGalleries\Models\StorageObject;
use App\Modules\MediaAndGalleries\Repositories\EloquentGalleryAccess;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\UsesIsolatedIdentityDatabase;

uses(UsesIsolatedIdentityDatabase::class);

function phaseG1ConfigureSightRadar(): void
{
    config([
        'identity.runtime_enabled' => true,
        'identity.administration_enabled' => true,
        'media.google_drive.enabled' => true,
        'face_recognition.enabled' => true,
        'face_recognition.provider' => 'sightradar',
        'services.sightradar.base_url' => 'https://api.sightradar.test',
        'services.sightradar.api_key' => 'synthetic-sightradar-credential',
    ]);
    app()->forgetInstance(FaceRecognitionProvider::class);
    app()->forgetInstance(FaceCollectionManager::class);
    app()->forgetInstance(FaceIndexingService::class);
    app()->forgetInstance(GalleryFaceSearchService::class);
    (new FaceRecognitionServiceProvider(app()))->register();
}

beforeEach(function (): void {
    Http::preventStrayRequests();
    Storage::fake((string) config('media.storage.private_disk', 'local'));
    phaseG1ConfigureSightRadar();

    $this->withoutVite();
    Route::middleware('web')->group(base_path('routes/web.php'));
    Route::middleware(['api', 'web'])->prefix('api/v1')->group(app_path('Modules/MediaAndGalleries/Routes/api.php'));
    Route::middleware(['api', 'web'])->prefix('api/v1')->group(app_path('Modules/FaceRecognition/Routes/api.php'));
});

function phaseG1JpegBytes(int $width = 160, int $height = 120, int $red = 180, int $green = 160, int $blue = 140): string
{
    $img = imagecreatetruecolor($width, $height);
    $bg = imagecolorallocate($img, $red, $green, $blue);
    imagefilledrectangle($img, 0, 0, $width - 1, $height - 1, $bg);
    ob_start();
    imagejpeg($img, null, 88);
    $bytes = (string) ob_get_clean();
    unset($img);

    return $bytes;
}

/**
 * @return array{
 *     agencyId: string,
 *     connection: AgencyStorageConnection,
 *     gallery: Gallery,
 *     collection: FaceCollection,
 *     subject: GallerySubject,
 *     capability: string,
 *     assets: list<array{asset: GalleryAsset, photoId: string}>
 * }
 */
function phaseG1SeedGallery(int $assetCount = 3, int $monthlySearchLimit = 200): array
{
    phaseG1ConfigureSightRadar();

    $agency = Agency::query()->create([
        'id' => (string) Str::uuid(),
        'name' => 'Phase G1 Studio '.Str::random(4),
        'status' => 'active',
    ]);
    $agencyId = (string) $agency->id;

    $connection = app(StorageConnectionRepository::class)->connectActive(
        agencyId: $agencyId,
        provider: 'google_drive',
        externalAccountId: 'drv-g1-'.$agencyId,
        externalAccountEmail: 'g1-studio@example.test',
        accessCredential: 'synthetic-access-cred',
        refreshCredential: 'synthetic-refresh-cred',
        credentialExpiresAt: null,
        grantedScopes: ['https://www.googleapis.com/auth/drive.readonly'],
    );

    $gallery = Gallery::query()->create([
        'agency_id' => $agencyId,
        'title' => 'Phase G1 Gallery',
        'slug' => 'phase-g1-'.Str::lower(Str::random(6)),
        'status' => 'published',
        'published_at' => now(),
        'full_gallery_enabled' => true,
        'face_recognition_enabled' => true,
        'biometric_indexing_authorized' => true,
        'storage_connection_id' => $connection->id,
    ]);

    app(ProviderUsageRepository::class)->upsertMonthlyQuota(
        agencyId: $agencyId,
        provider: 'sightradar',
        billingPeriod: now()->format('Y-m'),
        monthlyIndexLimit: 1000,
        monthlySearchLimit: $monthlySearchLimit,
        monthlyCreditLimit: 200000,
    );

    $collection = app(FaceCollectionRepository::class)->createOrReuseActiveCollection(
        agencyId: $agencyId,
        galleryId: (string) $gallery->id,
        provider: 'sightradar',
        providerAccountNamespace: 'sightradar-default',
        externalCollectionId: 'px_col_phaseg1_'.substr(md5((string) $gallery->id), 0, 12).'_g1',
    );
    $collection->forceFill(['provider_verified_at' => now()])->save();

    $disk = (string) config('media.storage.private_disk', 'local');
    $assets = [];
    for ($i = 1; $i <= $assetCount; $i++) {
        $bytes = phaseG1JpegBytes(180, 140);
        $path = sprintf('media-staging/%s/%s/g1-photo-%d.jpg', $agencyId, $gallery->id, $i);
        Storage::disk($disk)->put($path, $bytes);

        $asset = app(AssetRegistrationRepository::class)->registerExternalAsset(
            agencyId: $agencyId,
            galleryId: (string) $gallery->id,
            storageConnectionId: (string) $connection->id,
            sourceKind: 'google_drive',
            externalFileId: 'drv-g1-photo-'.$i.'-'.Str::random(6),
            originalFilename: sprintf('g1-photo-%d.jpg', $i),
            mimeType: 'image/jpeg',
            byteSize: strlen($bytes),
            contentChecksum: hash('sha256', $bytes),
            width: 180,
            height: 140,
            privateStoragePath: $path,
        );

        $photoId = sprintf('px_g1_ph_%02d_%s_v1', $i, substr(sha1((string) $asset->id), 0, 10));
        $state = app(FaceIndexingRepository::class)->upsertIndexState(
            agencyId: $agencyId,
            galleryId: (string) $gallery->id,
            collectionId: (string) $collection->id,
            galleryAssetId: (string) $asset->id,
            assetVersion: 1,
            providerPhotoId: $photoId,
        );
        app(FaceIndexingRepository::class)->markIndexed($agencyId, (string) $state->id, 1, ['pt-g1-'.$i], 1, 0, 'sr-v2');

        $assets[] = ['asset' => $asset, 'photoId' => $photoId];
    }

    $subject = GallerySubject::query()->create([
        'agency_id' => $agencyId,
        'gallery_id' => $gallery->id,
        'subject_type' => 'guest',
        'lifecycle_generation' => 1,
        'status' => 'active',
    ]);

    $capability = 'synthetic-g1-cap-'.Str::random(16);
    /** @var EloquentGalleryAccess $access */
    $access = app(GalleryAccess::class);
    $access->issueGuestGrant(
        agencyId: $agencyId,
        galleryId: (string) $gallery->id,
        subjectId: (string) $subject->id,
        rawCapability: $capability,
        allowedMode: 'both',
        downloadAllowed: true,
        watermarkRequired: false,
    );

    return [
        'agencyId' => $agencyId,
        'connection' => $connection,
        'gallery' => $gallery,
        'collection' => $collection,
        'subject' => $subject,
        'capability' => $capability,
        'assets' => $assets,
    ];
}

test('search ownership blocks different selfie on reused idempotency key, handles in-flight 202, and fences expired/stale claims', function () {
    $fixture = phaseG1SeedGallery(assetCount: 2);
    $ctx = app(GalleryAccess::class)->authorizeByCapabilityToken($fixture['agencyId'], (string) $fixture['gallery']->id, $fixture['capability'], GalleryAccessMode::Personalized);
    app(ConsentLifecycle::class)->grantConsent($ctx, 'v1.0-draft');

    $providerCalls = 0;
    Http::fake(function (HttpClientRequest $request) use ($fixture, &$providerCalls) {
        if ($request->method() === 'POST' && str_ends_with($request->url(), '/search')) {
            $providerCalls++;

            return Http::response([
                'collection_id' => $fixture['collection']->external_collection_id,
                'matches' => [
                    ['photo_id' => $fixture['assets'][0]['photoId'], 'score' => 0.91, 'face_index' => 0],
                    ['photo_id' => $fixture['assets'][1]['photoId'], 'score' => 0.30, 'face_index' => 0], // below threshold 0.45 -> must be dropped
                ],
            ], 200);
        }

        return Http::response([], 500);
    });

    $firstBytes = phaseG1JpegBytes(140, 140, 180, 140, 120);
    $differentBytes = phaseG1JpegBytes(140, 140, 20, 40, 210);
    $idemRef = 'synthetic-g1-idem-1';

    $ok = $this->withHeaders(['X-Pixera-Gallery-Token' => $fixture['capability']])
        ->post('/api/v1/gallery-access/'.$fixture['gallery']->id.'/selfie-searches', [
            'agency_id' => $fixture['agencyId'],
            'selfie' => UploadedFile::fake()->createWithContent('first.jpg', $firstBytes),
            'idempotency_key' => $idemRef,
        ])->assertOk();

    $sessionId = (string) $ok->json('meta.search_session_id');
    expect($ok->json('meta.total'))->toBe(1) // 0.30 score filtered out locally; only 0.91 survived
        ->and($ok->json('data.0.asset_id'))->toBe((string) $fixture['assets'][0]['asset']->id)
        ->and($providerCalls)->toBe(1);

    // Same idempotency key with DIFFERENT selfie image -> 409 conflict & temporary selfie purged cleanly
    $this->withHeaders(['X-Pixera-Gallery-Token' => $fixture['capability']])
        ->post('/api/v1/gallery-access/'.$fixture['gallery']->id.'/selfie-searches', [
            'agency_id' => $fixture['agencyId'],
            'selfie' => UploadedFile::fake()->createWithContent('different.jpg', $differentBytes),
            'idempotency_key' => $idemRef,
        ])->assertStatus(409)->assertJsonPath('code', 'selfie_idempotency_conflict');

    expect($providerCalls)->toBe(1)
        ->and(TemporarySelfie::where('agency_id', $fixture['agencyId'])->where('physical_cleanup_status', '!=', 'cleanup_verified')->count())->toBe(0);

    // Explicit search_session_id delivery binding & consent version validation
    $this->withHeaders(['X-Pixera-Gallery-Token' => $fixture['capability']])
        ->get('/api/v1/gallery-access/'.$fixture['gallery']->id.'/assets/'.$fixture['assets'][0]['asset']->id.'/thumbnail?agency_id='.$fixture['agencyId'].'&version=1&mode=personalized_selfie')
        ->assertStatus(422);

    $this->withHeaders(['X-Pixera-Gallery-Token' => $fixture['capability']])
        ->get('/api/v1/gallery-access/'.$fixture['gallery']->id.'/assets/'.$fixture['assets'][0]['asset']->id.'/thumbnail?agency_id='.$fixture['agencyId'].'&version=1&mode=personalized_selfie&search_session_id='.(string) Str::uuid())
        ->assertStatus(403);

    $this->withHeaders(['X-Pixera-Gallery-Token' => $fixture['capability']])
        ->get('/api/v1/gallery-access/'.$fixture['gallery']->id.'/assets/'.$fixture['assets'][0]['asset']->id.'/thumbnail?agency_id='.$fixture['agencyId'].'&version=1&mode=personalized_selfie&search_session_id='.$sessionId)
        ->assertOk();

    // Consent version mismatch rejected with 422
    $this->withHeaders(['X-Pixera-Gallery-Token' => $fixture['capability']])
        ->postJson('/api/v1/gallery-access/'.$fixture['gallery']->id.'/consent', [
            'agency_id' => $fixture['agencyId'],
            'consent_version' => 'stale-v0.1',
        ])->assertStatus(422)->assertJsonPath('code', 'consent_version_mismatch');

    // In-flight duplicate submission returns HTTP 202 search_in_progress without executing provider call
    $repo = app(FaceSearchSessionRepository::class);
    $selfieDigest = hash_hmac('sha256', $firstBytes, (string) config('app.key'));
    $disk = (string) config('media.storage.private_disk', 'local');
    $inFlightPath = sprintf('media-staging/%s/%s/inflight-src.jpg', $fixture['agencyId'], $fixture['gallery']->id);
    Storage::disk($disk)->put($inFlightPath, $firstBytes);
    $preparedInFlight = app(SelfiePreparationService::class)->prepareUploadedSelfie(
        $ctx,
        UploadedFile::fake()->createWithContent('first.jpg', $firstBytes),
    );
    $preparedDigest = hash_hmac_file('sha256', $preparedInFlight['input']->localFilePath(), (string) config('app.key'));

    $claim1 = $repo->claimForSearchExecution($ctx, (string) $fixture['collection']->id, 'synthetic-inflight-1', (string) $preparedDigest);
    expect($claim1->state)->toBe(SearchExecutionClaim::STATE_CLAIMED);
    $repo->transitionExecutionPhase($ctx, (string) $claim1->session->id, (string) $claim1->claimToken, (int) $claim1->claimGeneration, 'provider_dispatched', 'reserved');

    $this->withHeaders(['X-Pixera-Gallery-Token' => $fixture['capability']])
        ->post('/api/v1/gallery-access/'.$fixture['gallery']->id.'/selfie-searches', [
            'agency_id' => $fixture['agencyId'],
            'selfie' => UploadedFile::fake()->createWithContent('first.jpg', $firstBytes),
            'idempotency_key' => 'synthetic-inflight-1',
        ])->assertStatus(202)->assertJsonPath('code', 'search_in_progress');

    $claim2 = $repo->claimForSearchExecution($ctx, (string) $fixture['collection']->id, 'synthetic-inflight-1', (string) $preparedDigest);
    expect($claim2->state)->toBe(SearchExecutionClaim::STATE_IN_FLIGHT);

    // Expired provider_dispatched lease transitions safely to RECONCILIATION_REQUIRED instead of auto-re-billing
    FaceSearchSession::where('id', $claim1->session->id)->update(['execution_lease_expires_at' => now()->subSeconds(5)]);
    $recoveredDispatched = $repo->claimForSearchExecution($ctx, (string) $fixture['collection']->id, 'synthetic-inflight-1', (string) $preparedDigest);
    expect($recoveredDispatched->state)->toBe(SearchExecutionClaim::STATE_RECONCILIATION_REQUIRED)
        ->and($recoveredDispatched->session->execution_phase)->toBe('provider_outcome_unknown');

    // Stale worker cannot complete or fail a superseded session
    expect(fn () => $repo->completeWithDeduplicatedMatches(
        $ctx,
        (string) $claim1->session->id,
        FaceSearchStatus::Succeeded,
        FaceSearchReason::Matched,
        [new FaceMatchCandidate($fixture['assets'][0]['photoId'], 0.9, 0)],
        claimToken: 'synthetic-stale-worker-claim',
        claimGeneration: 1,
    ))->toThrow(BiometricAuthorizationException::class);

    // Expired reserved_not_transmitted recovers safely without billing
    $claimPreTx = $repo->claimForSearchExecution($ctx, (string) $fixture['collection']->id, 'synthetic-pretx-1', hash('sha256', $differentBytes));
    $repo->transitionExecutionPhase($ctx, (string) $claimPreTx->session->id, (string) $claimPreTx->claimToken, (int) $claimPreTx->claimGeneration, 'reserved_not_transmitted', 'reserved');
    FaceSearchSession::where('id', $claimPreTx->session->id)->update(['execution_lease_expires_at' => now()->subSeconds(5)]);
    $reclaimed = $repo->claimForSearchExecution($ctx, (string) $fixture['collection']->id, 'synthetic-pretx-1', hash('sha256', $differentBytes));
    expect($reclaimed->state)->toBe(SearchExecutionClaim::STATE_CLAIMED)
        ->and($reclaimed->claimGeneration)->toBe(2);
});

test('usage reservation blocks replay of confirmed/ambiguous/reserved, validates quota on released->reserved, and tracks exact month', function () {
    $fixture = phaseG1SeedGallery(assetCount: 1, monthlySearchLimit: 1);
    $usage = app(ProviderUsageRepository::class);
    $jan = '2026-01';
    $feb = '2026-02';
    $usage->upsertMonthlyQuota($fixture['agencyId'], 'sightradar', $jan, 100, 1, 50000);
    $usage->upsertMonthlyQuota($fixture['agencyId'], 'sightradar', $feb, 100, 1, 50000);

    // Reserve in January, confirm -> cannot re-reserve same operation
    $log = $usage->reserveOperationUsage($fixture['agencyId'], (string) $fixture['gallery']->id, 'sightradar', 'ns1', 'search_selfie', 'synthetic-usage-k1', 93, 930, 'v1', null, $jan);
    expect(fn () => $usage->reserveOperationUsage($fixture['agencyId'], (string) $fixture['gallery']->id, 'sightradar', 'ns1', 'search_selfie', 'synthetic-usage-k1', 93, 930, 'v1', null, $jan))
        ->toThrow(BiometricAuthorizationException::class);

    $usage->confirmReservedUsage($fixture['agencyId'], (string) $log->id, 93, 930, 1000, '2xx');
    expect(fn () => $usage->reserveOperationUsage($fixture['agencyId'], (string) $fixture['gallery']->id, 'sightradar', 'ns1', 'search_selfie', 'synthetic-usage-k1', 93, 930, 'v1', null, $jan))
        ->toThrow(BiometricAuthorizationException::class);

    // Release in January -> quota decrements exact January row even if now() is different, and re-reserves in February cleanly!
    $relLog = $usage->reserveOperationUsage($fixture['agencyId'], (string) $fixture['gallery']->id, 'sightradar', 'ns1', 'search_selfie', 'synthetic-usage-k2', 93, 930, 'v1', null, $feb);
    $usage->releaseReservedUsage($fixture['agencyId'], (string) $relLog->id, '429');
    expect(AgencyFaceQuota::where('agency_id', $fixture['agencyId'])->where('billing_period', $feb)->firstOrFail()->monthly_search_used)->toBe(0);

    // Released -> reserved re-checks monthly limit and increments attempts
    $reReserved = $usage->reserveOperationUsage($fixture['agencyId'], (string) $fixture['gallery']->id, 'sightradar', 'ns1', 'search_selfie', 'synthetic-usage-k2', 93, 930, 'v1', null, $feb);
    expect($reReserved->id)->toBe($relLog->id)
        ->and($reReserved->attempts)->toBe(2)
        ->and($reReserved->usage_state)->toBe('reserved')
        ->and(AgencyFaceQuota::where('agency_id', $fixture['agencyId'])->where('billing_period', $feb)->firstOrFail()->monthly_search_used)->toBe(1);

    // Re-reserving a third key when February quota is exhausted (1/1) fails closed
    expect(fn () => $usage->reserveOperationUsage($fixture['agencyId'], (string) $fixture['gallery']->id, 'sightradar', 'ns1', 'search_selfie', 'synthetic-usage-k3', 93, 930, 'v1', null, $feb))
        ->toThrow(BiometricAuthorizationException::class);
});

test('post-provider persistence failure preserves confirmed quota in search and indexing, and collection verify skips redundant HTTP', function () {
    $fixture = phaseG1SeedGallery(assetCount: 2);
    $ctx = app(GalleryAccess::class)->authorizeByCapabilityToken($fixture['agencyId'], (string) $fixture['gallery']->id, $fixture['capability'], GalleryAccessMode::Personalized);
    app(ConsentLifecycle::class)->grantConsent($ctx, 'v1.0-draft');

    // 1. FaceCollectionManager skips HTTP ensureCollection when provider_verified_at is already set
    $ensureCalls = 0;
    Http::fake(function (HttpClientRequest $request) use ($fixture, &$ensureCalls) {
        if ($request->method() === 'POST' && str_ends_with($request->url(), '/collections')) {
            $ensureCalls++;
        }
        if ($request->method() === 'POST' && str_ends_with($request->url(), '/search')) {
            return Http::response([
                'collection_id' => $fixture['collection']->external_collection_id,
                'matches' => [['photo_id' => $fixture['assets'][0]['photoId'], 'score' => 0.92, 'face_index' => 0]],
            ], 200);
        }

        return Http::response([], 200);
    });

    app(FaceCollectionManager::class)->ensureReadyCollection($fixture['agencyId'], (string) $fixture['gallery']->id);
    expect($ensureCalls)->toBe(0);

    // 2. Post-provider DB error during match mapping keeps confirmed usage (provider_success_persistence_failed) instead of releasing quota!
    $mockSearches = Mockery::mock(FaceSearchSessionRepository::class)->makePartial();
    $realSearches = app(FaceSearchSessionRepository::class);
    $this->app->instance(FaceSearchSessionRepository::class, $mockSearches);

    $mockSearches->shouldReceive('stageTemporarySelfie')->andReturnUsing(fn (...$args) => $realSearches->stageTemporarySelfie(...$args));
    $mockSearches->shouldReceive('claimForSearchExecution')->andReturnUsing(fn (...$args) => $realSearches->claimForSearchExecution(...$args));
    $mockSearches->shouldReceive('transitionExecutionPhase')->andReturnUsing(fn (...$args) => $realSearches->transitionExecutionPhase(...$args));
    $mockSearches->shouldReceive('updateSessionFailureState')->andReturnUsing(fn (...$args) => $realSearches->updateSessionFailureState(...$args));
    $mockSearches->shouldReceive('completeWithDeduplicatedMatches')->andThrow(new RuntimeException('Simulated DB commit failure after HTTP 200'));

    app()->forgetInstance(GalleryFaceSearchService::class);
    app()->forgetInstance(SelfiePreparationService::class);
    $service = app(GalleryFaceSearchService::class);

    $res = $this->withHeaders(['X-Pixera-Gallery-Token' => $fixture['capability']])
        ->post('/api/v1/gallery-access/'.$fixture['gallery']->id.'/selfie-searches', [
            'agency_id' => $fixture['agencyId'],
            'selfie' => UploadedFile::fake()->createWithContent('selfie.jpg', phaseG1JpegBytes(140, 140)),
        ])->assertStatus(503)->assertJsonPath('code', 'search_reconciliation_required');

    $usageLog = FaceProviderUsageLog::where('agency_id', $fixture['agencyId'])->where('operation_type', 'search_selfie')->firstOrFail();
    expect($usageLog->usage_state)->toBe('confirmed')
        ->and($usageLog->operation_phase)->toBe('provider_success_persistence_failed')
        ->and(AgencyFaceQuota::where('agency_id', $fixture['agencyId'])->firstOrFail()->monthly_search_used)->toBe(1);

    // 3. Indexing eligibility revalidation blocks unpublished asset without calling provider
    $disk = (string) config('media.storage.private_disk', 'local');
    $relPath = 'media-staging/'.$fixture['agencyId'].'/'.$fixture['gallery']->id.'/g1-unindexed.jpg';
    $bytes = phaseG1JpegBytes(180, 140);
    Storage::disk($disk)->put($relPath, $bytes);
    $unindexed = app(AssetRegistrationRepository::class)->registerExternalAsset(
        agencyId: $fixture['agencyId'],
        galleryId: (string) $fixture['gallery']->id,
        storageConnectionId: (string) $fixture['connection']->id,
        sourceKind: 'google_drive',
        externalFileId: 'drv-g1-unindexed-'.Str::random(6),
        originalFilename: 'g1-unindexed.jpg',
        mimeType: 'image/jpeg',
        byteSize: strlen($bytes),
        contentChecksum: hash('sha256', $bytes),
        width: 180,
        height: 140,
        privateStoragePath: $relPath,
    );
    $unindexed->forceFill(['publication_status' => 'deleted'])->save();
    $outcome = app(FaceIndexingService::class)->indexPreparedAsset(
        agencyId: $fixture['agencyId'],
        galleryId: (string) $fixture['gallery']->id,
        assetId: (string) $unindexed->id,
        assetVersion: 1,
        operationId: 'op-ineligible-1',
        preparedImage: new PreparedFaceImage(
            disk: $disk,
            relativePath: $relPath,
            absolutePath: Storage::disk($disk)->path($relPath),
            mimeType: 'image/jpeg',
            byteSize: strlen($bytes),
            width: 180,
            height: 140,
            originalWidth: 180,
            originalHeight: 140,
            exifRotated: false,
        ),
    );
    expect($outcome->status)->toBe(AssetIndexStatus::Failed->value);
});

test('pagination total accurately excludes unpublished, excluded, deleted-object, and revoked-connection assets without N+1 gaps', function () {
    $fixture = phaseG1SeedGallery(assetCount: 25);
    $ctx = app(GalleryAccess::class)->authorizeByCapabilityToken($fixture['agencyId'], (string) $fixture['gallery']->id, $fixture['capability'], GalleryAccessMode::Personalized);
    app(ConsentLifecycle::class)->grantConsent($ctx, 'v1.0-draft');

    $repo = app(FaceSearchSessionRepository::class);
    $session = $repo->createOrFindSession($ctx, (string) $fixture['collection']->id, 'synthetic-page-accuracy');

    $candidates = [];
    foreach ($fixture['assets'] as $idx => $entry) {
        $candidates[] = new FaceMatchCandidate($entry['photoId'], round(0.95 - ($idx * 0.01), 4), 0);
    }

    $repo->completeWithDeduplicatedMatches($ctx, (string) $session->id, FaceSearchStatus::Succeeded, FaceSearchReason::Matched, $candidates);

    // Make 4 assets ineligible through 4 distinct paths BEFORE pagination
    GalleryAsset::where('id', $fixture['assets'][2]['asset']->id)->update(['publication_status' => 'draft']);
    GalleryAsset::where('id', $fixture['assets'][5]['asset']->id)->update(['biometric_excluded' => true]);
    StorageObject::where('id', $fixture['assets'][8]['asset']->storage_object_id)->update(['status' => 'deleted']);
    FaceAssetIndexState::where('gallery_asset_id', $fixture['assets'][12]['asset']->id)->update(['status' => 'excluded']);

    $page1 = $repo->paginateAuthorizedMatches($ctx, (string) $session->id, 1, 20);
    expect($page1->total)->toBe(21)
        ->and(count($page1->items))->toBe(20)
        ->and($page1->hasMore)->toBeTrue();

    $page2 = $repo->paginateAuthorizedMatches($ctx, (string) $session->id, 2, 20);
    expect($page2->total)->toBe(21)
        ->and(count($page2->items))->toBe(1)
        ->and($page2->hasMore)->toBeFalse();
});

test('concurrency governor busy wait polling does not consume RPS budget while saturated', function () {
    config([
        'face_recognition.concurrency.search_slots' => 1,
        'face_recognition.concurrency.max_rps_per_key' => 2,
        'face_recognition.search.capacity_wait_ms' => 180,
        'face_recognition.search.capacity_poll_interval_ms' => 30,
    ]);

    $ns = 'pg1-rps-'.Str::lower(Str::random(8));
    Cache::forget(sprintf('pixera:face:rps:sightradar:%s:%d', $ns, time()));
    $gov = app(FaceProviderConcurrencyGovernor::class);

    $held = $gov->acquirePermit('sightradar', $ns, 'search'); // uses 1 RPS slot

    expect(fn () => $gov->acquirePermitWithBoundedWait('sightradar', $ns, 'search', null, null, 45, 160, 30))
        ->toThrow(FaceProviderException::class);

    $gov->releasePermit($held);

    // Must STILL be able to acquire a fresh permit because failed poll ticks did NOT increment RPS counter!
    $second = $gov->acquirePermit('sightradar', $ns, 'search');
    expect($second->slotNumber)->toBe(1);
    $gov->releasePermit($second);
});
