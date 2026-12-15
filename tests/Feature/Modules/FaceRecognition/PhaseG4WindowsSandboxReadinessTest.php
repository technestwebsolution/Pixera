<?php

declare(strict_types=1);

use App\Modules\FaceRecognition\Contracts\BiometricDeletion;
use App\Modules\FaceRecognition\Contracts\ConsentLifecycle;
use App\Modules\FaceRecognition\Contracts\FaceCollectionRepository;
use App\Modules\FaceRecognition\Contracts\FaceIndexingRepository;
use App\Modules\FaceRecognition\Contracts\FaceRecognitionProvider;
use App\Modules\FaceRecognition\Contracts\PersonalizedMatchAuthorizer;
use App\Modules\FaceRecognition\Contracts\ProviderUsageRepository;
use App\Modules\FaceRecognition\DTOs\PreparedFaceImage;
use App\Modules\FaceRecognition\Enums\AssetIndexStatus;
use App\Modules\FaceRecognition\Enums\DeletionPhase;
use App\Modules\FaceRecognition\Exceptions\BiometricAuthorizationException;
use App\Modules\FaceRecognition\Jobs\ProcessFaceWebhookJob;
use App\Modules\FaceRecognition\Models\FaceCollection;
use App\Modules\FaceRecognition\Models\FaceProviderUsageLog;
use App\Modules\FaceRecognition\Models\FaceSandboxRunBudget;
use App\Modules\FaceRecognition\Models\TemporarySelfie;
use App\Modules\FaceRecognition\Providers\FaceRecognitionServiceProvider;
use App\Modules\FaceRecognition\Services\BiometricApprovalPolicy;
use App\Modules\FaceRecognition\Services\BoundedSandboxGuard;
use App\Modules\FaceRecognition\Services\DemoGalleryLifecycleService;
use App\Modules\FaceRecognition\Services\FaceCollectionManager;
use App\Modules\FaceRecognition\Services\FaceIndexingService;
use App\Modules\FaceRecognition\Services\GalleryFaceSearchService;
use App\Modules\FaceRecognition\Services\SelfiePreparationService;
use App\Modules\FaceRecognition\Services\TemporarySelfieCleanupService;
use App\Modules\IdentityAndOrganizations\Models\Agency;
use App\Modules\MediaAndGalleries\Contracts\AssetRegistrationRepository;
use App\Modules\MediaAndGalleries\Contracts\GalleryAccess;
use App\Modules\MediaAndGalleries\Contracts\MediaStorageProvider;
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
use App\Modules\MediaAndGalleries\Models\StorageSyncWorkIntent;
use App\Modules\MediaAndGalleries\Repositories\EloquentGalleryAccess;
use App\Modules\MediaAndGalleries\Repositories\EloquentStorageConnectionRepository;
use App\Modules\MediaAndGalleries\Services\FaceImagePreparationService;
use App\Modules\MediaAndGalleries\Services\GoogleDrive\StorageSyncReconciliationService;
use App\Modules\MediaAndGalleries\Services\PrivateMediaDeliveryService;
use App\Modules\MediaAndGalleries\Services\PrivateThumbnailService;
use App\Modules\MediaAndGalleries\Support\QueueRouting;
use Illuminate\Database\SQLiteConnection;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\UsesIsolatedIdentityDatabase;

uses(UsesIsolatedIdentityDatabase::class);

function phaseG4SyntheticJpegBytes(int $seed = 10, int $width = 180, int $height = 180): string
{
    $img = imagecreatetruecolor($width, $height);
    $bg = imagecolorallocate($img, (60 + $seed * 23) % 255, (120 + $seed * 19) % 255, 195);
    imagefilledrectangle($img, 0, 0, $width - 1, $height - 1, $bg);
    $face = imagecolorallocate($img, 235, 200, 175);
    imagefilledellipse($img, (int) ($width / 2), (int) ($height / 2), 90, 110, $face);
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
 *     connectionId: string,
 *     subject: GallerySubject,
 *     capability: string,
 *     assets: list<array{id: string, checksum: string, path: string}>
 * }
 */
