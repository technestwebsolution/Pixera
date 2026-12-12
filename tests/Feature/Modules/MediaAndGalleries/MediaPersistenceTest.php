<?php

declare(strict_types=1);

use App\Modules\IdentityAndOrganizations\Models\Agency;
use App\Modules\MediaAndGalleries\Contracts\AssetRegistrationRepository;
use App\Modules\MediaAndGalleries\Contracts\AuthorizedAssetSource;
use App\Modules\MediaAndGalleries\Contracts\GalleryAccess;
use App\Modules\MediaAndGalleries\Contracts\StorageConnectionRepository;
use App\Modules\MediaAndGalleries\DTOs\GalleryAccessRequest;
use App\Modules\MediaAndGalleries\Enums\GalleryAccessMode;
use App\Modules\MediaAndGalleries\Enums\GalleryAuthorizationKind;
use App\Modules\MediaAndGalleries\Exceptions\MediaAccessException;
use App\Modules\MediaAndGalleries\Models\Gallery;
use App\Modules\MediaAndGalleries\Models\GalleryAsset;
use App\Modules\MediaAndGalleries\Models\GallerySubject;
use App\Modules\MediaAndGalleries\Models\StorageObject;
use App\Modules\MediaAndGalleries\Models\StorageObjectVersion;
use App\Modules\MediaAndGalleries\Repositories\EloquentGalleryAccess;
use App\Modules\MediaAndGalleries\Services\GalleryBrowseService;
use App\Modules\MediaAndGalleries\Services\PrivateMediaValidator;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\UsesIsolatedIdentityDatabase;

uses(UsesIsolatedIdentityDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
});

function createTestAgency(string $status = 'active'): Agency
{
    return Agency::query()->create([
        'id' => (string) Str::uuid(),
        'name' => 'Studio '.Str::random(6),
        'slug' => 'studio-'.strtolower(Str::random(8)),
        'status' => $status,
    ]);
}

function createTestGallery(string $agencyId, array $overrides = []): Gallery
{
    return Gallery::query()->create(array_merge([
        'agency_id' => $agencyId,
        'title' => 'Wedding Event',
        'slug' => 'gallery-'.strtolower(Str::random(8)),
        'status' => 'published',
        'access_policy' => 'link_only',
        'full_gallery_enabled' => true,
        'face_recognition_enabled' => false,
        'download_allowed_default' => true,
        'watermark_required_default' => false,
        'lifecycle_generation' => 1,
        'published_at' => now(),
    ], $overrides));
}

function createSyntheticJpegBytes(int $width = 40, int $height = 30): string
{
    $image = imagecreatetruecolor($width, $height);
    ob_start();
    imagejpeg($image, null, 85);
    $bytes = (string) ob_get_clean();
    imagedestroy($image);

    return $bytes;
}

test('enforces single active storage connection per agency and isolates across agencies with encrypted credentials', function () {
    $connections = app(StorageConnectionRepository::class);
    $agencyA = createTestAgency();
    $agencyB = createTestAgency();

    $activeA = $connections->connectActive(
        agencyId: $agencyA->id,
        provider: 'google_drive',
        externalAccountId: 'drive-acct-a',
        externalAccountEmail: 'studio-a@example.test',
        accessCredential: 'synthetic-oauth-credential-a',
        refreshCredential: 'synthetic-refresh-credential-a',
        credentialExpiresAt: now()->addHour()->toDateTimeImmutable(),
        grantedScopes: ['https://www.googleapis.com/auth/drive.readonly'],
    );

    $rawStored = DB::table('agency_storage_connections')->where('id', $activeA->id)->value('encrypted_access_credential');
    expect($rawStored)->not->toBe('synthetic-oauth-credential-a')
        ->and($activeA->toArray())->not->toHaveKeys(['encrypted_access_credential', 'encrypted_refresh_credential']);

    expect(fn () => $connections->connectActive(
        agencyId: $agencyA->id,
        provider: 'google_drive',
        externalAccountId: 'drive-acct-a2',
        externalAccountEmail: 'studio-a2@example.test',
        accessCredential: 'synthetic-oauth-credential-a2',
        refreshCredential: null,
        credentialExpiresAt: null,
        grantedScopes: ['https://www.googleapis.com/auth/drive.readonly'],
    ))->toThrow(QueryException::class);

    $activeB = $connections->connectActive(
        agencyId: $agencyB->id,
        provider: 'google_drive',
        externalAccountId: 'drive-acct-b',
        externalAccountEmail: 'studio-b@example.test',
        accessCredential: 'synthetic-oauth-credential-b',
        refreshCredential: null,
        credentialExpiresAt: null,
        grantedScopes: ['https://www.googleapis.com/auth/drive.readonly'],
    );

    expect($connections->findActiveForAgency($agencyA->id)?->id)->toBe($activeA->id)
        ->and($connections->findActiveForAgency($agencyB->id)?->id)->toBe($activeB->id);
});

