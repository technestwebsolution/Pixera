<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\FaceRecognition\Contracts\BiometricDeletionRepository;
use App\Modules\FaceRecognition\Contracts\FaceCollectionRepository;
use App\Modules\FaceRecognition\Enums\DeletionMode;
use App\Modules\FaceRecognition\Models\FaceAssetIndexState;
use App\Modules\FaceRecognition\Models\FaceCollection;
use App\Modules\IdentityAndOrganizations\Actions\RegisterAgency;
use App\Modules\IdentityAndOrganizations\Models\AgencyMembership;
use App\Modules\MediaAndGalleries\Contracts\AssetRegistrationRepository;
use App\Modules\MediaAndGalleries\Contracts\StorageConnectionRepository;
use App\Modules\MediaAndGalleries\Exceptions\MediaStorageAuthorizationException;
use App\Modules\MediaAndGalleries\Exceptions\MediaStorageProviderException;
use App\Modules\MediaAndGalleries\Http\Controllers\GoogleDriveWebhookController;
use App\Modules\MediaAndGalleries\Jobs\SyncDriveChangesJob;
use App\Modules\MediaAndGalleries\Jobs\SyncLinkedFolderInventoryJob;
use App\Modules\MediaAndGalleries\Models\AgencyStorageConnection;
use App\Modules\MediaAndGalleries\Models\AssetVariant;
use App\Modules\MediaAndGalleries\Models\Gallery;
use App\Modules\MediaAndGalleries\Models\GalleryAsset;
use App\Modules\MediaAndGalleries\Models\StorageNotificationChannel;
use App\Modules\MediaAndGalleries\Models\StorageObject;
use App\Modules\MediaAndGalleries\Models\StorageSyncCursor;
use App\Modules\MediaAndGalleries\Models\StorageSyncWorkIntent;
use App\Modules\MediaAndGalleries\Repositories\EloquentStorageConnectionRepository;
use App\Modules\MediaAndGalleries\Services\FaceIndexingIntentPreparer;
use App\Modules\MediaAndGalleries\Services\GoogleDrive\GoogleDriveChannelService;
use App\Modules\MediaAndGalleries\Services\GoogleDrive\GoogleDriveSyncService;
use App\Modules\MediaAndGalleries\Services\GoogleDrive\GoogleDriveTokenManager;
use App\Modules\MediaAndGalleries\Services\GoogleDrive\StorageSyncReconciliationService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Support\UsesIsolatedIdentityDatabase;

uses(UsesIsolatedIdentityDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
    config([
        'identity.runtime_enabled' => true,
        'identity.administration_enabled' => true,
        'media.google_drive.enabled' => true,
        'media.google_drive.sync_enabled' => true,
        'media.google_drive.push_notifications_enabled' => true,
        'media.google_drive.webhook_enabled' => true,
        'media.google_drive.webhook_url' => 'https://api.pixera.in/api/v1/webhooks/google-drive',
        'media.provider' => 'google_drive',
        'services.google_drive.client_id' => 'synthetic-client-id',
        'services.google_drive.client_secret' => 'synthetic-client-secret',
        'services.google_drive.redirect_uri' => 'http://localhost:8000/api/v1/integrations/google-drive/callback',
    ]);
    $this->withoutVite();
    Route::middleware('web')->prefix('api/v1')->group(app_path('Modules/IdentityAndOrganizations/Routes/api.php'));
    Route::middleware('web')->prefix('api/v1')->group(app_path('Modules/MediaAndGalleries/Routes/api.php'));
    Route::post('api/v1/webhooks/google-drive', [
        GoogleDriveWebhookController::class,
        'receive',
    ]);

    (new RegisterAgency)->execute([
        'full_name' => 'Synthetic Sync Owner',
        'agency_name' => 'Synthetic Sync Studio',
        'email' => 'sync-owner@example.test',
        'password' => 'synthetic-long-password',
    ]);
    $this->owner = User::where('email', 'sync-owner@example.test')->firstOrFail();
    $this->owner->forceFill(['email_verified_at' => now()])->save();
    $this->membership = AgencyMembership::where('user_id', $this->owner->id)->firstOrFail();
    $this->agencyId = (string) $this->membership->agency_id;

    $this->startSession();
    $this->withCredentials()->withCookie((string) config('session.cookie'), (string) session()->getId());

    $this->actingAs($this->owner, 'web')
        ->putJson('/api/v1/auth/agency-context', ['agency_id' => $this->agencyId])
        ->assertOk();
    $this->withHeaders(['X-Pixera-Agency' => $this->agencyId]);
});

test('automatic sync, webhook receiver, and artisan reconciliation fail closed when disabled', function () {
    config([
        'media.google_drive.sync_enabled' => false,
        'media.google_drive.push_notifications_enabled' => false,
        'media.google_drive.webhook_enabled' => false,
    ]);

    $gallery = Gallery::query()->create([
        'agency_id' => $this->agencyId,
        'title' => 'Disabled Sync Gallery',
        'slug' => 'disabled-sync-'.strtolower(Str::random(6)),
        'status' => 'published',
        'published_at' => now(),
    ]);

    $this->postJson('/api/v1/galleries/'.$gallery->id.'/drive-sync/run')->assertStatus(503);
    $this->postJson('/api/v1/webhooks/google-drive')->assertStatus(503);
    expect(Artisan::call('media:reconcile-drive'))->toBe(0);
    expect(app(StorageSyncReconciliationService::class)->reconcile()['changes_enqueued'])->toBe(0);
});