function phaseG4SeedSyntheticStudio(int $assetCount = 2): array
{
    $agency = Agency::query()->create([
        'id' => (string) Str::uuid(),
        'name' => 'Phase G4 Windows Studio '.Str::random(4),
        'status' => 'active',
    ]);
    $agencyId = (string) $agency->id;

    // Active connection record exists for relational integrity; Google Drive stays disabled cleanly.
    $connection = app(StorageConnectionRepository::class)->connectActive(
        agencyId: $agencyId,
        provider: 'google_drive',
        externalAccountId: 'drv-g4-'.$agencyId,
        externalAccountEmail: 'g4-sandbox@example.test',
        accessCredential: 'synthetic-g4-drive-access',
        refreshCredential: 'synthetic-g4-drive-refresh',
        credentialExpiresAt: null,
        grantedScopes: ['https://www.googleapis.com/auth/drive.readonly'],
    );

    $gallery = Gallery::query()->create([
        'agency_id' => $agencyId,
        'title' => 'Phase G4 Synthetic Sandbox Gallery',
        'slug' => 'phase-g4-'.Str::lower(Str::random(6)),
        'status' => 'published',
        'published_at' => now(),
        'full_gallery_enabled' => true,
        'face_recognition_enabled' => true,
        'biometric_indexing_authorized' => true,
        'storage_connection_id' => $connection->id,
    ]);

    $subject = GallerySubject::query()->create([
        'agency_id' => $agencyId,
        'gallery_id' => (string) $gallery->id,
        'subject_type' => 'guest',
        'lifecycle_generation' => 1,
        'status' => 'active',
    ]);

    $capability = 'synthetic-g4-cap-'.Str::random(10);
    app(GalleryAccess::class)->issueGuestGrant(
        $agencyId,
        (string) $gallery->id,
        (string) $subject->id,
        $capability,
        'personalized',
    );

    app(ProviderUsageRepository::class)->upsertMonthlyQuota(
        agencyId: $agencyId,
        provider: 'sightradar',
        billingPeriod: now()->format('Y-m'),
        monthlyIndexLimit: 1000,
        monthlySearchLimit: 500,
        monthlyCreditLimit: 200000,
    );

    $disk = (string) config('media.storage.private_disk', 'local');
    $assets = [];
    for ($i = 1; $i <= $assetCount; $i++) {
        $bytes = phaseG4SyntheticJpegBytes($i);
        $checksum = hash('sha256', $bytes);
        $rel = sprintf('media-staging/%s/%s/syn-photo-%d.jpg', $agencyId, $gallery->id, $i);
        Storage::disk($disk)->put($rel, $bytes);

        $asset = app(AssetRegistrationRepository::class)->registerExternalAsset(
            agencyId: $agencyId,
            galleryId: (string) $gallery->id,
            storageConnectionId: (string) $connection->id,
            sourceKind: 'google_drive',
            externalFileId: 'drv-g4-syn-'.$i.'-'.Str::random(4),
            originalFilename: 'syn-photo-'.$i.'.jpg',
            mimeType: 'image/jpeg',
            byteSize: strlen($bytes),
            contentChecksum: $checksum,
            width: 180,
            height: 180,
            privateStoragePath: $rel,
        );

        $assets[] = [
            'id' => (string) $asset->id,
            'checksum' => $checksum,
            'path' => $rel,
        ];
    }

    return [
        'agencyId' => $agencyId,
        'gallery' => $gallery,
        'connectionId' => (string) $connection->id,
        'subject' => $subject,
        'capability' => $capability,
        'assets' => $assets,
    ];
}

test('windows database queue and cache tables, retry_after margins, after_commit safety, and QueueRouting mappings verify cleanly', function () {
    expect(Schema::hasTable('jobs'))->toBeTrue()
        ->and(Schema::hasTable('failed_jobs'))->toBeTrue()
        ->and(Schema::hasTable('cache'))->toBeTrue()
        ->and(Schema::hasTable('cache_locks'))->toBeTrue()
        ->and(Schema::hasTable('face_sandbox_run_budgets'))->toBeTrue();

    $dbQueue = config('queue.connections.database');
    expect((int) $dbQueue['retry_after'])->toBeGreaterThanOrEqual(180)
        ->and((bool) $dbQueue['after_commit'])->toBeTrue();

    // Every queued job timeout must remain strictly below database retry_after (180s)
    foreach ([
        CleanupPrivateMediaJob::class,
        ProcessFaceWebhookJob::class,
        SyncDriveChangesJob::class,
        SyncLinkedFolderInventoryJob::class,
        GenerateAssetThumbnailsJob::class,
        ProcessFaceIndexIntentJob::class,
        ProcessFaceRemovalIntentJob::class,
    ] as $jobClass) {
        $timeout = (int) (new ReflectionClass($jobClass))->getProperty('timeout')->getDefaultValue();
        expect($timeout)->toBeLessThan((int) $dbQueue['retry_after']);
    }

    config(['queue.default' => 'database', 'cache.default' => 'database']);
    $expectedQueues = [
        'default' => 'default',
        'drive_sync' => 'drive-sync',
        'media_processing' => 'media-processing',
        'media_cleanup' => 'media-cleanup',
        'face_index' => 'face-index',
        'face_webhooks' => 'face-webhooks',
    ];

    foreach ($expectedQueues as $logical => $queueName) {
        expect(QueueRouting::connectionFor($logical))->toBe('database')
            ->and(QueueRouting::queueName($logical))->toBe($queueName);
    }

    // Transaction rollback must prevent queued job persistence thanks to after_commit behavior
    try {
        DB::transaction(static function (): void {
            ProcessFaceIndexIntentJob::dispatch((string) Str::uuid(), (string) Str::uuid())
                ->onConnection(QueueRouting::connectionFor('face_index'))
                ->onQueue(QueueRouting::queueName('face_index'));
            throw new RuntimeException('abort txn');
        });
    } catch (RuntimeException) {
    }
    expect(DB::table('jobs')->count())->toBe(0);

    // Rolled-back inner transaction discarded job; committed inner transaction enqueues job row cleanly
    DB::transaction(static function (): void {
        ProcessFaceIndexIntentJob::dispatch((string) Str::uuid(), (string) Str::uuid())
            ->onConnection(QueueRouting::connectionFor('face_index'))
            ->onQueue(QueueRouting::queueName('face_index'));
    });
    expect(DB::table('jobs')->where('queue', 'face-index')->count())->toBe(1);
});

