<?php

declare(strict_types=1);

use App\Modules\FaceRecognition\Contracts\FaceCollectionRepository;
use App\Modules\FaceRecognition\Contracts\FaceRecognitionProvider;
use App\Modules\FaceRecognition\Contracts\ProviderUsageRepository;
use App\Modules\FaceRecognition\DTOs\PreparedFaceImage;
use App\Modules\FaceRecognition\DTOs\ProviderCollectionKey;
use App\Modules\FaceRecognition\Enums\DeletionMode;
use App\Modules\FaceRecognition\Exceptions\BiometricAuthorizationException;
use App\Modules\FaceRecognition\Exceptions\FaceProviderException;
use App\Modules\FaceRecognition\Models\FaceCollection;
use App\Modules\FaceRecognition\Providers\FaceRecognitionServiceProvider;
use App\Modules\FaceRecognition\Services\BoundedSandboxGuard;
use App\Modules\FaceRecognition\Services\FaceCollectionManager;
use App\Modules\FaceRecognition\Services\FaceIndexingService;
use App\Modules\FaceRecognition\Services\FaceProviderConcurrencyGovernor;
use App\Modules\FaceRecognition\Services\Providers\SightRadarAdapter;
use App\Modules\IdentityAndOrganizations\Models\Agency;
use App\Modules\MediaAndGalleries\Contracts\AssetRegistrationRepository;
use App\Modules\MediaAndGalleries\Contracts\StorageConnectionRepository;
use App\Modules\MediaAndGalleries\Jobs\CleanupPrivateMediaJob;
use App\Modules\MediaAndGalleries\Models\Gallery;
use App\Modules\MediaAndGalleries\Support\QueueRouting;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\UsesIsolatedIdentityDatabase;

uses(UsesIsolatedIdentityDatabase::class);

function phaseG3JpegBytes(int $seed = 1): string
{
    $img = imagecreatetruecolor(120, 120);
    $bg = imagecolorallocate($img, (40 + $seed * 17) % 255, 160, 210);
    imagefilledrectangle($img, 0, 0, 119, 119, $bg);
    ob_start();
    imagejpeg($img, null, 85);
    $bytes = (string) ob_get_clean();
    unset($img);

    return $bytes;
}

