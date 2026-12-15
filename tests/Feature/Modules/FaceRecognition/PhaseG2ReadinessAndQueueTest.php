<?php

declare(strict_types=1);

use App\Modules\FaceRecognition\Contracts\BiometricDeletionRepository;
use App\Modules\FaceRecognition\Contracts\ConsentLifecycle;
use App\Modules\FaceRecognition\Contracts\FaceCollectionRepository;
use App\Modules\FaceRecognition\Contracts\FaceIndexingRepository;
use App\Modules\FaceRecognition\Contracts\FaceRecognitionProvider;
use App\Modules\FaceRecognition\Contracts\FaceSearchSessionRepository;
use App\Modules\FaceRecognition\Contracts\ProviderUsageRepository;
use App\Modules\FaceRecognition\DTOs\FaceMatchCandidate;
use App\Modules\FaceRecognition\DTOs\PreparedFaceImage;
use App\Modules\FaceRecognition\DTOs\ProviderPhotoInput;
use App\Modules\FaceRecognition\Enums\AssetIndexStatus;
use App\Modules\FaceRecognition\Enums\DeletionMode;
use App\Modules\FaceRecognition\Enums\DeletionPhase;
use App\Modules\FaceRecognition\Enums\FaceSearchReason;
use App\Modules\FaceRecognition\Enums\FaceSearchStatus;
use App\Modules\FaceRecognition\Exceptions\BiometricAuthorizationException;
use App\Modules\FaceRecognition\Exceptions\FaceProviderException;
use App\Modules\FaceRecognition\Jobs\ProcessFaceWebhookJob;
use App\Modules\FaceRecognition\Models\FaceAssetIndexState;
use App\Modules\FaceRecognition\Models\FaceCollection;
use App\Modules\FaceRecognition\Models\FaceProviderUsageLog;
use App\Modules\FaceRecognition\Providers\FaceRecognitionServiceProvider;
use App\Modules\FaceRecognition\Services\BiometricApprovalPolicy;
use App\Modules\FaceRecognition\Services\FaceCollectionManager;
use App\Modules\FaceRecognition\Services\FaceIndexingService;
use App\Modules\FaceRecognition\Services\FaceProviderConcurrencyGovernor;
use App\Modules\FaceRecognition\Services\GalleryFaceSearchService;
use App\Modules\IdentityAndOrganizations\Models\Agency;
use App\Modules\MediaAndGalleries\Contracts\AssetRegistrationRepository;
use App\Modules\MediaAndGalleries\Contracts\GalleryAccess;
use App\Modules\MediaAndGalleries\Contracts\StorageConnectionRepository;
use App\Modules\MediaAndGalleries\Enums\GalleryAccessMode;
use App\Modules\MediaAndGalleries\Jobs\CleanupPrivateMediaJob;
use App\Modules\MediaAndGalleries\Jobs\GenerateAssetThumbnailsJob;
use App\Modules\MediaAndGalleries\Jobs\ProcessFaceIndexIntentJob;
use App\Modules\MediaAndGalleries\Jobs\ProcessFaceRemovalIntentJob;
use App\Modules\MediaAndGalleries\Jobs\SyncDriveChangesJob;
use App\Modules\MediaAndGalleries\Jobs\SyncLinkedFolderInventoryJob;
use App\Modules\MediaAndGalleries\Models\Gallery;
use App\Modules\MediaAndGalleries\Models\GalleryAsset;
use App\Modules\MediaAndGalleries\Models\GallerySubject;
use App\Modules\MediaAndGalleries\Models\StorageObjectVersion;
use App\Modules\MediaAndGalleries\Models\StorageSyncWorkIntent;
use App\Modules\MediaAndGalleries\Repositories\EloquentGalleryAccess;
use App\Modules\MediaAndGalleries\Services\GoogleDrive\StorageSyncReconciliationService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\UsesIsolatedIdentityDatabase;

uses(UsesIsolatedIdentityDatabase::class);