test('Windows-native functional pipeline executes indexing via database worker, selfie search deduplication, personalized delivery, consent withdrawal, and temp cleanup using synthetic images and HTTP fakes without Drive OAuth', function () {
    $studio = phaseG4SeedSyntheticStudio(2);
    $selfieBytes = phaseG4SyntheticJpegBytes(99, 160, 160);
    $selfieChecksum = hash('sha256', $selfieBytes);
    $preparedImageChecksums = [];
    foreach ($studio['assets'] as $assetInfo) {
        $asset = GalleryAsset::query()
            ->where('agency_id', $studio['agencyId'])
            ->where('gallery_id', $studio['gallery']->id)
            ->where('id', $assetInfo['id'])
            ->firstOrFail();
        $preparedImage = app(FaceImagePreparationService::class)->prepareForAsset(
            $studio['agencyId'],
            (string) $studio['gallery']->id,
            (string) $asset->id,
            (int) $asset->current_version,
            1,
        );
        $preparedImageChecksums[] = hash_file('sha256', $preparedImage->absolutePath) ?: '';
        app(FaceImagePreparationService::class)->cleanupPreparedImage($preparedImage);
    }
    $runId = 'win-g4-run-'.Str::lower(Str::random(6));

    // Google Drive stays DISABLED to prove local synthetic fixtures bypass Drive OAuth safely.
    config([
        'queue.default' => 'database',
        'cache.default' => 'database',
        'identity.runtime_enabled' => true,
        'media.google_drive.enabled' => false,
        'media.google_drive.sync_enabled' => false,
        'face_recognition.enabled' => true,
        'face_recognition.provider' => 'sightradar',
        'face_recognition.execution.mode' => 'bounded-sandbox',
        'face_recognition.indexing.account_namespace' => 'sightradar-default',
        'face_recognition.search.threshold_approved' => false,
        'face_recognition.search.selfie_detection_enabled' => true,
        'face_recognition.search.sandbox_threshold_override' => 0.45,
        'services.sightradar.base_url' => 'https://api.sightradar.test',
        'services.sightradar.api_key' => 'synthetic-g4-sightradar-credential',
        'services.sightradar.test_collection' => 'pixera-demo-g81-test',
        'face_recognition.sandbox.enabled' => true,
        'face_recognition.sandbox.account_namespace' => 'sightradar-default',
        'face_recognition.sandbox.expires_at' => now()->addHours(2)->toIso8601String(),
        'face_recognition.sandbox.run_id' => $runId,
        'face_recognition.sandbox.authorized_run_id' => $runId,
        'face_recognition.sandbox.agency_id' => $studio['agencyId'],
        'face_recognition.sandbox.gallery_id' => (string) $studio['gallery']->id,
        'face_recognition.sandbox.disposable_collection' => 'pixera-demo-g81-test',
        'face_recognition.sandbox.max_indexing_calls' => 10,
        'face_recognition.sandbox.max_search_calls' => 5,
        'face_recognition.sandbox.max_credits' => 1395,
        'face_recognition.sandbox.synthetic_checksum_allowlist' => [
            $studio['assets'][0]['checksum'],
            $studio['assets'][1]['checksum'],
            ...$preparedImageChecksums,
            $selfieChecksum,
        ],
    ]);
    app()->forgetInstance(FaceRecognitionProvider::class);
    app()->forgetInstance(FaceCollectionManager::class);
    app()->forgetInstance(FaceIndexingService::class);
    app()->forgetInstance(GalleryFaceSearchService::class);
    (new FaceRecognitionServiceProvider(app()))->register();

    $providerRequests = [];
    $indexedPhotoIds = [];
    Http::fake(function (HttpClientRequest $request) use (&$providerRequests, &$indexedPhotoIds) {
        $providerRequests[] = $request->method().' '.$request->url();
        if (str_contains($request->url(), 'googleapis.com')) {
            throw new RuntimeException('Google Drive API must never be called for synthetic local fixtures.');
        }
        if ($request->method() === 'GET' && str_contains($request->url(), '/v1/collections/pixera-demo-g81-test') && ! str_ends_with($request->url(), '/deletion')) {
            return Http::response(['detail' => 'not found'], 404);
        }
        if ($request->method() === 'POST' && str_ends_with($request->url(), '/v1/collections')) {
            return Http::response(['collection_id' => 'pixera-demo-g81-test', 'status' => 'active'], 201);
        }
        if ($request->method() === 'POST' && str_contains($request->url(), '/index')) {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            $photoId = (string) ($query['photoId'] ?? '');
            $indexedPhotoIds[] = $photoId;

            return Http::response([
                'collection_id' => 'pixera-demo-g81-test',
                'photo_id' => $photoId,
                'detected_face_count' => 2,
                'indexed' => 2,
                'rejected_face_count' => 0,
                'faces' => [
                    ['face_index' => 0, 'point_id' => 'pt-1', 'det_score' => 0.99],
                    ['face_index' => 1, 'point_id' => 'pt-2', 'det_score' => 0.96],
                ],
                'credits_remaining' => 1498602,
            ], 200);
        }
        if ($request->method() === 'POST' && str_ends_with($request->url(), '/v1/detect')) {
            return Http::response([
                'detected_face_count' => 1,
                'gated_face_count' => 1,
                'faces' => [['face_index' => 0]],
                'credits_remaining' => 1498509,
            ], 200);
        }
        if ($request->method() === 'POST' && str_ends_with($request->url(), '/search')) {
            // Return 2 face hits pointing to the SAME asset[0] + 1 face pointing to asset[1] to verify deduplication.
            return Http::response([
                'collection_id' => 'pixera-demo-g81-test',
                'matches' => [
                    ['photo_id' => $indexedPhotoIds[0], 'face_index' => 0, 'score' => 0.94],
                    ['photo_id' => $indexedPhotoIds[0], 'face_index' => 1, 'score' => 0.87],
                    ['photo_id' => $indexedPhotoIds[1], 'face_index' => 0, 'score' => 0.81],
                ],
                'credits_remaining' => 1498509,
            ], 200);
        }
        if ($request->method() === 'DELETE') {
            return Http::response(['status' => 'deleting', 'mode' => 'immediate', 'restorable' => false, 'workflow_id' => 'wf-g4-1'], 202);
        }
        if ($request->method() === 'GET' && str_ends_with($request->url(), '/deletion')) {
            return Http::response([
                'collection_id' => 'pixera-demo-g81-test',
                'phase' => DeletionPhase::Completed->value,
                'workflow_id' => 'wf-g4-1',
                'collection_status' => 'deleted',
                'verified_zero' => true,
                'attempts' => 1,
            ], 200);
        }

        return Http::response([], 500);
    });

    // 1. Enqueue 2 real face_index_prepare intents and push onto Windows database queue
    $connections = app(EloquentStorageConnectionRepository::class);
    foreach ($studio['assets'] as $idx => $assetInfo) {
        $intent = $connections->enqueueDetailedWorkIntent(
            agencyId: $studio['agencyId'],
            storageConnectionId: $studio['connectionId'],
            intentType: 'face_index_prepare',
            dedupeKey: 'syn-g4-'.$assetInfo['id'].'-v1',
            targetId: $assetInfo['id'],
            assetVersion: 1,
            connectionGeneration: 1,
            galleryLifecycleGeneration: 1,
            payload: [
                'agency_id' => $studio['agencyId'],
                'gallery_id' => (string) $studio['gallery']->id,
                'asset_id' => $assetInfo['id'],
                'asset_version' => 1,
                'connection_generation' => 1,
                'gallery_lifecycle_generation' => 1,
                'operation_id' => 'op-g4-syn-'.$idx,
            ],
        );

        ProcessFaceIndexIntentJob::dispatch($studio['agencyId'], (string) $intent->id)
            ->onConnection(QueueRouting::connectionFor('face_index'))
            ->onQueue(QueueRouting::queueName('face_index'));
    }

    expect(DB::table('jobs')->where('queue', 'face-index')->count())->toBe(2);

    // 2. Run native Windows database worker command across all 6 queues cleanly
    $workerCode = Artisan::call('queue:work', [
        'connection' => 'database',
        '--queue' => 'default,drive-sync,media-processing,media-cleanup,face-index,face-webhooks',
        '--sleep' => 2,
        '--tries' => 1,
        '--stop-when-empty' => true,
    ]);
    $unfinishedIntents = StorageSyncWorkIntent::query()
        ->where('agency_id', $studio['agencyId'])
        ->where('status', '!=', 'completed')
        ->get(['status', 'last_error_code'])
        ->map(static fn (StorageSyncWorkIntent $intent): array => [
            'status' => $intent->status,
            'last_error_code' => $intent->last_error_code,
        ])
        ->all();
    expect($workerCode)->toBe(0)
        ->and($unfinishedIntents)->toBe([])
        ->and(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(0);

    $counts = app(FaceIndexingRepository::class)->galleryStateCounts($studio['agencyId'], (string) $studio['gallery']->id, 0);
    expect($counts['indexed'])->toBe(2);

    // 3. Grant biometric consent, upload synthetic selfie, run real pipeline search & verify deduplication + delivery
    $context = app(GalleryAccess::class)->authorizeByCapabilityToken(
        $studio['agencyId'],
        (string) $studio['gallery']->id,
        $studio['capability'],
        GalleryAccessMode::Personalized,
    );
    app(ConsentLifecycle::class)->grantConsent($context, 'v1.0-draft');

    $selfieFixturePath = tempnam(sys_get_temp_dir(), 'pxg4fixture');
    file_put_contents($selfieFixturePath, $selfieBytes);
    $preparedSelfie = app(SelfiePreparationService::class)->prepareUploadedSelfie(
        $context,
        new UploadedFile($selfieFixturePath, 'synthetic-selfie.jpg', 'image/jpeg', null, true),
    );
    $before = count($providerRequests);
    $wrongOperation = FaceProviderUsageLog::query()->where('operation_type', 'index_photo')->firstOrFail()->replicate();
    $wrongOperation->forceFill([
        'idempotency_key' => 'wrong-operation-detect',
        'usage_state' => 'reserved',
        'operation_phase' => 'provider_dispatched',
    ])->save();
    expect(fn () => app(FaceRecognitionProvider::class)->detectFaces($preparedSelfie['input'], 'wrong-operation-detect'))
        ->toThrow(BiometricAuthorizationException::class, 'No corresponding reserved provider operation');
    expect($providerRequests)->toHaveCount($before);

    $preparedSelfieChecksum = hash_file('sha256', $preparedSelfie['input']->localFilePath()) ?: '';
    @unlink($selfieFixturePath);
    $preparedSelfie['selfie']->forceFill([
        'status' => 'purged',
        'physical_cleanup_status' => 'deletion_requested',
        'purged_at' => now(),
    ])->save();
    app(TemporarySelfieCleanupService::class)->purgeTemporarySelfie($preparedSelfie['selfie']->fresh());
    config([
        'face_recognition.sandbox.synthetic_checksum_allowlist' => array_values(array_unique([
            ...config('face_recognition.sandbox.synthetic_checksum_allowlist'),
            $preparedSelfieChecksum,
        ])),
    ]);

    $tmpSelfiePath = tempnam(sys_get_temp_dir(), 'pxg4selfie');
    file_put_contents($tmpSelfiePath, $selfieBytes);
    $uploadedSelfie = new UploadedFile($tmpSelfiePath, 'synthetic-selfie.jpg', 'image/jpeg', null, true);

    try {
        $searchPage = app(GalleryFaceSearchService::class)->executeGuestSelfieSearch(
            context: $context,
            uploadedSelfie: $uploadedSelfie,
            idempotencyKey: 'g4-selfie-search-1',
        );
    } finally {
        @unlink($tmpSelfiePath);
    }

    // 3 provider hits collapsed into 2 deduplicated assets ordered by highest score
    expect($searchPage->total)->toBe(2)
        ->and($searchPage->items[0]['asset']->assetId)->toBe($studio['assets'][0]['id'])
        ->and((float) $searchPage->items[0]['similarityScore'])->toBe(0.94)
        ->and($searchPage->items[1]['asset']->assetId)->toBe($studio['assets'][1]['id']);

    // Physical temporary selfie file purged automatically
    $selfieRecord = TemporarySelfie::query()->where('agency_id', $studio['agencyId'])->latest('created_at')->first();
    expect($selfieRecord)->not->toBeNull()
        ->and($selfieRecord->status)->toBe('purged')
        ->and(Storage::disk((string) config('media.storage.private_disk', 'local'))->exists((string) $selfieRecord->storage_path))->toBeFalse();

    $secondCapability = 'synthetic-g4-second-grant-'.Str::random(8);
    $galleryAccess = app(EloquentGalleryAccess::class);
    $secondGrant = $galleryAccess->issueGuestGrant(
        $studio['agencyId'],
        (string) $studio['gallery']->id,
        (string) $studio['subject']->id,
        $secondCapability,
        'personalized',
    );
    $secondContext = $galleryAccess->authorizeByCapabilityToken(
        $studio['agencyId'],
        (string) $studio['gallery']->id,
        $secondCapability,
        GalleryAccessMode::Personalized,
    );
    $secondConsent = app(ConsentLifecycle::class)->grantConsent($secondContext, 'v1.0-draft');
    $secondSelfie = TemporarySelfie::query()->create([
        'agency_id' => $studio['agencyId'],
        'gallery_id' => (string) $studio['gallery']->id,
        'subject_id' => (string) $studio['subject']->id,
        'grant_id' => (string) $secondGrant->id,
        'consent_id' => (string) $secondConsent->id,
        'disk' => (string) config('media.storage.private_disk', 'local'),
        'storage_path' => 'biometric-selfies/g4-second-grant.jpg',
        'mime_type' => 'image/jpeg',
        'byte_size' => strlen($selfieBytes),
        'width' => 160,
        'height' => 160,
        'content_checksum' => $selfieChecksum,
        'status' => 'staged',
        'physical_cleanup_status' => 'not_requested',
        'cleanup_attempts' => 0,
        'expires_at' => now()->addMinutes(10),
    ]);

    // 4. Budget ledger must survive cache clearing and reflect 2 indexes + detection + 1 search = 372 credits
    Cache::flush();
    $budgetRow = FaceSandboxRunBudget::query()->where('run_id', $runId)->firstOrFail();
    expect($budgetRow->indexing_calls)->toBe(2)
        ->and($budgetRow->search_calls)->toBe(1)
        ->and($budgetRow->credits_reserved)->toBe(372);

    // 5. Personalized asset authorization succeeds before consent withdrawal, and fails immediately after withdrawal
    $authorizer = app(PersonalizedMatchAuthorizer::class);
    $authorizer->assertAssetAuthorizedForSubject($context, (string) $searchPage->searchSessionId, $studio['assets'][0]['id'], 1);

    app(ConsentLifecycle::class)->withdrawConsent($context, 'guest_request');
    expect($secondSelfie->fresh()->status)->toBe('staged')
        ->and($secondSelfie->fresh()->grant_id)->toBe((string) $secondGrant->id);
    expect(fn () => app(GalleryFaceSearchService::class)->paginateAuthorizedMatches($context, (string) $searchPage->searchSessionId))
        ->toThrow(BiometricAuthorizationException::class);
    expect(fn () => $authorizer->assertAssetAuthorizedForSubject($context, (string) $searchPage->searchSessionId, $studio['assets'][0]['id'], 1))
        ->toThrow(BiometricAuthorizationException::class);

    $privacy = app(BiometricDeletion::class);
    $receipt = $privacy->requestSubjectErasure($context);
    expect($privacy->requestSubjectErasure($context))->toBe($receipt)
        ->and($privacy->deletionStatus($context, $receipt)->verifiedZero)->toBeFalse()
        ->and($secondSelfie->fresh()->status)->toBe('staged')
        ->and($secondGrant->fresh()->revoked_at)->toBeNull();
    expect(fn () => $privacy->deletionStatus($secondContext, $receipt))->toThrow(BiometricAuthorizationException::class);

    // 6. Manual scheduler and cleanup execution verify expired private temp files clean up safely on Windows
    Storage::disk('local')->put('media-temp/g4-orphan-temp.jpg', 'stale');
    touch(Storage::disk('local')->path('media-temp/g4-orphan-temp.jpg'), time() - 7200);
    expect(Artisan::call('media:cleanup-temp'))->toBe(0)
        ->and(Artisan::call('schedule:run'))->toBe(0)
        ->and(Storage::disk('local')->exists('media-temp/g4-orphan-temp.jpg'))->toBeFalse();

    // 7. Disposable sandbox collection cleanup verifies zero remaining
    $collection = FaceCollection::query()->where('agency_id', $studio['agencyId'])->firstOrFail();
    $guard = app(BoundedSandboxGuard::class);
    config(['face_recognition.sandbox.expires_at' => now()->subHour()->toIso8601String()]);
    foreach (['index', 'search'] as $kind) {
        expect(fn () => $guard->reserveRunBudget($kind, 186))->toThrow(BiometricAuthorizationException::class, 'expired');
    }
    expect(fn () => app(BiometricApprovalPolicy::class)->shouldRunSingleFaceDetection())
        ->toThrow(BiometricAuthorizationException::class, 'expired');
    $guard->assertDisposableCollectionOwnershipBeforeCleanup($collection);
    config(['face_recognition.enabled' => false, 'face_recognition.sandbox.enabled' => false, 'face_recognition.execution.mode' => 'disabled']);
    $this->app->detectEnvironment(fn () => 'demo');
    app()->forgetInstance(FaceRecognitionProvider::class);
    app()->forgetInstance(FaceCollectionManager::class);
    $manager = app(FaceCollectionManager::class);
    $before = count($providerRequests);
    expect(fn () => app(DemoGalleryLifecycleService::class)->cleanupDemoGallery())
        ->toThrow(BiometricAuthorizationException::class, 'isolated');
    foreach (['disposable_collection' => 'pixera-test-event-001', 'account_namespace' => 'another', 'agency_id' => (string) Str::uuid(),
        'gallery_id' => (string) Str::uuid(), 'authorized_run_id' => 'wrong-run-id'] as $field => $invalid) {
        $key = 'face_recognition.sandbox.'.$field;
        $original = config($key);
        config([$key => $invalid]);
        expect(fn () => $manager->deleteCollectionWithHeadroom($collection))->toThrow(BiometricAuthorizationException::class);
        expect(fn () => $manager->collectionDeletionStatusWithHeadroom($collection))->toThrow(BiometricAuthorizationException::class);
        config([$key => $original]);
    }
    expect(fn () => $manager->ensureReadyCollection($studio['agencyId'], $collection->gallery_id))->toThrow(BiometricAuthorizationException::class);
    expect(count($providerRequests))->toBe($before);
    // Simulate only the isolated connection metadata. All tables stay on the in-memory test PDO.
    $connection = clone DB::connection();
    $connection->setDatabaseName('pixera_demo');
    (new ReflectionProperty(SQLiteConnection::class, 'config'))->setValue($connection, ['driver' => 'pgsql']);
    $default = DB::getDefaultConnection();
    config(['database.connections.pgsql.database' => 'pixera_demo', 'database.connections.demo_stub' => ['driver' => 'demo_stub']]);
    DB::extend('demo_stub', fn () => $connection);
    DB::setDefaultConnection('demo_stub');
    $demo = app(DemoGalleryLifecycleService::class);
    expect(fn () => $demo->prepareSandboxQuota())->toThrow(BiometricAuthorizationException::class);
    expect($demo->cleanupDemoGallery()['collection_status'])->toBe('pending')
        ->and($collection->fresh()->last_verified_zero_at)->toBeNull()
        ->and($demo->cleanupDemoGallery()['collection_status'])->toBe('verified_zero')
        ->and($demo->cleanupDemoGallery()['collection_status'])->toBe('verified_zero')
        ->and($collection->fresh()->last_verified_zero_at)->not->toBeNull()
        ->and(array_slice($providerRequests, $before))->toHaveCount(2)
        ->and($providerRequests[$before])->toStartWith('DELETE ')
        ->and($providerRequests[$before + 1])->toEndWith('/deletion');
    $this->app->detectEnvironment(fn () => 'sandbox');
    $connection->setDatabaseName('pixera_sandbox');
    config(['database.connections.pgsql.database' => 'pixera_sandbox']);
    $central = config('tenancy.central_connection');
    config(['tenancy.enabled' => true, 'media.tenant_runtime_enabled' => true, 'tenancy.central_connection' => 'demo_stub']);
    expect(fn () => $demo->prepareSandboxQuota())->toThrow(BiometricAuthorizationException::class, 'tenant selection');
    expect(fn () => $demo->cleanupDisposableGallery('sandbox'))->toThrow(BiometricAuthorizationException::class, 'tenant selection');
    $connection->setDatabaseName('ordinary_application');
    expect(fn () => $demo->cleanupDisposableGallery('sandbox'))->toThrow(BiometricAuthorizationException::class, 'isolated');
    expect(count($providerRequests))->toBe($before + 2);
    $connection->setDatabaseName('pixera_sandbox');
    config(['tenancy.enabled' => false, 'media.tenant_runtime_enabled' => false, 'tenancy.central_connection' => $central]);
    expect(fn () => $demo->prepareSandboxQuota())->toThrow(BiometricAuthorizationException::class, 'disabled');
    config([
        'face_recognition.enabled' => true,
        'face_recognition.execution.mode' => 'bounded-sandbox',
        'face_recognition.sandbox.enabled' => true,
        'face_recognition.sandbox.expires_at' => now()->addHour()->toIso8601String(),
        'face_recognition.sandbox.max_indexing_calls' => 7,
        'face_recognition.sandbox.max_search_calls' => 3,
        'face_recognition.sandbox.max_credits' => 1209,
    ]);
    expect(fn () => $demo->prepareSandboxQuota())->toThrow(BiometricAuthorizationException::class, 'Existing quota differs');
    $this->travel(32)->days();
    $demo->prepareSandboxQuota();
    $row = DB::table('agency_face_quotas')->where('agency_id', $studio['agencyId'])->where('billing_period', now('UTC')->format('Y-m'));
    expect($row->first())->toMatchObject(['monthly_index_limit' => 7, 'monthly_search_limit' => 6, 'monthly_credit_limit' => 1209]);
    (clone $row)->update(['monthly_credit_used' => 93]);
    $demo->prepareSandboxQuota();
    expect($row->first()->monthly_credit_used)->toBe(93);
    $this->travelBack();
    DB::setDefaultConnection($default);
    $this->app->detectEnvironment(fn () => 'testing');
});

test('atomic BoundedSandboxGuard resists cache flush, rejects default or unauthorized run IDs, and charges retries and failures', function () {
    $studio = phaseG4SeedSyntheticStudio(1);
    $runId = 'win-g4-retry-'.Str::lower(Str::random(6));

    // Missing or default run_id fails closed
    config([
        'face_recognition.execution.mode' => 'bounded-sandbox',
        'face_recognition.indexing.account_namespace' => 'sightradar-default',
        'face_recognition.sandbox.enabled' => true,
        'face_recognition.sandbox.run_id' => 'default-run',
        'face_recognition.sandbox.authorized_run_id' => 'default-run',
        'face_recognition.sandbox.agency_id' => $studio['agencyId'],
        'face_recognition.sandbox.gallery_id' => (string) $studio['gallery']->id,
        'face_recognition.sandbox.disposable_collection' => 'pixera-demo-g81-test',
        'face_recognition.sandbox.account_namespace' => 'sightradar-default',
        'face_recognition.sandbox.expires_at' => now()->addHours(2)->toIso8601String(),
    ]);
    $guard = app(BoundedSandboxGuard::class);
    expect(fn () => $guard->reserveRunBudget('index', 93))
        ->toThrow(BiometricAuthorizationException::class, 'Explicit non-default sandbox run_id');

    // Mismatched authorized_run_id fails closed
    config([
        'face_recognition.sandbox.run_id' => $runId,
        'face_recognition.sandbox.authorized_run_id' => 'different-authorized-run',
    ]);
    expect(fn () => $guard->reserveRunBudget('index', 93))
        ->toThrow(BiometricAuthorizationException::class, 'does not match the explicitly authorized run identity');

    // Transient provider HTTP 500 error + retry consumes 2 attempts inside the durable budget ledger
    config([
        'identity.runtime_enabled' => true,
        'face_recognition.enabled' => true,
        'face_recognition.provider' => 'sightradar',
        'services.sightradar.base_url' => 'https://api.sightradar.test',
        'services.sightradar.api_key' => 'synthetic-g4-retry-cred',
        'services.sightradar.test_collection' => 'pixera-demo-g81-test',
        'face_recognition.sandbox.authorized_run_id' => $runId,
        'face_recognition.sandbox.max_indexing_calls' => 10,
        'face_recognition.sandbox.max_search_calls' => 5,
        'face_recognition.sandbox.max_credits' => 1395,
        'face_recognition.sandbox.synthetic_checksum_allowlist' => [$studio['assets'][0]['checksum']],
    ]);
    app()->forgetInstance(FaceRecognitionProvider::class);
    app()->forgetInstance(FaceCollectionManager::class);
    app()->forgetInstance(FaceIndexingService::class);
    (new FaceRecognitionServiceProvider(app()))->register();

    $collection = app(FaceCollectionRepository::class)->createOrReuseActiveCollection(
        agencyId: $studio['agencyId'],
        galleryId: (string) $studio['gallery']->id,
        provider: 'sightradar',
        providerAccountNamespace: 'sightradar-default',
        externalCollectionId: 'pixera-demo-g81-test',
    );
    $guard->bindBeforeProvisioning($collection);
    $collection->forceFill(['provider_verified_at' => now()])->save();

    $attempt = 0;
    Http::fake(function (HttpClientRequest $request) use (&$attempt) {
        $attempt++;
        if ($attempt === 1) {
            return Http::response(['detail' => 'transient upstream timeout'], 503);
        }

        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        return Http::response([
            'collection_id' => 'pixera-demo-g81-test',
            'photo_id' => (string) ($query['photoId'] ?? ''),
            'detected_face_count' => 1,
            'indexed' => 1,
            'rejected_face_count' => 0,
            'faces' => [['face_index' => 0, 'point_id' => 'pt-r1', 'det_score' => 0.95]],
            'credits_remaining' => 1498500,
        ], 200);
    });

    $prepared = new PreparedFaceImage(
        disk: 'local',
        relativePath: $studio['assets'][0]['path'],
        absolutePath: Storage::disk('local')->path($studio['assets'][0]['path']),
        mimeType: 'image/jpeg',
        byteSize: (int) Storage::disk('local')->size($studio['assets'][0]['path']),
        width: 180,
        height: 180,
        originalWidth: 180,
        originalHeight: 180,
        exifRotated: false,
        sourceContentChecksum: $studio['assets'][0]['checksum'],
    );

    // Attempt 1 fails HTTP 503; Attempt 2 retries and succeeds
    $firstOutcome = app(FaceIndexingService::class)->indexPreparedAsset(
        agencyId: $studio['agencyId'],
        galleryId: (string) $studio['gallery']->id,
        assetId: $studio['assets'][0]['id'],
        assetVersion: 1,
        operationId: 'op-g4-retry-1',
        preparedImage: $prepared,
        useSandboxTestCollection: true,
    );
    expect($firstOutcome->status)->toBe(AssetIndexStatus::Failed->value)
        ->and($firstOutcome->retryable)->toBeTrue();

    Cache::flush(); // Cache wipe must not clear budget ledger between attempts!

    $secondOutcome = app(FaceIndexingService::class)->indexPreparedAsset(
        agencyId: $studio['agencyId'],
        galleryId: (string) $studio['gallery']->id,
        assetId: $studio['assets'][0]['id'],
        assetVersion: 1,
        operationId: 'op-g4-retry-1',
        preparedImage: $prepared,
        useSandboxTestCollection: true,
    );
    expect($secondOutcome->status)->toBe(AssetIndexStatus::Indexed->value);

    $ledger = FaceSandboxRunBudget::query()->where('run_id', $runId)->firstOrFail();
    expect($ledger->indexing_calls)->toBe(2)
        ->and($ledger->credits_reserved)->toBe(186)
        ->and(FaceProviderUsageLog::where('agency_id', $studio['agencyId'])->count())->toBe(1);
});

test('interrupted claim recovery and disabled feature flags operate cleanly without external requests', function () {
    $studio = phaseG4SeedSyntheticStudio(1);

    // 0. Local private media & face preparation services resolve in non-testing envs while MediaStorageProvider remains fail-closed
    $originalEnv = app()->environment();
    config(['media.google_drive.enabled' => false, 'media.allow_local_fake' => false]);
    app()->forgetInstance(MediaStorageProvider::class);
    app()->forgetInstance(FaceImagePreparationService::class);
    app()->forgetInstance(PrivateThumbnailService::class);
    app()->forgetInstance(PrivateMediaDeliveryService::class);
    app()->detectEnvironment(static fn (): string => 'sandbox');
    try {
        expect(fn () => app(MediaStorageProvider::class))
            ->toThrow(RuntimeException::class, 'Media storage integration is disabled.');
        expect(app(FaceImagePreparationService::class))
            ->toBeInstanceOf(FaceImagePreparationService::class)
            ->and(app(PrivateThumbnailService::class))
            ->toBeInstanceOf(PrivateThumbnailService::class)
            ->and(app(PrivateMediaDeliveryService::class))
            ->toBeInstanceOf(PrivateMediaDeliveryService::class);
    } finally {
        app()->detectEnvironment(static fn () => $originalEnv);
    }

    // 1. Disabled biometric + Drive flags make zero external requests and database worker exits cleanly
    config([
        'queue.default' => 'database',
        'face_recognition.enabled' => false,
        'face_recognition.webhook_enabled' => false,
        'media.google_drive.enabled' => false,
        'media.google_drive.sync_enabled' => false,
    ]);
    Http::fake(static function (): never {
        throw new RuntimeException('Disabled runtime must never perform outbound HTTP.');
    });

    ProcessFaceIndexIntentJob::dispatch($studio['agencyId'], (string) Str::uuid())
        ->onConnection('database')
        ->onQueue('face-index');

    expect(Artisan::call('queue:work', [
        'connection' => 'database',
        '--queue' => 'face-index',
        '--sleep' => 2,
        '--tries' => 1,
        '--stop-when-empty' => true,
    ]))->toBe(0)
        ->and(DB::table('jobs')->count())->toBe(0);

    // 2. Stale interrupted claim recovers cleanly during reconciliation when Drive sync flag is enabled offline
    $staleNonce = bin2hex(random_bytes(8));
    $intent = StorageSyncWorkIntent::query()->create([
        'agency_id' => $studio['agencyId'],
        'storage_connection_id' => $studio['connectionId'],
        'intent_type' => 'face_index_prepare',
        'dedupe_key' => 'g4-stale-claim-1',
        'target_id' => $studio['assets'][0]['id'],
        'asset_version' => 1,
        'connection_generation' => 1,
        'gallery_lifecycle_generation' => 1,
        'payload' => [
            'agency_id' => $studio['agencyId'],
            'gallery_id' => (string) $studio['gallery']->id,
            'asset_id' => $studio['assets'][0]['id'],
            'asset_version' => 1,
        ],
        'status' => 'claimed',
        'claimed_by' => 'crashed-win-worker',
        'claim_token' => $staleNonce,
        'claim_generation' => 1,
        'lease_expires_at' => now()->subMinutes(10),
        'available_at' => now()->subMinutes(10),
        'attempts' => 1,
    ]);

    config([
        'media.google_drive.enabled' => true,
        'media.google_drive.sync_enabled' => true,
        'services.google_drive.client_id' => 'synthetic-g4-id',
        'services.google_drive.client_secret' => 'synthetic-g4-secret',
        'services.google_drive.redirect_uri' => 'https://app.pixera.test/api/v1/integrations/google-drive/callback',
    ]);
    $disabledFaceSummary = app(StorageSyncReconciliationService::class)->reconcile();
    expect($disabledFaceSummary['stale_released'])->toBe(1)
        ->and($disabledFaceSummary['dispatched'])->toBe(0)
        ->and($intent->fresh()->status)->toBe('pending')
        ->and(DB::table('jobs')->where('queue', 'face-index')->count())->toBe(0);

    // Once backoff elapses and face_recognition.enabled=true, reconciliation dispatches due face_index_prepare onto database queue cleanly
    $intent->forceFill(['available_at' => now()->subSecond()])->save();
    config(['face_recognition.enabled' => true]);
    $enabledSummary = app(StorageSyncReconciliationService::class)->reconcile();
    expect($enabledSummary['dispatched'])->toBe(1)
        ->and(DB::table('jobs')->where('queue', 'face-index')->count())->toBe(1);
});