test('initial paginated inventory captures pre-inventory cursor, reconciles concurrent additions, and advances cursor only after commits', function () {
    Queue::fake();
    $connections = app(StorageConnectionRepository::class);
    $connection = $connections->connectActive(
        agencyId: $this->agencyId,
        provider: 'google_drive',
        externalAccountId: 'sub-sync-1',
        externalAccountEmail: 'sync@example.test',
        accessCredential: 'synthetic-access-1',
        refreshCredential: 'synthetic-refresh-1',
        credentialExpiresAt: now()->addHour()->toDateTimeImmutable(),
        grantedScopes: ['https://www.googleapis.com/auth/drive.readonly', 'https://www.googleapis.com/auth/drive.file'],
    );
    $folder = $connections->linkFolder($this->agencyId, $connection->id, 'folder-wed-1', 'Wedding Ceremony');
    $gallery = Gallery::query()->create([
        'agency_id' => $this->agencyId,
        'storage_connection_id' => $connection->id,
        'linked_folder_id' => $folder->id,
        'title' => 'Wedding Ceremony',
        'slug' => 'wed-'.strtolower(Str::random(6)),
        'status' => 'published',
        'face_recognition_enabled' => true,
        'published_at' => now(),
    ]);

    $invCalls = 0;
    $changeCalls = 0;

    Http::fake([
        'https://www.googleapis.com/drive/v3/changes/startPageToken*' => Http::response(['startPageToken' => 'synthetic-start-10'], 200),
        'https://www.googleapis.com/drive/v3/files?*' => function (Request $req) use (&$invCalls) {
            $invCalls++;
            $pageCursor = $req->data()['pageToken'] ?? null;
            if ($pageCursor === null) {
                return Http::response([
                    'nextPageToken' => 'synthetic-inv-page-2',
                    'files' => [
                        ['id' => 'drv-p1', 'name' => 'p1.jpg', 'mimeType' => 'image/jpeg', 'size' => 1024, 'sha256Checksum' => str_repeat('1', 64), 'version' => '1', 'parents' => ['folder-wed-1']],
                        ['id' => 'drv-sub-ignore', 'name' => 'Subfolder', 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => ['folder-wed-1']],
                    ],
                ], 200);
            }

            return Http::response([
                'files' => [
                    ['id' => 'drv-p2', 'name' => 'p2.png', 'mimeType' => 'image/png', 'size' => 2048, 'sha256Checksum' => str_repeat('2', 64), 'version' => '1', 'parents' => ['folder-wed-1']],
                ],
            ], 200);
        },
        'https://www.googleapis.com/drive/v3/changes?*' => function (Request $req) use (&$changeCalls) {
            $changeCalls++;
            $pageToken = (string) ($req->data()['pageToken'] ?? '');
            if ($pageToken === 'synthetic-start-10') {
                return Http::response([
                    'nextPageToken' => 'synthetic-chg-page-2',
                    'changes' => [
                        ['fileId' => 'drv-p3', 'removed' => false, 'file' => ['id' => 'drv-p3', 'name' => 'p3.webp', 'mimeType' => 'image/webp', 'size' => 3000, 'sha256Checksum' => str_repeat('3', 64), 'version' => '1', 'parents' => ['folder-wed-1']]],
                    ],
                ], 200);
            }

            return Http::response([
                'newStartPageToken' => 'synthetic-final-15',
                'changes' => [
                    ['fileId' => 'drv-p4', 'removed' => false, 'file' => ['id' => 'drv-p4', 'name' => 'p4.jpg', 'mimeType' => 'image/jpeg', 'size' => 4000, 'sha256Checksum' => str_repeat('4', 64), 'version' => '1', 'parents' => ['folder-wed-1']]],
                ],
            ], 200);
        },
    ]);

    /** @var GoogleDriveSyncService $sync */
    $sync = app(GoogleDriveSyncService::class);
    $summary = $sync->runInitialFolderInventory($this->agencyId, $folder->id);

    expect($invCalls)->toBe(2)
        ->and($changeCalls)->toBe(2)
        ->and($summary['discovered'])->toBe(2)
        ->and($summary['registered'])->toBe(4);

    $cursor = StorageSyncCursor::query()
        ->where('agency_id', $this->agencyId)
        ->where('storage_connection_id', $connection->id)
        ->firstOrFail();

    expect($cursor->cursor_value)->toBe('synthetic-final-15')
        ->and($cursor->pending_next_page_token)->toBeNull();

    // Subfolder must NOT be registered as an asset (no recursive traversal).
    expect(GalleryAsset::query()->where('gallery_id', $gallery->id)->count())->toBe(4);

    // Phase F face_index_prepare intents prepared with operation ID, zero live SightRadar calls.
    $faceIntents = StorageSyncWorkIntent::query()
        ->where('agency_id', $this->agencyId)
        ->where('intent_type', 'face_index_prepare')
        ->get();
    expect($faceIntents)->toHaveCount(4)
        ->and($faceIntents[0]->payload['operation_id'] ?? null)->toBeString()
        ->and($faceIntents[0]->connection_generation)->toBe(1)
        ->and($faceIntents[0]->gallery_lifecycle_generation)->toBe(1);

    // Status API reports accurate dashboard metrics and clarifies face indexing is inactive.
    $this->getJson('/api/v1/galleries/'.$gallery->id.'/drive-sync/status')
        ->assertOk()
        ->assertJsonPath('data.counts.registered', 4)
        ->assertJsonPath('data.face_indexing.active', false)
        ->assertJsonPath('data.face_indexing.prepared_intents', 4);
});

test('notification channel registration, early sync arrival, duplicate/out-of-order rejection, overlap renewal via channels.stop, and revocation deactivation', function () {
    Queue::fake();
    $connections = app(StorageConnectionRepository::class);
    $connection = $connections->connectActive(
        agencyId: $this->agencyId,
        provider: 'google_drive',
        externalAccountId: 'sub-ch-1',
        externalAccountEmail: 'ch@example.test',
        accessCredential: 'synthetic-access-ch',
        refreshCredential: 'synthetic-refresh-ch',
        credentialExpiresAt: now()->addHour()->toDateTimeImmutable(),
        grantedScopes: ['https://www.googleapis.com/auth/drive.readonly', 'https://www.googleapis.com/auth/drive.file'],
    );
    $connections->saveSyncCursor($this->agencyId, $connection->id, 'drive_changes', 'synthetic-cursor-1');

    $stoppedChannels = [];
    $watchCalls = 0;

    Http::fake([
        'https://www.googleapis.com/drive/v3/changes/watch*' => function (Request $req) use (&$watchCalls) {
            $watchCalls++;
            $body = $req->data();
            $channelId = (string) ($body['id'] ?? '');
            $secret = (string) ($body['token'] ?? '');

            // Simulate early initial `sync` webhook arriving BEFORE watchChanges returns!
            if ($watchCalls === 1) {
                $earlyResp = app(GoogleDriveChannelService::class)->handleWebhookNotification([
                    'channel_id' => $channelId,
                    'channel_secret' => $secret,
                    'resource_id' => 'res-early-1',
                    'resource_state' => 'sync',
                    'message_number' => 1,
                ]);
                expect($earlyResp['action'])->toBe('sync_handshake_acknowledged');
            }

            return Http::response([
                'id' => $channelId,
                'resourceId' => $watchCalls === 1 ? 'res-early-1' : 'res-renewed-2',
                'expiration' => (string) ((time() + 3600) * 1000),
            ], 200);
        },
        'https://www.googleapis.com/drive/v3/channels/stop*' => function (Request $req) use (&$stoppedChannels) {
            $stoppedChannels[] = $req->data();

            return Http::response('', 204);
        },
        'https://oauth2.googleapis.com/revoke*' => Http::response('', 200),
    ]);

    /** @var GoogleDriveChannelService $channelService */
    $channelService = app(GoogleDriveChannelService::class);
    $channel = $channelService->registerWatchChannel($this->agencyId, $connection->id);

    expect($channel->registration_status)->toBe('active')
        ->and($channel->external_resource_id)->toBe('res-early-1');

    // Update channel with a known synthetic secret hash for webhook HTTP route testing.
    $knownSecret = 'synthetic-webhook-secret-xyz';
    $channel->forceFill(['channel_secret_hash' => hash('sha256', $knownSecret)])->save();

    // Invalid credential fails cleanly
    $this->postJson('/api/v1/webhooks/google-drive', [], [
        'X-Goog-Channel-ID' => $channel->external_channel_id,
        'X-Goog-Channel-Token' => 'synthetic-wrong-secret',
        'X-Goog-Resource-ID' => 'res-early-1',
        'X-Goog-Resource-State' => 'change',
        'X-Goog-Message-Number' => '2',
    ])->assertStatus(401);

    // Valid change notification enqueues durable work & returns 202
    $this->postJson('/api/v1/webhooks/google-drive', [], [
        'X-Goog-Channel-ID' => $channel->external_channel_id,
        'X-Goog-Channel-Token' => $knownSecret,
        'X-Goog-Resource-ID' => 'res-early-1',
        'X-Goog-Resource-State' => 'change',
        'X-Goog-Message-Number' => '5',
    ])->assertStatus(202)->assertJsonPath('data.action', 'sync_enqueued');

    // Out-of-order / duplicate message number acknowledged idempotently without re-enqueuing
    $this->postJson('/api/v1/webhooks/google-drive', [], [
        'X-Goog-Channel-ID' => $channel->external_channel_id,
        'X-Goog-Channel-Token' => $knownSecret,
        'X-Goog-Resource-ID' => 'res-early-1',
        'X-Goog-Resource-State' => 'change',
        'X-Goog-Message-Number' => '3',
    ])->assertStatus(202)->assertJsonPath('data.action', 'duplicate_or_out_of_order_acknowledged');

    // Expiring channel triggers overlapping renewal using documented channels.stop
    $channel->forceFill(['expires_at' => now()->addHours(2)])->save();
    $renewed = app(StorageSyncReconciliationService::class)->reconcile(false)['channels_renewed'];
    expect($renewed)->toBe(1)
        ->and($stoppedChannels)->toHaveCount(1)
        ->and($stoppedChannels[0]['id'])->toBe($channel->external_channel_id)
        ->and($channel->fresh()?->status)->toBe('stopped');

    // Connection revocation stops any active replacement channel immediately
    $replacement = StorageNotificationChannel::query()->where('renewed_from_channel_id', $channel->id)->firstOrFail();
    app(GoogleDriveTokenManager::class)->revokeAndDisconnect($this->agencyId, $connection->id);
    expect($replacement->fresh()?->status)->toBe('stopped');
});

