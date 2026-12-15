<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\FaceRecognition\Contracts\BiometricDeletionRepository;
use App\Modules\FaceRecognition\Contracts\ConsentLifecycle;
use App\Modules\FaceRecognition\Contracts\FaceCollectionRepository;
use App\Modules\FaceRecognition\Contracts\FaceIndexingRepository;
use App\Modules\FaceRecognition\Contracts\FaceSearchSessionRepository;
use App\Modules\FaceRecognition\DTOs\FaceMatchCandidate;
use App\Modules\FaceRecognition\Enums\DeletionMode;
use App\Modules\FaceRecognition\Enums\FaceSearchReason;
use App\Modules\FaceRecognition\Enums\FaceSearchStatus;
use App\Modules\FaceRecognition\Models\TemporarySelfie;
use App\Modules\IdentityAndOrganizations\Actions\RegisterAgency;
use App\Modules\IdentityAndOrganizations\Models\AgencyMembership;
use App\Modules\IdentityAndOrganizations\Models\AgencyRole;
use App\Modules\MediaAndGalleries\Contracts\GalleryAccess;
use App\Modules\MediaAndGalleries\Contracts\StorageConnectionRepository;
use App\Modules\MediaAndGalleries\Enums\GalleryAccessMode;
use App\Modules\MediaAndGalleries\Exceptions\MediaStorageAuthorizationException;
use App\Modules\MediaAndGalleries\Jobs\ProcessFaceIndexIntentJob;
use App\Modules\MediaAndGalleries\Models\AgencyStorageConnection;
use App\Modules\MediaAndGalleries\Models\Gallery;
use App\Modules\MediaAndGalleries\Models\GalleryAsset;
use App\Modules\MediaAndGalleries\Models\GallerySubject;
use App\Modules\MediaAndGalleries\Models\MediaUploadIntent;
use App\Modules\MediaAndGalleries\Models\StorageOAuthState;
use App\Modules\MediaAndGalleries\Models\StorageObject;
use App\Modules\MediaAndGalleries\Models\StorageSyncWorkIntent;
use App\Modules\MediaAndGalleries\Repositories\EloquentGalleryAccess;
use App\Modules\MediaAndGalleries\Services\GoogleDrive\GoogleDriveTokenManager;
use App\Modules\MediaAndGalleries\Services\GoogleDrive\StorageSyncReconciliationService;
use App\Modules\MediaAndGalleries\Services\PhysicalFileCleanupService;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\UsesIsolatedIdentityDatabase;

uses(UsesIsolatedIdentityDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
    config([
        'identity.runtime_enabled' => true,
        'identity.administration_enabled' => true,
        'media.google_drive.enabled' => true,
        'media.provider' => 'google_drive',
        'services.google_drive.client_id' => 'synthetic-client-id',
        'services.google_drive.client_secret' => 'synthetic-client-secret',
        'services.google_drive.redirect_uri' => 'http://localhost:8000/api/v1/integrations/google-drive/callback',
    ]);
    $this->withoutVite();
    Route::middleware('web')->group(base_path('routes/web.php'));
    Route::middleware(['api', 'web'])->prefix('api/v1')->group(app_path('Modules/IdentityAndOrganizations/Routes/api.php'));
    Route::middleware(['api', 'web'])->prefix('api/v1')->group(app_path('Modules/MediaAndGalleries/Routes/api.php'));

    (new RegisterAgency)->execute([
        'full_name' => 'Synthetic Studio Owner',
        'agency_name' => 'Synthetic OAuth Studio',
        'email' => 'drive-owner@example.test',
        'password' => 'synthetic-long-password',
    ]);
    $this->owner = User::where('email', 'drive-owner@example.test')->firstOrFail();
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

function extractStateFromAuthUrl(string $url): string
{
    parse_str((string) parse_url($url, PHP_URL_QUERY), $params);

    return (string) ($params['state'] ?? '');
}

test('imports 251 photographs over resumable pages and fences linked folder and connection changes', function () {
    Queue::fake();
    config(['face_recognition.enabled' => false]);
    $connection = AgencyStorageConnection::query()->create([
        'agency_id' => $this->agencyId, 'provider' => 'google_drive', 'status' => 'active',
        'external_account_id' => 'synthetic-pages-account', 'encrypted_access_credential' => 'synthetic-pages-access',
        'credential_expires_at' => now()->addHour(), 'lifecycle_generation' => 1,
    ]);
    $gallery = Gallery::query()->create(['agency_id' => $this->agencyId, 'title' => 'Paginated synthetic gallery',
        'slug' => 'paginated-synthetic-gallery', 'status' => 'draft']);
    $base = '/api/v1/galleries/'.$gallery->id.'/drive-folder/';
    $blockNextPage = false;
    $updatedFirstPhoto = false;
    Http::fake([
        'https://www.googleapis.com/drive/v3/files/synthetic-folder-*' => function (Request $request) {
            $folder = basename((string) parse_url($request->url(), PHP_URL_PATH));

            return Http::response(['id' => $folder, 'name' => $folder, 'mimeType' => 'application/vnd.google-apps.folder',
                'capabilities' => ['canAddChildren' => false]]);
        },
        'https://www.googleapis.com/drive/v3/changes/startPageToken*' => Http::response(['startPageToken' => 'synthetic-changes']),
        'https://www.googleapis.com/drive/v3/files?*' => function (Request $request) use (&$blockNextPage, &$updatedFirstPhoto) {
            $cursor = $request->data()['pageToken'] ?? null;
            if ($cursor === 'page-2' && $blockNextPage) {
                return Http::response([], 403);
            }
            [$first, $last, $next] = match ($cursor) {
                'page-2' => [101, 200, 'page-3'],
                'page-3' => [201, 251, null],
                default => [1, 100, 'page-2'],
            };
            $photos = array_map(static fn (int $id): array => [
                'id' => 'synthetic-page-photo-'.$id, 'name' => 'photo-'.$id.'.jpg',
                'mimeType' => 'image/jpeg', 'size' => 500, 'version' => $id === 1 && $updatedFirstPhoto ? '2' : '1',
                'parents' => ['synthetic-folder-photos'],
            ], range($first, $last));
            if ($cursor === 'page-3') {
                $photos[] = ['id' => 'synthetic-pdf', 'name' => 'skip.pdf', 'mimeType' => 'application/pdf', 'size' => 500];
            }

            return Http::response(['files' => $photos, 'nextPageToken' => $next]);
        },
    ]);

    $linked = $this->postJson($base.'link', ['external_folder_id' => 'synthetic-folder-photos'])->assertOk()->json('data.linked_folder_id');
    $context = ['linked_folder_id' => $linked, 'connection_generation' => 1, 'gallery_generation' => $gallery->fresh()->lifecycle_generation];
    $this->postJson($base.'import', $context)->assertOk()->assertJsonPath('data.imported', 100)->assertJsonPath('data.nextCursor', 'page-2');
    $blockNextPage = true;
    $this->postJson($base.'import', $context + ['cursor' => 'page-2'])->assertForbidden();
    expect(GalleryAsset::query()->where('gallery_id', $gallery->id)->count())->toBe(100);
    $blockNextPage = false;
    $this->getJson('/api/v1/galleries/'.$gallery->id.'/drive-sync/status')->assertOk()->assertJsonPath('data.manual_import_pending', true);
    $this->postJson($base.'import', $context + ['resume' => true])->assertOk()->assertJsonPath('data.imported', 100)->assertJsonPath('data.nextCursor', 'page-3');
    $this->postJson($base.'import', $context + ['cursor' => 'page-3'])->assertOk()->assertJsonPath('data.imported', 51)
        ->assertJsonPath('data.unsupported', 1)->assertJsonPath('data.nextCursor', null);

    $held = StorageSyncWorkIntent::query()->where('intent_type', 'face_index_prepare')->where('linked_folder_id', $linked);
    expect((clone $held)->where('payload->requires_index_request', true)->count())->toBe(251);
    $gallery->update(['status' => 'published', 'face_recognition_enabled' => true, 'biometric_indexing_authorized' => true]);
    config(['face_recognition.enabled' => true, 'media.google_drive.sync_enabled' => false]);
    app(StorageSyncReconciliationService::class)->reconcile();
    Queue::assertNotPushed(ProcessFaceIndexIntentJob::class);
    $this->postJson('/api/v1/galleries/'.$gallery->id.'/face-indexing/request')->assertAccepted()->assertJsonPath('data.queued', 251);
    expect((clone $held)->where('payload->requires_index_request', false)->count())->toBe(251);
    config(['face_recognition.enabled' => false]);

    $first = GalleryAsset::query()->where('gallery_id', $gallery->id)->whereHas('storageObject', fn ($query) => $query->where('external_file_id', 'synthetic-page-photo-1'))->firstOrFail();
    $first->update(['publication_status' => 'hidden', 'last_intentional_publication_status' => 'hidden']);
    $updatedFirstPhoto = true;
    $this->postJson($base.'import', $context)->assertOk()->assertJsonPath('data.imported', 0)
        ->assertJsonPath('data.updated', 1)->assertJsonPath('data.existing', 99);
    expect($first->fresh()->publication_status)->toBe('hidden')
        ->and(GalleryAsset::query()->where('gallery_id', $gallery->id)->count())->toBe(251);

    $this->postJson('/api/v1/galleries/'.$gallery->id.'/upload-intents', ['idempotency_key' => 'readonly-folder', 'original_filename' => 'test.jpg',
        'mime_type' => 'image/jpeg', 'expected_byte_size' => 500, 'expected_checksum' => str_repeat('a', 64)])->assertUnprocessable();
    $this->postJson($base.'link', ['external_folder_id' => 'synthetic-folder-new'])->assertOk();
    $this->postJson($base.'import', $context + ['cursor' => 'page-2'])->assertUnprocessable();
    $connection->update(['status' => 'revoked', 'lifecycle_generation' => 2]);
    $this->postJson($base.'import', $context + ['cursor' => 'page-2'])->assertForbidden();
});

test('an archived gallery cannot finish or replay an in-flight Drive upload', function () {
    $jpeg = syntheticJpegBytes(40, 40);
    $connection = AgencyStorageConnection::query()->create([
        'agency_id' => $this->agencyId, 'provider' => 'google_drive', 'status' => 'active',
        'external_account_id' => 'synthetic-upload-account', 'encrypted_access_credential' => 'synthetic-upload-access',
        'credential_expires_at' => now()->addHour(), 'lifecycle_generation' => 1,
    ]);
    $folder = app(StorageConnectionRepository::class)->linkFolder($this->agencyId, $connection->id, 'archive-folder', 'Archive folder');
    $gallery = Gallery::query()->create(['agency_id' => $this->agencyId, 'title' => 'Archive test',
        'slug' => 'archive-upload-test', 'status' => 'draft', 'storage_connection_id' => $connection->id, 'linked_folder_id' => $folder->id]);
    $puts = 0;
    Http::fake([
        'https://www.googleapis.com/drive/v3/files/archive-folder*' => Http::response([
            'id' => 'archive-folder', 'name' => 'Archive folder', 'mimeType' => 'application/vnd.google-apps.folder',
            'capabilities' => ['canAddChildren' => true],
        ]),
        'https://www.googleapis.com/upload/drive/v3/files?*' => function (Request $request) use ($gallery, &$puts, $jpeg) {
            if ($request->method() === 'POST') {
                return Http::response('', 200, ['Location' => 'https://www.googleapis.com/upload/drive/v3/files?uploadType=resumable&upload_id=archive-test']);
            }
            if (str_starts_with($request->header('Content-Range')[0] ?? '', 'bytes */')) {
                return Http::response('', 308);
            }
            $puts++;
            $gallery->update(['status' => 'archived', 'lifecycle_generation' => 2]);

            return Http::response(['id' => 'archive-photo', 'name' => 'photo.jpg', 'mimeType' => 'image/jpeg', 'size' => strlen($jpeg),
                'parents' => ['archive-folder']], 201);
        },
    ]);

    $endpoint = '/api/v1/galleries/'.$gallery->id.'/upload-intents';
    $intent = $this->postJson($endpoint, ['idempotency_key' => 'archived-upload', 'original_filename' => 'photo.jpg',
        'mime_type' => 'image/jpeg', 'expected_byte_size' => strlen($jpeg), 'expected_checksum' => hash('sha256', $jpeg),
        'linked_folder_id' => $folder->id, 'connection_generation' => 1, 'gallery_generation' => 1])
        ->assertCreated()->json('data.upload_intent_id');

    for ($attempt = 0; $attempt < 2; $attempt++) {
        $this->post($endpoint.'/'.$intent.'/file', [
            'file' => UploadedFile::fake()->createWithContent('photo.jpg', $jpeg), 'gallery_generation' => 1,
        ], ['Accept' => 'application/json'])->assertUnprocessable();
    }
    expect($puts)->toBe(1)->and(GalleryAsset::query()->where('gallery_id', $gallery->id)->count())->toBe(0);
});

function syntheticJpegBytes(int $w = 48, int $h = 48): string
{
    $img = imagecreatetruecolor($w, $h);
    ob_start();
    imagejpeg($img, null, 85);
    $bytes = (string) ob_get_clean();
    imagedestroy($img);

    return $bytes;
}

test('Google Drive routes and OAuth fail closed when disabled', function () {
    config(['media.google_drive.enabled' => false]);

    $this->postJson('/api/v1/integrations/google-drive/connect')->assertStatus(503);
    $this->getJson('/api/v1/integrations/google-drive/status')
        ->assertOk()
        ->assertJsonPath('data.integration_enabled', false)
        ->assertJsonPath('data.status', 'disabled');
});

test('keeps the signed-in browser session through Google Drive consent', function () {
    config([
        'sanctum.stateful' => ['localhost:8000'],
        'media.google_drive.frontend_url' => 'http://localhost:8000',
    ]);
    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response([
            'access_token' => 'synthetic-access-token',
            'refresh_token' => 'synthetic-refresh-token',
            'scope' => 'https://www.googleapis.com/auth/drive.readonly https://www.googleapis.com/auth/drive.file',
        ]),
        'https://openidconnect.googleapis.com/v1/userinfo' => Http::response(['sub' => 'synthetic-google-sub']),
    ]);

    $sessionCookie = (string) config('session.cookie');
    $origin = 'http://localhost:8000';
    $settingsUrl = $origin.'/settings/google-drive';
    $this->flushHeaders()->withHeader('Origin', $origin);
    $login = $this->postJson($origin.'/api/v1/auth/session', [
        'email' => $this->owner->email,
        'password' => 'synthetic-long-password',
    ])->assertOk();
    $this->withUnencryptedCookie($sessionCookie, $login->getCookie($sessionCookie, false)->getValue());
    Auth::forgetGuards();
    session()->flush();
    $select = $this->putJson($origin.'/api/v1/auth/agency-context', ['agency_id' => $this->agencyId])->assertOk();
    $selectedSessionId = $select->getCookie($sessionCookie)->getValue();
    $this->withUnencryptedCookie($sessionCookie, $select->getCookie($sessionCookie, false)->getValue());
    Auth::forgetGuards();
    session()->flush();
    $connect = $this->withHeader('X-Pixera-Agency', $this->agencyId)
        ->postJson($origin.'/api/v1/integrations/google-drive/connect', [
            'return_to' => '/settings/google-drive',
        ])->assertCreated()->assertCookie($sessionCookie, $selectedSessionId);

    $state = extractStateFromAuthUrl((string) $connect->json('data.authorization_url'));
    $callbackUrl = $origin.'/api/v1/integrations/google-drive/callback?state='.urlencode($state).'&code=synthetic-code';
    $this->flushHeaders()->withUnencryptedCookie($sessionCookie, '');
    Auth::forgetGuards();
    session()->flush();
    $this->getJson($callbackUrl)->assertUnauthorized();
    Http::assertNothingSent();

    $this->withUnencryptedCookie($sessionCookie, $connect->getCookie($sessionCookie, false)->getValue());
    Auth::forgetGuards();
    session()->flush();
    $callback = $this->get($callbackUrl)->assertRedirect($settingsUrl.'?drive_status=connected');
    Http::assertSentCount(2);

    $this->withUnencryptedCookie($sessionCookie, $callback->getCookie($sessionCookie, false)->getValue());
    Auth::forgetGuards();
    session()->flush();
    $this->get($settingsUrl)->assertOk();
    $this->assertDatabaseHas('agency_storage_connections', [
        'agency_id' => $this->agencyId,
        'provider' => 'google_drive',
        'status' => 'active',
    ]);
});