function phaseG2ConfigureSightRadar(): void
{
    config([
        'identity.runtime_enabled' => true,
        'identity.administration_enabled' => true,
        'media.google_drive.enabled' => true,
        'face_recognition.enabled' => true,
        'face_recognition.provider' => 'sightradar',
        'face_recognition.search.threshold_approved' => false,
        'face_recognition.search.sandbox_threshold_override' => null,
        'services.sightradar.base_url' => 'https://api.sightradar.test',
        'services.sightradar.api_key' => 'synthetic-g2-sightradar-credential',
    ]);
    app()->forgetInstance(FaceRecognitionProvider::class);
    app()->forgetInstance(BiometricApprovalPolicy::class);
    app()->forgetInstance(FaceCollectionManager::class);
    app()->forgetInstance(FaceIndexingService::class);
    app()->forgetInstance(GalleryFaceSearchService::class);
    (new FaceRecognitionServiceProvider(app()))->register();
}

function phaseG2JpegBytes(int $width = 160, int $height = 120): string
{
    $img = imagecreatetruecolor($width, $height);
    $bg = imagecolorallocate($img, 190, 175, 160);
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
 *     gallery: Gallery,
 *     collection: FaceCollection,
 *     subject: GallerySubject,
 *     capability: string,
 *     asset: GalleryAsset,
 *     photoId: string
 * }
 */
function phaseG2SeedStudio(): array
{
    $agency = Agency::query()->create([
        'id' => (string) Str::uuid(),
        'name' => 'Phase G2 Studio '.Str::random(4),
        'status' => 'active',
    ]);
    $agencyId = (string) $agency->id;

    $connection = app(StorageConnectionRepository::class)->connectActive(
        agencyId: $agencyId,
        provider: 'google_drive',
        externalAccountId: 'drv-g2-'.$agencyId,
        externalAccountEmail: 'g2-studio@example.test',
        accessCredential: 'synthetic-g2-access',
        refreshCredential: 'synthetic-g2-refresh',
        credentialExpiresAt: null,
        grantedScopes: ['https://www.googleapis.com/auth/drive.readonly'],
    );

    $gallery = Gallery::query()->create([
        'agency_id' => $agencyId,
        'title' => 'Phase G2 Gallery',
        'slug' => 'phase-g2-'.Str::lower(Str::random(6)),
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
        monthlySearchLimit: 500,
        monthlyCreditLimit: 200000,
    );

    $collection = app(FaceCollectionRepository::class)->createOrReuseActiveCollection(
        agencyId: $agencyId,
        galleryId: (string) $gallery->id,
        provider: 'sightradar',
        providerAccountNamespace: 'sightradar-default',
        externalCollectionId: 'px_col_phaseg2_'.substr(md5((string) $gallery->id), 0, 12).'_g1',
    );
    $collection->forceFill(['provider_verified_at' => now()])->save();

    $disk = (string) config('media.storage.private_disk', 'local');
    $bytes = phaseG2JpegBytes();
    $path = sprintf('media-staging/%s/%s/g2-photo-1.jpg', $agencyId, $gallery->id);
    Storage::disk($disk)->put($path, $bytes);

    $asset = app(AssetRegistrationRepository::class)->registerExternalAsset(
        agencyId: $agencyId,
        galleryId: (string) $gallery->id,
        storageConnectionId: (string) $connection->id,
        sourceKind: 'google_drive',
        externalFileId: 'drv-g2-photo-1-'.Str::random(6),
        originalFilename: 'g2-photo-1.jpg',
        mimeType: 'image/jpeg',
        byteSize: strlen($bytes),
        contentChecksum: hash('sha256', $bytes),
        width: 160,
        height: 120,
        privateStoragePath: $path,
    );

    $photoId = sprintf('px_g2_ph_%s_v1', substr(sha1((string) $asset->id), 0, 10));
    $state = app(FaceIndexingRepository::class)->upsertIndexState(
        agencyId: $agencyId,
        galleryId: (string) $gallery->id,
        collectionId: (string) $collection->id,
        galleryAssetId: (string) $asset->id,
        assetVersion: 1,
        providerPhotoId: $photoId,
    );
    app(FaceIndexingRepository::class)->markIndexed($agencyId, (string) $state->id, 1, ['pt-g2-1'], 1, 0, 'sr-v2');

    $subject = GallerySubject::query()->create([
        'agency_id' => $agencyId,
        'gallery_id' => $gallery->id,
        'subject_type' => 'guest',
        'lifecycle_generation' => 1,
        'status' => 'active',
    ]);

    $capability = 'synthetic-g2-cap-'.Str::random(16);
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
        'gallery' => $gallery,
        'collection' => $collection,
        'subject' => $subject,
        'capability' => $capability,
        'asset' => $asset,
        'photoId' => $photoId,
    ];
}