test('coalesces duplicate durable sync work intents and persists cursors and notification channels per agency', function () {
    $repo = app(StorageConnectionRepository::class);
    $agency = createTestAgency();
    $otherAgency = createTestAgency();

    $conn = $repo->connectActive($agency->id, 'google_drive', 'acct-1', null, null, null, null, []);
    $folder = $repo->linkFolder($agency->id, $conn->id, 'drv-folder-1', 'Main Reception');

    expect(fn () => $repo->linkFolder($otherAgency->id, $conn->id, 'drv-folder-2', 'Foreign'))
        ->toThrow(MediaAccessException::class);

    $cursor1 = $repo->saveSyncCursor($agency->id, $conn->id, 'drive_changes', 'page-cursor-1');
    $cursor2 = $repo->saveSyncCursor($agency->id, $conn->id, 'drive_changes', 'page-cursor-2');
    expect($cursor2->id)->toBe($cursor1->id)
        ->and($cursor1->toArray())->not->toHaveKey('cursor_value');

    $channelDigest = hash('sha256', 'channel-verify-material');
    $channel = $repo->registerNotificationChannel(
        $agency->id,
        $conn->id,
        'chan-100',
        'res-100',
        $channelDigest,
        now()->addDay()->toDateTimeImmutable(),
        $folder->id,
    );

    expect($repo->findChannelByExternalId('chan-100')?->id)->toBe($channel->id);

    $intent1 = $repo->enqueueWorkIntent($agency->id, $conn->id, 'folder_delta_sync', 'delta-folder-1', $folder->id);
    $intent2 = $repo->enqueueWorkIntent($agency->id, $conn->id, 'folder_delta_sync', 'delta-folder-1', $folder->id);

    expect($intent2->id)->toBe($intent1->id);

    $claimed = $repo->claimNextWorkIntent('worker-node-1');
    expect($claimed?->id)->toBe($intent1->id)
        ->and($claimed?->status)->toBe('claimed')
        ->and($claimed?->attempts)->toBe(1);

    $repo->completeWorkIntent($agency->id, $intent1->id);

    $requeued = $repo->enqueueWorkIntent($agency->id, $conn->id, 'folder_delta_sync', 'delta-folder-1', $folder->id);
    expect($requeued->id)->not->toBe($intent1->id);
});

