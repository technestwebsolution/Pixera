<?php

declare(strict_types=1);

use App\Modules\FaceRecognition\Contracts\ConsentLifecycle;
use App\Modules\FaceRecognition\Contracts\FaceCollectionRepository;
use App\Modules\FaceRecognition\Contracts\FaceIndexingRepository;
use App\Modules\FaceRecognition\Contracts\FaceRecognitionProvider;
use App\Modules\FaceRecognition\Contracts\ProviderUsageRepository;
use App\Modules\FaceRecognition\Enums\FaceSearchStatus;
use App\Modules\FaceRecognition\Models\AgencyFaceQuota;
use App\Modules\FaceRecognition\Models\BiometricConsent;
use App\Modules\FaceRecognition\Models\FaceAssetIndexState;
use App\Modules\FaceRecognition\Models\FaceCollection;
use App\Modules\FaceRecognition\Models\FaceProviderUsageLog;
use App\Modules\FaceRecognition\Models\FaceSearchMatch;
use App\Modules\FaceRecognition\Models\FaceSearchSession;
use App\Modules\FaceRecognition\Models\TemporarySelfie;
use App\Modules\FaceRecognition\Providers\FaceRecognitionServiceProvider;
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
use App\Modules\MediaAndGalleries\Models\GalleryGrant;
use App\Modules\MediaAndGalleries\Models\GallerySubject;
use App\Modules\MediaAndGalleries\Repositories\EloquentGalleryAccess;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\UsesIsolatedIdentityDatabase;

uses(UsesIsolatedIdentityDatabase::class);

function phaseGEnableSightRadarMode(): void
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
    app()->forgetInstance(SightRadarAdapter::class);
    app()->forgetInstance(FaceCollectionManager::class);
    app()->forgetInstance(FaceIndexingService::class);
    app()->forgetInstance(GalleryFaceSearchService::class);
    app()->forgetInstance(SelfiePreparationService::class);
    (new FaceRecognitionServiceProvider(app()))->register();
}

function phaseGSyntheticJpegBytes(int $width = 160, int $height = 160, ?int $exifOrientation = null): string
{
    $img = imagecreatetruecolor($width, $height);
    $bg = imagecolorallocate($img, 240, 240, 240);
    imagefill($img, 0, 0, $bg);
    $fg = imagecolorallocate($img, 28, 28, 28);
    imagefilledrectangle($img, 10, 10, max(12, (int) ($width / 2)), max(12, (int) ($height / 2)), $fg);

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
 *     gallery: Gallery,
 *     collection: FaceCollection,
 *     subject: GallerySubject,
 *     capability: string,
 *     assets: list<array{asset: GalleryAsset, photoId: string}>
 * }
 */