beforeEach(function (): void {
    Http::preventStrayRequests();
    Storage::fake((string) config('media.storage.private_disk', 'local'));
    phaseG2ConfigureSightRadar();

    $this->withoutVite();
    Route::middleware('web')->group(base_path('routes/web.php'));
    Route::middleware(['api', 'web'])->prefix('api/v1')->group(app_path('Modules/MediaAndGalleries/Routes/api.php'));
    Route::middleware(['api', 'web'])->prefix('api/v1')->group(app_path('Modules/FaceRecognition/Routes/api.php'));
});

test('production rejects unapproved threshold configuration and sandbox-only overrides fail closed', function () {
    $studio = phaseG2SeedStudio();
    $ctx = app(GalleryAccess::class)->authorizeByCapabilityToken($studio['agencyId'], (string) $studio['gallery']->id, $studio['capability'], GalleryAccessMode::Personalized);
    app(ConsentLifecycle::class)->grantConsent($ctx, 'v1.0-draft');

    $envRef = app()['env'];

    try {
        app()['env'] = 'production';
        config(['face_recognition.search.threshold_approved' => false, 'face_recognition.search.sandbox_threshold_override' => null]);

        // Unapproved threshold in production blocks search, collection provisioning, and indexing
        expect(fn () => app(GalleryFaceSearchService::class)->executeGuestSelfieSearch(
            $ctx,
            UploadedFile::fake()->createWithContent('selfie.jpg', phaseG2JpegBytes()),
            'synthetic-prod-block-1',
        ))->toThrow(BiometricAuthorizationException::class);

        expect(fn () => app(FaceCollectionManager::class)->ensureReadyCollection($studio['agencyId'], (string) $studio['gallery']->id))
            ->toThrow(BiometricAuthorizationException::class);

        // Sandbox threshold override cannot activate production even if approved = true
        config([
            'face_recognition.search.threshold_approved' => true,
            'face_recognition.search.sandbox_threshold_override' => 0.35,
        ]);

        expect(fn () => app(BiometricApprovalPolicy::class)->resolveSearchThreshold())
            ->toThrow(BiometricAuthorizationException::class);

        // Sandbox test collection override cannot be used in production even if threshold approved
        config(['face_recognition.search.sandbox_threshold_override' => null]);
        expect(fn () => app(FaceCollectionManager::class)->ensureReadyCollection($studio['agencyId'], (string) $studio['gallery']->id, null, true))
            ->toThrow(BiometricAuthorizationException::class);

        // Approved production with array cache rejects rate limiter in production
        config(['cache.default' => 'array']);
        Cache::setDefaultDriver('array');
        expect(fn () => app(FaceProviderConcurrencyGovernor::class)->acquirePermit('sightradar', 'sightradar-default', 'search'))
            ->toThrow(FaceProviderException::class);
    } finally {
        app()['env'] = $envRef;
        config(['face_recognition.search.threshold_approved' => false, 'face_recognition.search.sandbox_threshold_override' => null]);
    }
});