test('completes full PKCE OAuth authorization, encrypts credentials, prevents state replay, and supports disconnect', function () {
    $verifiedChallenge = null;

    Http::fake([
        'https://oauth2.googleapis.com/token' => function (Request $req) use (&$verifiedChallenge) {
            $data = $req->data();
            $verifier = (string) ($data['code_verifier'] ?? '');
            $expectedChallenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
            $verifiedChallenge = $expectedChallenge;

            return Http::response([
                'access_token' => 'synthetic-access-token-1',
                'refresh_token' => 'synthetic-refresh-token-1',
                'expires_in' => 3600,
                'scope' => 'https://www.googleapis.com/auth/drive.readonly https://www.googleapis.com/auth/drive.file https://www.googleapis.com/auth/userinfo.email',
            ], 200);
        },
        'https://openidconnect.googleapis.com/v1/userinfo' => Http::response([
            'sub' => 'google-immutable-sub-001',
            'email' => 'owner-drive@example.test',
        ], 200),
        'https://oauth2.googleapis.com/revoke' => Http::response('', 200),
    ]);

    $init = $this->postJson('/api/v1/integrations/google-drive/connect', ['return_to' => '/settings/agency'])
        ->assertCreated();

    $authUrl = (string) $init->json('data.authorization_url');
    parse_str((string) parse_url($authUrl, PHP_URL_QUERY), $authParams);
    expect($authParams['code_challenge_method'])->toBe('S256')
        ->and($authParams['access_type'])->toBe('offline');

    $rawState = (string) $authParams['state'];

    // Callback succeeds cleanly
    $this->getJson('/api/v1/integrations/google-drive/callback?state='.urlencode($rawState).'&code=synthetic-auth-code')
        ->assertOk()
        ->assertJsonPath('data.status', 'active')
        ->assertJsonPath('data.account_email', 'owner-drive@example.test')
        ->assertJsonPath('data.lifecycle_generation', 1);

    expect($verifiedChallenge)->toBe($authParams['code_challenge']);

    $conn = AgencyStorageConnection::query()->where('agency_id', $this->agencyId)->firstOrFail();
    expect($conn->external_account_id)->toBe('google-immutable-sub-001')
        ->and($conn->encrypted_refresh_credential)->toBe('synthetic-refresh-token-1')
        ->and(DB::table('agency_storage_connections')->where('id', $conn->id)->value('encrypted_refresh_credential'))->not->toBe('synthetic-refresh-token-1');

    // Replay of consumed state fails closed
    $this->getJson('/api/v1/integrations/google-drive/callback?state='.urlencode($rawState).'&code=synthetic-auth-code')
        ->assertStatus(422)
        ->assertJsonPath('code', 'oauth_state_unusable');

    // Disconnect revokes tokens locally and calls Google revoke
    $this->deleteJson('/api/v1/integrations/google-drive/connection')
        ->assertOk()
        ->assertJsonPath('data.status', 'revoked');

    expect($conn->fresh()?->status)->toBe('revoked')
        ->and($conn->fresh()?->lifecycle_generation)->toBe(2)
        ->and($conn->fresh()?->encrypted_access_credential)->toBeNull()
        ->and($conn->fresh()?->encrypted_refresh_credential)->toBeNull();
});