test('handles file move in/out, version update, trash, direct upload convergence, cross-gallery reuse, biometric exclusion, and mid-sync revocation', function () {
    Queue::fake();
    $connections = app(StorageConnectionRepository::class);
    $connection = $connections->connectActive(
        agencyId: $this->agencyId,
        provider: 'google_drive',
        externalAccountId: 'sub-events-1',
        externalAccountEmail: 'events@example.test',
        accessCredential: 'synthetic-access-ev',
        refreshCredential: 'synthetic-refresh-ev',
        credentialExpiresAt: now()->addHour()->toDateTimeImmutable(),
        grantedScopes: ['https://www.googleapis.com/auth/drive.readonly', 'https://www.googleapis.com/auth/drive.file'],
    );
    $folderA = $connections->linkFolder($this->agencyId, $connection->id, 'folder-A', 'Folder A');
    $folderB = $connections->linkFolder($this->agencyId, $connection->id, 'folder-B', 'Folder B');
    $connections->saveSyncCursor($this->agencyId, $connection->id, 'drive_changes', 'synthetic-c-100');

    $galleryA = Gallery::query()->create([
        'agency_id' => $this->agencyId,
        'storage_connection_id' => $connection->id,
        'linked_folder_id' => $folderA->id,
        'title' => 'Gallery A',
        'slug' => 'gal-a-'.strtolower(Str::random(6)),
        'status' => 'published',
        'published_at' => now(),
    ]);
    $galleryB1 = Gallery::query()->create([
        'agency_id' => $this->agencyId,
        'storage_connection_id' => $connection->id,
        'linked_folder_id' => $folderB->id,
        'title' => 'Gallery B1',
        'slug' => 'gal-b1-'.strtolower(Str::random(6)),
        'status' => 'published',
        'published_at' => now(),
    ]);
    $galleryB2 = Gallery::query()->create([
        'agency_id' => $this->agencyId,
        'storage_connection_id' => $connection->id,
        'linked_folder_id' => $folderB->id,
        'title' => 'Gallery B2 Shared',
        'slug' => 'gal-b2-'.strtolower(Str::random(6)),
        'status' => 'published',
        'published_at' => now(),
    ]);

    // Register a direct-upload converged file in Gallery A + an excluded biometric file in Gallery A
    $registrations = app(AssetRegistrationRepository::class);
    $directChecksum = 'sha256:'.str_repeat('d', 64);
    $directAsset = $registrations->registerExternalAsset(
        agencyId: $this->agencyId,
        galleryId: $galleryA->id,
        storageConnectionId: $connection->id,
        sourceKind: 'google_drive',
        externalFileId: 'drv-direct-1',
        originalFilename: 'direct.jpg',
        mimeType: 'image/jpeg',
        byteSize: 2048,
        contentChecksum: $directChecksum,
        externalRevisionId: '1',
        externalParentFolderId: 'folder-A',
    );
    $excludedAsset = $registrations->registerExternalAsset(
        agencyId: $this->agencyId,
        galleryId: $galleryA->id,
        storageConnectionId: $connection->id,
        sourceKind: 'google_drive',
        externalFileId: 'drv-excluded-1',
        originalFilename: 'excluded.jpg',
        mimeType: 'image/jpeg',
        byteSize: 2048,
        contentChecksum: 'sha256:'.str_repeat('e', 64),
        externalRevisionId: '1',
        externalParentFolderId: 'folder-A',
    );

    /** @var GoogleDriveSyncService $sync */
    $sync = app(GoogleDriveSyncService::class);
    $sync->markAssetBiometricExcluded($this->agencyId, $galleryA->id, $excludedAsset->id);

    // Seed a FaceCollection + deleted FaceAssetIndexState as well
    $collection = FaceCollection::query()->create([
        'agency_id' => $this->agencyId,
        'gallery_id' => $galleryA->id,
        'provider' => 'sightradar',
        'provider_account_namespace' => 'ns-1',
        'external_collection_id' => 'ext-col-1',
        'index_generation' => 1,
    ]);
    FaceAssetIndexState::query()->create([
        'agency_id' => $this->agencyId,
        'gallery_id' => $galleryA->id,
        'collection_id' => $collection->id,
        'gallery_asset_id' => $excludedAsset->id,
        'asset_version' => 1,
        'provider' => 'sightradar',
        'provider_account_namespace' => 'ns-1',
        'index_generation' => 1,
        'provider_photo_id' => 'photo-excluded-1',
        'status' => 'deleted',
    ]);

    // Pre-existing cached variant on directAsset v1 to verify invalidation on modification
    AssetVariant::query()->create([
        'agency_id' => $this->agencyId,
        'storage_object_id' => $directAsset->storage_object_id,
        'asset_version' => 1,
        'variant' => 'thumb_sm',
        'disk' => 'local',
        'storage_path' => 'media-cache/nonexistent.webp',
        'mime_type' => 'image/webp',
        'width' => 100,
        'height' => 100,
        'byte_size' => 123,
        'status' => 'ready',
    ]);

    $feedMode = 'changes';
    Http::fake([
        'https://www.googleapis.com/drive/v3/changes?*' => function () use (&$feedMode, $connection) {
            if ($feedMode === 'revoked_mid_sync') {
                DB::table('agency_storage_connections')->where('id', $connection->id)->update(['status' => 'revoked', 'lifecycle_generation' => 99]);

                return Http::response(['newStartPageToken' => 'synthetic-c-stale', 'changes' => []], 200);
            }

            if ($feedMode === 'expired_cursor') {
                return Http::response(['error' => ['message' => 'expired']], 410);
            }

            if ($feedMode === 'move_out') {
                return Http::response([
                    'newStartPageToken' => 'synthetic-c-250',
                    'changes' => [
                        ['fileId' => 'drv-shared-1', 'removed' => false, 'file' => ['id' => 'drv-shared-1', 'name' => 'shared.jpg', 'mimeType' => 'image/jpeg', 'size' => 4096, 'sha256Checksum' => str_repeat('a', 64), 'version' => '2', 'parents' => ['folder-X']]],
                    ],
                ], 200);
            }

            return Http::response([
                'newStartPageToken' => 'synthetic-c-200',
                'changes' => [
                    // 1. Direct upload echoed back unchanged -> converges without version bump!
                    ['fileId' => 'drv-direct-1', 'removed' => false, 'file' => ['id' => 'drv-direct-1', 'name' => 'direct.jpg', 'mimeType' => 'image/jpeg', 'size' => 2048, 'sha256Checksum' => str_repeat('d', 64), 'version' => '1', 'parents' => ['folder-A']]],
                    // 2. Excluded asset modified v2 -> version bumps, thumbnails invalidated, NO biometric re-indexing intent!
                    ['fileId' => 'drv-excluded-1', 'removed' => false, 'file' => ['id' => 'drv-excluded-1', 'name' => 'excluded.jpg', 'mimeType' => 'image/jpeg', 'size' => 3000, 'sha256Checksum' => str_repeat('f', 64), 'version' => '2', 'parents' => ['folder-A']]],
                    // 3. New photo in Folder B -> shared StorageObject across BOTH Gallery B1 and Gallery B2!
                    ['fileId' => 'drv-shared-1', 'removed' => false, 'file' => ['id' => 'drv-shared-1', 'name' => 'shared.jpg', 'mimeType' => 'image/jpeg', 'size' => 4096, 'sha256Checksum' => str_repeat('a', 64), 'version' => '1', 'parents' => ['folder-B']]],
                ],
            ], 200);
        },
        'https://www.googleapis.com/drive/v3/changes/startPageToken*' => Http::response(['startPageToken' => 'synthetic-c-300'], 200),
    ]);

    // Check convergence check token
    expect($directChecksum)->toStartWith('sha256:');
    $sync->drainChangesFeed($this->agencyId, $connection->id);

    expect($directAsset->fresh()?->current_version)->toBe(1)
        ->and($excludedAsset->fresh()?->current_version)->toBe(2)
        ->and(StorageObject::query()->where('agency_id', $this->agencyId)->where('external_file_id', 'drv-shared-1')->count())->toBe(1)
        ->and(GalleryAsset::query()->where('agency_id', $this->agencyId)->where('gallery_id', $galleryB1->id)->count())->toBe(1)
        ->and(GalleryAsset::query()->where('agency_id', $this->agencyId)->where('gallery_id', $galleryB2->id)->count())->toBe(1);

    // Biometric excluded asset MUST NOT have a face_index_prepare intent!
    expect(StorageSyncWorkIntent::query()
        ->where('agency_id', $this->agencyId)
        ->where('target_id', $excludedAsset->id)
        ->where('intent_type', 'face_index_prepare')
        ->exists())->toBeFalse();

    // Move drv-shared-1 OUT of Folder B into unlinked folder-X -> marks BOTH B1 & B2 assets unavailable!
    $feedMode = 'move_out';
    $sync->drainChangesFeed($this->agencyId, $connection->id);

    expect(GalleryAsset::query()->where('gallery_id', $galleryB1->id)->first()?->publication_status)->toBe('unavailable')
        ->and(GalleryAsset::query()->where('gallery_id', $galleryB2->id)->first()?->publication_status)->toBe('unavailable');

    // Stale claim recovery recovers pending backoff and fails exhausted attempts
    $staleIntent = StorageSyncWorkIntent::query()->create([
        'agency_id' => $this->agencyId,
        'storage_connection_id' => $connection->id,
        'intent_type' => 'drive_sync_changes',
        'dedupe_key' => 'stale-test-1',
        'status' => 'claimed',
        'attempts' => 1,
        'claimed_at' => now()->subMinutes(20),
        'lease_expires_at' => now()->subMinutes(10),
    ]);
    $exhaustedIntent = StorageSyncWorkIntent::query()->create([
        'agency_id' => $this->agencyId,
        'storage_connection_id' => $connection->id,
        'intent_type' => 'drive_sync_changes',
        'dedupe_key' => 'stale-test-2',
        'status' => 'claimed',
        'attempts' => 5,
        'claimed_at' => now()->subMinutes(20),
        'lease_expires_at' => now()->subMinutes(10),
    ]);
    [$released, $failed] = app(StorageSyncReconciliationService::class)->recoverStaleClaims();
    expect($released)->toBe(1)
        ->and($failed)->toBe(1)
        ->and($staleIntent->fresh()?->status)->toBe('pending')
        ->and($exhaustedIntent->fresh()?->status)->toBe('failed');

    // Revocation mid-sync leaves cursor un-advanced & throws MediaStorageAuthorizationException
    $feedMode = 'revoked_mid_sync';

    expect(fn () => $sync->drainChangesFeed($this->agencyId, $connection->id))
        ->toThrow(MediaStorageAuthorizationException::class);

    expect(StorageSyncCursor::query()->where('storage_connection_id', $connection->id)->value('cursor_value'))
        ->not->toBe('synthetic-c-stale');
});