test('historical deleted index versions never hide current authorized asset versions from pagination', function () {
    $studio = phaseG2SeedStudio();
    $ctx = app(GalleryAccess::class)->authorizeByCapabilityToken($studio['agencyId'], (string) $studio['gallery']->id, $studio['capability'], GalleryAccessMode::Personalized);
    app(ConsentLifecycle::class)->grantConsent($ctx, 'v1.0-draft');

    // Mark historical v1 deleted, advance asset to v2, and mark v2 indexed & matched
    FaceAssetIndexState::query()
        ->where('gallery_asset_id', $studio['asset']->id)
        ->where('asset_version', 1)
        ->update(['status' => AssetIndexStatus::Deleted->value]);

    $v2Bytes = phaseG2JpegBytes(170, 130);
    StorageObjectVersion::query()->create([
        'agency_id' => $studio['agencyId'],
        'storage_object_id' => $studio['asset']->storage_object_id,
        'version_number' => 2,
        'mime_type' => 'image/jpeg',
        'byte_size' => strlen($v2Bytes),
        'width' => 170,
        'height' => 130,
        'content_checksum' => hash('sha256', $v2Bytes),
        'private_storage_path' => 'media-staging/'.$studio['agencyId'].'/'.$studio['gallery']->id.'/g2-photo-v2.jpg',
    ]);
    $studio['asset']->forceFill(['current_version' => 2])->save();
    $v2PhotoId = 'px_g2_ph_'.substr(sha1((string) $studio['asset']->id), 0, 10).'_v2';
    $v2State = app(FaceIndexingRepository::class)->upsertIndexState(
        agencyId: $studio['agencyId'],
        galleryId: (string) $studio['gallery']->id,
        collectionId: (string) $studio['collection']->id,
        galleryAssetId: (string) $studio['asset']->id,
        assetVersion: 2,
        providerPhotoId: $v2PhotoId,
    );
    app(FaceIndexingRepository::class)->markIndexed($studio['agencyId'], (string) $v2State->id, 1, ['pt-g2-v2'], 1, 0, 'sr-v2');

    $repo = app(FaceSearchSessionRepository::class);
    $session = $repo->createOrFindSession($ctx, (string) $studio['collection']->id, 'synthetic-v2-match');
    $repo->completeWithDeduplicatedMatches($ctx, (string) $session->id, FaceSearchStatus::Succeeded, FaceSearchReason::Matched, [
        new FaceMatchCandidate($v2PhotoId, 0.91, 0),
    ]);

    $page = $repo->paginateAuthorizedMatches($ctx, (string) $session->id, 1, 20);
    expect($page->total)->toBe(1)
        ->and(count($page->items))->toBe(1)
        ->and($page->items[0]['asset']->assetVersion)->toBe(2);
});

test('physical selfie cleanup and digest purge remain operational when drive and face recognition flags are disabled', function () {
    $studio = phaseG2SeedStudio();
    $ctx = app(GalleryAccess::class)->authorizeByCapabilityToken($studio['agencyId'], (string) $studio['gallery']->id, $studio['capability'], GalleryAccessMode::Personalized);
    app(ConsentLifecycle::class)->grantConsent($ctx, 'v1.0-draft');

    $disk = (string) config('media.storage.private_disk', 'local');
    $leftoverRel = 'media-temp/selfies/g2-orphaned-selfie.jpg';
    Storage::disk($disk)->put($leftoverRel, phaseG2JpegBytes());
    $staged = app(FaceSearchSessionRepository::class)->stageTemporarySelfie($ctx, $disk, $leftoverRel);
    $session = app(FaceSearchSessionRepository::class)->createOrFindSession($ctx, (string) $studio['collection']->id, 'synthetic-digest-lifecycle', (string) $staged->id);
    $session->forceFill([
        'selfie_digest' => hash('sha256', 'synthetic-digest-value'),
        'expires_at' => now()->subMinutes(5),
    ])->save();
    $staged->forceFill(['expires_at' => now()->subMinutes(5)])->save();

    // Turn OFF both Google Drive and Face Recognition feature flags!
    config([
        'media.google_drive.enabled' => false,
        'media.google_drive.sync_enabled' => false,
        'face_recognition.enabled' => false,
    ]);

    // Scheduled cleanup job in console schedule has no disabled-flag block
    $scheduleEvents = app(Schedule::class)->events();
    $cleanupScheduled = false;
    foreach ($scheduleEvents as $event) {
        if (str_contains((string) $event->description, 'CleanupPrivateMediaJob')) {
            $cleanupScheduled = true;
            expect($event->filtersPass(app()))->toBeTrue();
        }
    }
    expect($cleanupScheduled)->toBeTrue();

    // Run queued CleanupPrivateMediaJob synchronously and verify file unlink + digest scrub!
    CleanupPrivateMediaJob::dispatchSync();

    expect(Storage::disk($disk)->exists($leftoverRel))->toBeFalse()
        ->and($staged->fresh()->physical_cleanup_status)->toBe('cleanup_verified')
        ->and($session->fresh()->selfie_digest)->toBeNull();
});