test('handles all OAuth negative security gates: invalid/expired/user/agency mismatch, PKCE mismatch, revoked permission, cancellation, missing scopes, refresh preservation, account replacement, and concurrent refresh revocation', function () {
    // 1. Invalid state
    $this->getJson('/api/v1/integrations/google-drive/callback?state=invalid-state&code=c')->assertStatus(422);

    // 2. Expired state
    $initExp = $this->postJson('/api/v1/integrations/google-drive/connect')->assertCreated();
    $expState = extractStateFromAuthUrl((string) $initExp->json('data.authorization_url'));
    StorageOAuthState::query()->where('state_hash', hash('sha256', $expState))->update(['expires_at' => now()->subMinute()]);
    $this->getJson('/api/v1/integrations/google-drive/callback?state='.urlencode($expState).'&code=c')->assertStatus(422);

    // 3. Cancellation
    $initCancel = $this->postJson('/api/v1/integrations/google-drive/connect')->assertCreated();
    $cancelState = extractStateFromAuthUrl((string) $initCancel->json('data.authorization_url'));
    $this->getJson('/api/v1/integrations/google-drive/callback?state='.urlencode($cancelState).'&error=access_denied')
        ->assertStatus(422)
        ->assertJsonPath('code', 'oauth_cancelled');

    // 4. User mismatch & Agency mismatch isolation
    $initUser = $this->postJson('/api/v1/integrations/google-drive/connect')->assertCreated();
    $userState = extractStateFromAuthUrl((string) $initUser->json('data.authorization_url'));
    (new RegisterAgency)->execute([
        'full_name' => 'Synthetic Other',
        'agency_name' => 'Synthetic Foreign Studio',
        'email' => 'foreign-owner@example.test',
        'password' => 'synthetic-long-password',
    ]);
    $foreignUser = User::where('email', 'foreign-owner@example.test')->firstOrFail();
    $foreignUser->forceFill(['email_verified_at' => now()])->save();
    $this->flushSession();
    session()->invalidate();
    $this->withCookie((string) config('session.cookie'), (string) session()->getId());
    Auth::forgetGuards();
    $this->actingAs($foreignUser, 'web')
        ->getJson('/api/v1/integrations/google-drive/callback?state='.urlencode($userState).'&code=c')
        ->assertStatus(403)
        ->assertJsonPath('code', 'oauth_user_mismatch');

    // Switch back to owner; verify agency tampering via header does not bind to foreign agency
    $foreignAgencyId = (string) AgencyMembership::where('user_id', $foreignUser->id)->value('agency_id');
    $this->flushSession();
    session()->invalidate();
    $this->withCookie((string) config('session.cookie'), (string) session()->getId());
    Auth::forgetGuards();
    $this->actingAs($this->owner, 'web')->withHeaders(['X-Pixera-Agency' => $foreignAgencyId]);
    $this->postJson('/api/v1/integrations/google-drive/connect')->assertStatus(403);
    $this->withHeaders(['X-Pixera-Agency' => $this->agencyId]);
    $this->putJson('/api/v1/auth/agency-context', ['agency_id' => $this->agencyId])->assertOk();

    // 5. Permission revoked during OAuth flow
    $initPerm = $this->postJson('/api/v1/integrations/google-drive/connect')->assertCreated();
    $permState = extractStateFromAuthUrl((string) $initPerm->json('data.authorization_url'));
    $photographer = AgencyRole::where('agency_id', $this->agencyId)->where('template_key', 'photographer')->firstOrFail();
    $this->membership->roles()->sync([$photographer->id => ['agency_id' => $this->agencyId]]);
    $this->getJson('/api/v1/integrations/google-drive/callback?state='.urlencode($permState).'&code=c')
        ->assertStatus(403)
        ->assertJsonPath('code', 'permission_revoked');

    // Restore admin role cleanly
    $adminRole = AgencyRole::where('agency_id', $this->agencyId)->where('template_key', 'administrator')->firstOrFail();
    $this->membership->roles()->sync([$adminRole->id => ['agency_id' => $this->agencyId]]);

    // Use a single stateful Http::fake router because Laravel's Http::fake() appends stubs FIFO.
    $oauthStep = 'pkce-invalid-grant';
    Http::fake([
        'https://oauth2.googleapis.com/token' => function () use (&$oauthStep, &$connB) {
            if ($oauthStep === 'pkce-invalid-grant' || $oauthStep === 'refresh-invalid-grant') {
                return Http::response(['error' => 'invalid_grant'], 400);
            }
            if ($oauthStep === 'missing-scope') {
                return Http::response([
                    'access_token' => 'synthetic-access',
                    'refresh_token' => 'synthetic-refresh',
                    'expires_in' => 3600,
                    'scope' => 'https://www.googleapis.com/auth/drive.readonly',
                ], 200);
            }
            if ($oauthStep === 'sub-a-initial') {
                return Http::response([
                    'access_token' => 'synthetic-a1',
                    'refresh_token' => 'synthetic-refresh-a',
                    'expires_in' => 3600,
                    'scope' => 'https://www.googleapis.com/auth/drive.readonly https://www.googleapis.com/auth/drive.file',
                ], 200);
            }
            if ($oauthStep === 'sub-a-no-refresh') {
                return Http::response([
                    'access_token' => 'synthetic-a2',
                    'expires_in' => 3600,
                    'scope' => 'https://www.googleapis.com/auth/drive.readonly https://www.googleapis.com/auth/drive.file',
                ], 200);
            }
            if ($oauthStep === 'revoke-mid-refresh') {
                DB::table('agency_storage_connections')->where('id', $connB->id)->update(['status' => 'revoked', 'lifecycle_generation' => 99]);

                return Http::response(['access_token' => 'synthetic-stale-win', 'expires_in' => 3600], 200);
            }

            return Http::response([
                'access_token' => 'synthetic-b1',
                'refresh_token' => 'synthetic-refresh-b',
                'expires_in' => 3600,
                'scope' => 'https://www.googleapis.com/auth/drive.readonly https://www.googleapis.com/auth/drive.file',
            ], 200);
        },
        'https://openidconnect.googleapis.com/v1/userinfo' => function () use (&$oauthStep) {
            return Http::response([
                'sub' => str_starts_with($oauthStep, 'sub-a') ? 'google-sub-A' : 'google-sub-B',
                'email' => str_starts_with($oauthStep, 'sub-a') ? 'a@example.test' : 'b@example.test',
            ], 200);
        },
    ]);

    // 6. PKCE mismatch / invalid_grant from Google
    $oauthStep = 'pkce-invalid-grant';
    $initPkce = $this->postJson('/api/v1/integrations/google-drive/connect')->assertCreated();
    $pkceState = extractStateFromAuthUrl((string) $initPkce->json('data.authorization_url'));
    $this->getJson('/api/v1/integrations/google-drive/callback?state='.urlencode($pkceState).'&code=bad')
        ->assertStatus(422)
        ->assertJsonPath('code', 'oauth_exchange_rejected');

    // 7. Missing required scope rejected
    $oauthStep = 'missing-scope';
    $initScope = $this->postJson('/api/v1/integrations/google-drive/connect')->assertCreated();
    $scopeState = extractStateFromAuthUrl((string) $initScope->json('data.authorization_url'));
    $this->getJson('/api/v1/integrations/google-drive/callback?state='.urlencode($scopeState).'&code=c')
        ->assertStatus(422)
        ->assertJsonPath('code', 'oauth_insufficient_scopes');

    // 8. Connect Account A, reconnect Account A without replacement refresh_token (preserved!), then replace with Account B
    $oauthStep = 'sub-a-initial';
    $s1 = extractStateFromAuthUrl((string) $this->postJson('/api/v1/integrations/google-drive/connect')->json('data.authorization_url'));
    $this->getJson('/api/v1/integrations/google-drive/callback?state='.urlencode($s1).'&code=c1')->assertOk();

    $oauthStep = 'sub-a-no-refresh';
    $s2 = extractStateFromAuthUrl((string) $this->postJson('/api/v1/integrations/google-drive/connect')->json('data.authorization_url'));
    $this->getJson('/api/v1/integrations/google-drive/callback?state='.urlencode($s2).'&code=c2')->assertOk();

    $connA = AgencyStorageConnection::query()->where('agency_id', $this->agencyId)->where('status', 'active')->firstOrFail();
    expect($connA->encrypted_refresh_credential)->toBe('synthetic-refresh-a')
        ->and($connA->lifecycle_generation)->toBe(2);

    // Replace with Account B -> marks Account A disconnected, increments generation
    $oauthStep = 'sub-b';
    $s3 = extractStateFromAuthUrl((string) $this->postJson('/api/v1/integrations/google-drive/connect')->json('data.authorization_url'));
    $this->getJson('/api/v1/integrations/google-drive/callback?state='.urlencode($s3).'&code=c3')->assertOk();
    expect($connA->fresh()?->status)->toBe('disconnected');

    $connB = AgencyStorageConnection::query()->where('agency_id', $this->agencyId)->where('status', 'active')->firstOrFail();
    expect($connB->external_account_id)->toBe('google-sub-B')
        ->and($connB->lifecycle_generation)->toBe(4);

    // 9. Token refresh on near-expiry + invalid_grant fail-closed revocation (Testing 7-day expiry)
    $connB->forceFill(['credential_expires_at' => now()->addSeconds(30)])->save();
    $oauthManager = app(GoogleDriveTokenManager::class);

    // Revoke mid-refresh simulation (generation changes during HTTP refresh -> must NOT overwrite!)
    $oauthStep = 'revoke-mid-refresh';
    expect(fn () => $oauthManager->validAccessToken($this->agencyId, $connB->id))
        ->toThrow(MediaStorageAuthorizationException::class);
    expect($connB->fresh()?->status)->toBe('revoked');

    // Reactivate connB & verify invalid_grant revokes connection fail-closed
    $connB->refresh();
    $connB->forceFill(['status' => 'active', 'lifecycle_generation' => 100, 'credential_expires_at' => now()->subMinute()])->save();
    $oauthStep = 'refresh-invalid-grant';
    expect(fn () => $oauthManager->validAccessToken($this->agencyId, $connB->id))
        ->toThrow(MediaStorageAuthorizationException::class);
    expect($connB->fresh()?->status)->toBe('revoked')
        ->and($connB->fresh()?->last_error_code)->toBe('oauth_invalid_grant');
});