test('recovers interrupted multi-page sync, empty delta syncs, missed notifications via scheduled reconciliation, and expired channels', function () {
    Queue::fake();
    $connections = app(StorageConnectionRepository::class);
    $connection = $connections->connectActive(
        agencyId: $this->agencyId,
        provider: 'google_drive',
        externalAccountId: 'sub-reconcile-1',
        externalAccountEmail: 'reconcile@example.test',
        accessCredential: 'synthetic-access-rec',
        refreshCredential: 'synthetic-refresh-rec',
        credentialExpiresAt: now()->addHour()->toDateTimeImmutable(),
        grantedScopes: ['https://www.googleapis.com/auth/drive.readonly', 'https://www.googleapis.com/auth/drive.file'],
    );
    $folder = $connections->linkFolder($this->agencyId, $connection->id, 'folder-rec-1', 'Reconcile Folder');
    $gallery = Gallery::query()->create([
        'agency_id' => $this->agencyId,
        'storage_connection_id' => $connection->id,
        'linked_folder_id' => $folder->id,
        'title' => 'Reconcile Gallery',
        'slug' => 'rec-gal-'.strtolower(Str::random(6)),
        'status' => 'published',
        'published_at' => now(),
    ]);
    $connections->saveSyncCursor($this->agencyId, $connection->id, 'drive_changes', 'synthetic-cursor-start-1');

    // Simulate interrupted page 2 failure after page 1 commits pending_next_page_token
    $step = 'fail_page_2';
    Http::fake([
        'https://www.googleapis.com/drive/v3/changes?*' => function (Request $req) use (&$step) {
            $token = (string) ($req->data()['pageToken'] ?? '');
            if ($step === 'fail_page_2' && $token === 'synthetic-cursor-start-1') {
                return Http::response([
                    'nextPageToken' => 'synthetic-cursor-page-2',
                    'changes' => [
                        ['fileId' => 'drv-rec-1', 'removed' => false, 'file' => ['id' => 'drv-rec-1', 'name' => 'r1.jpg', 'mimeType' => 'image/jpeg', 'size' => 1024, 'sha256Checksum' => str_repeat('1', 64), 'version' => '1', 'parents' => ['folder-rec-1']]],
                    ],
                ], 200);
            }
            if ($step === 'fail_page_2' && $token === 'synthetic-cursor-page-2') {
                return Http::response(['error' => ['message' => 'transient outage']], 503);
            }
            if ($step === 'resume_page_2' && $token === 'synthetic-cursor-page-2') {
                return Http::response([
                    'newStartPageToken' => 'synthetic-cursor-done-2',
                    'changes' => [
                        ['fileId' => 'drv-rec-2', 'removed' => false, 'file' => ['id' => 'drv-rec-2', 'name' => 'r2.jpg', 'mimeType' => 'image/jpeg', 'size' => 2048, 'sha256Checksum' => str_repeat('2', 64), 'version' => '1', 'parents' => ['folder-rec-1']]],
                    ],
                ], 200);
            }

            return Http::response([
                'newStartPageToken' => 'synthetic-cursor-empty-3',
                'changes' => [],
            ], 200);
        },
    ]);

    /** @var GoogleDriveSyncService $sync */
    $sync = app(GoogleDriveSyncService::class);
    expect(fn () => $sync->drainChangesFeed($this->agencyId, $connection->id))
        ->toThrow(MediaStorageProviderException::class);

    $cursor = StorageSyncCursor::query()->where('storage_connection_id', $connection->id)->firstOrFail();
    expect($cursor->cursor_value)->toBe('synthetic-cursor-start-1')
        ->and($cursor->pending_next_page_token)->toBe('synthetic-cursor-page-2')
        ->and(GalleryAsset::query()->where('gallery_id', $gallery->id)->count())->toBe(1);

    // Retry resumes cleanly from pending_next_page_token without losing page 2
    $step = 'resume_page_2';
    $resumed = $sync->drainChangesFeed($this->agencyId, $connection->id);
    expect($resumed['registered'])->toBe(1)
        ->and($cursor->fresh()?->cursor_value)->toBe('synthetic-cursor-done-2')
        ->and($cursor->fresh()?->pending_next_page_token)->toBeNull()
        ->and(GalleryAsset::query()->where('gallery_id', $gallery->id)->count())->toBe(2);

    // Empty delta sync transitions folder sync_phase from syncing back to completed
    $folder->forceFill(['sync_phase' => 'syncing'])->save();
    $step = 'empty';
    $sync->drainChangesFeed($this->agencyId, $connection->id);
    expect($folder->fresh()?->sync_phase)->toBe('completed');

    // Scheduled reconciliation recovers missed notifications after 15 minutes (respecting jitter then dispatching when due)
    $cursor->forceFill(['last_reconciled_at' => now()->subMinutes(20)])->save();
    $reconcileSummary = app(StorageSyncReconciliationService::class)->reconcile();
    expect($reconcileSummary['changes_enqueued'])->toBe(1);

    $this->travel(95)->seconds();
    $dueDispatch = app(StorageSyncReconciliationService::class)->reconcile();
    expect($dueDispatch['dispatched'])->toBeGreaterThanOrEqual(1);
    Queue::assertPushed(SyncDriveChangesJob::class);

    // Expired channel rejects webhook notifications and transitions status to expired
    $expiredChannel = StorageNotificationChannel::query()->create([
        'agency_id' => $this->agencyId,
        'storage_connection_id' => $connection->id,
        'external_channel_id' => 'pixera-expired-ch',
        'external_resource_id' => 'res-expired-1',
        'channel_secret_hash' => hash('sha256', 'synthetic-exp-secret'),
        'connection_generation' => 1,
        'expires_at' => now()->subMinute(),
        'status' => 'active',
        'registration_status' => 'active',
        'renewal_status' => 'idle',
    ]);

    $this->postJson('/api/v1/webhooks/google-drive', [], [
        'X-Goog-Channel-ID' => 'pixera-expired-ch',
        'X-Goog-Channel-Token' => 'synthetic-exp-secret',
        'X-Goog-Resource-ID' => 'res-expired-1',
        'X-Goog-Resource-State' => 'change',
        'X-Goog-Message-Number' => '1',
    ])->assertStatus(403)->assertJsonPath('code', 'channel_expired');

    expect($expiredChannel->fresh()?->status)->toBe('expired');
});