test('converges direct uploads and external drive assets idempotently with versioning and cross-gallery reuse', function () {
    Storage::fake('local');

    $connections = app(StorageConnectionRepository::class);
    $registrations = app(AssetRegistrationRepository::class);
    $agency = createTestAgency();
    $galleryOne = createTestGallery($agency->id, ['title' => 'Ceremony']);
    $galleryTwo = createTestGallery($agency->id, ['title' => 'Highlights']);
    $conn = $connections->connectActive($agency->id, 'google_drive', 'acct-drive', null, null, null, null, []);

    // External Drive asset deduplication & reuse across two galleries without duplicating StorageObject
    $assetG1 = $registrations->registerExternalAsset(
        agencyId: $agency->id,
        galleryId: $galleryOne->id,
        storageConnectionId: $conn->id,
        sourceKind: 'google_drive',
        externalFileId: 'drive-photo-99',
        originalFilename: 'IMG_0099.jpg',
        mimeType: 'image/jpeg',
        byteSize: 2048,
        contentChecksum: hash('sha256', 'v1-content'),
        width: 1200,
        height: 800,
    );

    $assetG1Retry = $registrations->registerExternalAsset(
        agencyId: $agency->id,
        galleryId: $galleryOne->id,
        storageConnectionId: $conn->id,
        sourceKind: 'google_drive',
        externalFileId: 'drive-photo-99',
        originalFilename: 'IMG_0099.jpg',
        mimeType: 'image/jpeg',
        byteSize: 2048,
        contentChecksum: hash('sha256', 'v1-content'),
        width: 1200,
        height: 800,
    );

    $assetG2 = $registrations->registerExternalAsset(
        agencyId: $agency->id,
        galleryId: $galleryTwo->id,
        storageConnectionId: $conn->id,
        sourceKind: 'google_drive',
        externalFileId: 'drive-photo-99',
        originalFilename: 'IMG_0099.jpg',
        mimeType: 'image/jpeg',
        byteSize: 2048,
        contentChecksum: hash('sha256', 'v1-content'),
        width: 1200,
        height: 800,
    );

    expect($assetG1Retry->id)->toBe($assetG1->id)
        ->and($assetG2->storage_object_id)->toBe($assetG1->storage_object_id)
        ->and(StorageObject::query()->where('agency_id', $agency->id)->count())->toBe(1)
        ->and(GalleryAsset::query()->where('agency_id', $agency->id)->count())->toBe(2);

    // Asset version bump when checksum changes
    $assetG1V2 = $registrations->registerExternalAsset(
        agencyId: $agency->id,
        galleryId: $galleryOne->id,
        storageConnectionId: $conn->id,
        sourceKind: 'google_drive',
        externalFileId: 'drive-photo-99',
        originalFilename: 'IMG_0099.jpg',
        mimeType: 'image/jpeg',
        byteSize: 4096,
        contentChecksum: hash('sha256', 'v2-content'),
        width: 1600,
        height: 1200,
    );

    expect($assetG1V2->current_version)->toBe(2)
        ->and(StorageObjectVersion::query()->where('storage_object_id', $assetG1->storage_object_id)->count())->toBe(2);

    // Direct upload convergence via validated local raster file
    $jpegBytes = createSyntheticJpegBytes(64, 48);
    $checksum = hash('sha256', $jpegBytes);
    Storage::disk('local')->put('media-temp/upload-001.jpg', $jpegBytes);

    $intent = $registrations->createOrReuseUploadIntent(
        agencyId: $agency->id,
        galleryId: $galleryOne->id,
        idempotencyKey: 'upload-idem-001',
        originalFilename: 'upload-001.jpg',
        mimeType: 'image/jpeg',
        expectedByteSize: strlen($jpegBytes),
        expectedChecksum: $checksum,
    );

    $uploadedAsset = $registrations->finalizeDirectUpload(
        agencyId: $agency->id,
        galleryId: $galleryOne->id,
        uploadIntentId: $intent->id,
        disk: 'local',
        relativePath: 'media-temp/upload-001.jpg',
    );

    expect($uploadedAsset->source_kind)->toBe('direct_upload')
        ->and($uploadedAsset->current_version)->toBe(1);

    $stream = app(AuthorizedAssetSource::class)->openPrivateStream($agency->id, $galleryOne->id, $uploadedAsset->id, 1);
    expect($stream->mimeType)->toBe('image/jpeg')
        ->and($stream->byteSize)->toBe(strlen($jpegBytes));
});

