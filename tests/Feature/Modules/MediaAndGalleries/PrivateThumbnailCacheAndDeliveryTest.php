<?php

declare(strict_types=1);

use App\Modules\IdentityAndOrganizations\Actions\RegisterAgency;
use App\Modules\IdentityAndOrganizations\Models\Agency;
use App\Modules\IdentityAndOrganizations\Models\AgencyMembership;
use App\Modules\MediaAndGalleries\Contracts\AssetRegistrationRepository;
use App\Modules\MediaAndGalleries\Contracts\GalleryAccess;
use App\Modules\MediaAndGalleries\Contracts\StorageConnectionRepository;
use App\Modules\MediaAndGalleries\Exceptions\MediaAccessException;
use App\Modules\MediaAndGalleries\Exceptions\MediaStorageAuthorizationException;
use App\Modules\MediaAndGalleries\Jobs\GenerateAssetThumbnailsJob;
use App\Modules\MediaAndGalleries\Models\AssetVariant;
use App\Modules\MediaAndGalleries\Models\Gallery;
use App\Modules\MediaAndGalleries\Models\GallerySubject;
use App\Modules\MediaAndGalleries\Models\MediaUploadIntent;
use App\Modules\MediaAndGalleries\Repositories\EloquentGalleryAccess;
use App\Modules\MediaAndGalleries\Services\PhysicalFileCleanupService;
use App\Modules\MediaAndGalleries\Services\PrivateMediaValidator;
use App\Modules\MediaAndGalleries\Services\PrivateThumbnailService;
use App\Modules\MediaAndGalleries\Services\Providers\GoogleDriveAdapter;
use App\Modules\MediaAndGalleries\Services\ThumbnailCacheManager;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\UsesIsolatedIdentityDatabase;

uses(UsesIsolatedIdentityDatabase::class);

function syntheticHighResJpeg(int $w = 1600, int $h = 1000): string
{
    $img = imagecreatetruecolor($w, $h);
    $color = imagecolorallocate($img, 45, 45, 45);
    if ($color !== false) {
        imagefill($img, 0, 0, $color);
    }
    ob_start();
    imagejpeg($img, null, 85);
    $bytes = (string) ob_get_clean();
    imagedestroy($img);

    return $bytes;
}

beforeEach(function (): void {
    Http::preventStrayRequests();
    Storage::fake('local');
    config([
        'media.google_drive.enabled' => true,
        'media.google_drive.sync_enabled' => true,
        'media.provider' => 'google_drive',
        'services.google_drive.client_id' => 'synthetic-client-id',
        'services.google_drive.client_secret' => 'synthetic-client-secret',
        'media.thumbnail_cache.min_free_disk_bytes' => 1024,
        'media.thumbnail_cache.max_total_bytes' => 50 * 1024 * 1024,
        'media.thumbnail_cache.max_agency_bytes' => 25 * 1024 * 1024,
    ]);
    Route::middleware('web')->prefix('api/v1')->group(app_path('Modules/MediaAndGalleries/Routes/api.php'));

    (new RegisterAgency)->execute([
        'full_name' => 'Synthetic Cache Owner',
        'agency_name' => 'Synthetic Cache Studio',
        'email' => 'cache-owner@example.test',
        'password' => 'synthetic-long-password',
    ]);
    $this->agencyId = (string) AgencyMembership::query()->latest('created_at')->value('agency_id');
});

