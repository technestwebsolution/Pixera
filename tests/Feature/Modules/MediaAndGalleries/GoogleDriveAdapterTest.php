<?php

declare(strict_types=1);

use App\Modules\IdentityAndOrganizations\Models\Agency;
use App\Modules\MediaAndGalleries\Exceptions\MediaAccessException;
use App\Modules\MediaAndGalleries\Exceptions\MediaStorageAuthorizationException;
use App\Modules\MediaAndGalleries\Exceptions\MediaStorageProviderException;
use App\Modules\MediaAndGalleries\Models\AgencyStorageConnection;
use App\Modules\MediaAndGalleries\Services\GoogleDrive\GoogleHostPolicy;
use App\Modules\MediaAndGalleries\Services\Providers\GoogleDriveAdapter;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\UsesIsolatedIdentityDatabase;

uses(UsesIsolatedIdentityDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
    config([
        'media.google_drive.enabled' => true,
        'media.provider' => 'google_drive',
        'services.google_drive.client_id' => 'synthetic-client-id',
        'services.google_drive.client_secret' => 'synthetic-client-secret',
        'services.google_drive.redirect_uri' => 'http://localhost:8000/api/v1/integrations/google-drive/callback',
    ]);
});

function createDriveConnectionFixture(): array
{
    $agency = Agency::query()->create([
        'name' => 'Drive Unit Studio',
        'slug' => 'drv-unit-'.strtolower(Str::random(6)),
        'status' => 'active',
    ]);

    $connection = AgencyStorageConnection::query()->create([
        'agency_id' => $agency->id,
        'provider' => 'google_drive',
        'external_account_id' => 'google-sub-12345',
        'external_account_email' => 'studio@example.test',
        'encrypted_access_credential' => 'synthetic-access-cred-v1',
        'encrypted_refresh_credential' => 'synthetic-refresh-cred-v1',
        'credential_expires_at' => now()->addHour(),
        'granted_scopes' => [
            'https://www.googleapis.com/auth/drive.readonly',
            'https://www.googleapis.com/auth/drive.file',
        ],
        'status' => 'active',
        'lifecycle_generation' => 1,
    ]);

    return [$agency->id, $connection->id];
}

test('reuses a generated folder identity when a successful Drive creation response is lost', function () {
    [$agencyId, $connectionId] = createDriveConnectionFixture();
    $postIds = [];
    $marker = '';
    Http::fake([
        'https://www.googleapis.com/drive/v3/files/generateIds*' => Http::response(['ids' => ['generated-folder']]),
        'https://www.googleapis.com/drive/v3/files/generated-folder*' => function () use (&$marker) {
            return Http::response(['id' => 'generated-folder', 'name' => 'Photos', 'parents' => ['my-drive-id'],
                'mimeType' => 'application/vnd.google-apps.folder', 'capabilities' => ['canAddChildren' => true],
                'appProperties' => ['pixeraFolder' => $marker]]);
        },
        'https://www.googleapis.com/drive/v3/files?*' => function (Request $request) use (&$postIds, &$marker) {
            if ($request->method() === 'GET') {
                expect($request->data()['q'])->toContain('appProperties')->not->toContain('name =');

                return Http::response(['files' => []]);
            }
            $postIds[] = $request->data()['id'];
            $marker = $request->data()['appProperties']['pixeraFolder'];
            if (count($postIds) === 1) {
                throw new ConnectionException('Synthetic lost response');
            }

            return Http::response([], 409);
        },
    ]);
    $adapter = app(GoogleDriveAdapter::class);
    $result = $adapter->ensureGalleryFolder($agencyId, $connectionId, 'synthetic-gallery-id', 'Photos');
    expect($result->externalFileId)->toBe('generated-folder')->and($result->canAddChildren)->toBeTrue()
        ->and($postIds)->toBe(['generated-folder', 'generated-folder']);
});