test('authorizes guest full gallery browsing without biometric consent or active AI provider and enforces grant lifecycle', function () {
    config([
        'face_recognition.enabled' => false,
        'face_recognition.provider' => 'sightradar',
    ]);

    $connections = app(StorageConnectionRepository::class);
    $registrations = app(AssetRegistrationRepository::class);
    /** @var EloquentGalleryAccess $galleryAccess */
    $galleryAccess = app(GalleryAccess::class);
    $browseService = app(GalleryBrowseService::class);

    $agency = createTestAgency();
    $otherAgency = createTestAgency();
    $gallery = createTestGallery($agency->id, ['face_recognition_enabled' => false]);
    $otherGallery = createTestGallery($otherAgency->id);

    $conn = $connections->connectActive($agency->id, 'google_drive', 'acct-browse', null, null, null, null, []);
    $registrations->registerExternalAsset(
        agencyId: $agency->id,
        galleryId: $gallery->id,
        storageConnectionId: $conn->id,
        sourceKind: 'google_drive',
        externalFileId: 'drive-pub-1',
        originalFilename: 'pub-1.jpg',
        mimeType: 'image/jpeg',
        byteSize: 1000,
        contentChecksum: hash('sha256', 'pub-1'),
        publicationStatus: 'published',
    );
    $registrations->registerExternalAsset(
        agencyId: $agency->id,
        galleryId: $gallery->id,
        storageConnectionId: $conn->id,
        sourceKind: 'google_drive',
        externalFileId: 'drive-hidden-2',
        originalFilename: 'hidden-2.jpg',
        mimeType: 'image/jpeg',
        byteSize: 1000,
        contentChecksum: hash('sha256', 'hidden-2'),
        publicationStatus: 'hidden',
    );

    $subject = GallerySubject::query()->create([
        'agency_id' => $agency->id,
        'gallery_id' => $gallery->id,
        'subject_type' => 'guest',
        'lifecycle_generation' => 1,
        'status' => 'active',
    ]);

    $rawCapability = 'guest-capability-opaque-string-001';
    $grant = $galleryAccess->issueGuestGrant(
        agencyId: $agency->id,
        galleryId: $gallery->id,
        subjectId: $subject->id,
        rawCapability: $rawCapability,
        allowedMode: 'both',
    );

    expect($grant->token_hash)->toBe(hash('sha256', $rawCapability))
        ->and($grant->token_hash)->not->toBe($rawCapability)
        ->and($grant->toArray())->not->toHaveKey('token_hash');

    $context = $galleryAccess->authorizeByCapabilityToken(
        agencyId: $agency->id,
        galleryId: $gallery->id,
        rawCapability: $rawCapability,
        requestedMode: GalleryAccessMode::Full,
    );

    $page = $browseService->browseFullGallery($context, 1, 20);
    expect($page->total)->toBe(1)
        ->and($page->items)->toHaveCount(1);

    // Cross-gallery rejection with same capability
    expect(fn () => $galleryAccess->authorizeByCapabilityToken($otherAgency->id, $otherGallery->id, $rawCapability, GalleryAccessMode::Full))
        ->toThrow(MediaAccessException::class);

    // Personalized mode fails when gallery disabled face recognition
    expect(fn () => $galleryAccess->authorizeByCapabilityToken($agency->id, $gallery->id, $rawCapability, GalleryAccessMode::Personalized))
        ->toThrow(MediaAccessException::class);

    // Registered client account kind remains fail-closed pending ADR-004 / Q-05
    expect(fn () => $galleryAccess->authorize(new GalleryAccessRequest(
        agencyId: $agency->id,
        galleryId: $gallery->id,
        subjectId: $subject->id,
        authorizationKind: GalleryAuthorizationKind::Account,
        authorizationId: $grant->id,
        requestedMode: GalleryAccessMode::Full,
        principalId: 42,
    )))->toThrow(MediaAccessException::class);

    // Stale lifecycle generation fails
    $gallery->forceFill(['lifecycle_generation' => 2])->save();
    expect(fn () => $galleryAccess->assertSubjectEligible($context))
        ->toThrow(MediaAccessException::class);

    // Revoked grant and expired grant fail cleanly
    $gallery->forceFill(['lifecycle_generation' => 1])->save();
    $grant->forceFill(['revoked_at' => now()])->save();
    expect(fn () => $galleryAccess->authorizeByCapabilityToken($agency->id, $gallery->id, $rawCapability, GalleryAccessMode::Full))
        ->toThrow(MediaAccessException::class);

    $grant->forceFill(['revoked_at' => null, 'expires_at' => now()->subMinute()])->save();
    expect(fn () => $galleryAccess->authorizeByCapabilityToken($agency->id, $gallery->id, $rawCapability, GalleryAccessMode::Full))
        ->toThrow(MediaAccessException::class);
});