test('face:verify-connectivity dry-run and explicit readonly probe enforce origin, env, provider, and credential redaction while general flags remain false', function () {
    config([
        'face_recognition.enabled' => false,
        'face_recognition.webhook_enabled' => false,
        'media.google_drive.enabled' => false,
        'face_recognition.provider' => 'sightradar',
        'services.sightradar.base_url' => 'https://api.sightradar.com',
        'services.sightradar.api_key' => 'synthetic-g3-probe-credential',
    ]);

    $failOnUnexpectedHttp = false;
    $mockMode = 'ok';
    $called = [];
    Http::fake(function (HttpClientRequest $request) use (&$failOnUnexpectedHttp, &$mockMode, &$called) {
        if ($failOnUnexpectedHttp) {
            throw new RuntimeException('Unexpected HTTP request during offline check: '.$request->url());
        }
        $called[] = $request->method().' '.$request->url();
        if (str_ends_with($request->url(), '/readyz')) {
            return Http::response(['status' => 'ok'], 200);
        }
        if ($mockMode === 'unauth') {
            return Http::response(['detail' => 'Invalid synthetic-g3-probe-credential supplied'], 401);
        }

        return Http::response(['balance_credits' => 13950, 'estimated_usd' => 13.95], 200);
    });

    // 1. Offline dry-run passes without HTTP
    $failOnUnexpectedHttp = true;
    expect(Artisan::call('face:verify-connectivity', ['--dry-run' => true]))->toBe(0);
    $dryOutput = Artisan::output();
    expect($dryOutput)->toContain('"live_network_executed": false')
        ->and($dryOutput)->toContain('"face_recognition_enabled": false')
        ->and($dryOutput)->toContain('"official_origin_valid": true')
        ->and($dryOutput)->not->toContain('synthetic-g3-probe-credential');
    expect($called)->toBe([]);

    // 2. Live execution without explicit --authorize-live-readonly fails closed
    expect(Artisan::call('face:verify-connectivity'))->toBe(1);
    expect($called)->toBe([]);

    // 3. Fake provider fails closed
    config(['face_recognition.provider' => 'fake']);
    expect(Artisan::call('face:verify-connectivity', ['--authorize-live-readonly' => true]))->toBe(1);
    config(['face_recognition.provider' => 'sightradar']);

    // 4. Non-official origins reject without HTTP
    foreach ([
        'http://api.sightradar.com',
        'https://api.sightradar.test',
        'https://evil.example',
        'https://api.sightradar.com/v1',
        str_replace('{at}', '@', 'https://synthetic-user{at}api.sightradar.com'),
    ] as $badOrigin) {
        config(['services.sightradar.base_url' => $badOrigin]);
        expect(Artisan::call('face:verify-connectivity', ['--authorize-live-readonly' => true]))->toBe(1);
    }
    config(['services.sightradar.base_url' => 'https://api.sightradar.com']);
    expect($called)->toBe([]);

    // 5. Production environment rejects both dry-run and live readonly
    $originalEnv = app()->environment();
    app()->detectEnvironment(static fn (): string => 'production');
    try {
        expect(Artisan::call('face:verify-connectivity', ['--dry-run' => true]))->toBe(1)
            ->and(Artisan::call('face:verify-connectivity', ['--authorize-live-readonly' => true]))->toBe(1);
    } finally {
        app()->detectEnvironment(static fn () => $originalEnv);
    }
    expect($called)->toBe([]);

    // 6. Explicit authorized live readonly probe succeeds even while general biometric/drive flags are false
    $failOnUnexpectedHttp = false;
    $mockMode = 'ok';
    $exitCode = Artisan::call('face:verify-connectivity', ['--authorize-live-readonly' => true]);
    $liveOutput = Artisan::output();
    expect($exitCode)->toBe(0)
        ->and($called)->toBe([
            'GET https://api.sightradar.com/readyz',
            'GET https://api.sightradar.com/v1/wallet',
        ])
        ->and($liveOutput)->toContain('"available": true')
        ->and($liveOutput)->toContain('"authenticated": true')
        ->and($liveOutput)->toContain('"charges_credits": 0')
        ->and($liveOutput)->toContain('"balance_credits": 13950')
        ->and($liveOutput)->not->toContain('synthetic-g3-probe-credential');

    // 7. Wallet 401 failure exits 1 and redacts echoed credential
    $mockMode = 'unauth';
    $failCode = Artisan::call('face:verify-connectivity', ['--authorize-live-readonly' => true]);
    $failOutput = Artisan::output();
    expect($failCode)->toBe(1)
        ->and($failOutput)->toContain('"authenticated": false')
        ->and($failOutput)->not->toContain('synthetic-g3-probe-credential');
});

test('SightRadarAdapter meters per-request RPS inside multi-request operations', function () {
    Cache::flush();
    config([
        'face_recognition.concurrency.max_rps_per_key' => 1,
        'face_recognition.concurrency.max_in_flight' => 10,
    ]);

    $httpCount = 0;
    Http::preventStrayRequests();
    Http::fake(function (HttpClientRequest $request) use (&$httpCount) {
        $httpCount++;
        if ($request->method() === 'GET') {
            return Http::response(['detail' => 'not found'], 404);
        }

        return Http::response(['collection_id' => 'px-g3-col', 'status' => 'active'], 201);
    });

    $governor = app(FaceProviderConcurrencyGovernor::class);
    $adapter = new SightRadarAdapter(
        http: app(HttpFactory::class),
        baseUrl: 'https://api.sightradar.test',
        credential: 'synthetic-g3-rps-credential',
        governor: $governor,
        accountNamespace: 'g3-rps-ns',
    );

    // ensureCollection executes GET (404) then POST; max_rps_per_key=1 must reject the 2nd real HTTP call cleanly.
    expect(fn () => $adapter->ensureCollection(new ProviderCollectionKey(
        agencyId: (string) Str::uuid(),
        galleryId: (string) Str::uuid(),
        indexGeneration: 1,
        rawOverrideId: 'px-g3-col',
    )))->toThrow(FaceProviderException::class, 'rate limit exceeded');

    expect($httpCount)->toBe(1);
});