test('executes folder link, photo import, direct resumable upload convergence, and revoked-connection private delivery gates', function () {
    Storage::fake('local');

    $connections = app(StorageConnectionRepository::class);
    $conn = $connections->connectActive(
        agencyId: $this->agencyId,
        provider: 'google_drive',
        externalAccountId: 'sub-drive-flow',
        externalAccountEmail: 'drive@example.test',
        accessCredential: 'synthetic-access-live',
        refreshCredential: 'synthetic-refresh-live',
        credentialExpiresAt: now()->addHour()->toDateTimeImmutable(),
        grantedScopes: ['https://www.googleapis.com/auth/drive.readonly', 'https://www.googleapis.com/auth/drive.file'],
    );

    $gallery = Gallery::query()->create([
        'agency_id' => $this->agencyId,
        'title' => 'Drive Import Gallery',
        'slug' => 'drive-imp-'.strtolower(Str::random(6)),
        'status' => 'published',
        'full_gallery_enabled' => true,
        'face_recognition_enabled' => false,
        'published_at' => now(),
    ]);

    $jpeg = syntheticJpegBytes(40, 40);
    $jpegSha = hash('sha256', $jpeg);

    Http::fake([
        'https://www.googleapis.com/drive/v3/files/drv-folder-1*' => Http::response([
            'id' => 'drv-folder-1',
            'name' => 'Reception Folder',
            'mimeType' => 'application/vnd.google-apps.folder',
            'parents' => ['root'],
            'capabilities' => ['canAddChildren' => true],
            'trashed' => false,
        ], 200),
        'https://www.googleapis.com/drive/v3/changes/startPageToken*' => Http::response(['startPageToken' => 'synthetic-cursor-start-1'], 200),
        'https://www.googleapis.com/drive/v3/files?*' => Http::response([
            'files' => [
                ['id' => 'drv-photo-1', 'name' => 'img1.jpg', 'mimeType' => 'image/jpeg', 'size' => strlen($jpeg), 'sha256Checksum' => $jpegSha, 'version' => '1', 'parents' => ['drv-folder-1']],
                ['id' => 'drv-doc-skip', 'name' => 'notes.pdf', 'mimeType' => 'application/pdf', 'size' => 500, 'parents' => ['drv-folder-1']],
            ],
        ], 200),
        'https://www.googleapis.com/upload/drive/v3/files?*' => function (Request $req) use ($jpeg, $jpegSha) {
            if ($req->method() === 'POST') {
                return Http::response('', 200, [
                    'Location' => 'https://www.googleapis.com/upload/drive/v3/files?uploadType=resumable&upload_id=up-1',
                ]);
            }

            return Http::response([
                'id' => 'drv-uploaded-2',
                'name' => 'direct.jpg',
                'mimeType' => 'image/jpeg',
                'size' => strlen($jpeg),
                'sha256Checksum' => $jpegSha,
                'version' => '1',
                'parents' => ['drv-folder-1'],
            ], 201);
        },
        'https://www.googleapis.com/drive/v3/files/drv-photo-1*' => function (Request $req) use ($jpeg, $jpegSha) {
            if (($req->data()['alt'] ?? null) === 'media') {
                return Http::response($jpeg, 200);
            }

            return Http::response(['id' => 'drv-photo-1', 'name' => 'img1.jpg', 'mimeType' => 'image/jpeg', 'size' => strlen($jpeg), 'sha256Checksum' => $jpegSha, 'version' => '1'], 200);
        },
        'https://oauth2.googleapis.com/revoke' => Http::response('', 200),
    ]);

    // Link & import folder (idempotent retry + non-image skipped)
    $linkedResp = $this->postJson('/api/v1/galleries/'.$gallery->id.'/drive-folder/link', [
        'external_folder_id' => 'drv-folder-1',
    ])->assertOk();
    $linkedFolderId = (string) $linkedResp->json('data.linked_folder_id');

    $this->postJson('/api/v1/galleries/'.$gallery->id.'/drive-folder/import', ['linked_folder_id' => $linkedFolderId])
        ->assertOk()
        ->assertJsonPath('data.imported', 1)
        ->assertJsonPath('data.skipped', 1);

    // Retry import creates zero duplicate assets
    $this->postJson('/api/v1/galleries/'.$gallery->id.'/drive-folder/import', ['linked_folder_id' => $linkedFolderId])->assertOk();
    expect(GalleryAsset::query()->where('gallery_id', $gallery->id)->count())->toBe(1);

    // Direct upload intent -> file upload -> converged StorageObject -> temp cleaned up
    $intentResp = $this->postJson('/api/v1/galleries/'.$gallery->id.'/upload-intents', [
        'idempotency_key' => 'up-idem-01',
        'original_filename' => 'direct.jpg',
        'mime_type' => 'image/jpeg',
        'expected_byte_size' => strlen($jpeg),
        'expected_checksum' => $jpegSha,
    ])->assertCreated();
    $intentId = (string) $intentResp->json('data.upload_intent_id');

    $uploadedFile = UploadedFile::fake()->createWithContent('direct.jpg', $jpeg);
    $this->post('/api/v1/galleries/'.$gallery->id.'/upload-intents/'.$intentId.'/file', ['file' => $uploadedFile])
        ->assertOk()
        ->assertJsonPath('data.current_version', 1);

    $intentModel = MediaUploadIntent::query()->findOrFail($intentId);
    expect($intentModel->cleanup_status)->toBe('cleanup_verified')
        ->and($intentModel->external_file_id)->toBe('drv-uploaded-2');

    // Guest G Full Gallery access works without consent or SightRadar, and revoked Drive blocks delivery
    $subject = GallerySubject::query()->create(['agency_id' => $this->agencyId, 'gallery_id' => $gallery->id, 'subject_type' => 'guest', 'lifecycle_generation' => 1, 'status' => 'active']);
    $cap = 'synthetic-guest-full-token';
    /** @var EloquentGalleryAccess $access */
    $access = app(GalleryAccess::class);
    $access->issueGuestGrant($this->agencyId, $gallery->id, $subject->id, $cap, 'both');

    $importedAsset = GalleryAsset::query()->where('gallery_id', $gallery->id)->orderBy('created_at')->firstOrFail();

    $this->withHeaders(['X-Pixera-Gallery-Token' => $cap])
        ->getJson('/api/v1/gallery-access/'.$gallery->id.'/full?agency_id='.$this->agencyId)
        ->assertOk()
        ->assertJsonPath('meta.total', 2);

    $this->withHeaders(['X-Pixera-Gallery-Token' => $cap])
        ->get('/api/v1/gallery-access/'.$gallery->id.'/assets/'.$importedAsset->id.'/media?agency_id='.$this->agencyId.'&version=1')
        ->assertOk();

    // Disconnecting Google Drive immediately blocks subsequent media stream delivery
    $this->deleteJson('/api/v1/integrations/google-drive/connection')->assertOk();
    $this->withHeaders(['X-Pixera-Gallery-Token' => $cap])
        ->get('/api/v1/gallery-access/'.$gallery->id.'/assets/'.$importedAsset->id.'/media?agency_id='.$this->agencyId.'&version=1')
        ->assertStatus(403);
});