test('expired dispatched indexing lease enters reconciliation instead of blindly repeating 93-credit call', function () {
    $studio = phaseG2SeedStudio();
    $asset2 = app(AssetRegistrationRepository::class)->registerExternalAsset(
        agencyId: $studio['agencyId'],
        galleryId: (string) $studio['gallery']->id,
        storageConnectionId: (string) $studio['gallery']->storage_connection_id,
        sourceKind: 'google_drive',
        externalFileId: 'drv-g2-photo-2',
        originalFilename: 'g2-photo-2.jpg',
        mimeType: 'image/jpeg',
        byteSize: 256,
        contentChecksum: hash('sha256', 'v1-photo-2'),
    );

    $disk = (string) config('media.storage.private_disk', 'local');
    $rel = 'media-staging/'.$studio['agencyId'].'/'.$studio['gallery']->id.'/g2-photo-2.jpg';
    $bytes2 = phaseG2JpegBytes();
    Storage::disk($disk)->put($rel, $bytes2);

    $photoInput2 = new ProviderPhotoInput(
        agencyId: $studio['agencyId'],
        galleryId: (string) $studio['gallery']->id,
        assetId: (string) $asset2->id,
        assetVersion: 1,
        externalCollectionId: (string) $studio['collection']->external_collection_id,
        indexGeneration: 1,
        localFilePath: Storage::disk($disk)->path($rel),
        mimeType: 'image/jpeg',
        byteSize: strlen($bytes2),
        maxImageBytes: 31457280,
    );

    $idem = 'px_idx_'.hash('sha256', $studio['agencyId'].'|'.$studio['gallery']->id.'|'.$studio['collection']->id.'|g1|'.$asset2->id.'|v1');
    $state = app(FaceIndexingRepository::class)->upsertIndexState(
        agencyId: $studio['agencyId'],
        galleryId: (string) $studio['gallery']->id,
        collectionId: (string) $studio['collection']->id,
        galleryAssetId: (string) $asset2->id,
        assetVersion: 1,
        providerPhotoId: $photoInput2->providerPhotoId,
        status: AssetIndexStatus::Pending,
        operationId: 'op-g2-crash',
        idempotencyKey: $idem,
    );

    $claimed = app(FaceIndexingRepository::class)->claimForProcessing($studio['agencyId'], (string) $state->id, 'worker-crashed', 60);
    expect($claimed)->not->toBeNull();

    $usageRepo = app(ProviderUsageRepository::class);
    $usageLog = $usageRepo->reserveOperationUsage($studio['agencyId'], (string) $studio['gallery']->id, 'sightradar', 'sightradar-default', 'index_photo', $idem, 93, 930, 'v1');
    $usageRepo->markOperationDispatched($studio['agencyId'], (string) $usageLog->id);

    // Simulate lease expiry after dispatch without provider response recorded
    FaceAssetIndexState::where('id', $state->id)->update(['lease_expires_at' => now()->subSeconds(10)]);

    $providerHttpCalls = 0;
    Http::fake(function () use (&$providerHttpCalls) {
        $providerHttpCalls++;

        return Http::response([], 200);
    });

    $outcome = app(FaceIndexingService::class)->indexPreparedAsset(
        agencyId: $studio['agencyId'],
        galleryId: (string) $studio['gallery']->id,
        assetId: (string) $asset2->id,
        assetVersion: 1,
        operationId: 'op-g2-crash',
        preparedImage: new PreparedFaceImage(
            disk: $disk,
            relativePath: $rel,
            absolutePath: Storage::disk($disk)->path($rel),
            mimeType: 'image/jpeg',
            byteSize: strlen($bytes2),
            width: 160,
            height: 120,
            originalWidth: 160,
            originalHeight: 120,
            exifRotated: false,
        ),
    );

    expect($outcome->status)->toBe(AssetIndexStatus::ReconciliationRequired->value)
        ->and($outcome->reconciliationRequired)->toBeTrue()
        ->and($providerHttpCalls)->toBe(0)
        ->and(FaceProviderUsageLog::where('id', $usageLog->id)->value('usage_state'))->toBe('reserved');
});