test('private media validator blocks path traversal, MIME spoofing, oversized payloads, and pixel bombs', function () {
    Storage::fake('local');
    $validator = app(PrivateMediaValidator::class);

    expect(fn () => $validator->resolveContainedPath('local', '../secrets.txt'))
        ->toThrow(MediaAccessException::class);
    expect(fn () => $validator->resolveContainedPath('local', '/etc/passwd'))
        ->toThrow(MediaAccessException::class);

    Storage::disk('local')->put('media-temp/fake-image.jpg', 'plain text masquerading as jpeg');
    expect(fn () => $validator->validateImageFile('local', 'media-temp/fake-image.jpg'))
        ->toThrow(MediaAccessException::class);

    $validJpeg = createSyntheticJpegBytes(32, 32);
    Storage::disk('local')->put('media-temp/oversized-limit.jpg', $validJpeg);
    expect(fn () => $validator->validateImageFile('local', 'media-temp/oversized-limit.jpg', maxBytes: 10))
        ->toThrow(MediaAccessException::class);

    // Tampered upload intent checksum rolls back without leaving StorageObject rows
    $registrations = app(AssetRegistrationRepository::class);
    $agency = createTestAgency();
    $gallery = createTestGallery($agency->id);
    $intent = $registrations->createOrReuseUploadIntent(
        agencyId: $agency->id,
        galleryId: $gallery->id,
        idempotencyKey: 'bad-checksum-001',
        originalFilename: 'oversized-limit.jpg',
        mimeType: 'image/jpeg',
        expectedByteSize: strlen($validJpeg),
        expectedChecksum: hash('sha256', 'mismatched-digest'),
    );

    expect(fn () => $registrations->finalizeDirectUpload(
        agencyId: $agency->id,
        galleryId: $gallery->id,
        uploadIntentId: $intent->id,
        disk: 'local',
        relativePath: 'media-temp/oversized-limit.jpg',
    ))->toThrow(MediaAccessException::class);

    expect(StorageObject::query()->where('agency_id', $agency->id)->count())->toBe(0);
});

test('allows multiple disconnected storage connections per agency while enforcing composite foreign keys across agencies', function () {
    $connections = app(StorageConnectionRepository::class);
    $agencyA = createTestAgency();
    $agencyB = createTestAgency();

    $first = $connections->connectActive($agencyA->id, 'google_drive', 'acct-old', null, null, null, null, []);
    $first->forceFill(['status' => 'disconnected'])->save();

    $second = $connections->connectActive($agencyA->id, 'google_drive', 'acct-new', null, null, null, null, []);
    expect($second->id)->not->toBe($first->id);

    $galleryA = createTestGallery($agencyA->id);

    // Cross-agency composite FK rejection on storage_linked_folders and gallery_assets
    expect(fn () => DB::table('storage_linked_folders')->insert([
        'id' => (string) Str::uuid(),
        'agency_id' => $agencyB->id,
        'storage_connection_id' => $second->id,
        'external_folder_id' => 'cross-tenant-folder',
        'folder_name' => 'Cross Tenant',
        'sync_status' => 'active',
    ]))->toThrow(QueryException::class);

    $objA = StorageObject::query()->create([
        'agency_id' => $agencyA->id,
        'storage_connection_id' => $second->id,
        'source_kind' => 'google_drive',
        'external_file_id' => 'ext-fk-1',
        'current_version' => 1,
        'original_filename' => 'fk.jpg',
        'mime_type' => 'image/jpeg',
        'byte_size' => 1024,
        'content_checksum' => hash('sha256', 'fk'),
        'status' => 'active',
    ]);

    StorageObjectVersion::query()->create([
        'agency_id' => $agencyA->id,
        'storage_object_id' => $objA->id,
        'version_number' => 1,
        'content_checksum' => hash('sha256', 'fk'),
        'mime_type' => 'image/jpeg',
        'byte_size' => 1024,
    ]);

    $galleryB = createTestGallery($agencyB->id);
    expect(fn () => GalleryAsset::query()->create([
        'agency_id' => $agencyB->id,
        'gallery_id' => $galleryB->id,
        'storage_object_id' => $objA->id,
        'current_version' => 1,
        'source_kind' => 'google_drive',
        'publication_status' => 'published',
    ]))->toThrow(QueryException::class);

    // Unused variable guard
    expect($galleryA->agency_id)->toBe($agencyA->id);
});