test('enforces durable physical file deletion and failure-safe recovery for purged temporary selfies', function () {
    Storage::fake('local');

    $gallery = Gallery::query()->create([
        'agency_id' => $this->agencyId,
        'title' => 'Face Cleanup Gallery',
        'slug' => 'clean-'.strtolower(Str::random(6)),
        'status' => 'published',
        'full_gallery_enabled' => true,
        'face_recognition_enabled' => true,
        'biometric_indexing_authorized' => true,
        'published_at' => now(),
    ]);
    $subject = GallerySubject::query()->create(['agency_id' => $this->agencyId, 'gallery_id' => $gallery->id, 'subject_type' => 'guest', 'lifecycle_generation' => 1, 'status' => 'active']);
    $cap = 'synthetic-selfie-cap';
    /** @var EloquentGalleryAccess $access */
    $access = app(GalleryAccess::class);
    $access->issueGuestGrant($this->agencyId, $gallery->id, $subject->id, $cap, 'both');
    $context = $access->authorizeByCapabilityToken($this->agencyId, $gallery->id, $cap, GalleryAccessMode::Personalized);

    $consents = app(ConsentLifecycle::class);
    $consents->grantConsent($context, 'v1.0-draft');
    $searches = app(FaceSearchSessionRepository::class);

    Storage::disk('local')->put('media-temp/selfie-delete-1.jpg', syntheticJpegBytes(32, 32));
    $selfie = $searches->stageTemporarySelfie($context, 'local', 'media-temp/selfie-delete-1.jpg');
    expect(Storage::disk('local')->exists('media-temp/selfie-delete-1.jpg'))->toBeTrue();

    // Withdrawal unlinks physical file cleanly and verifies absence
    $consents->withdrawConsent($context);
    expect(Storage::disk('local')->exists('media-temp/selfie-delete-1.jpg'))->toBeFalse()
        ->and($selfie->fresh()?->physical_cleanup_status)->toBe('cleanup_verified')
        ->and($selfie->fresh()?->cleanup_verified_at)->not->toBeNull();

    // Failure-safe test: unsafe uncontained path marks cleanup_failed without aborting subject erasure DB commit
    $subject2 = GallerySubject::query()->create(['agency_id' => $this->agencyId, 'gallery_id' => $gallery->id, 'subject_type' => 'guest', 'lifecycle_generation' => 1, 'status' => 'active']);
    $cap2 = 'synthetic-selfie-cap-2';
    $access->issueGuestGrant($this->agencyId, $gallery->id, $subject2->id, $cap2, 'both');
    $context2 = $access->authorizeByCapabilityToken($this->agencyId, $gallery->id, $cap2, GalleryAccessMode::Personalized);
    $consent2 = $consents->grantConsent($context2, 'v1.0-draft');

    $badSelfie = TemporarySelfie::query()->create([
        'agency_id' => $this->agencyId,
        'gallery_id' => $gallery->id,
        'subject_id' => $subject2->id,
        'consent_id' => $consent2->id,
        'grant_id' => $context2->authorizationId,
        'disk' => 'local',
        'storage_path' => '../escape-selfie.jpg',
        'mime_type' => 'image/jpeg',
        'byte_size' => 128,
        'width' => 32,
        'height' => 32,
        'content_checksum' => hash('sha256', 'dummy'),
        'status' => 'staged',
        'expires_at' => now()->addMinutes(10),
    ]);

    app(BiometricDeletionRepository::class)->requestSubjectErasure($context2, DeletionMode::Compliance);
    expect($badSelfie->fresh()?->status)->toBe('purged')
        ->and($badSelfie->fresh()?->physical_cleanup_status)->toBe('cleanup_failed')
        ->and($badSelfie->fresh()?->cleanup_attempts)->toBe(1);

    // Retry cleanup recovers once valid file path is purged
    Storage::disk('local')->put('media-temp/recoverable-selfie.jpg', syntheticJpegBytes(32, 32));
    $badSelfie->forceFill(['storage_path' => 'media-temp/recoverable-selfie.jpg'])->save();
    $retrySummary = app(PhysicalFileCleanupService::class)->retryFailedSelfieCleanups($this->agencyId);
    expect($retrySummary['verified'])->toBe(1)
        ->and(Storage::disk('local')->exists('media-temp/recoverable-selfie.jpg'))->toBeFalse()
        ->and($badSelfie->fresh()?->physical_cleanup_status)->toBe('cleanup_verified');
});