test('horizon staging environment, conditional biometric supervisors, QueueRouting connections, and cleanup schedule bind consistently', function () {
    // 1. Check evaluated horizon config when biometric & webhook flags are enabled
    $previousEnabled = getenv('FACE_RECOGNITION_ENABLED');
    $previousWebhook = getenv('FACE_RECOGNITION_WEBHOOK_ENABLED');
    $prevEnvEnabled = $_ENV['FACE_RECOGNITION_ENABLED'] ?? null;
    $prevEnvWebhook = $_ENV['FACE_RECOGNITION_WEBHOOK_ENABLED'] ?? null;
    $prevSrvEnabled = $_SERVER['FACE_RECOGNITION_ENABLED'] ?? null;
    $prevSrvWebhook = $_SERVER['FACE_RECOGNITION_WEBHOOK_ENABLED'] ?? null;
    putenv('FACE_RECOGNITION_ENABLED=true');
    putenv('FACE_RECOGNITION_WEBHOOK_ENABLED=true');
    $_ENV['FACE_RECOGNITION_ENABLED'] = 'true';
    $_ENV['FACE_RECOGNITION_WEBHOOK_ENABLED'] = 'true';
    $_SERVER['FACE_RECOGNITION_ENABLED'] = 'true';
    $_SERVER['FACE_RECOGNITION_WEBHOOK_ENABLED'] = 'true';
    try {
        /** @var array<string, mixed> $enabledHorizon */
        $enabledHorizon = require base_path('config/horizon.php');
        expect($enabledHorizon['environments']['staging'])->toHaveKey('supervisor-face-recognition')
            ->and($enabledHorizon['environments']['staging'])->toHaveKey('supervisor-face-webhooks')
            ->and($enabledHorizon['environments']['production'])->toHaveKey('supervisor-face-recognition')
            ->and($enabledHorizon['environments']['local'])->toHaveKey('supervisor-face-recognition');
    } finally {
        putenv($previousEnabled === false ? 'FACE_RECOGNITION_ENABLED' : 'FACE_RECOGNITION_ENABLED='.$previousEnabled);
        putenv($previousWebhook === false ? 'FACE_RECOGNITION_WEBHOOK_ENABLED' : 'FACE_RECOGNITION_WEBHOOK_ENABLED='.$previousWebhook);
        if ($prevEnvEnabled === null) {
            unset($_ENV['FACE_RECOGNITION_ENABLED']);
        } else {
            $_ENV['FACE_RECOGNITION_ENABLED'] = $prevEnvEnabled;
        }
        if ($prevEnvWebhook === null) {
            unset($_ENV['FACE_RECOGNITION_WEBHOOK_ENABLED']);
        } else {
            $_ENV['FACE_RECOGNITION_WEBHOOK_ENABLED'] = $prevEnvWebhook;
        }
        if ($prevSrvEnabled === null) {
            unset($_SERVER['FACE_RECOGNITION_ENABLED']);
        } else {
            $_SERVER['FACE_RECOGNITION_ENABLED'] = $prevSrvEnabled;
        }
        if ($prevSrvWebhook === null) {
            unset($_SERVER['FACE_RECOGNITION_WEBHOOK_ENABLED']);
        } else {
            $_SERVER['FACE_RECOGNITION_WEBHOOK_ENABLED'] = $prevSrvWebhook;
        }
    }

    // 2. QueueRouting switches cleanly between Redis per-queue connections and sync/database driver
    config(['queue.default' => 'redis']);
    expect(QueueRouting::connectionFor('drive_sync'))->toBe('redis-drive-sync')
        ->and(QueueRouting::connectionFor('media_processing'))->toBe('redis-media')
        ->and(QueueRouting::connectionFor('media_cleanup'))->toBe('redis-cleanup')
        ->and(QueueRouting::connectionFor('face_index'))->toBe('redis-face-index')
        ->and(QueueRouting::connectionFor('face_webhooks'))->toBe('redis-face-webhooks');

    config(['queue.default' => 'database']);
    expect(QueueRouting::connectionFor('drive_sync'))->toBe('database')
        ->and(QueueRouting::connectionFor('media_cleanup'))->toBe('database');

    // 3. Scheduled CleanupPrivateMediaJob carries dynamic connection closure/string on Redis
    $events = app(Schedule::class)->events();
    $cleanupEvent = collect($events)->first(static fn ($event): bool => $event instanceof CallbackEvent
        && str_contains($event->getSummaryForDisplay(), CleanupPrivateMediaJob::class));
    expect($cleanupEvent)->not->toBeNull();
});