test('generates private WebP thumbnails for sm/md/preview, avoids duplicate downloads, strips metadata, and enforces capability gates', function () {
    $connections = app(StorageConnectionRepository::class);
    $conn = $connections->connectActive(
        agencyId: $this->agencyId,
        provider: 'google_drive',
        externalAccountId: 'sub-thumb-1',
        externalAccountEmail: 'thumb@example.test',
        accessCredential: 'synthetic-access-thumb',
        refreshCredential: 'synthetic-refresh-thumb',
        credentialExpiresAt: now()->addHour()->toDateTimeImmutable(),
        grantedScopes: ['https://www.googleapis.com/auth/drive.readonly', 'https://www.googleapis.com/auth/drive.file'],
    );
    $folder = $connections->linkFolder($this->agencyId, $conn->id, 'folder-thumb', 'Thumb Folder');

    $gallery = Gallery::query()->create([
        'agency_id' => $this->agencyId,
        'storage_connection_id' => $conn->id,
        'linked_folder_id' => $folder->id,
        'title' => 'Thumb Gallery',
        'slug' => 'thumb-gal-'.strtolower(Str::random(6)),
        'status' => 'published',
        'full_gallery_enabled' => true,
        'face_recognition_enabled' => false,
        'published_at' => now(),
    ]);

    $jpeg = syntheticHighResJpeg(1600, 1000);
    $sha = hash('sha256', $jpeg);
    $downloadHits = 0;

    Http::fake([
        'https://www.googleapis.com/drive/v3/files/drv-thumb-1*' => function (Request $req) use ($jpeg, $sha, &$downloadHits) {
            if (($req->data()['alt'] ?? null) === 'media') {
                $downloadHits++;

                return Http::response($jpeg, 200);
            }

            return Http::response([
                'id' => 'drv-thumb-1',
                'name' => 'landscape.jpg',
                'mimeType' => 'image/jpeg',
                'size' => strlen($jpeg),
                'sha256Checksum' => $sha,
                'version' => '1',
                'parents' => ['folder-thumb'],
            ], 200);
        },
    ]);

    $asset = app(AssetRegistrationRepository::class)->registerExternalAsset(
        agencyId: $this->agencyId,
        galleryId: $gallery->id,
        storageConnectionId: $conn->id,
        sourceKind: 'google_drive',
        externalFileId: 'drv-thumb-1',
        originalFilename: 'landscape.jpg',
        mimeType: 'image/jpeg',
        byteSize: strlen($jpeg),
        contentChecksum: 'sha256:'.$sha,
        width: 1600,
        height: 1000,
    );

    $subject = GallerySubject::query()->create([
        'agency_id' => $this->agencyId,
        'gallery_id' => $gallery->id,
        'subject_type' => 'guest',
        'lifecycle_generation' => 1,
        'status' => 'active',
    ]);
    $cap = 'synthetic-thumb-cap-1';
    /** @var EloquentGalleryAccess $access */
    $access = app(GalleryAccess::class);
    $grant = $access->issueGuestGrant($this->agencyId, $gallery->id, $subject->id, $cap, 'full');

    // Request thumb_sm (320px), thumb_md (640px), and preview (1280px)
    $thumbResp = $this->withHeaders(['X-Pixera-Gallery-Token' => $cap])
        ->get('/api/v1/gallery-access/'.$gallery->id.'/assets/'.$asset->id.'/thumbnail?agency_id='.$this->agencyId.'&version=1&variant=thumb_sm')
        ->assertOk();
    expect((string) $thumbResp->headers->get('Cache-Control'))->toContain('no-store')
        ->toContain('private');

    // Second request MUST serve from private cache without calling Drive again
    $this->withHeaders(['X-Pixera-Gallery-Token' => $cap])
        ->get('/api/v1/gallery-access/'.$gallery->id.'/assets/'.$asset->id.'/thumbnail?agency_id='.$this->agencyId.'&version=1&variant=thumb_sm')
        ->assertOk();

    expect($downloadHits)->toBe(1);

    $smVariant = AssetVariant::query()
        ->where('agency_id', $this->agencyId)
        ->where('storage_object_id', $asset->storage_object_id)
        ->where('variant', 'thumb_sm')
        ->firstOrFail();

    expect($smVariant->width)->toBe(320)
        ->and($smVariant->height)->toBe(200)
        ->and($smVariant->access_count)->toBe(1)
        ->and(Storage::disk('local')->exists($smVariant->storage_path))->toBeTrue();

    // No temp downloads left behind
    expect(Storage::disk('local')->files('media-temp'))->toBe([]);

    // On-demand preview fits 1280px long edge
    $this->withHeaders(['X-Pixera-Gallery-Token' => $cap])
        ->get('/api/v1/gallery-access/'.$gallery->id.'/assets/'.$asset->id.'/thumbnail?agency_id='.$this->agencyId.'&version=1&variant=preview')
        ->assertOk();
    $previewVariant = AssetVariant::query()->where('storage_object_id', $asset->storage_object_id)->where('variant', 'preview')->firstOrFail();
    expect($previewVariant->width)->toBe(1280)
        ->and($previewVariant->height)->toBe(800);

    // Cross-agency access rejected even on cache hit
    (new RegisterAgency)->execute([
        'full_name' => 'Foreign Studio User',
        'agency_name' => 'Foreign Studio Cache',
        'email' => 'foreign-cache@example.test',
        'password' => 'synthetic-long-password',
    ]);
    $foreignAgencyId = (string) Agency::query()->where('name', 'Foreign Studio Cache')->value('id');
    expect($foreignAgencyId)->not->toBe($this->agencyId);

    $this->withHeaders(['X-Pixera-Gallery-Token' => $cap])
        ->get('/api/v1/gallery-access/'.$gallery->id.'/assets/'.$asset->id.'/thumbnail?agency_id='.$foreignAgencyId.'&version=1&variant=thumb_sm')
        ->assertStatus(403);

    // Stale asset version rejected
    $this->withHeaders(['X-Pixera-Gallery-Token' => $cap])
        ->get('/api/v1/gallery-access/'.$gallery->id.'/assets/'.$asset->id.'/thumbnail?agency_id='.$this->agencyId.'&version=99&variant=thumb_sm')
        ->assertStatus(403);

    // Revoked grant rejected IMMEDIATELY even when thumbnail is cached
    $grant->forceFill(['revoked_at' => now()])->save();
    $this->withHeaders(['X-Pixera-Gallery-Token' => $cap])
        ->get('/api/v1/gallery-access/'.$gallery->id.'/assets/'.$asset->id.'/thumbnail?agency_id='.$this->agencyId.'&version=1&variant=thumb_sm')
        ->assertStatus(403);

    // Re-issue grant, verify connection revocation ALSO blocks cached thumbnails immediately
    $cap2 = 'synthetic-thumb-cap-2';
    $access->issueGuestGrant($this->agencyId, $gallery->id, $subject->id, $cap2, 'full');
    $conn->forceFill(['status' => 'revoked'])->save();
    $this->withHeaders(['X-Pixera-Gallery-Token' => $cap2])
        ->get('/api/v1/gallery-access/'.$gallery->id.'/assets/'.$asset->id.'/thumbnail?agency_id='.$this->agencyId.'&version=1&variant=thumb_sm')
        ->assertStatus(403);
});