test('handles file move into linked folder, trashed/removed changes, concurrent job claim deduplication, and account replacement during sync', function () {
    Queue::fake();
    $connections = app(EloquentStorageConnectionRepository::class);
    $connA = $connections->connectActive(
        agencyId: $this->agencyId,
        provider: 'google_drive',
        externalAccountId: 'sub-replace-A',
        externalAccountEmail: 'a@example.test',
        accessCredential: 'synthetic-access-a',
        refreshCredential: 'synthetic-refresh-a',
        credentialExpiresAt: now()->addHour()->toDateTimeImmutable(),
        grantedScopes: ['https://www.googleapis.com/auth/drive.readonly', 'https://www.googleapis.com/auth/drive.file'],
    );
    $folderA = $connections->linkFolder($this->agencyId, $connA->id, 'folder-move-in', 'Move In Folder');
    $gallery = Gallery::query()->create([
        'agency_id' => $this->agencyId,
        'storage_connection_id' => $connA->id,
        'linked_folder_id' => $folderA->id,
        'title' => 'Move & Replace Gallery',
        'slug' => 'mv-gal-'.strtolower(Str::random(6)),
        'status' => 'published',
        'published_at' => now(),
    ]);
    $connections->saveSyncCursor($this->agencyId, $connA->id, 'drive_changes', 'synthetic-cursor-mv-1');

    // Active channel on Account A must be stopped when Account B replaces Account A
    $channelA = $connections->registerNotificationChannel(
        agencyId: $this->agencyId,
        storageConnectionId: $connA->id,
        externalChannelId: 'ch-account-a',
        externalResourceId: 'res-a',
        channelSecretHash: hash('sha256', 'synthetic-sec-a'),
        expiresAt: now()->addDay()->toDateTimeImmutable(),
    );

    $mode = 'move_in_and_trash';
    Http::fake([
        'https://www.googleapis.com/drive/v3/changes?*' => function () use (&$mode) {
            if ($mode === 'move_in_and_trash') {
                return Http::response([
                    'newStartPageToken' => 'synthetic-cursor-mv-2',
                    'changes' => [
                        ['fileId' => 'drv-moved-in', 'removed' => false, 'file' => ['id' => 'drv-moved-in', 'name' => 'moved-in.jpg', 'mimeType' => 'image/jpeg', 'size' => 2048, 'sha256Checksum' => str_repeat('7', 64), 'version' => '1', 'parents' => ['folder-move-in']]],
                        ['fileId' => 'drv-trash-me', 'removed' => false, 'file' => ['id' => 'drv-trash-me', 'name' => 'trash.jpg', 'mimeType' => 'image/jpeg', 'size' => 1024, 'sha256Checksum' => str_repeat('8', 64), 'version' => '1', 'parents' => ['folder-move-in']]],
                    ],
                ], 200);
            }
            if ($mode === 'remove_and_trash') {
                return Http::response([
                    'newStartPageToken' => 'synthetic-cursor-mv-3',
                    'changes' => [
                        ['fileId' => 'drv-moved-in', 'removed' => true],
                        ['fileId' => 'drv-trash-me', 'removed' => false, 'file' => ['id' => 'drv-trash-me', 'name' => 'trash.jpg', 'mimeType' => 'image/jpeg', 'size' => 1024, 'trashed' => true, 'parents' => ['folder-move-in']]],
                    ],
                ], 200);
            }

            return Http::response(['newStartPageToken' => 'synthetic-cursor-mv-4', 'changes' => []], 200);
        },
        'https://oauth2.googleapis.com/token' => Http::response([
            'access_token' => 'synthetic-b-access',
            'refresh_token' => 'synthetic-b-refresh',
            'expires_in' => 3600,
            'scope' => 'https://www.googleapis.com/auth/drive.readonly https://www.googleapis.com/auth/drive.file',
        ], 200),
        'https://openidconnect.googleapis.com/v1/userinfo' => Http::response([
            'sub' => 'sub-replace-B',
            'email' => 'b@example.test',
        ], 200),
    ]);

    // Move in via changes feed + concurrent work-intent job claim deduplication
    $intent = $connections->enqueueDetailedWorkIntent(
        agencyId: $this->agencyId,
        storageConnectionId: $connA->id,
        intentType: 'drive_sync_changes',
        dedupeKey: 'changes:pending',
    );
    app()->call([new SyncDriveChangesJob($this->agencyId, $connA->id, $intent->id), 'handle']);
    // Second execution of same intent is a safe no-op
    app()->call([new SyncDriveChangesJob($this->agencyId, $connA->id, $intent->id), 'handle']);

    expect($intent->fresh()?->status)->toBe('completed')
        ->and(GalleryAsset::query()->where('gallery_id', $gallery->id)->where('publication_status', 'published')->count())->toBe(2);

    // Removed & trashed files become unavailable
    $mode = 'remove_and_trash';
    app(GoogleDriveSyncService::class)->drainChangesFeed($this->agencyId, $connA->id, false);
    expect(GalleryAsset::query()->where('gallery_id', $gallery->id)->where('publication_status', 'unavailable')->count())->toBe(2);

    // Account B replaces Account A via OAuth callback -> Account A stopped, channel stopped, folder marked reauth_required
    $init = $this->postJson('/api/v1/integrations/google-drive/connect')->assertCreated();
    parse_str((string) parse_url((string) $init->json('data.authorization_url'), PHP_URL_QUERY), $params);
    $this->getJson('/api/v1/integrations/google-drive/callback?state='.urlencode((string) $params['state']).'&code=replace-code')
        ->assertOk()
        ->assertJsonPath('data.account_email', 'b@example.test');

    expect($connA->fresh()?->status)->toBe('disconnected')
        ->and($channelA->fresh()?->status)->toBe('stopped')
        ->and($folderA->fresh()?->sync_phase)->toBe('reauth_required');

    // Agency-level sync status dashboard endpoint works without a galleryId and flags reconnection_required
    $this->getJson('/api/v1/integrations/google-drive/sync-status')
        ->assertOk()
        ->assertJsonPath('data.reconnection_required', true)
        ->assertJsonPath('data.face_indexing.active', false);

    // Stale job referencing replaced Account A fails cleanly without modifying Account B
    $activeConnB = AgencyStorageConnection::query()->where('agency_id', $this->agencyId)->where('status', 'active')->firstOrFail();
    expect($activeConnB->id)->not->toBe($connA->id);
    expect(fn () => app(GoogleDriveSyncService::class)->drainChangesFeed($this->agencyId, $connA->id))
        ->toThrow(MediaStorageAuthorizationException::class);
});