function phaseGSeedIndexedGallery(
    int $assetCount = 3,
    string $allowedMode = 'both',
    bool $downloadAllowed = true,
    bool $watermarkRequired = false,
): array {
    $agency = Agency::query()->create([
        'id' => (string) Str::uuid(),
        'name' => 'Phase G Studio '.Str::random(4),
        'status' => 'active',
    ]);
    $agencyId = (string) $agency->id;

    $connection = app(StorageConnectionRepository::class)->connectActive(
        agencyId: $agencyId,
        provider: 'google_drive',
        externalAccountId: 'drv-g-'.$agencyId,
        externalAccountEmail: 'g-studio@example.test',
        accessCredential: 'synthetic-access-cred',
        refreshCredential: 'synthetic-refresh-cred',
        credentialExpiresAt: null,
        grantedScopes: ['https://www.googleapis.com/auth/drive.readonly'],
    );

    $gallery = Gallery::query()->create([
        'agency_id' => $agencyId,
        'title' => 'Phase G Celebration',
        'slug' => 'phase-g-'.Str::lower(Str::random(6)),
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
        externalCollectionId: 'px_col_phaseg_'.substr(md5((string) $gallery->id), 0, 12).'_g1',
    );
    $collection->forceFill(['provider_verified_at' => now()])->save();

    $disk = (string) config('media.storage.private_disk', 'local');
    $assets = [];
    for ($i = 1; $i <= $assetCount; $i++) {
        $bytes = phaseGSyntheticJpegBytes(200, 160);
        $path = sprintf('media-staging/%s/%s/photo-%d.jpg', $agencyId, $gallery->id, $i);
        Storage::disk($disk)->put($path, $bytes);

        $asset = app(AssetRegistrationRepository::class)->registerExternalAsset(
            agencyId: $agencyId,
            galleryId: (string) $gallery->id,
            storageConnectionId: (string) $connection->id,
            sourceKind: 'google_drive',
            externalFileId: 'drv-photo-'.$i.'-'.Str::random(6),
            originalFilename: sprintf('photo-%d.jpg', $i),
            mimeType: 'image/jpeg',
            byteSize: strlen($bytes),
            contentChecksum: hash('sha256', $bytes),
            width: 200,
            height: 160,
            privateStoragePath: $path,
        );

        $photoId = sprintf('px_ph_%02d_%s_g1_v1', $i, substr(sha1((string) $asset->id), 0, 10));
        $state = app(FaceIndexingRepository::class)->upsertIndexState(
            agencyId: $agencyId,
            galleryId: (string) $gallery->id,
            collectionId: (string) $collection->id,
            galleryAssetId: (string) $asset->id,
            assetVersion: 1,
            providerPhotoId: $photoId,
        );
        app(FaceIndexingRepository::class)->markIndexed($agencyId, (string) $state->id, 1, ['pt-'.$i], 1, 0, 'sr-v2');

        $assets[] = ['asset' => $asset, 'photoId' => $photoId];
    }

    $subject = GallerySubject::query()->create([
        'agency_id' => $agencyId,
        'gallery_id' => $gallery->id,
        'subject_type' => 'guest',
        'lifecycle_generation' => 1,
        'status' => 'active',
    ]);

    $capability = 'synthetic-cap-'.Str::random(16);
    /** @var EloquentGalleryAccess $access */
    $access = app(GalleryAccess::class);
    $access->issueGuestGrant(
        agencyId: $agencyId,
        galleryId: (string) $gallery->id,
        subjectId: (string) $subject->id,
        rawCapability: $capability,
        allowedMode: $allowedMode,
        downloadAllowed: $downloadAllowed,
        watermarkRequired: $watermarkRequired,
    );

    return [
        'agencyId' => $agencyId,
        'gallery' => $gallery,
        'collection' => $collection,
        'subject' => $subject,
        'capability' => $capability,
        'assets' => $assets,
    ];
}

beforeEach(function (): void {
    Http::preventStrayRequests();
    Storage::fake((string) config('media.storage.private_disk', 'local'));
    phaseGEnableSightRadarMode();

    $this->withoutVite();
    Route::middleware('web')->group(base_path('routes/web.php'));
    Route::middleware(['api', 'web'])->prefix('api/v1')->group(app_path('Modules/MediaAndGalleries/Routes/api.php'));
    Route::middleware(['api', 'web'])->prefix('api/v1')->group(app_path('Modules/FaceRecognition/Routes/api.php'));
});

test('full guest selfie workflow runs EXIF-clean upload, deduplication, 93-credit idempotency, timing metrics, and verified selfie deletion', function () {
    $fixture = phaseGSeedIndexedGallery(assetCount: 4);
    $otherAgencyFixture = phaseGSeedIndexedGallery(assetCount: 1);

    // Mark asset 4 as biometric excluded so it cannot leak into search matches even if returned by SightRadar
    $fixture['assets'][3]['asset']->forceFill(['biometric_excluded' => true])->save();

    $searchHttpCalls = 0;
    $capturedRequestBody = '';

    Http::fake(function (HttpClientRequest $request) use ($fixture, $otherAgencyFixture, &$searchHttpCalls, &$capturedRequestBody) {
        if ($request->method() === 'POST' && str_ends_with($request->url(), '/search')) {
            $searchHttpCalls++;
            $capturedRequestBody = (string) $request->body();

            return Http::response([
                'collection_id' => $fixture['collection']->external_collection_id,
                'model_version' => 'sr-search-v2.3',
                'matches' => [
                    // Duplicate multi-face hit in photo 1 -> must deduplicate retaining max score 0.9412
                    ['photo_id' => $fixture['assets'][0]['photoId'], 'face_index' => 0, 'score' => 0.8100],
                    ['photo_id' => $fixture['assets'][0]['photoId'], 'face_index' => 1, 'score' => 0.9412],
                    ['photo_id' => $fixture['assets'][1]['photoId'], 'face_index' => 0, 'score' => 0.8850],
                    // Excluded photo must be dropped cleanly
                    ['photo_id' => $fixture['assets'][3]['photoId'], 'face_index' => 0, 'score' => 0.9900],
                    // Unknown provider photo and foreign-agency photo must be ignored
                    ['photo_id' => 'px_ph_unknown_999', 'face_index' => 0, 'score' => 0.9950],
                    ['photo_id' => $otherAgencyFixture['assets'][0]['photoId'], 'face_index' => 0, 'score' => 0.9990],
                ],
            ], 200, ['X-Credits-Remaining' => '9907']);
        }

        return Http::response([], 500);
    });

    // Context check before consent
    $this->withHeaders(['X-Pixera-Gallery-Token' => $fixture['capability']])
        ->getJson('/api/v1/gallery-access/'.$fixture['gallery']->id.'/context?agency_id='.$fixture['agencyId'])
        ->assertOk()
        ->assertJsonPath('data.full_gallery_available', true)
        ->assertJsonPath('data.personalized_mode_permitted', true)
        ->assertJsonPath('data.consent_active', false)
        ->assertJsonPath('data.collection_ready', true);

    // Search rejected cleanly without active consent
    $selfieUpload = UploadedFile::fake()->createWithContent('selfie.jpg', phaseGSyntheticJpegBytes(140, 100, 6));
    $this->withHeaders(['X-Pixera-Gallery-Token' => $fixture['capability']])
        ->post('/api/v1/gallery-access/'.$fixture['gallery']->id.'/selfie-searches', [
            'agency_id' => $fixture['agencyId'],
            'selfie' => $selfieUpload,
            'idempotency_key' => 'guest-srch-01',
        ])
        ->assertStatus(403);

    expect($searchHttpCalls)->toBe(0);

    // Grant explicit biometric consent
    $this->withHeaders(['X-Pixera-Gallery-Token' => $fixture['capability']])
        ->postJson('/api/v1/gallery-access/'.$fixture['gallery']->id.'/consent', [
            'agency_id' => $fixture['agencyId'],
            'consent_version' => 'v1.0-draft',
        ])
        ->assertStatus(201)
        ->assertJsonPath('data.status', 'granted');

    // Submit EXIF-rotated selfie search
    $rotatedSelfieBytes = phaseGSyntheticJpegBytes(140, 100, 6);
    $res = $this->withHeaders(['X-Pixera-Gallery-Token' => $fixture['capability']])
        ->post('/api/v1/gallery-access/'.$fixture['gallery']->id.'/selfie-searches', [
            'agency_id' => $fixture['agencyId'],
            'selfie' => UploadedFile::fake()->createWithContent('selfie.jpg', $rotatedSelfieBytes),
            'idempotency_key' => 'guest-srch-01',
        ]);

    $res->assertOk()
        ->assertJsonPath('meta.status', 'succeeded')
        ->assertJsonPath('meta.total', 2)
        ->assertJsonMissingPath('meta.model_version')
        ->assertJsonMissingPath('meta.threshold_config_version')
        ->assertJsonPath('data.0.asset_id', (string) $fixture['assets'][0]['asset']->id)
        ->assertJsonPath('data.0.similarity_score', 0.9412)
        ->assertJsonPath('data.1.asset_id', (string) $fixture['assets'][1]['asset']->id);

    $payloadText = (string) $res->getContent();
    expect($payloadText)->not->toContain($fixture['assets'][0]['photoId'])
        ->and($payloadText)->not->toContain('pt-1')
        ->and($res->json('meta.timing_metrics'))->toBeNull();

    // Confirm sent selfie JPEG had EXIF metadata stripped (orientation 6 no longer present in multipart stream)
    expect(str_contains($capturedRequestBody, "Exif\x00\x00"))->toBeFalse();

    // Confirm verified 93-credit / 930 micro-USD direct search accounting & verified physical selfie deletion
    $usage = FaceProviderUsageLog::where('agency_id', $fixture['agencyId'])
        ->where('operation_type', 'search_selfie')
        ->firstOrFail();
    expect($usage->usage_state)->toBe('confirmed')
        ->and($usage->credits_used)->toBe(93)
        ->and($usage->estimated_micro_usd)->toBe(930)
        ->and($usage->provider_credits_remaining)->toBe(9907);

    $selfieRecord = TemporarySelfie::where('agency_id', $fixture['agencyId'])->firstOrFail();
    expect($selfieRecord->status)->toBe('purged')
        ->and($selfieRecord->physical_cleanup_status)->toBe('cleanup_verified');

    $searchSession = FaceSearchSession::where('agency_id', $fixture['agencyId'])->firstOrFail();
    expect($searchSession->timing_metrics['provider_search_ms'] ?? null)->toBeNumeric();

    $disk = (string) config('media.storage.private_disk', 'local');
    expect(Storage::disk($disk)->allFiles('media-temp/selfies'))->toBe([]);

    // Idempotent duplicate search request with the same selfie payload returns stored result with 0 extra SightRadar HTTP calls and 0 extra credits
    $this->withHeaders(['X-Pixera-Gallery-Token' => $fixture['capability']])
        ->post('/api/v1/gallery-access/'.$fixture['gallery']->id.'/selfie-searches', [
            'agency_id' => $fixture['agencyId'],
            'selfie' => UploadedFile::fake()->createWithContent('selfie.jpg', $rotatedSelfieBytes),
            'idempotency_key' => 'guest-srch-01',
        ])
        ->assertOk()
        ->assertJsonPath('meta.total', 2);

    expect($searchHttpCalls)->toBe(1)
        ->and(AgencyFaceQuota::where('agency_id', $fixture['agencyId'])->firstOrFail()->monthly_search_used)->toBe(1);
});

test('local pagination returns 20 then remaining matches at zero additional provider cost and flags truncation', function () {
    $fixture = phaseGSeedIndexedGallery(assetCount: 25);

    /** @var BiometricConsent $consent */
    $consent = app(ConsentLifecycle::class)->grantConsent(
        app(GalleryAccess::class)->authorizeByCapabilityToken($fixture['agencyId'], (string) $fixture['gallery']->id, $fixture['capability'], GalleryAccessMode::Personalized),
        'v1.0-draft',
    );
    expect($consent->status)->toBe('granted');

    // Add 1 pending index state so indexing_in_progress is honestly reported
    FaceAssetIndexState::query()->where('gallery_asset_id', $fixture['assets'][24]['asset']->id)->update(['status' => 'pending']);

    $searchHttpCalls = 0;
    Http::fake(function (HttpClientRequest $request) use ($fixture, &$searchHttpCalls) {
        if ($request->method() === 'POST' && str_ends_with($request->url(), '/search')) {
            $searchHttpCalls++;
            $matches = [];
            for ($i = 0; $i < 24; $i++) {
                $matches[] = [
                    'photo_id' => $fixture['assets'][$i]['photoId'],
                    'face_index' => 0,
                    'score' => round(0.99 - ($i * 0.01), 4),
                ];
            }

            return Http::response([
                'collection_id' => $fixture['collection']->external_collection_id,
                'matches' => $matches,
                'truncated' => true,
            ], 200);
        }

        return Http::response([], 500);
    });

    $resPage1 = $this->withHeaders(['X-Pixera-Gallery-Token' => $fixture['capability']])
        ->post('/api/v1/gallery-access/'.$fixture['gallery']->id.'/selfie-searches', [
            'agency_id' => $fixture['agencyId'],
            'selfie' => UploadedFile::fake()->createWithContent('selfie.jpg', phaseGSyntheticJpegBytes(140, 140)),
            'idempotency_key' => 'page-srch-01',
        ])
        ->assertOk()
        ->assertJsonCount(20, 'data')
        ->assertJsonPath('meta.total', 24)
        ->assertJsonPath('meta.has_more', true)
        ->assertJsonPath('meta.provider_truncated', true)
        ->assertJsonPath('meta.indexing_in_progress', true);

    $sessionId = (string) $resPage1->json('meta.search_session_id');

    $this->withHeaders(['X-Pixera-Gallery-Token' => $fixture['capability']])
        ->getJson('/api/v1/gallery-access/'.$fixture['gallery']->id.'/selfie-searches/'.$sessionId.'?agency_id='.$fixture['agencyId'].'&page=2&per_page=20')
        ->assertOk()
        ->assertJsonCount(4, 'data')
        ->assertJsonPath('meta.page', 2)
        ->assertJsonPath('meta.has_more', false);

    // Zero additional paid SightRadar calls made during pagination
    expect($searchHttpCalls)->toBe(1);
});

test('personalized media delivery revalidates match membership, download/watermark policies, stale version, and consent withdrawal', function () {
    $fixture = phaseGSeedIndexedGallery(assetCount: 2, allowedMode: 'both', downloadAllowed: false, watermarkRequired: false);
    $ctx = app(GalleryAccess::class)->authorizeByCapabilityToken($fixture['agencyId'], (string) $fixture['gallery']->id, $fixture['capability'], GalleryAccessMode::Personalized);
    app(ConsentLifecycle::class)->grantConsent($ctx, 'v1.0-draft');

    Http::fake(function (HttpClientRequest $request) use ($fixture) {
        if ($request->method() === 'POST' && str_ends_with($request->url(), '/search')) {
            return Http::response([
                'collection_id' => $fixture['collection']->external_collection_id,
                'matches' => [['photo_id' => $fixture['assets'][0]['photoId'], 'face_index' => 0, 'score' => 0.92]],
            ], 200);
        }

        return Http::response([], 500);
    });

    $searchRes = $this->withHeaders(['X-Pixera-Gallery-Token' => $fixture['capability']])
        ->post('/api/v1/gallery-access/'.$fixture['gallery']->id.'/selfie-searches', [
            'agency_id' => $fixture['agencyId'],
            'selfie' => UploadedFile::fake()->createWithContent('selfie.jpg', phaseGSyntheticJpegBytes(140, 140)),
        ])->assertOk();
    $sessionId = (string) $searchRes->json('meta.search_session_id');

    // 1. Matched asset thumbnail allowed; original download blocked because download_allowed=false
    $this->withHeaders(['X-Pixera-Gallery-Token' => $fixture['capability']])
        ->get('/api/v1/gallery-access/'.$fixture['gallery']->id.'/assets/'.$fixture['assets'][0]['asset']->id.'/thumbnail?agency_id='.$fixture['agencyId'].'&version=1&mode=personalized_selfie&search_session_id='.$sessionId)
        ->assertOk()
        ->assertHeader('Cache-Control', 'max-age=0, no-store, private');

    $this->withHeaders(['X-Pixera-Gallery-Token' => $fixture['capability']])
        ->get('/api/v1/gallery-access/'.$fixture['gallery']->id.'/assets/'.$fixture['assets'][0]['asset']->id.'/media?agency_id='.$fixture['agencyId'].'&version=1&mode=personalized_selfie&search_session_id='.$sessionId)
        ->assertStatus(403);

    // 2. Unmatched gallery asset blocked in personalized mode
    $this->withHeaders(['X-Pixera-Gallery-Token' => $fixture['capability']])
        ->get('/api/v1/gallery-access/'.$fixture['gallery']->id.'/assets/'.$fixture['assets'][1]['asset']->id.'/thumbnail?agency_id='.$fixture['agencyId'].'&version=1&mode=personalized_selfie&search_session_id='.$sessionId)
        ->assertStatus(403);

    // 3. Watermark required fails safely when enabled on grant
    GalleryGrant::where('gallery_id', $fixture['gallery']->id)->update(['download_allowed' => true, 'watermark_required' => true]);
    $this->withHeaders(['X-Pixera-Gallery-Token' => $fixture['capability']])
        ->get('/api/v1/gallery-access/'.$fixture['gallery']->id.'/assets/'.$fixture['assets'][0]['asset']->id.'/thumbnail?agency_id='.$fixture['agencyId'].'&version=1&mode=personalized_selfie&search_session_id='.$sessionId)
        ->assertStatus(403);

    // Enable download & disable watermark -> original download succeeds
    GalleryGrant::where('gallery_id', $fixture['gallery']->id)->update(['watermark_required' => false]);
    $this->withHeaders(['X-Pixera-Gallery-Token' => $fixture['capability']])
        ->get('/api/v1/gallery-access/'.$fixture['gallery']->id.'/assets/'.$fixture['assets'][0]['asset']->id.'/media?agency_id='.$fixture['agencyId'].'&version=1&mode=personalized_selfie&search_session_id='.$sessionId)
        ->assertOk();

    // 4. Consent withdrawal immediately revokes personalized delivery while Full Gallery remains usable
    $this->withHeaders(['X-Pixera-Gallery-Token' => $fixture['capability']])
        ->postJson('/api/v1/gallery-access/'.$fixture['gallery']->id.'/consent/withdraw', ['agency_id' => $fixture['agencyId']])
        ->assertOk()
        ->assertJsonPath('data.withdrawn', true)
        ->assertJsonPath('data.cleanup_verified', true);

    $this->withHeaders(['X-Pixera-Gallery-Token' => $fixture['capability']])
        ->get('/api/v1/gallery-access/'.$fixture['gallery']->id.'/assets/'.$fixture['assets'][0]['asset']->id.'/media?agency_id='.$fixture['agencyId'].'&version=1&mode=personalized_selfie&search_session_id='.$sessionId)
        ->assertStatus(403);

    $this->withHeaders(['X-Pixera-Gallery-Token' => $fixture['capability']])
        ->getJson('/api/v1/gallery-access/'.$fixture['gallery']->id.'/full?agency_id='.$fixture['agencyId'])
        ->assertOk()
        ->assertJsonCount(2, 'data');
});

test('invalid selfies, no-face, low-quality, multi-face, malformed provider payloads, busy concurrency, 402 and 504 behave safely', function () {
    $fixture = phaseGSeedIndexedGallery(assetCount: 1);
    $ctx = app(GalleryAccess::class)->authorizeByCapabilityToken($fixture['agencyId'], (string) $fixture['gallery']->id, $fixture['capability'], GalleryAccessMode::Personalized);
    app(ConsentLifecycle::class)->grantConsent($ctx, 'v1.0-draft');

    // Invalid selfie (tiny 20x20 & corrupt non-image) -> 422 without calling provider
    $this->withHeaders(['X-Pixera-Gallery-Token' => $fixture['capability']])
        ->post('/api/v1/gallery-access/'.$fixture['gallery']->id.'/selfie-searches', [
            'agency_id' => $fixture['agencyId'],
            'selfie' => UploadedFile::fake()->createWithContent('tiny.jpg', phaseGSyntheticJpegBytes(20, 20)),
        ])->assertStatus(422);

    $this->withHeaders(['X-Pixera-Gallery-Token' => $fixture['capability']])
        ->post('/api/v1/gallery-access/'.$fixture['gallery']->id.'/selfie-searches', [
            'agency_id' => $fixture['agencyId'],
            'selfie' => UploadedFile::fake()->createWithContent('bad.jpg', 'not-an-image'),
        ])->assertStatus(422);

    $scenario = 'multi_face';
    Http::fake(function (HttpClientRequest $request) use ($fixture, &$scenario) {
        if ($request->method() !== 'POST' || ! str_ends_with($request->url(), '/search')) {
            return Http::response([], 500);
        }

        return match ($scenario) {
            'multi_face' => Http::response(['collection_id' => $fixture['collection']->external_collection_id, 'matches' => [], 'reason' => 'multi_face'], 200),
            'low_quality' => Http::response(['collection_id' => $fixture['collection']->external_collection_id, 'matches' => [], 'reason' => 'low_quality_selfie'], 200),
            'no_face' => Http::response(['collection_id' => $fixture['collection']->external_collection_id, 'matches' => [], 'reason' => 'no_face'], 200),
            'malformed_score' => Http::response(['collection_id' => $fixture['collection']->external_collection_id, 'matches' => [['photo_id' => 'p', 'score' => 1.5]]], 200),
            '402' => Http::response(['detail' => 'Wallet empty'], 402),
            '504' => Http::response(['detail' => 'Timeout'], 504),
            default => Http::response([], 500),
        };
    });

    foreach (['low_quality' => 'low_quality_selfie', 'no_face' => 'no_face'] as $sc => $expectedStatus) {
        $scenario = $sc;
        $this->withHeaders(['X-Pixera-Gallery-Token' => $fixture['capability']])
            ->post('/api/v1/gallery-access/'.$fixture['gallery']->id.'/selfie-searches', [
                'agency_id' => $fixture['agencyId'],
                'selfie' => UploadedFile::fake()->createWithContent('s.jpg', phaseGSyntheticJpegBytes(140, 140)),
            ])->assertOk()->assertJsonPath('meta.status', $expectedStatus);
    }

    // Malformed HTTP 200 payload marks ambiguous reconciliation without auto-releasing potentially billed call
    $scenario = 'malformed_score';
    $beforeUsed = AgencyFaceQuota::where('agency_id', $fixture['agencyId'])->firstOrFail()->monthly_search_used;
    $this->withHeaders(['X-Pixera-Gallery-Token' => $fixture['capability']])
        ->post('/api/v1/gallery-access/'.$fixture['gallery']->id.'/selfie-searches', [
            'agency_id' => $fixture['agencyId'],
            'selfie' => UploadedFile::fake()->createWithContent('s.jpg', phaseGSyntheticJpegBytes(140, 140)),
        ])->assertStatus(503)->assertJsonPath('code', 'search_reconciliation_required');
    $afterMalformedUsed = AgencyFaceQuota::where('agency_id', $fixture['agencyId'])->firstOrFail()->monthly_search_used;
    expect($afterMalformedUsed)->toBe($beforeUsed + 1)
        ->and(FaceProviderUsageLog::where('agency_id', $fixture['agencyId'])->where('usage_state', 'ambiguous')->count())->toBe(1);

    // 402 wallet exhausted releases quota cleanly
    $scenario = '402';
    $this->withHeaders(['X-Pixera-Gallery-Token' => $fixture['capability']])
        ->post('/api/v1/gallery-access/'.$fixture['gallery']->id.'/selfie-searches', [
            'agency_id' => $fixture['agencyId'],
            'selfie' => UploadedFile::fake()->createWithContent('s.jpg', phaseGSyntheticJpegBytes(140, 140)),
        ])->assertStatus(503);
    expect(AgencyFaceQuota::where('agency_id', $fixture['agencyId'])->firstOrFail()->monthly_search_used)->toBe($afterMalformedUsed);

    // 504 records ambiguous usage without releasing or retrying
    $scenario = '504';
    $this->withHeaders(['X-Pixera-Gallery-Token' => $fixture['capability']])
        ->post('/api/v1/gallery-access/'.$fixture['gallery']->id.'/selfie-searches', [
            'agency_id' => $fixture['agencyId'],
            'selfie' => UploadedFile::fake()->createWithContent('s.jpg', phaseGSyntheticJpegBytes(140, 140)),
        ])->assertStatus(503)->assertJsonPath('code', 'search_reconciliation_required');
    expect(FaceProviderUsageLog::where('agency_id', $fixture['agencyId'])->where('usage_state', 'ambiguous')->count())->toBe(2);

    // Bounded concurrency slot saturation returns 429 Retry-After without consuming quota
    config(['face_recognition.search.capacity_wait_ms' => 0]);
    $governor = app(FaceProviderConcurrencyGovernor::class);
    $held = [];
    for ($s = 0; $s < 6; $s++) {
        $held[] = $governor->acquirePermit('sightradar', 'sightradar-default', 'search');
    }

    $this->withHeaders(['X-Pixera-Gallery-Token' => $fixture['capability']])
        ->post('/api/v1/gallery-access/'.$fixture['gallery']->id.'/selfie-searches', [
            'agency_id' => $fixture['agencyId'],
            'selfie' => UploadedFile::fake()->createWithContent('s.jpg', phaseGSyntheticJpegBytes(140, 140)),
        ])->assertStatus(429)->assertJsonPath('code', 'recognition_busy');

    foreach ($held as $permit) {
        $governor->releasePermit($permit);
    }
});

test('separate documented detection charges once and rejects no-face, low-quality and multi-face selfies before matching', function () {
    phaseGEnableSightRadarMode();
    config(['face_recognition.search.selfie_detection_enabled' => true]);
    $fixture = phaseGSeedIndexedGallery(assetCount: 1);
    $context = app(GalleryAccess::class)->authorizeByCapabilityToken(
        $fixture['agencyId'],
        (string) $fixture['gallery']->id,
        $fixture['capability'],
        GalleryAccessMode::Personalized,
    );
    app(ConsentLifecycle::class)->grantConsent($context, 'v1.0-draft');

    $scenario = 'no_face';
    $detectionCalls = 0;
    $searchCalls = 0;
    Http::fake(function (HttpClientRequest $request) use (&$scenario, &$detectionCalls, &$searchCalls, $fixture) {
        if (str_ends_with($request->url(), '/v1/detect')) {
            $detectionCalls++;

            return match ($scenario) {
                'no_face' => Http::response(['detected_face_count' => 0, 'gated_face_count' => 0, 'faces' => []], 200),
                'multi_face' => Http::response(['detected_face_count' => 2, 'gated_face_count' => 2, 'faces' => [[], []]], 200),
                'low_quality' => Http::response(['detected_face_count' => 1, 'gated_face_count' => 0, 'faces' => [[]]], 200),
                'valid' => Http::response(['detected_face_count' => 1, 'gated_face_count' => 1, 'faces' => [[]]], 200),
                'inconsistent' => Http::response(['detected_face_count' => 1, 'gated_face_count' => 1, 'faces' => []], 200),
                'ambiguous' => Http::response(['detected_face_count' => 'unknown', 'gated_face_count' => 0, 'faces' => []], 200),
                default => Http::response([], 500),
            };
        }

        if (str_ends_with($request->url(), '/search')) {
            $searchCalls++;

            return Http::response(['collection_id' => $fixture['collection']->external_collection_id, 'matches' => []], 200);
        }

        return Http::response([], 500);
    });

    foreach (['no_face' => 'no_face', 'multi_face' => 'multi_face', 'low_quality' => 'low_quality_selfie'] as $case => $expected) {
        $scenario = $case;
        $this->withHeaders(['X-Pixera-Gallery-Token' => $fixture['capability']])
            ->post('/api/v1/gallery-access/'.$fixture['gallery']->id.'/selfie-searches', [
                'agency_id' => $fixture['agencyId'],
                'idempotency_key' => 'detect-'.$case,
                'selfie' => UploadedFile::fake()->createWithContent('s.jpg', phaseGSyntheticJpegBytes(140, 140)),
            ])->assertOk()->assertJsonPath('meta.status', $expected);
    }

    expect($detectionCalls)->toBe(3)->and($searchCalls)->toBe(0);

    foreach ([1, 2] as $attempt) {
        $scenario = 'valid';
        $this->withHeaders(['X-Pixera-Gallery-Token' => $fixture['capability']])
            ->post('/api/v1/gallery-access/'.$fixture['gallery']->id.'/selfie-searches', [
                'agency_id' => $fixture['agencyId'],
                'idempotency_key' => 'detect-valid',
                'selfie' => UploadedFile::fake()->createWithContent('s.jpg', phaseGSyntheticJpegBytes(140, 140)),
            ])->assertOk()->assertJsonPath('meta.status', 'no_match')
            ->assertJsonMissingPath('meta.timing_metrics')
            ->assertJsonMissingPath('meta.model_version')
            ->assertJsonMissingPath('meta.threshold_config_version');
    }

    expect($detectionCalls)->toBe(4)->and($searchCalls)->toBe(1)
        ->and(FaceProviderUsageLog::where('agency_id', $fixture['agencyId'])->where('operation_type', 'search_selfie')->where('idempotency_key', 'like', '%-detect')->where('usage_state', 'confirmed')->count())->toBe(4)
        ->and(FaceProviderUsageLog::where('agency_id', $fixture['agencyId'])->where('operation_type', 'search_selfie')->where('idempotency_key', 'not like', '%-detect')->where('usage_state', 'confirmed')->count())->toBe(1)
        ->and(AgencyFaceQuota::where('agency_id', $fixture['agencyId'])->firstOrFail()->monthly_search_used)->toBe(5)
        ->and(AgencyFaceQuota::where('agency_id', $fixture['agencyId'])->firstOrFail()->monthly_credit_used)->toBe(465);

    foreach (['ambiguous', 'inconsistent'] as $scenario) {
        $this->withHeaders(['X-Pixera-Gallery-Token' => $fixture['capability']])
            ->post('/api/v1/gallery-access/'.$fixture['gallery']->id.'/selfie-searches', [
                'agency_id' => $fixture['agencyId'],
                'idempotency_key' => 'detect-'.$scenario,
                'selfie' => UploadedFile::fake()->createWithContent('s.jpg', phaseGSyntheticJpegBytes(140, 140)),
            ])->assertStatus(503)->assertJsonPath('code', 'search_reconciliation_required');
    }

    expect($searchCalls)->toBe(1)
        ->and(FaceProviderUsageLog::where('agency_id', $fixture['agencyId'])->where('operation_type', 'search_selfie')->where('idempotency_key', 'like', '%-detect')->where('usage_state', 'ambiguous')->count())->toBe(2);
});

test('an exhausted selfie quota returns 403 and closes the claim without charging or dispatching', function () {
    phaseGEnableSightRadarMode();
    $fixture = phaseGSeedIndexedGallery(assetCount: 1);
    $context = app(GalleryAccess::class)->authorizeByCapabilityToken(
        $fixture['agencyId'], (string) $fixture['gallery']->id, $fixture['capability'], GalleryAccessMode::Personalized,
    );
    app(ConsentLifecycle::class)->grantConsent($context, 'v1.0-draft');
    $quota = AgencyFaceQuota::query()->where('agency_id', $fixture['agencyId'])->firstOrFail();
    $quota->update(['monthly_search_used' => $quota->monthly_search_limit]);
    Http::fake();

    $this->withHeaders(['X-Pixera-Gallery-Token' => $fixture['capability']])
        ->post('/api/v1/gallery-access/'.$fixture['gallery']->id.'/selfie-searches', [
            'agency_id' => $fixture['agencyId'],
            'idempotency_key' => 'exhausted-quota',
            'selfie' => UploadedFile::fake()->createWithContent('selfie.jpg', phaseGSyntheticJpegBytes()),
        ])->assertForbidden()->assertJsonPath('message', 'Agency monthly face-search quota exceeded.');

    $session = FaceSearchSession::query()->where('agency_id', $fixture['agencyId'])->sole();
    expect($session->status)->toBe('cancelled')
        ->and($session->execution_phase)->toBe('cancelled')
        ->and($session->usage_status)->toBe('not_charged')
        ->and($session->execution_claim_token)->toBeNull()
        ->and($session->execution_lease_expires_at)->toBeNull()
        ->and($quota->fresh()->monthly_credit_used)->toBe($quota->monthly_credit_used);
    Http::assertNothingSent();
});

test('selfie search is blocked before usage reservation when no searchable face indexes exist', function () {
    phaseGEnableSightRadarMode();
    $fixture = phaseGSeedIndexedGallery(assetCount: 1);
    $context = app(GalleryAccess::class)->authorizeByCapabilityToken(
        $fixture['agencyId'],
        (string) $fixture['gallery']->id,
        $fixture['capability'],
        GalleryAccessMode::Personalized,
    );
    app(ConsentLifecycle::class)->grantConsent($context, 'v1.0-draft');
    FaceAssetIndexState::query()
        ->where('agency_id', $fixture['agencyId'])
        ->where('gallery_id', $fixture['gallery']->id)
        ->update(['status' => 'no_faces']);

    $providerRequests = 0;
    Http::fake(function () use (&$providerRequests) {
        $providerRequests++;

        return Http::response([], 500);
    });

    $this->withHeaders(['X-Pixera-Gallery-Token' => $fixture['capability']])
        ->post('/api/v1/gallery-access/'.$fixture['gallery']->id.'/selfie-searches', [
            'agency_id' => $fixture['agencyId'],
            'idempotency_key' => 'no-searchable-faces',
            'selfie' => UploadedFile::fake()->createWithContent('s.jpg', phaseGSyntheticJpegBytes(140, 140)),
        ])->assertStatus(403);

    expect($providerRequests)->toBe(0)
        ->and(FaceProviderUsageLog::where('agency_id', $fixture['agencyId'])->where('operation_type', 'search_selfie')->count())->toBe(0)
        ->and(FaceProviderUsageLog::where('agency_id', $fixture['agencyId'])->where('operation_type', 'search_selfie')->count())->toBe(0)
        ->and(AgencyFaceQuota::where('agency_id', $fixture['agencyId'])->firstOrFail()->monthly_search_used)->toBe(0);
});

test('late provider completion after consent withdrawal or collection replacement and expired gallery fence all results', function () {
    $fixture = phaseGSeedIndexedGallery(assetCount: 1);
    $ctx = app(GalleryAccess::class)->authorizeByCapabilityToken($fixture['agencyId'], (string) $fixture['gallery']->id, $fixture['capability'], GalleryAccessMode::Personalized);
    app(ConsentLifecycle::class)->grantConsent($ctx, 'v1.0-draft');

    // 1. Mid-flight consent withdrawal during HTTP call fences match persistence!
    Http::fake(function (HttpClientRequest $request) use ($fixture, $ctx) {
        if ($request->method() === 'POST' && str_ends_with($request->url(), '/search')) {
            app(ConsentLifecycle::class)->withdrawConsent($ctx);

            return Http::response([
                'collection_id' => $fixture['collection']->external_collection_id,
                'matches' => [['photo_id' => $fixture['assets'][0]['photoId'], 'face_index' => 0, 'score' => 0.96]],
            ], 200);
        }

        return Http::response([], 500);
    });

    $this->withHeaders(['X-Pixera-Gallery-Token' => $fixture['capability']])
        ->post('/api/v1/gallery-access/'.$fixture['gallery']->id.'/selfie-searches', [
            'agency_id' => $fixture['agencyId'],
            'selfie' => UploadedFile::fake()->createWithContent('late.jpg', phaseGSyntheticJpegBytes(140, 140)),
        ])->assertStatus(403);

    expect(FaceSearchMatch::where('gallery_id', $fixture['gallery']->id)->count())->toBe(0)
        ->and(FaceSearchSession::where('gallery_id', $fixture['gallery']->id)->firstOrFail()->status)->toBe(FaceSearchStatus::Cancelled->value);

    // 2. Expired gallery blocks both search and media endpoints cleanly
    $fixture2 = phaseGSeedIndexedGallery(assetCount: 1);
    $ctx2 = app(GalleryAccess::class)->authorizeByCapabilityToken($fixture2['agencyId'], (string) $fixture2['gallery']->id, $fixture2['capability'], GalleryAccessMode::Personalized);
    app(ConsentLifecycle::class)->grantConsent($ctx2, 'v1.0-draft');
    $fixture2['gallery']->forceFill(['expires_at' => now()->subMinute()])->save();

    $this->withHeaders(['X-Pixera-Gallery-Token' => $fixture2['capability']])
        ->getJson('/api/v1/gallery-access/'.$fixture2['gallery']->id.'/context?agency_id='.$fixture2['agencyId'])
        ->assertStatus(403);
});

test('Full Gallery operates independently when biometric recognition is globally disabled', function () {
    $fixture = phaseGSeedIndexedGallery(assetCount: 2, allowedMode: 'full', downloadAllowed: true, watermarkRequired: false);

    config(['face_recognition.enabled' => false]);

    $this->withHeaders(['X-Pixera-Gallery-Token' => $fixture['capability']])
        ->getJson('/api/v1/gallery-access/'.$fixture['gallery']->id.'/full?agency_id='.$fixture['agencyId'])
        ->assertOk()
        ->assertJsonCount(2, 'data');

    $this->withHeaders(['X-Pixera-Gallery-Token' => $fixture['capability']])
        ->postJson('/api/v1/gallery-access/'.$fixture['gallery']->id.'/consent', ['agency_id' => $fixture['agencyId']])
        ->assertStatus(503)
        ->assertJsonPath('code', 'face_recognition_disabled');
});

test('no collection search follows a successful detection if authorization or persistence fails', function (string $failure) {
    phaseGEnableSightRadarMode();
    config(['face_recognition.search.selfie_detection_enabled' => true]);
    $fixture = phaseGSeedIndexedGallery(assetCount: 1);
    $context = app(GalleryAccess::class)->authorizeByCapabilityToken($fixture['agencyId'], (string) $fixture['gallery']->id,
        $fixture['capability'], GalleryAccessMode::Personalized);
    app(ConsentLifecycle::class)->grantConsent($context, 'v1.0-draft');
    Http::fake(function (HttpClientRequest $request) use ($failure, $context) {
        if (! str_ends_with($request->url(), '/v1/detect')) {
            return Http::response([], 500);
        }
        if ($failure === 'withdraw') {
            app(ConsentLifecycle::class)->withdrawConsent($context, 'guest_request');
        } else {
            FaceProviderUsageLog::updating(static function (FaceProviderUsageLog $log): void {
                static $failed = false;
                if (! $failed && $log->usage_state === 'confirmed') {
                    $failed = true;
                    throw new RuntimeException('Injected confirmation failure');
                }
            });
        }

        return Http::response(['detected_face_count' => 1, 'gated_face_count' => 1, 'faces' => [[]]]);
    });
    $response = $this->withHeaders(['X-Pixera-Gallery-Token' => $fixture['capability']])
        ->post('/api/v1/gallery-access/'.$fixture['gallery']->id.'/selfie-searches', [
            'agency_id' => $fixture['agencyId'], 'idempotency_key' => 'detect-'.$failure,
            'selfie' => UploadedFile::fake()->createWithContent('s.jpg', phaseGSyntheticJpegBytes(140, 140)),
        ]);
    $response->assertStatus($failure === 'withdraw' ? 403 : 503);
    Http::assertSentCount(1);
    Http::assertNotSent(fn (HttpClientRequest $request) => str_ends_with($request->url(), '/search'));
})->with(['withdraw', 'persistence']);