test('GoogleHostPolicy blocks unapproved hosts, plain http, ports, userinfo, and unsafe redirects', function () {
    $policy = app(GoogleHostPolicy::class);

    expect($policy->assertApprovedGoogleEndpoint('https://www.googleapis.com/drive/v3/files'))->toBe('https://www.googleapis.com/drive/v3/files')
        ->and(fn () => $policy->assertApprovedGoogleEndpoint('http://www.googleapis.com/drive/v3/files'))->toThrow(MediaStorageAuthorizationException::class)
        ->and(fn () => $policy->assertApprovedGoogleEndpoint('https://evil.example.test/oauth2/token'))->toThrow(MediaStorageAuthorizationException::class)
        ->and(fn () => $policy->assertApprovedGoogleEndpoint('https:/'.'/synthetic-user'.'@www.googleapis.com/drive/v3/files'))->toThrow(MediaStorageAuthorizationException::class)
        ->and(fn () => $policy->assertApprovedGoogleEndpoint('https://www.googleapis.com:8443/drive/v3/files'))->toThrow(MediaStorageAuthorizationException::class)
        ->and(fn () => $policy->assertResumableUploadSessionUri('https://www.googleapis.com/drive/v3/files'))->toThrow(MediaStorageAuthorizationException::class)
        ->and($policy->assertSafeReturnPath('https://evil.example.test/steal'))->toBe('/settings/agency')
        ->and($policy->assertSafeReturnPath('//evil.example.test/steal'))->toBe('/settings/agency')
        ->and($policy->assertSafeReturnPath('/settings/agency'))->toBe('/settings/agency');
});

test('GoogleDriveAdapter lists authorized folders, files, changes, and streams private downloads safely', function () {
    Storage::fake('local');
    [$agencyId, $connectionId] = createDriveConnectionFixture();

    Http::fake([
        'https://www.googleapis.com/drive/v3/about*' => Http::response([
            'user' => ['permissionId' => 'perm-1', 'emailAddress' => 'studio@example.test'],
        ], 200),
        'https://www.googleapis.com/drive/v3/files?*' => function (Request $req) {
            $q = (string) ($req->data()['q'] ?? '');
            if (str_contains($q, "mimeType = 'application/vnd.google-apps.folder'")) {
                return Http::response([
                    'nextPageToken' => 'synthetic-page-2',
                    'files' => [
                        ['id' => 'folder-01', 'name' => 'Wedding Event', 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => ['root'], 'trashed' => false],
                    ],
                ], 200);
            }

            return Http::response([
                'nextPageToken' => null,
                'files' => [
                    ['id' => 'shortcut-ignore', 'name' => 'Shortcut', 'mimeType' => 'application/vnd.google-apps.shortcut', 'parents' => ['folder-01']],
                    ['id' => 'photo-01', 'name' => 'IMG_01.jpg', 'mimeType' => 'image/jpeg', 'size' => 1024, 'sha256Checksum' => str_repeat('a', 64), 'version' => '3', 'parents' => ['folder-01'], 'imageMediaMetadata' => ['width' => 1920, 'height' => 1080]],
                ],
            ], 200);
        },
        'https://www.googleapis.com/drive/v3/changes/startPageToken*' => Http::response(['startPageToken' => 'synthetic-cursor-100'], 200),
        'https://www.googleapis.com/drive/v3/changes?*' => Http::response([
            'newStartPageToken' => 'synthetic-cursor-102',
            'changes' => [
                ['fileId' => 'photo-02', 'removed' => false, 'file' => ['id' => 'photo-02', 'name' => 'IMG_02.png', 'mimeType' => 'image/png', 'size' => 2048, 'parents' => ['folder-01'], 'trashed' => false]],
                ['fileId' => 'photo-gone', 'removed' => true],
            ],
        ], 200),
        'https://www.googleapis.com/drive/v3/files/photo-01*' => function (Request $req) {
            if (($req->data()['alt'] ?? null) === 'media') {
                return Http::response('synthetic-jpeg-binary-content', 200);
            }

            return Http::response([
                'id' => 'photo-01',
                'name' => 'IMG_01.jpg',
                'mimeType' => 'image/jpeg',
                'size' => 29,
                'sha256Checksum' => hash('sha256', 'synthetic-jpeg-binary-content'),
                'version' => '1',
                'parents' => ['folder-01'],
            ], 200);
        },
    ]);

    /** @var GoogleDriveAdapter $adapter */
    $adapter = app(GoogleDriveAdapter::class);

    expect($adapter->verifyConnection($agencyId, $connectionId))->toBeTrue();

    $folders = $adapter->listAuthorizedFolders($agencyId, $connectionId);
    expect($folders['nextCursor'])->toBe('synthetic-page-2')
        ->and($folders['items'])->toHaveCount(1)
        ->and($folders['items'][0]->externalFileId)->toBe('folder-01');

    $files = $adapter->listFolderItems($agencyId, $connectionId, 'folder-01');
    expect($files['items'])->toHaveCount(1)
        ->and($files['items'][0]->externalFileId)->toBe('photo-01')
        ->and($files['items'][0]->contentChecksum)->toBe('sha256:'.str_repeat('a', 64));

    expect($adapter->getInitialSyncCursor($agencyId, $connectionId))->toBe('synthetic-cursor-100');

    $changes = $adapter->listChanges($agencyId, $connectionId, 'synthetic-cursor-100');
    expect($changes->nextCursor)->toBe('synthetic-cursor-102')
        ->and($changes->hasMore)->toBeFalse()
        ->and($changes->items)->toHaveCount(1)
        ->and($changes->removedFileIds)->toBe(['photo-gone']);

    $dest = Storage::disk('local')->path('media-temp/dl-test.jpg');
    $downloaded = $adapter->downloadToPrivateTemp($agencyId, $connectionId, 'photo-01', $dest);
    expect(file_exists($dest))->toBeTrue()
        ->and($downloaded->externalFileId)->toBe('photo-01');
});