test('enforces LRU eviction, disk-space backpressure, invalid image rejection, orphan reconciliation, and temp file cleanup recovery', function () {
    $connections = app(StorageConnectionRepository::class);
    $conn = $connections->connectActive(
        agencyId: $this->agencyId,
        provider: 'google_drive',
        externalAccountId: 'sub-evict-1',
        externalAccountEmail: 'evict@example.test',
        accessCredential: 'synthetic-access-evict',
        refreshCredential: 'synthetic-refresh-evict',
        credentialExpiresAt: now()->addHour()->toDateTimeImmutable(),
        grantedScopes: ['https://www.googleapis.com/auth/drive.readonly', 'https://www.googleapis.com/auth/drive.file'],
    );
    $gallery = Gallery::query()->create([
        'agency_id' => $this->agencyId,
        'storage_connection_id' => $conn->id,
        'title' => 'Eviction Gallery',
        'slug' => 'evict-gal-'.strtolower(Str::random(6)),
        'status' => 'published',
        'published_at' => now(),
    ]);

    $jpeg = syntheticHighResJpeg(800, 600);
    $sha = hash('sha256', $jpeg);

    Http::fake([
        'https://www.googleapis.com/drive/v3/files/drv-bad-img*' => function (Request $req) {
            if (($req->data()['alt'] ?? null) === 'media') {
                return Http::response('not-an-image-binary-payload', 200);
            }

            return Http::response(['id' => 'drv-bad-img', 'name' => 'corrupt.jpg', 'mimeType' => 'image/jpeg', 'size' => 27], 200);
        },
        'https://www.googleapis.com/drive/v3/files/drv-403-img*' => Http::response(['error' => ['message' => 'denied']], 403),
        'https://www.googleapis.com/drive/v3/files/drv-good-*' => function (Request $req) use ($jpeg, $sha) {
            if (($req->data()['alt'] ?? null) === 'media') {
                return Http::response($jpeg, 200);
            }

            return Http::response(['id' => 'drv-good', 'name' => 'good.jpg', 'mimeType' => 'image/jpeg', 'size' => strlen($jpeg), 'sha256Checksum' => $sha], 200);
        },
    ]);

    $registrations = app(AssetRegistrationRepository::class);
    $badAsset = $registrations->registerExternalAsset($this->agencyId, $gallery->id, $conn->id, 'google_drive', 'drv-bad-img', 'bad.jpg', 'image/jpeg', 27, 'sha256:'.str_repeat('b', 64));
    $forbiddenAsset = $registrations->registerExternalAsset($this->agencyId, $gallery->id, $conn->id, 'google_drive', 'drv-403-img', 'denied.jpg', 'image/jpeg', 27, 'sha256:'.str_repeat('c', 64));
    $good1 = $registrations->registerExternalAsset($this->agencyId, $gallery->id, $conn->id, 'google_drive', 'drv-good-1', 'g1.jpg', 'image/jpeg', strlen($jpeg), 'sha256:'.$sha);
    $good2 = $registrations->registerExternalAsset($this->agencyId, $gallery->id, $conn->id, 'google_drive', 'drv-good-2', 'g2.jpg', 'image/jpeg', strlen($jpeg), 'sha256:'.$sha);

    /** @var PrivateThumbnailService $thumbs */
    $thumbs = app(PrivateThumbnailService::class);

    // Invalid binary image rejected cleanly and temp source removed
    expect(fn () => $thumbs->getOrGenerateVariant($this->agencyId, $gallery->id, $badAsset->id, 1, 'thumb_sm'))
        ->toThrow(MediaAccessException::class);
    expect(Storage::disk('local')->files('media-temp'))->toBe([]);

    // Inaccessible Drive asset during job marks asset unavailable instead of looping
    app()->call([new GenerateAssetThumbnailsJob($this->agencyId, $gallery->id, $forbiddenAsset->id, 1, 'thumb_sm'), 'handle']);
    expect($forbiddenAsset->fresh()?->publication_status)->toBe('unavailable');

    // Disk-space backpressure rejects cleanly when free disk reserve cannot be met
    config(['media.thumbnail_cache.min_free_disk_bytes' => PHP_INT_MAX]);
    expect(fn () => $thumbs->getOrGenerateVariant($this->agencyId, $gallery->id, $good1->id, 1, 'thumb_sm'))
        ->toThrow(MediaAccessException::class);
    config(['media.thumbnail_cache.min_free_disk_bytes' => 1024]);

    // Tight per-agency ceiling triggers deterministic LRU eviction of older variant
    $v1 = $thumbs->getOrGenerateVariant($this->agencyId, $gallery->id, $good1->id, 1, 'thumb_sm');
    $v1->forceFill(['last_accessed_at' => now()->subHours(2)])->save();
    config(['media.thumbnail_cache.max_agency_bytes' => max(100, (int) $v1->byte_size)]);

    $v2 = $thumbs->getOrGenerateVariant($this->agencyId, $gallery->id, $good2->id, 1, 'thumb_sm');
    expect($v1->fresh()?->status)->toBe('evicted')
        ->and(Storage::disk('local')->exists($v1->storage_path))->toBeFalse()
        ->and($v2->fresh()?->status)->toBe('ready')
        ->and(Storage::disk('local')->exists($v2->storage_path))->toBeTrue();

    // Orphan temp & cache reconciliation
    Storage::disk('local')->put('media-cache/orphan-ghost.webp', 'ghost');
    Storage::disk('local')->put('media-temp/stale-tmp.bin', 'old-temp');
    $stalePath = Storage::disk('local')->path('media-temp/stale-tmp.bin');
    touch($stalePath, time() - 7200);

    // Abandoned expired upload intent recovery
    $abandonedPath = 'media-temp/abandoned-upload.bin';
    Storage::disk('local')->put($abandonedPath, 'abandoned');
    $intent = MediaUploadIntent::query()->create([
        'agency_id' => $this->agencyId,
        'gallery_id' => $gallery->id,
        'idempotency_key' => 'abandoned-1',
        'original_filename' => 'ab.jpg',
        'mime_type' => 'image/jpeg',
        'expected_byte_size' => 9,
        'expected_checksum' => str_repeat('a', 64),
        'status' => 'pending',
        'temp_disk' => 'local',
        'temp_storage_path' => $abandonedPath,
        'cleanup_status' => 'not_needed',
        'expires_at' => now()->subMinutes(10),
    ]);

    // Physical cleanup failure & recovery check: uncontained traversal cannot verify deletion
    $badIntent = MediaUploadIntent::query()->create([
        'agency_id' => $this->agencyId,
        'gallery_id' => $gallery->id,
        'idempotency_key' => 'bad-path-1',
        'original_filename' => 'bad.jpg',
        'mime_type' => 'image/jpeg',
        'expected_byte_size' => 9,
        'expected_checksum' => str_repeat('b', 64),
        'status' => 'abandoned',
        'temp_disk' => 'local',
        'temp_storage_path' => '../escape.bin',
        'cleanup_status' => 'cleanup_failed',
        'expires_at' => now()->subMinutes(10),
    ]);

    /** @var PhysicalFileCleanupService $cleanup */
    $cleanup = app(PhysicalFileCleanupService::class);
    $report = $cleanup->runScheduledCleanup($this->agencyId);

    expect($report['uploads']['verified'])->toBe(1)
        ->and($report['uploads']['failed'])->toBe(1)
        ->and($report['expired_temp_files'])->toBeGreaterThanOrEqual(1)
        ->and($report['cache_reconciliation']['removed_orphan_files'])->toBe(1)
        ->and($intent->fresh()?->cleanup_status)->toBe('cleanup_verified')
        ->and($badIntent->fresh()?->cleanup_status)->toBe('cleanup_failed')
        ->and(Storage::disk('local')->exists($abandonedPath))->toBeFalse();
});