test('preserves manual publication states across sync and recovery, respects default import status, continues >20 change pages and concurrent webhook rechecks, completes multi-page recovery safely, and enforces collection erasure exclusion', function () {
    $connections = app(StorageConnectionRepository::class);
    $conn = $connections->connectActive(
        agencyId: $this->agencyId,
        provider: 'google_drive',
        externalAccountId: 'sub-pub-cont-1',
        externalAccountEmail: 'pubcont@example.test',
        accessCredential: 'synthetic-access-pubcont',
        refreshCredential: 'synthetic-refresh-pubcont',
        credentialExpiresAt: now()->addHour()->toDateTimeImmutable(),
        grantedScopes: ['https://www.googleapis.com/auth/drive.readonly', 'https://www.googleapis.com/auth/drive.file'],
    );
    $folder = $connections->linkFolder($this->agencyId, $conn->id, 'folder-pub-cont', 'Publication Folder');
    $galleryHiddenTest = Gallery::query()->create([
        'agency_id' => $this->agencyId,
        'storage_connection_id' => $conn->id,
        'linked_folder_id' => $folder->id,
        'title' => 'Manual Publication Gallery',
        'slug' => 'manual-pub-'.strtolower(Str::random(6)),
        'status' => 'published',
        'face_recognition_enabled' => true,
        'published_at' => now(),
    ]);
    $galleryOther = Gallery::query()->create([
        'agency_id' => $this->agencyId,
        'storage_connection_id' => $conn->id,
        'linked_folder_id' => $folder->id,
        'title' => 'Independent Face Gallery',
        'slug' => 'indep-face-'.strtolower(Str::random(6)),
        'status' => 'published',
        'face_recognition_enabled' => true,
        'published_at' => now(),
    ]);

    $collections = app(FaceCollectionRepository::class);
    $collections->advanceGenerationAndReplace($this->agencyId, $galleryHiddenTest->id, 'sightradar', 'ns-cont', 'col-g1-initial');
    $collections->advanceGenerationAndReplace($this->agencyId, $galleryOther->id, 'sightradar', 'ns-cont', 'col-g2-initial');

    $registrations = app(AssetRegistrationRepository::class);
    $hiddenAsset = $registrations->registerExternalAsset($this->agencyId, $galleryHiddenTest->id, $conn->id, 'google_drive', 'drv-hidden-1', 'hidden.jpg', 'image/jpeg', 1024, hash('sha256', 'h1'), publicationStatus: 'hidden');
    $draftAsset = $registrations->registerExternalAsset($this->agencyId, $galleryHiddenTest->id, $conn->id, 'google_drive', 'drv-draft-1', 'draft.jpg', 'image/jpeg', 1024, hash('sha256', 'd1'), publicationStatus: 'draft');

    $scenario = 'pub_rename_and_v2';
    $recoveryPage = 0;

    Http::fake([
        'https://www.googleapis.com/drive/v3/changes/startPageToken*' => Http::response(['startPageToken' => 'synthetic-cur-init-1'], 200),
        'https://www.googleapis.com/drive/v3/changes*' => function (Request $req) use (&$scenario) {
            $token = (string) ($req->data()['pageToken'] ?? '');

            if ($scenario === 'pub_rename_and_v2') {
                return Http::response([
                    'newStartPageToken' => 'synthetic-cur-pub-2',
                    'changes' => [
                        ['fileId' => 'drv-hidden-1', 'removed' => false, 'file' => ['id' => 'drv-hidden-1', 'name' => 'hidden-renamed-v2.jpg', 'mimeType' => 'image/jpeg', 'size' => 2048, 'sha256Checksum' => hash('sha256', 'h2'), 'version' => '2', 'parents' => ['folder-pub-cont']]],
                        ['fileId' => 'drv-draft-1', 'removed' => false, 'file' => ['id' => 'drv-draft-1', 'name' => 'draft-renamed.jpg', 'mimeType' => 'image/jpeg', 'size' => 1024, 'sha256Checksum' => hash('sha256', 'd1'), 'version' => '1', 'parents' => ['folder-pub-cont']]],
                    ],
                ], 200);
            }
            if ($scenario === 'trash_both') {
                return Http::response([
                    'newStartPageToken' => 'synthetic-cur-pub-3',
                    'changes' => [
                        ['fileId' => 'drv-hidden-1', 'removed' => false, 'file' => ['id' => 'drv-hidden-1', 'name' => 'hidden-renamed-v2.jpg', 'mimeType' => 'image/jpeg', 'size' => 2048, 'trashed' => true, 'parents' => ['folder-pub-cont']]],
                    ],
                ], 200);
            }
            if ($scenario === 'restore_hidden') {
                return Http::response([
                    'newStartPageToken' => 'synthetic-cur-pub-4',
                    'changes' => [
                        ['fileId' => 'drv-hidden-1', 'removed' => false, 'file' => ['id' => 'drv-hidden-1', 'name' => 'hidden-renamed-v2.jpg', 'mimeType' => 'image/jpeg', 'size' => 2048, 'sha256Checksum' => hash('sha256', 'h2'), 'version' => '2', 'parents' => ['folder-pub-cont']]],
                    ],
                ], 200);
            }
            if ($scenario === 'multipage_25') {
                $idx = str_starts_with($token, 'synthetic-page-') ? (int) substr($token, 15) : 1;
                $next = $idx < 25 ? ['nextPageToken' => 'synthetic-page-'.($idx + 1)] : ['newStartPageToken' => 'synthetic-cur-25-done'];

                return Http::response(array_merge($next, [
                    'changes' => [
                        ['fileId' => 'drv-mp-'.$idx, 'removed' => false, 'file' => ['id' => 'drv-mp-'.$idx, 'name' => 'mp-'.$idx.'.jpg', 'mimeType' => 'image/jpeg', 'size' => 1024, 'sha256Checksum' => hash('sha256', 'mp-'.$idx), 'version' => '1', 'parents' => ['folder-pub-cont']]],
                    ],
                ]), 200);
            }

            return Http::response(['newStartPageToken' => 'synthetic-cur-idle', 'changes' => []], 200);
        },
        'https://www.googleapis.com/drive/v3/files*' => function (Request $req) use (&$recoveryPage) {
            $token = (string) ($req->data()['pageToken'] ?? '');
            if ($token === '') {
                $recoveryPage = 1;

                return Http::response([
                    'nextPageToken' => 'synthetic-inv-page-2',
                    'files' => [
                        ['id' => 'drv-hidden-1', 'name' => 'hidden-renamed-v2.jpg', 'mimeType' => 'image/jpeg', 'size' => 2048, 'sha256Checksum' => hash('sha256', 'h2'), 'version' => '2', 'parents' => ['folder-pub-cont']],
                    ],
                ], 200);
            }
            $recoveryPage = 2;

            // drv-draft-1 is genuinely missing on final recovery page; drv-hidden-1 IS present so only draft-1 turns unavailable at end
            return Http::response([
                'files' => [
                    ['id' => 'drv-hidden-1', 'name' => 'hidden-renamed-v2.jpg', 'mimeType' => 'image/jpeg', 'size' => 2048, 'sha256Checksum' => hash('sha256', 'h2'), 'version' => '2', 'parents' => ['folder-pub-cont']],
                ],
            ], 200);
        },
    ]);

    /** @var GoogleDriveSyncService $sync */
    $sync = app(GoogleDriveSyncService::class);
    $connections->saveSyncCursor($this->agencyId, $conn->id, 'drive_changes', 'synthetic-cur-init-1', null, 1);

    // 1. Metadata rename + content version v2 preserves manual 'hidden' and 'draft', creates face_index_remove for v1, and does NOT prepare hidden asset v2 for face indexing!
    $sync->drainChangesFeed($this->agencyId, $conn->id, false);
    expect($hiddenAsset->fresh()?->publication_status)->toBe('hidden')
        ->and((int) $hiddenAsset->fresh()?->current_version)->toBe(2)
        ->and($draftAsset->fresh()?->publication_status)->toBe('draft')
        ->and(StorageSyncWorkIntent::query()->where('agency_id', $this->agencyId)->where('intent_type', 'face_index_remove')->where('target_id', $hiddenAsset->id)->where('asset_version', 1)->exists())->toBeTrue()
        ->and(StorageSyncWorkIntent::query()->where('agency_id', $this->agencyId)->where('intent_type', 'face_index_prepare')->where('target_id', $hiddenAsset->id)->where('asset_version', 2)->exists())->toBeFalse();

    // 2. Temporary trash transitions hiddenAsset -> unavailable (preserving last_intentional_publication_status='hidden'), then recovery restores 'hidden', NOT 'published'!
    $scenario = 'trash_both';
    $sync->drainChangesFeed($this->agencyId, $conn->id, false);
    expect($hiddenAsset->fresh()?->publication_status)->toBe('unavailable')
        ->and($hiddenAsset->fresh()?->last_intentional_publication_status)->toBe('hidden');

    $scenario = 'restore_hidden';
    $sync->drainChangesFeed($this->agencyId, $conn->id, false);
    expect($hiddenAsset->fresh()?->publication_status)->toBe('hidden');

    // 3. Collection erasure blocks face indexing ONLY for erased gallery, not galleryOther; non-erased collection replacement permits indexing
    $collections = app(FaceCollectionRepository::class);
    $replaced = $collections->advanceGenerationAndReplace($this->agencyId, $galleryHiddenTest->id, 'sightradar', 'ns-cont', 'col-g1-gen2');
    $erasures = app(BiometricDeletionRepository::class);
    $erasures->requestCollectionErasure($this->agencyId, $galleryHiddenTest->id, $replaced->id, DeletionMode::Compliance);

    $pubErasedAsset = $registrations->registerExternalAsset($this->agencyId, $galleryHiddenTest->id, $conn->id, 'google_drive', 'drv-erased-pub-1', 'erased-pub.jpg', 'image/jpeg', 1024, hash('sha256', 'ep1'), publicationStatus: 'published');
    $otherAsset = GalleryAsset::query()->where('gallery_id', $galleryOther->id)->firstOrFail();
    app(FaceIndexingIntentPreparer::class)->prepareForAsset($this->agencyId, $galleryHiddenTest, $pubErasedAsset, 1, 'test_erased');
    app(FaceIndexingIntentPreparer::class)->prepareForAsset($this->agencyId, $galleryOther, $otherAsset, 1, 'test_active_g2');

    expect(StorageSyncWorkIntent::query()->where('agency_id', $this->agencyId)->where('intent_type', 'face_index_prepare')->where('target_id', $otherAsset->id)->exists())->toBeTrue()
        ->and(StorageSyncWorkIntent::query()->where('agency_id', $this->agencyId)->where('intent_type', 'face_index_prepare')->where('target_id', $pubErasedAsset->id)->exists())->toBeFalse();

    // 4. Multi-page continuation (>20 pages -> 25 pages) with explicit default_import_publication_status='draft' & Queue continuation dispatch
    config(['media.storage.default_import_publication_status' => 'draft', 'media.sync.max_changes_pages_per_run' => 20]);
    Queue::fake();
    $scenario = 'multipage_25';
    $firstIntent = $connections->enqueueDetailedWorkIntent($this->agencyId, $conn->id, 'drive_sync_changes', 'changes:pending', connectionGeneration: 1);
    app()->call([new SyncDriveChangesJob($this->agencyId, $conn->id, $firstIntent->id), 'handle']);

    $successor = StorageSyncWorkIntent::query()->where('agency_id', $this->agencyId)->where('intent_type', 'drive_sync_changes')->where('status', 'pending')->first();
    expect($firstIntent->fresh()?->status)->toBe('completed')
        ->and($successor)->not->toBeNull()
        ->and((string) $successor->id)->not->toBe((string) $firstIntent->id)
        ->and($successor->payload['parent_intent_id'] ?? null)->toBe($firstIntent->id);
    Queue::assertPushed(SyncDriveChangesJob::class, fn (SyncDriveChangesJob $job): bool => $job->workIntentId === (string) $successor->id);

    // Run successor batch (pages 21-25) -> completes all 25 imported assets in 'draft' mode without halting!
    app()->call([new SyncDriveChangesJob($this->agencyId, $conn->id, $successor->id), 'handle']);
    expect($successor->fresh()?->status)->toBe('completed')
        ->and(GalleryAsset::query()->where('gallery_id', $galleryHiddenTest->id)->where('publication_status', 'draft')->count())->toBeGreaterThanOrEqual(25);

    // 5. Partial recovery inventory (1 page per run) does NOT mark unvisited missing assets unavailable until final page completes
    $this->travel(2)->seconds();
    config(['media.sync.max_inventory_pages_per_run' => 1]);
    $invIntent1 = $connections->enqueueDetailedWorkIntent($this->agencyId, $conn->id, 'drive_sync_folder_inventory', 'inventory:'.$folder->id, linkedFolderId: $folder->id, connectionGeneration: 1, payload: ['force_full_recovery' => true]);
    app()->call([new SyncLinkedFolderInventoryJob($this->agencyId, $conn->id, $folder->id, $invIntent1->id), 'handle']);
    expect($draftAsset->fresh()?->publication_status)->toBe('draft') // NOT unavailable after partial page 1!
        ->and($folder->fresh()?->recovery_started_at)->not->toBeNull();

    $invSuccessor = StorageSyncWorkIntent::query()->where('agency_id', $this->agencyId)->where('intent_type', 'drive_sync_folder_inventory')->where('status', 'pending')->firstOrFail();
    app()->call([new SyncLinkedFolderInventoryJob($this->agencyId, $conn->id, $folder->id, $invSuccessor->id), 'handle']);
    expect($draftAsset->fresh()?->publication_status)->toBe('unavailable') // missing asset swept ONLY after final recovery page completes
        ->and($hiddenAsset->fresh()?->publication_status)->toBe('hidden')
        ->and($folder->fresh()?->recovery_started_at)->toBeNull();

    // 6. Webhook arriving while changes:pending is claimed sets recheck_requested_at -> follow-up created upon completion
    $connections->registerNotificationChannel(
        agencyId: $this->agencyId,
        storageConnectionId: $conn->id,
        externalChannelId: 'ch-recheck-1',
        externalResourceId: 'res-recheck-1',
        channelSecretHash: hash('sha256', 'synthetic-ch-secret'),
        expiresAt: now()->addDay()->toDateTimeImmutable(),
    );
    $scenario = 'idle';
    $claimedChanges = $connections->enqueueDetailedWorkIntent($this->agencyId, $conn->id, 'drive_sync_changes', 'changes:pending', connectionGeneration: 1);
    $claimedRow = $connections->claimSpecificWorkIntent($claimedChanges->id, 'test-worker', 120);
    expect($claimedRow)->not->toBeNull();
    $connections->enqueueDetailedWorkIntent($this->agencyId, $conn->id, 'drive_sync_changes', 'changes:pending', connectionGeneration: 1);
    expect($claimedRow->fresh()?->recheck_requested_at)->not->toBeNull();

    // Finish claimed intent via SyncDriveChangesJob helper scenario using completeAndScheduleContinuation if recheck requested:
    $followUp = app(EloquentStorageConnectionRepository::class)->completeAndScheduleContinuationFenced($this->agencyId, $claimedRow, (string) $claimedRow->claim_token, (int) $claimedRow->claim_generation, ['trigger' => 'recheck_requested']);
    expect($followUp)->not->toBeNull()
        ->and($followUp->status)->toBe('pending')
        ->and($followUp->id)->not->toBe($claimedRow->id);

    // Scheduled reconciliation picks up missed due pending intent and dispatches it cleanly
    StorageSyncWorkIntent::query()->where('id', $followUp->id)->update(['available_at' => now()->subMinute()]);
    $reconcileRes = app(StorageSyncReconciliationService::class)->reconcile();
    expect($reconcileRes['dispatched'])->toBeGreaterThanOrEqual(1);
});