test('enforces OAuth session binding without burning initiator state, cross-domain callback redirects, resumable 410 remote lookup, active upload temp protection, and original delivery gates', function () {
    $verifiedChallenge = null;
    $createSessionCalls = 0;
    $uploadPutCalls = 0;
    $remoteFileReady = false;
    $remoteLookups = 0;
    $jpeg = syntheticJpegBytes(64, 64);
    $sha = hash('sha256', $jpeg);

    Http::fake([
        'https://oauth2.googleapis.com/token' => function (Request $req) use (&$verifiedChallenge) {
            $verifiedChallenge = rtrim(strtr(base64_encode(hash('sha256', (string) $req->data()['code_verifier'], true)), '+/', '-_'), '=');

            return Http::response([
                'access_token' => 'synthetic-session-cred',
                'refresh_token' => 'synthetic-session-refresh',
                'expires_in' => 3600,
                'scope' => 'https://www.googleapis.com/auth/drive.readonly https://www.googleapis.com/auth/drive.file https://www.googleapis.com/auth/userinfo.email',
            ], 200);
        },
        'https://openidconnect.googleapis.com/v1/userinfo' => Http::response([
            'sub' => 'sub-session-01',
            'email' => 'session-owner@example.test',
        ], 200),
        'https://www.googleapis.com/drive/v3/files*' => function (Request $req) use (&$remoteFileReady, &$remoteLookups, $jpeg, $sha) {
            if (str_contains($req->url(), '/files/folder-sess')) {
                return Http::response(['id' => 'folder-sess', 'name' => 'Session Folder',
                    'mimeType' => 'application/vnd.google-apps.folder', 'capabilities' => ['canAddChildren' => true]], 200);
            }
            $q = (string) ($req->data()['q'] ?? '');
            if ($q !== '') {
                $remoteLookups++;

                return Http::response([
                    'files' => $remoteFileReady && $remoteLookups >= 3 ? [[
                        'id' => 'drv-410-recovered',
                        'name' => 'photo-410.jpg',
                        'mimeType' => 'image/jpeg',
                        'size' => strlen($jpeg),
                        'sha256Checksum' => $sha,
                        'version' => '1',
                        'parents' => ['folder-sess'],
                    ]] : [],
                ], 200);
            }
            if (($req->data()['alt'] ?? null) === 'media') {
                return Http::response($jpeg, 200);
            }
            if (($req->data()['fields'] ?? null) !== null) {
                return Http::response([
                    'id' => 'drv-410-recovered',
                    'name' => 'photo-410.jpg',
                    'mimeType' => 'image/jpeg',
                    'size' => strlen($jpeg),
                    'sha256Checksum' => $sha,
                    'version' => '1',
                    'parents' => ['folder-sess'],
                ], 200);
            }

            return Http::response(['id' => 'folder-sess', 'name' => 'Session Folder', 'mimeType' => 'application/vnd.google-apps.folder'], 200);
        },
        'https://www.googleapis.com/upload/drive/v3/files*' => function (Request $req) use (&$createSessionCalls, &$uploadPutCalls, &$remoteFileReady) {
            if ($req->method() === 'POST') {
                $createSessionCalls++;

                return Http::response('', 200, [
                    'Location' => 'https://www.googleapis.com/upload/drive/v3/files?uploadType=resumable&upload_id=sess-410',
                ]);
            }
            if (str_starts_with($req->header('Content-Range')[0] ?? '', 'bytes */')) {
                return Http::response('', $remoteFileReady ? 410 : 308);
            }
            $uploadPutCalls++;
            // Simulate response lost right as remote upload actually completed -> next query/retry sees 410 and finds remote file via appProperties
            $remoteFileReady = true;

            return Http::response(['error' => ['message' => 'session gone']], 410);
        },
    ]);

    // 1. OAuth session binding: foreign browser session fails 403 WITHOUT consuming initiator's state
    config(['media.google_drive.frontend_url' => 'https://pixera.in']);
    $init = $this->postJson('/api/v1/integrations/google-drive/connect', ['return_to' => '/settings/agency'])
        ->assertCreated();
    $state = extractStateFromAuthUrl((string) $init->json('data.authorization_url'));
    $cookieSid = (string) ($init->getCookie((string) config('session.cookie'))?->getValue() ?? session()->getId());

    $foreignSessionId = Str::random(40);
    $this->withCookie((string) config('session.cookie'), $foreignSessionId)
        ->getJson('/api/v1/integrations/google-drive/callback?state='.urlencode($state).'&code=synthetic-c')
        ->assertStatus(403)
        ->assertJsonPath('code', 'oauth_session_mismatch');

    // Pending state MUST remain intact for genuine initiator session and return cross-domain validated redirect_url
    $callbackRes = $this->withCookie((string) config('session.cookie'), $cookieSid)
        ->getJson('/api/v1/integrations/google-drive/callback?state='.urlencode($state).'&code=synthetic-c')
        ->assertOk();
    $callbackRes
        ->assertJsonPath('data.status', 'active')
        ->assertJsonPath('data.redirect_url', 'https://pixera.in/settings/agency?drive_status=connected');

    expect($verifiedChallenge)->not->toBeNull();
    $consumedRow = StorageOAuthState::query()->where('state_hash', hash('sha256', $state))->firstOrFail();
    expect($consumedRow->encrypted_code_verifier)->toBe('');

    // Purge old consumed/expired OAuth states cleanly
    StorageOAuthState::query()->create([
        'agency_id' => $this->agencyId,
        'user_id' => $this->owner->id,
        'provider' => 'google_drive',
        'state_hash' => hash('sha256', 'old-expired-state'),
        'encrypted_code_verifier' => '',
        'redirect_uri' => 'http://localhost:8000/api/v1/integrations/google-drive/callback',
        'return_to' => '/settings/agency',
        'expires_at' => now()->subDays(3),
    ]);
    expect(app(PhysicalFileCleanupService::class)->purgeExpiredOAuthStates(1440))->toBeGreaterThanOrEqual(1);

    // 2. Resumable upload recovery (410 session expiry recovers remote file via appProperties without duplicate POST create)
    /** @var StorageConnectionRepository $connections */
    $connections = app(StorageConnectionRepository::class);
    $conn = $connections->findActiveForAgency($this->agencyId);
    expect($conn)->not->toBeNull();
    $folder = $connections->linkFolder($this->agencyId, $conn->id, 'folder-sess', 'Session Folder');
    $gallery = Gallery::query()->create([
        'agency_id' => $this->agencyId,
        'storage_connection_id' => $conn->id,
        'linked_folder_id' => $folder->id,
        'title' => 'Delivery & Upload Gallery',
        'slug' => 'deliv-up-'.strtolower(Str::random(6)),
        'status' => 'published',
        'full_gallery_enabled' => true,
        'face_recognition_enabled' => true,
        'biometric_indexing_authorized' => true,
        'published_at' => now(),
    ]);

    $intentRes = $this->postJson('/api/v1/galleries/'.$gallery->id.'/upload-intents', [
        'idempotency_key' => 'upload-410-recover',
        'original_filename' => 'photo-410.jpg',
        'mime_type' => 'image/jpeg',
        'expected_byte_size' => strlen($jpeg),
        'expected_checksum' => $sha,
    ])->assertCreated();
    $intentId = (string) $intentRes->json('data.upload_intent_id');

    $upload = fn () => $this->post('/api/v1/galleries/'.$gallery->id.'/upload-intents/'.$intentId.'/file', [
        'file' => UploadedFile::fake()->createWithContent('photo-410.jpg', $jpeg),
    ], ['Accept' => 'application/json']);
    $upload()->assertStatus(502)->assertJsonPath('code', 'upload_session_expired');
    $upload()->assertStatus(502)->assertJsonPath('code', 'upload_completion_unverified');
    $uploadRes = $upload()
        ->assertOk()
        ->assertJsonPath('data.current_version', 1);

    expect($createSessionCalls)->toBe(1)
        ->and($uploadPutCalls)->toBe(1);

    $registeredAsset = GalleryAsset::query()->with('storageObject')->findOrFail((string) $uploadRes->json('data.asset_id'));
    expect($registeredAsset->storageObject?->external_file_id)->toBe('drv-410-recovered');

    // 3. Active 'uploading' temp file is spared by PhysicalFileCleanupService prior to deadline, and purged after expiry
    Storage::disk('local')->put('media-temp/active-upload.bin', 'uploading-bytes');
    Storage::disk('local')->put('media-temp/expired-upload.bin', 'expired-bytes');
    touch(Storage::disk('local')->path('media-temp/active-upload.bin'), time() - 7200);
    touch(Storage::disk('local')->path('media-temp/expired-upload.bin'), time() - 7200);

    $activeIntent = MediaUploadIntent::query()->create([
        'agency_id' => $this->agencyId,
        'gallery_id' => $gallery->id,
        'idempotency_key' => 'active-uploading-1',
        'original_filename' => 'up.jpg',
        'mime_type' => 'image/jpeg',
        'expected_byte_size' => 15,
        'expected_checksum' => str_repeat('e', 64),
        'status' => 'uploading',
        'temp_disk' => 'local',
        'temp_storage_path' => 'media-temp/active-upload.bin',
        'cleanup_status' => 'not_needed',
        'expires_at' => now()->addMinutes(10),
    ]);
    $staleIntent = MediaUploadIntent::query()->create([
        'agency_id' => $this->agencyId,
        'gallery_id' => $gallery->id,
        'idempotency_key' => 'expired-uploading-1',
        'original_filename' => 'up2.jpg',
        'mime_type' => 'image/jpeg',
        'expected_byte_size' => 13,
        'expected_checksum' => str_repeat('f', 64),
        'status' => 'uploading',
        'temp_disk' => 'local',
        'temp_storage_path' => 'media-temp/expired-upload.bin',
        'cleanup_status' => 'not_needed',
        'expires_at' => now()->subMinutes(5),
    ]);

    app(PhysicalFileCleanupService::class)->retryAbandonedUploadCleanups($this->agencyId);
    expect(Storage::disk('local')->exists('media-temp/active-upload.bin'))->toBeTrue()
        ->and($activeIntent->fresh()?->status)->toBe('uploading')
        ->and(Storage::disk('local')->exists('media-temp/expired-upload.bin'))->toBeFalse()
        ->and($staleIntent->fresh()?->status)->toBe('abandoned');

    // 4. Original-file /media endpoint enforces download_allowed unconditionally, fails safely on watermark_required, and enforces Personalized match
    /** @var EloquentGalleryAccess $access */
    $access = app(GalleryAccess::class);
    $subject = GallerySubject::query()->create(['agency_id' => $this->agencyId, 'gallery_id' => $gallery->id, 'subject_type' => 'guest', 'lifecycle_generation' => 1, 'status' => 'active']);
    $cap = 'synthetic-dl-cap-01';
    $access->issueGuestGrant(
        agencyId: $this->agencyId,
        galleryId: $gallery->id,
        subjectId: $subject->id,
        rawCapability: $cap,
        allowedMode: 'both',
        downloadAllowed: false,
        watermarkRequired: false,
    );

    // Without ?download=1 query param, download_allowed=false MUST reject /media with 403
    $this->withHeaders(['X-Pixera-Gallery-Token' => $cap])
        ->get('/api/v1/gallery-access/'.$gallery->id.'/assets/'.$registeredAsset->id.'/media?agency_id='.$this->agencyId.'&version=1')
        ->assertStatus(403);

    // Enable download but require watermark -> unimplemented watermark fails safely with 403
    DB::table('gallery_grants')->where('gallery_id', $gallery->id)->update(['download_allowed' => true, 'watermark_required' => true]);
    $this->withHeaders(['X-Pixera-Gallery-Token' => $cap])
        ->get('/api/v1/gallery-access/'.$gallery->id.'/assets/'.$registeredAsset->id.'/media?agency_id='.$this->agencyId.'&version=1')
        ->assertStatus(403);

    // Disable watermark, check Personalized mode blocks unmatched assets & allows matched assets
    DB::table('gallery_grants')->where('gallery_id', $gallery->id)->update(['download_allowed' => true, 'watermark_required' => false]);
    $this->withHeaders(['X-Pixera-Gallery-Token' => $cap])
        ->get('/api/v1/gallery-access/'.$gallery->id.'/assets/'.$registeredAsset->id.'/media?agency_id='.$this->agencyId.'&version=1&mode=personalized_selfie&search_session_id=00000000-0000-0000-0000-000000000000')
        ->assertStatus(403);

    // Full gallery mode with download_allowed=true and watermark_required=false succeeds
    $this->withHeaders(['X-Pixera-Gallery-Token' => $cap])
        ->get('/api/v1/gallery-access/'.$gallery->id.'/assets/'.$registeredAsset->id.'/media?agency_id='.$this->agencyId.'&version=1')
        ->assertOk();

    // Grant consent + match in Personalized mode -> succeeds cleanly
    $pCtx = $access->authorizeByCapabilityToken($this->agencyId, $gallery->id, $cap, GalleryAccessMode::Personalized);
    app(ConsentLifecycle::class)->grantConsent($pCtx, 'v1.0-draft');
    $col = app(FaceCollectionRepository::class)->advanceGenerationAndReplace($this->agencyId, $gallery->id, 'sightradar', 'ns-deliv', 'col-deliv-1');
    $idx = app(FaceIndexingRepository::class)->upsertIndexState($this->agencyId, $gallery->id, $col->id, $registeredAsset->id, 1, 'px_ph_deliv_1');
    app(FaceIndexingRepository::class)->markIndexed($this->agencyId, $idx->id, 1, ['pt-d-1']);
    $search = app(FaceSearchSessionRepository::class)->createOrFindSession($pCtx, $col->id, 'search-deliv-1');
    app(FaceSearchSessionRepository::class)->completeWithDeduplicatedMatches($pCtx, $search->id, FaceSearchStatus::Succeeded, FaceSearchReason::Matched, [
        new FaceMatchCandidate('px_ph_deliv_1', 96.1, 0),
    ]);

    $this->withHeaders(['X-Pixera-Gallery-Token' => $cap])
        ->get('/api/v1/gallery-access/'.$gallery->id.'/assets/'.$registeredAsset->id.'/media?agency_id='.$this->agencyId.'&version=1&mode=personalized_selfie&search_session_id='.$search->id)
        ->assertOk();

    expect($callbackRes->json('data.account_email'))->toBe('session-owner@example.test');
});