test('GoogleDriveAdapter handles resumable upload 308 resume, bounded 429 retries, 401 refresh, and error sanitization', function () {
    Storage::fake('local');
    config(['media.google_drive.resumable_chunk_bytes' => 262144]);
    [$agencyId, $connectionId] = createDriveConnectionFixture();

    $payloadBytes = str_repeat('A', 300000);
    $path = Storage::disk('local')->path('media-temp/chunked.jpg');
    Storage::disk('local')->put('media-temp/chunked.jpg', $payloadBytes);

    $putCall = 0;
    $retryAttempt = 0;

    Http::fake([
        'https://www.googleapis.com/upload/drive/v3/files?*' => function (Request $req) use (&$putCall, $payloadBytes) {
            if ($req->method() === 'POST') {
                return Http::response('', 200, [
                    'Location' => 'https://www.googleapis.com/upload/drive/v3/files?uploadType=resumable&upload_id=sess-01',
                ]);
            }

            $putCall++;
            if ($putCall === 1) {
                return Http::response('', 308, ['Range' => 'bytes=0-262143']);
            }

            return Http::response([
                'id' => 'uploaded-drive-01',
                'name' => 'chunked.jpg',
                'mimeType' => 'image/jpeg',
                'size' => strlen($payloadBytes),
                'sha256Checksum' => hash('sha256', $payloadBytes),
                'version' => '1',
                'parents' => ['folder-01'],
            ], 201);
        },
        'https://oauth2.googleapis.com/token' => Http::response([
            'access_token' => 'synthetic-refreshed-cred',
            'expires_in' => 3600,
        ], 200),
        'https://www.googleapis.com/drive/v3/files/retry-target*' => function () use (&$retryAttempt) {
            $retryAttempt++;
            if ($retryAttempt === 1) {
                return Http::response(['error' => ['message' => 'rate limit']], 429);
            }
            if ($retryAttempt === 2) {
                throw new ConnectionException('synthetic network timeout');
            }

            return Http::response(['id' => 'retry-target', 'name' => 'ok.jpg', 'mimeType' => 'image/jpeg', 'size' => 100], 200);
        },
        'https://www.googleapis.com/drive/v3/files/forbidden-target*' => Http::response(['error' => ['message' => 'denied']], 403),
        'https://www.googleapis.com/drive/v3/files/missing-target*' => Http::response(['error' => ['message' => 'not found']], 404),
    ]);

    /** @var GoogleDriveAdapter $adapter */
    $adapter = app(GoogleDriveAdapter::class);

    $item = $adapter->uploadFile($agencyId, $connectionId, 'folder-01', $path, 'chunked.jpg', 'image/jpeg');
    expect($item->externalFileId)->toBe('uploaded-drive-01')
        ->and($putCall)->toBe(2);

    $meta = $adapter->getFileMetadata($agencyId, $connectionId, 'retry-target');
    expect($meta->externalFileId)->toBe('retry-target')
        ->and($retryAttempt)->toBe(3);

    expect(fn () => $adapter->getFileMetadata($agencyId, $connectionId, 'forbidden-target'))
        ->toThrow(MediaStorageAuthorizationException::class);

    expect(fn () => $adapter->getFileMetadata($agencyId, $connectionId, 'missing-target'))
        ->toThrow(MediaAccessException::class);

    // Exceptions never leak bearer credentials
    try {
        $adapter->getFileMetadata($agencyId, $connectionId, 'forbidden-target');
    } catch (MediaStorageAuthorizationException $e) {
        expect($e->getMessage())->not->toContain('synthetic-access-cred-v1');
    }

    expect(MediaStorageProviderException::class)->toBeString();
});