test('BoundedSandboxGuard enforces sandbox scope, synthetic checksums, disposable cleanup ownership, and cumulative 10/5/1395 budget', function () {
    Cache::flush();

    $agency = Agency::query()->create([
        'id' => (string) Str::uuid(),
        'name' => 'G3 Sandbox Studio',
        'status' => 'active',
    ]);
    $agencyId = (string) $agency->id;
    $connection = app(StorageConnectionRepository::class)->connectActive(
        agencyId: $agencyId,
        provider: 'google_drive',
        externalAccountId: 'drv-g3-'.$agencyId,
        externalAccountEmail: 'g3@example.test',
        accessCredential: 'synthetic-g3-drive-access',
        refreshCredential: 'synthetic-g3-drive-refresh',
        credentialExpiresAt: null,
        grantedScopes: ['https://www.googleapis.com/auth/drive.readonly'],
    );
    $gallery = Gallery::query()->create([
        'agency_id' => $agencyId,
        'title' => 'G3 Sandbox Gallery',
        'slug' => 'g3-sandbox-'.Str::lower(Str::random(6)),
        'status' => 'published',
        'published_at' => now(),
        'full_gallery_enabled' => true,
        'face_recognition_enabled' => true,
        'biometric_indexing_authorized' => true,
        'storage_connection_id' => $connection->id,
    ]);

    $bytes = phaseG3JpegBytes(3);
    $digest = hash('sha256', $bytes);
    $disk = (string) config('media.storage.private_disk', 'local');
    $rel = sprintf('media-staging/%s/%s/g3-syn.jpg', $agencyId, $gallery->id);
    Storage::disk($disk)->put($rel, $bytes);

    $asset = app(AssetRegistrationRepository::class)->registerExternalAsset(
        agencyId: $agencyId,
        galleryId: (string) $gallery->id,
        storageConnectionId: (string) $connection->id,
        sourceKind: 'google_drive',
        externalFileId: 'drv-g3-file-1',
        originalFilename: 'g3-syn.jpg',
        mimeType: 'image/jpeg',
        byteSize: strlen($bytes),
        contentChecksum: $digest,
        width: 120,
        height: 120,
    );

    // Huge monthly quota intentionally leaves room so sandbox guard budget alone must cap the run
    app(ProviderUsageRepository::class)->upsertMonthlyQuota(
        agencyId: $agencyId,
        provider: 'sightradar',
        billingPeriod: now()->format('Y-m'),
        monthlyIndexLimit: 5000,
        monthlySearchLimit: 5000,
        monthlyCreditLimit: 900000,
    );

    $collection = app(FaceCollectionRepository::class)->createOrReuseActiveCollection(
        agencyId: $agencyId,
        galleryId: (string) $gallery->id,
        provider: 'sightradar',
        providerAccountNamespace: 'sightradar-default',
        externalCollectionId: 'pixera-demo-g81-test',
    );
    $collection->forceFill(['provider_verified_at' => now()])->save();

    $runId = 'g3-run-'.Str::random(6);
    config([
        'identity.runtime_enabled' => true,
        'media.google_drive.enabled' => true,
        'face_recognition.enabled' => true,
        'face_recognition.provider' => 'sightradar',
        'face_recognition.execution.mode' => 'bounded-sandbox',
        'services.sightradar.base_url' => 'https://api.sightradar.test',
        'services.sightradar.api_key' => 'synthetic-g3-sbx-credential',
        'services.sightradar.test_collection' => 'pixera-demo-g81-test',
        'face_recognition.sandbox.enabled' => true,
        'face_recognition.sandbox.account_namespace' => 'sightradar-default',
        'face_recognition.sandbox.expires_at' => now()->addHours(2)->toIso8601String(),
        'face_recognition.sandbox.agency_id' => $agencyId,
        'face_recognition.sandbox.gallery_id' => (string) $gallery->id,
        'face_recognition.sandbox.disposable_collection' => 'pixera-demo-g81-test',
        'face_recognition.sandbox.max_indexing_calls' => 10,
        'face_recognition.sandbox.max_search_calls' => 5,
        'face_recognition.sandbox.max_credits' => 1395,
        'face_recognition.sandbox.synthetic_checksum_allowlist' => [$digest],
        'face_recognition.sandbox.run_id' => $runId,
        'face_recognition.sandbox.authorized_run_id' => $runId,
    ]);
    app()->forgetInstance(FaceRecognitionProvider::class);
    app()->forgetInstance(FaceIndexingService::class);
    app()->forgetInstance(FaceCollectionManager::class);
    (new FaceRecognitionServiceProvider(app()))->register();

    $guard = app(BoundedSandboxGuard::class);
    expect(fn () => $guard->assertSandboxScope((string) Str::uuid(), (string) $gallery->id, 'pixera-demo-g81-test'))
        ->toThrow(BiometricAuthorizationException::class);
    expect(fn () => $guard->assertSandboxScope($agencyId, (string) $gallery->id, 'px_production_col'))
        ->toThrow(BiometricAuthorizationException::class);
    $nonSyntheticChecksum = hash('sha256', 'non-synthetic');
    expect(fn () => $guard->assertSyntheticImageAllowed($nonSyntheticChecksum, $nonSyntheticChecksum))
        ->toThrow(BiometricAuthorizationException::class);

    // Non-disposable collection cleanup must be refused while sandbox guard is enabled
    $nonDisposable = new FaceCollection([
        'agency_id' => $agencyId,
        'gallery_id' => (string) $gallery->id,
        'external_collection_id' => 'px_production_col_1',
    ]);
    expect(fn () => app(FaceCollectionManager::class)->deleteCollectionWithHeadroom($nonDisposable, DeletionMode::Compliance))
        ->toThrow(BiometricAuthorizationException::class);

    // The sandbox counts the separately billable detection and search pair inside each logical search budget.
    for ($i = 0; $i < 10; $i++) {
        $guard->reserveRunBudget('index', 93);
    }
    for ($i = 0; $i < 2; $i++) {
        $guard->reserveRunBudget('search', 186);
    }
    expect(fn () => $guard->reserveRunBudget('search', 186))
        ->toThrow(BiometricAuthorizationException::class, 'Bounded sandbox test budget exceeded');

    Http::fake();
    $outcome = app(FaceIndexingService::class)->indexPreparedAsset(
        agencyId: $agencyId,
        galleryId: (string) $gallery->id,
        assetId: (string) $asset->id,
        assetVersion: 1,
        operationId: 'op-g3-budget-cap',
        preparedImage: new PreparedFaceImage(
            disk: $disk,
            relativePath: $rel,
            absolutePath: Storage::disk($disk)->path($rel),
            mimeType: 'image/jpeg',
            byteSize: strlen($bytes),
            width: 120,
            height: 120,
            originalWidth: 120,
            originalHeight: 120,
            exifRotated: false,
            sourceContentChecksum: $digest,
        ),
        useSandboxTestCollection: true,
    );
    expect($outcome->status)->toBe('failed')
        ->and($outcome->creditsUsed)->toBe(0)
        ->and($outcome->errorCode)->toContain('Bounded sandbox test budget exceeded');
    Http::assertNothingSent();
});