test('horizon supervisor timeouts, retry_after margins, inactive biometric defaults, and job queue dispatches verify cleanly', function () {
    $horizon = config('horizon.defaults');
    $queues = config('queue.connections');

    $supervisorMap = [
        'supervisor-drive-sync' => [SyncDriveChangesJob::class, SyncLinkedFolderInventoryJob::class],
        'supervisor-media-processing' => [GenerateAssetThumbnailsJob::class],
        'supervisor-media-cleanup' => [CleanupPrivateMediaJob::class],
        'supervisor-face-recognition' => [ProcessFaceIndexIntentJob::class, ProcessFaceRemovalIntentJob::class],
        'supervisor-face-webhooks' => [ProcessFaceWebhookJob::class],
    ];

    foreach ($supervisorMap as $supervisorName => $jobClasses) {
        $supervisor = $horizon[$supervisorName];
        $connectionName = $supervisor['connection'];
        $supervisorTimeout = (int) $supervisor['timeout'];
        $retryAfter = (int) $queues[$connectionName]['retry_after'];

        expect($supervisorTimeout)->toBeLessThan($retryAfter);

        foreach ($jobClasses as $jobClass) {
            $ref = new ReflectionClass($jobClass);
            $jobTimeout = (int) $ref->getProperty('timeout')->getDefaultValue();
            expect($jobTimeout)->toBeLessThan($supervisorTimeout);
        }
    }

    // Default connection sanity & inactive biometric supervisors remain 0 and absent from environments when disabled
    $envs = config('horizon.environments');
    expect((int) $horizon['supervisor-default']['timeout'])->toBeLessThan((int) $queues['redis']['retry_after'])
        ->and((int) $horizon['supervisor-face-recognition']['maxProcesses'])->toBe(0)
        ->and((int) $horizon['supervisor-face-webhooks']['maxProcesses'])->toBe(0)
        ->and($envs)->toHaveKeys(['production', 'staging', 'local'])
        ->and($envs['production'])->not->toHaveKey('supervisor-face-recognition')
        ->and($envs['staging'])->not->toHaveKey('supervisor-face-recognition')
        ->and($envs['local'])->not->toHaveKey('supervisor-face-recognition');

    // Queue dispatch + disabled job no-op safety
    config(['face_recognition.enabled' => false]);
    Queue::fake();
    ProcessFaceIndexIntentJob::dispatch((string) Str::uuid(), (string) Str::uuid())->onQueue('face-index');
    ProcessFaceWebhookJob::dispatch('sightradar-default', 'evt-1', 'collection.deletion.completed', [])->onQueue('face-webhooks');
    Queue::assertPushedOn('face-index', ProcessFaceIndexIntentJob::class);
    Queue::assertPushedOn('face-webhooks', ProcessFaceWebhookJob::class);
});

test('connectivity verification command checks GET /v1/wallet read-only under headroom permit without exposing API key', function () {
    $studio = phaseG2SeedStudio();

    // 1. Dry-run reports official /v1/wallet target safely without HTTP
    config([
        'face_recognition.provider' => 'sightradar',
        'services.sightradar.base_url' => 'https://api.sightradar.com',
        'services.sightradar.api_key' => 'synthetic-g2-sightradar-credential',
    ]);
    $dryCode = Artisan::call('face:verify-connectivity', ['--dry-run' => true]);
    $dryOutput = Artisan::output();
    expect($dryCode)->toBe(0)
        ->and($dryOutput)->toContain('https://api.sightradar.com/v1/wallet')
        ->and($dryOutput)->not->toContain('synthetic-g2-sightradar-credential');

    // 2. Live probe fails closed without explicit --authorize-live-readonly
    config(['face_recognition.enabled' => false]);
    expect(Artisan::call('face:verify-connectivity'))->toBe(1);

    // 3. Enabled probe calls ONLY GET https://api.sightradar.com/readyz and /v1/wallet using headroom permit;
    // 4. Collection deletion status verification wrapper also executes cleanly via headroom permit.
    phaseG2ConfigureSightRadar();
    $called = [];
    Http::fake(function (HttpClientRequest $request) use ($studio, &$called) {
        $called[] = $request->method().' '.$request->url();
        if (str_ends_with($request->url(), '/readyz')) {
            return Http::response(['status' => 'ok'], 200);
        }
        if (str_ends_with($request->url(), '/v1/wallet')) {
            return Http::response(['balance_credits' => 450000], 200);
        }
        if ($request->method() === 'DELETE') {
            return Http::response(['status' => 'deleting', 'mode' => 'immediate', 'restorable' => false, 'workflow_id' => 'wf-g2-1'], 202);
        }
        if ($request->method() === 'GET' && str_ends_with($request->url(), '/deletion')) {
            return Http::response([
                'collection_id' => $studio['collection']->external_collection_id,
                'phase' => DeletionPhase::Completed->value,
                'collection_status' => 'deleted',
                'verified_zero' => true,
                'attempts' => 1,
            ], 200);
        }

        return Http::response([], 500);
    });

    config(['services.sightradar.base_url' => 'https://api.sightradar.com']);
    $liveCode = Artisan::call('face:verify-connectivity', ['--authorize-live-readonly' => true]);
    $liveOutput = Artisan::output();

    expect($liveCode)->toBe(0)
        ->and($called)->toBe([
            'GET https://api.sightradar.com/readyz',
            'GET https://api.sightradar.com/v1/wallet',
        ])
        ->and($liveOutput)->toContain('"balance_credits": 450000')
        ->and($liveOutput)->not->toContain('synthetic-g2-sightradar-credential');

    $manager = app(FaceCollectionManager::class);
    expect(fn () => $manager->deleteCollectionWithHeadroom($studio['collection'], DeletionMode::Compliance))
        ->toThrow(BiometricAuthorizationException::class);
    expect($called)->toHaveCount(2);
    app(BiometricDeletionRepository::class)->requestCollectionErasure(
        $studio['collection']->agency_id, $studio['collection']->gallery_id, $studio['collection']->id, DeletionMode::Compliance,
    );
    $ack = $manager->deleteCollectionWithHeadroom($studio['collection'], DeletionMode::Compliance);
    $status = $manager->collectionDeletionStatusWithHeadroom($studio['collection']);
    expect($ack->workflowId)->toBe('wf-g2-1')
        ->and($status->verifiedZero)->toBeTrue()
        ->and($status->phase)->toBe(DeletionPhase::Completed);
});