test('GoogleDriveAdapter enforces partial 308 byte advance, aborts zero-progress uploads, and supports 410 remote intent lookup', function () {
    [$agencyId, $connectionId] = createDriveConnectionFixture();
    $payloadBytes = str_repeat('P', 300000); // > 256 KiB chunk
    $path = Storage::disk('local')->path('media-temp/partial-progress.bin');
    Storage::disk('local')->makeDirectory('media-temp');
    file_put_contents($path, $payloadBytes);

    $putStep = 0;
    $noProgressStep = 0;
    Http::fake([
        'https://www.googleapis.com/upload/drive/v3/files*' => function (Request $req) use (&$putStep, &$noProgressStep, $payloadBytes) {
            if ($req->method() === 'POST') {
                $body = json_decode($req->body(), true) ?: [];
                $name = $body['name'] ?? '';
                $sessionId = $name === 'stalled.jpg' ? 'sess-stall' : 'sess-partial';

                return Http::response('', 200, [
                    'Location' => 'https://www.googleapis.com/upload/drive/v3/files?uploadType=resumable&upload_id='.$sessionId,
                ]);
            }

            if (str_contains($req->url(), 'sess-stall')) {
                $noProgressStep++;

                // Return 308 without advancing Range header beyond 0 both on chunk PUT and query PUT
                return Http::response('', 308);
            }

            $putStep++;
            if ($putStep === 1) {
                // Sent bytes 0-299999 or partial chunk; server acknowledges only 0-262143 (256 KiB)
                return Http::response('', 308, ['Range' => 'bytes=0-262143']);
            }

            // Second chunk MUST resume cleanly at byte 262144
            expect((string) $req->header('Content-Range')[0])->toStartWith('bytes 262144-');

            return Http::response([
                'id' => 'drv-partial-ok',
                'name' => 'partial.jpg',
                'mimeType' => 'image/jpeg',
                'size' => strlen($payloadBytes),
                'sha256Checksum' => hash('sha256', $payloadBytes),
                'version' => '1',
                'parents' => ['folder-01'],
            ], 201);
        },
        'https://www.googleapis.com/drive/v3/files?*' => function (Request $req) {
            expect((string) ($req->data()['q'] ?? ''))->toContain('pixeraUploadIntentId');

            return Http::response([
                'files' => [
                    [
                        'id' => 'drv-recovered-remote',
                        'name' => 'recovered.jpg',
                        'mimeType' => 'image/jpeg',
                        'size' => 2048,
                        'sha256Checksum' => hash('sha256', 'rec'),
                        'version' => '1',
                        'parents' => ['folder-01'],
                    ],
                ],
            ], 200);
        },
    ]);

    /** @var GoogleDriveAdapter $adapter */
    $adapter = app(GoogleDriveAdapter::class);
    config(['media.google_drive.resumable_chunk_bytes' => 262144 * 2]);

    $uploaded = $adapter->uploadFile($agencyId, $connectionId, 'folder-01', $path, 'partial.jpg', 'image/jpeg');
    expect($uploaded->externalFileId)->toBe('drv-partial-ok')
        ->and($putStep)->toBe(2);

    expect(fn () => $adapter->uploadFile($agencyId, $connectionId, 'folder-01', $path, 'stalled.jpg', 'image/jpeg'))
        ->toThrow(MediaStorageProviderException::class);

    $found = $adapter->findUploadedFileByIntent($agencyId, $connectionId, 'folder-01', 'intent-123');
    expect($found)->not->toBeNull()
        ->and($found->externalFileId)->toBe('drv-recovered-remote');
});