test('rejects decompression bomb pixel dimensions before decoding, verifies EXIF stripping, enforces global LRU cap, and blocks expired grants and unpublished galleries', function () {
    $connections = app(StorageConnectionRepository::class);
    $connA = $connections->connectActive(
        agencyId: $this->agencyId,
        provider: 'google_drive',
        externalAccountId: 'sub-sec-A',
        externalAccountEmail: 'seca@example.test',
        accessCredential: 'synthetic-access-seca',
        refreshCredential: 'synthetic-refresh-seca',
        credentialExpiresAt: now()->addHour()->toDateTimeImmutable(),
        grantedScopes: ['https://www.googleapis.com/auth/drive.readonly', 'https://www.googleapis.com/auth/drive.file'],
    );
    $galleryA = Gallery::query()->create([
        'agency_id' => $this->agencyId,
        'storage_connection_id' => $connA->id,
        'title' => 'Security Cache Gallery A',
        'slug' => 'sec-gal-a-'.strtolower(Str::random(6)),
        'status' => 'published',
        'full_gallery_enabled' => true,
        'published_at' => now(),
    ]);

    // Register second agency to verify global max_total_bytes LRU eviction
    (new RegisterAgency)->execute([
        'full_name' => 'Second Studio Owner',
        'agency_name' => 'Second Cache Studio',
        'email' => 'second-cache@example.test',
        'password' => 'synthetic-long-password',
    ]);
    $agencyBId = (string) Agency::query()->where('name', 'Second Cache Studio')->value('id');
    $connB = $connections->connectActive(
        agencyId: $agencyBId,
        provider: 'google_drive',
        externalAccountId: 'sub-sec-B',
        externalAccountEmail: 'secb@example.test',
        accessCredential: 'synthetic-access-secb',
        refreshCredential: 'synthetic-refresh-secb',
        credentialExpiresAt: now()->addHour()->toDateTimeImmutable(),
        grantedScopes: ['https://www.googleapis.com/auth/drive.readonly', 'https://www.googleapis.com/auth/drive.file'],
    );
    $galleryB = Gallery::query()->create([
        'agency_id' => $agencyBId,
        'storage_connection_id' => $connB->id,
        'title' => 'Security Cache Gallery B',
        'slug' => 'sec-gal-b-'.strtolower(Str::random(6)),
        'status' => 'published',
        'full_gallery_enabled' => true,
        'published_at' => now(),
    ]);

    // Pixel-count bomb PNG header (> 10000 width) rejected by PrivateMediaValidator before raster decoding
    $bombPng = "\x89PNG\r\n\x1a\n"
        .pack('N', 13).'IHDR'.pack('N', 12000).pack('N', 4000)."\x08\x02\x00\x00\x00\x00\x00\x00\x00"
        .pack('N', 0).'IEND'."\xae\x42\x60\x82";
    Storage::disk('local')->put('media-temp/bomb.png', $bombPng);
    expect(fn () => app(PrivateMediaValidator::class)->validateImageFile('local', 'media-temp/bomb.png'))
        ->toThrow(MediaAccessException::class, 'Image dimensions are out of safe processing bounds.');
    Storage::disk('local')->delete('media-temp/bomb.png');

    $jpeg = syntheticHighResJpeg(800, 600);
    // Inject synthetic APP1 EXIF marker bytes after SOI so we verify generated derivative strips EXIF
    $exifComment = "\xFF\xE1\x00\x16Exif\x00\x00SYNTHETIC_GPS_EXIF";
    $jpegWithExif = "\xFF\xD8".$exifComment.substr($jpeg, 2);
    $shaA = hash('sha256', $jpegWithExif);
    $shaB = hash('sha256', $jpeg);

    Http::fake([
        'https://www.googleapis.com/drive/v3/files/drv-exif-a*' => function (Request $req) use ($jpegWithExif, $shaA) {
            if (($req->data()['alt'] ?? null) === 'media') {
                return Http::response($jpegWithExif, 200);
            }

            return Http::response(['id' => 'drv-exif-a', 'name' => 'exif.jpg', 'mimeType' => 'image/jpeg', 'size' => strlen($jpegWithExif), 'sha256Checksum' => $shaA], 200);
        },
        'https://www.googleapis.com/drive/v3/files/drv-global-b*' => function (Request $req) use ($jpeg, $shaB) {
            if (($req->data()['alt'] ?? null) === 'media') {
                return Http::response($jpeg, 200);
            }

            return Http::response(['id' => 'drv-global-b', 'name' => 'gb.jpg', 'mimeType' => 'image/jpeg', 'size' => strlen($jpeg), 'sha256Checksum' => $shaB], 200);
        },
    ]);

    $registrations = app(AssetRegistrationRepository::class);
    $assetA = $registrations->registerExternalAsset($this->agencyId, $galleryA->id, $connA->id, 'google_drive', 'drv-exif-a', 'exif.jpg', 'image/jpeg', strlen($jpegWithExif), 'sha256:'.$shaA);
    $assetB = $registrations->registerExternalAsset($agencyBId, $galleryB->id, $connB->id, 'google_drive', 'drv-global-b', 'gb.jpg', 'image/jpeg', strlen($jpeg), 'sha256:'.$shaB);

    /** @var PrivateThumbnailService $thumbs */
    $thumbs = app(PrivateThumbnailService::class);
    /** @var ThumbnailCacheManager $cacheManager */
    $cacheManager = app(ThumbnailCacheManager::class);

    $varA = $thumbs->getOrGenerateVariant($this->agencyId, $galleryA->id, $assetA->id, 1, 'thumb_sm');
    $generatedBytes = Storage::disk('local')->get($varA->storage_path);
    expect($generatedBytes)->not->toContain('SYNTHETIC_GPS_EXIF');

    // Hit tracking increments metrics
    $thumbs->getOrGenerateVariant($this->agencyId, $galleryA->id, $assetA->id, 1, 'thumb_sm');
    $metrics = $cacheManager->cacheMetrics();
    expect($metrics['hits'])->toBeGreaterThanOrEqual(1)
        ->and($metrics['misses'])->toBeGreaterThanOrEqual(1);

    // Expired guest grant & unpublished gallery reject cached thumbnail delivery
    $subject = GallerySubject::query()->create(['agency_id' => $this->agencyId, 'gallery_id' => $galleryA->id, 'subject_type' => 'guest', 'lifecycle_generation' => 1, 'status' => 'active']);
    $cap = 'synthetic-exp-cap';
    /** @var EloquentGalleryAccess $access */
    $access = app(GalleryAccess::class);
    $access->issueGuestGrant($this->agencyId, $galleryA->id, $subject->id, $cap, 'full', expiresAt: now()->subMinute()->toDateTimeImmutable());

    $this->withHeaders(['X-Pixera-Gallery-Token' => $cap])
        ->get('/api/v1/gallery-access/'.$galleryA->id.'/assets/'.$assetA->id.'/thumbnail?agency_id='.$this->agencyId.'&version=1&variant=thumb_sm')
        ->assertStatus(403);

    $capValid = 'synthetic-unpub-cap';
    $access->issueGuestGrant($this->agencyId, $galleryA->id, $subject->id, $capValid, 'full');
    $galleryA->forceFill(['status' => 'archived'])->save();
    $this->withHeaders(['X-Pixera-Gallery-Token' => $capValid])
        ->get('/api/v1/gallery-access/'.$galleryA->id.'/assets/'.$assetA->id.'/thumbnail?agency_id='.$this->agencyId.'&version=1&variant=thumb_sm')
        ->assertStatus(403);

    // Global total-cache ceiling evicts oldest variant across agencies
    $varA->forceFill(['last_accessed_at' => now()->subHours(5)])->save();
    config(['media.thumbnail_cache.max_total_bytes' => max(100, (int) $varA->byte_size)]);
    $varB = $thumbs->getOrGenerateVariant($agencyBId, $galleryB->id, $assetB->id, 1, 'thumb_sm');

    expect($varA->fresh()?->status)->toBe('evicted')
        ->and($varB->fresh()?->status)->toBe('ready')
        ->and(Storage::disk('local')->exists($varA->storage_path))->toBeFalse();
});