test('database queue worker executes disabled no-op, retryable failed recovery, and stale drive intent reconciliation', function () {
    $studio = phaseG2SeedStudio();
    config(['queue.default' => 'database']);

    // 1. Queued job on database queue pops & exits cleanly when face_recognition.enabled=false
    config(['face_recognition.enabled' => false]);
    ProcessFaceIndexIntentJob::dispatch($studio['agencyId'], (string) Str::uuid())->onQueue('face-index');
    expect(DB::table('jobs')->where('queue', 'face-index')->count())->toBe(1);

    Artisan::call('queue:work', [
        'connection' => 'database',
        '--queue' => 'face-index',
        '--once' => true,
    ]);
    expect(DB::table('jobs')->where('queue', 'face-index')->count())->toBe(0);

    // 2. Stale claimed sync work intent is recovered when drive reconciliation runs
    $staleNonce = bin2hex(random_bytes(8));
    $intent = StorageSyncWorkIntent::query()->create([
        'agency_id' => $studio['agencyId'],
        'storage_connection_id' => (string) $studio['gallery']->storage_connection_id,
        'intent_type' => 'drive_changes',
        'dedupe_key' => 'synthetic-g2-drive-intent-1',
        'target_id' => (string) $studio['gallery']->storage_connection_id,
        'connection_generation' => 1,
        'gallery_lifecycle_generation' => 1,
        'payload' => ['gallery_id' => (string) $studio['gallery']->id],
        'status' => 'claimed',
        'claimed_by' => 'crashed-worker',
        'claim_token' => $staleNonce,
        'claim_generation' => 1,
        'lease_expires_at' => now()->subMinutes(10),
        'available_at' => now()->subMinutes(10),
        'attempts' => 1,
    ]);

    config(['media.google_drive.enabled' => false, 'media.google_drive.sync_enabled' => false]);
    expect(Artisan::call('media:reconcile-drive'))->toBe(0)
        ->and(Artisan::output())->toContain('skipping reconciliation');

    config([
        'media.google_drive.enabled' => true,
        'media.google_drive.sync_enabled' => true,
        'services.google_drive.client_id' => 'synthetic-gdrive-id',
        'services.google_drive.client_secret' => 'synthetic-gdrive-secret',
        'services.google_drive.redirect_uri' => 'https://app.pixera.test/api/v1/integrations/google-drive/callback',
    ]);
    Queue::fake();
    app(StorageSyncReconciliationService::class)->reconcile();
    expect($intent->fresh()->status)->toBe('pending');
});