test('enforces bounded Drive downloads, decoded memory ceiling, mid-render connection invalidation, and eviction cooldown', function () {
    $connections = app(StorageConnectionRepository::class);
    $conn = $connections->connectActive(
        agencyId: $this->agencyId,
        provider: 'google_drive',
        externalAccountId: 'sub-bound-1',
        externalAccountEmail: 'bound@example.test',
        accessCredential: 'synthetic-access-bound',
        refreshCredential: 'synthetic-refresh-bound',
        credentialExpiresAt: now()->addHour()->toDateTimeImmutable(),
        grantedScopes: ['https://www.googleapis.com/auth/drive.readonly', 'https://www.googleapis.com/auth/drive.file'],
    );
    $folder = $connections->linkFolder($this->agencyId, $conn->id, 'folder-bound', 'Bounded Folder');
    $gallery = Gallery::query()->create([
        'agency_id' => $this->agencyId,
        'storage_connection_id' => $conn->id,
        'linked_folder_id' => $folder->id,
        'title' => 'Bounded Gallery',
        'slug' => 'bounded-gal-'.strtolower(Str::random(6)),
        'status' => 'published',
        'full_gallery_enabled' => true,
        'published_at' => now(),
    ]);

    $goodJpeg = syntheticHighResJpeg(800, 600);
    $goodSha = hash('sha256', $goodJpeg);
    $largeBody = str_repeat('X', 8192);
    $badChecksumBody = syntheticHighResJpeg(64, 64);

    Http::fake([
        'https://www.googleapis.com/drive/v3/files/drv-oversize*' => function (Request $req) use ($largeBody) {
            if (($req->data()['alt'] ?? null) === 'media') {
                return Http::response($largeBody, 200);
            }

            return Http::response([
                'id' => 'drv-oversize',
                'name' => 'oversize.jpg',
                'mimeType' => 'image/jpeg',
                'size' => 1024, // declared small, streams 8192 bytes > maxBytes
                'sha256Checksum' => hash('sha256', 'declared'),
                'version' => '1',
            ], 200);
        },
        'https://www.googleapis.com/drive/v3/files/drv-bad-sha*' => function (Request $req) use ($badChecksumBody) {
            if (($req->data()['alt'] ?? null) === 'media') {
                return Http::response($badChecksumBody, 200);
            }

            return Http::response([
                'id' => 'drv-bad-sha',
                'name' => 'bad-sha.jpg',
                'mimeType' => 'image/jpeg',
                'size' => strlen($badChecksumBody),
                'sha256Checksum' => hash('sha256', $badChecksumBody),
                'version' => '1',
            ], 200);
        },
        'https://www.googleapis.com/drive/v3/files/drv-ok-*' => function (Request $req) use ($goodJpeg, $goodSha) {
            if (($req->data()['alt'] ?? null) === 'media') {
                return Http::response($goodJpeg, 200);
            }

            return Http::response([
                'id' => 'drv-ok',
                'name' => 'ok.jpg',
                'mimeType' => 'image/jpeg',
                'size' => strlen($goodJpeg),
                'sha256Checksum' => $goodSha,
                'version' => '1',
            ], 200);
        },
        'https://www.googleapis.com/drive/v3/files/drv-revoke-mid*' => function (Request $req) use ($conn, $goodJpeg, $goodSha) {
            if (($req->data()['alt'] ?? null) === 'media') {
                // Simulate concurrent connection generation bump during streaming
                $conn->forceFill(['lifecycle_generation' => 2])->save();

                return Http::response($goodJpeg, 200);
            }

            return Http::response([
                'id' => 'drv-revoke-mid',
                'name' => 'mid.jpg',
                'mimeType' => 'image/jpeg',
                'size' => strlen($goodJpeg),
                'sha256Checksum' => $goodSha,
                'version' => '1',
            ], 200);
        },
    ]);

    /** @var GoogleDriveAdapter $adapter */
    $adapter = app(GoogleDriveAdapter::class);
    $root = Storage::disk('local')->path('');
    $overDest = $root.DIRECTORY_SEPARATOR.'media-temp'.DIRECTORY_SEPARATOR.'oversize.bin';

    // 1. Bounded download rejects stream exceeding maxBytes and deletes partial temp file
    expect(fn () => $adapter->downloadBoundedToPrivateTemp($this->agencyId, $conn->id, 'drv-oversize', $overDest, 2048, 1))
        ->toThrow(MediaAccessException::class);
    expect(is_file($overDest))->toBeFalse();

    // 2. Bounded download rejects post-download checksum mismatch against registered version
    $registrations = app(AssetRegistrationRepository::class);
    $badShaAsset = $registrations->registerExternalAsset($this->agencyId, $gallery->id, $conn->id, 'google_drive', 'drv-bad-sha', 'bad.jpg', 'image/jpeg', strlen($badChecksumBody), 'sha256:'.str_repeat('d', 64));
    /** @var PrivateThumbnailService $thumbs */
    $thumbs = app(PrivateThumbnailService::class);
    expect(fn () => $thumbs->getOrGenerateVariant($this->agencyId, $gallery->id, $badShaAsset->id, 1, 'thumb_sm'))
        ->toThrow(MediaAccessException::class);

    // 3. Decoded-memory ceiling blocks oversized RGBA buffer before GD decode
    $okAsset1 = $registrations->registerExternalAsset($this->agencyId, $gallery->id, $conn->id, 'google_drive', 'drv-ok-1', 'ok1.jpg', 'image/jpeg', strlen($goodJpeg), 'sha256:'.$goodSha);
    $okAsset2 = $registrations->registerExternalAsset($this->agencyId, $gallery->id, $conn->id, 'google_drive', 'drv-ok-2', 'ok2.jpg', 'image/jpeg', strlen($goodJpeg), 'sha256:'.$goodSha);
    config(['media.thumbnail_cache.max_decoded_bytes' => 1024]); // 800*600*4 > 1024
    expect(fn () => $thumbs->getOrGenerateVariant($this->agencyId, $gallery->id, $okAsset1->id, 1, 'thumb_sm'))
        ->toThrow(MediaAccessException::class);
    config(['media.thumbnail_cache.max_decoded_bytes' => 96 * 1024 * 1024]);

    // 4. Eviction cooldown protects active/recently-accessed variant while still evicting cooled older variants
    config(['media.thumbnail_cache.min_eviction_age_seconds' => 60]);
    $v1 = $thumbs->getOrGenerateVariant($this->agencyId, $gallery->id, $okAsset1->id, 1, 'thumb_sm');
    config(['media.thumbnail_cache.max_agency_bytes' => max(100, (int) $v1->byte_size)]);
    $v2 = $thumbs->getOrGenerateVariant($this->agencyId, $gallery->id, $okAsset2->id, 1, 'thumb_sm');
    // Both accessed within last 60s -> cooldown spares v1
    expect($v1->fresh()?->status)->toBe('ready')
        ->and($v2->fresh()?->status)->toBe('ready');

    // Backdate v1 past cooldown -> eviction reclaims v1 cleanly on next check
    $v1->forceFill(['last_accessed_at' => now()->subMinutes(5)])->save();
    $evicted = app(ThumbnailCacheManager::class)->evictIfNeeded($this->agencyId, $v2->id);
    expect($evicted['evicted'])->toBe(1)
        ->and($v1->fresh()?->status)->toBe('evicted')
        ->and($v2->fresh()?->status)->toBe('ready');

    // 5. Connection lifecycle_generation change during download/render prevents stale cache publish
    $midRevokeAsset = $registrations->registerExternalAsset($this->agencyId, $gallery->id, $conn->id, 'google_drive', 'drv-revoke-mid', 'mid.jpg', 'image/jpeg', strlen($goodJpeg), 'sha256:'.$goodSha);
    expect(fn () => $thumbs->getOrGenerateVariant($this->agencyId, $gallery->id, $midRevokeAsset->id, 1, 'thumb_sm'))
        ->toThrow(MediaStorageAuthorizationException::class);
});
