<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Services\Providers;

use App\Modules\MediaAndGalleries\Contracts\MediaStorageProvider;
use App\Modules\MediaAndGalleries\DTOs\StorageCapabilities;
use App\Modules\MediaAndGalleries\DTOs\StorageChangeBatch;
use App\Modules\MediaAndGalleries\DTOs\StorageItemDescriptor;
use App\Modules\MediaAndGalleries\Enums\StorageProviderType;
use App\Modules\MediaAndGalleries\Exceptions\MediaAccessException;
use App\Modules\MediaAndGalleries\Exceptions\MediaStorageAuthorizationException;
use App\Modules\MediaAndGalleries\Exceptions\MediaStorageProviderException;
use App\Modules\MediaAndGalleries\Models\AgencyStorageConnection;
use App\Modules\MediaAndGalleries\Services\GoogleDrive\GoogleDriveTokenManager;
use App\Modules\MediaAndGalleries\Services\GoogleDrive\GoogleHostPolicy;
use App\Modules\MediaAndGalleries\Support\MediaDatabase;
use Closure;
use DateTimeImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;

final class GoogleDriveAdapter implements MediaStorageProvider
{
    private const int MAX_ATTEMPTS = 3;

    private const string FILE_FIELDS = 'id,name,parents,mimeType,size,sha256Checksum,md5Checksum,version,modifiedTime,trashed,imageMediaMetadata(width,height),capabilities(canAddChildren),appProperties';

    public function __construct(
        private readonly HttpFactory $http,
        private readonly GoogleDriveTokenManager $tokenManager,
        private readonly GoogleHostPolicy $hostPolicy,
    ) {}

    public function provider(): StorageProviderType
    {
        return StorageProviderType::GoogleDrive;
    }

    public function capabilities(): StorageCapabilities
    {
        return new StorageCapabilities(
            supportsAutoFolderSync: true,
            supportsPushNotifications: config('media.google_drive.push_notifications_enabled') === true,
            supportsResumableUpload: true,
            supportsFolderCreation: true,
            supportsContentChecksum: true,
        );
    }

    public function verifyConnection(string $agencyId, string $connectionId): bool
    {
        try {
            $endpoint = $this->driveEndpoint('/about');
            $response = $this->executeAuthenticated($agencyId, $connectionId, static fn (PendingRequest $req): Response => $req->get($endpoint, [
                'fields' => 'user(permissionId,emailAddress)',
            ]));

            return is_array($response->json('user'));
        } catch (MediaStorageAuthorizationException) {
            return false;
        }
    }

    /**
     * List authorized folders for the studio folder browser without exposing general Drive files.
     *
     * @return array{items: list<StorageItemDescriptor>, nextCursor: ?string}
     */
    public function listAuthorizedFolders(
        string $agencyId,
        string $connectionId,
        string $parentFolderId = 'root',
        ?string $cursor = null,
        int $pageSize = 50,
    ): array {
        $boundedSize = max(1, min(100, $pageSize));
        $escapedParent = str_replace("'", "\\'", $parentFolderId);
        $endpoint = $this->driveEndpoint('/files');

        $query = array_filter([
            'q' => sprintf("'%s' in parents and mimeType = 'application/vnd.google-apps.folder' and trashed = false", $escapedParent),
            'fields' => 'nextPageToken,files('.self::FILE_FIELDS.')',
            'pageSize' => $boundedSize,
            'pageToken' => $cursor,
            'orderBy' => 'name',
            'includeItemsFromAllDrives' => 'false',
            'supportsAllDrives' => 'false',
        ], static fn (mixed $v): bool => $v !== null);

        $response = $this->executeAuthenticated($agencyId, $connectionId, static fn (PendingRequest $req): Response => $req->get($endpoint, $query));
        $files = $response->json('files');

        if (! is_array($files)) {
            throw new MediaStorageProviderException('Malformed folder listing response from Google Drive.', 'malformed_drive_response', false, $response->status());
        }

        $items = [];
        foreach ($files as $raw) {
            if (is_array($raw) && ($raw['mimeType'] ?? '') === 'application/vnd.google-apps.folder') {
                $items[] = $this->mapDescriptor($raw, $parentFolderId);
            }
        }

        $nextToken = $response->json('nextPageToken');

        return [
            'items' => $items,
            'nextCursor' => is_string($nextToken) && trim($nextToken) !== '' ? $nextToken : null,
        ];
    }

    public function ensureFolder(string $agencyId, string $connectionId, string $folderName, ?string $parentFolderId = null): StorageItemDescriptor
    {
        $parent = $parentFolderId ?? 'root';

        return $this->ensureMarkedFolder($agencyId, $connectionId, $folderName, $parent, $parent.'|'.$folderName);
    }

    public function ensureGalleryFolder(string $agencyId, string $connectionId, string $galleryId, string $name): StorageItemDescriptor
    {
        return $this->ensureMarkedFolder($agencyId, $connectionId, $name, 'root', $galleryId);
    }

    private function ensureMarkedFolder(string $agencyId, string $connectionId, string $name, string $parent, string $purpose): StorageItemDescriptor
    {
        $marker = hash('sha256', $agencyId.'|'.$purpose);
        $key = MediaDatabase::cacheKey('pixera:gdrive:folder:'.$connectionId.':'.$marker);

        return Cache::lock($key.':lock', 240)->block(5, fn (): StorageItemDescriptor => $this->findOrCreateMarkedFolder($agencyId, $connectionId, $name, $parent, $marker, $key));
    }

    private function findOrCreateMarkedFolder(string $agencyId, string $connectionId, string $name, string $parent, string $marker, string $key): StorageItemDescriptor
    {
        $escapedParent = str_replace(['\\', "'"], ['\\\\', "\\'"], $parent);
        $endpoint = $this->driveEndpoint('/files');

        $findResponse = $this->executeAuthenticated($agencyId, $connectionId, static fn (PendingRequest $req): Response => $req->get($endpoint, [
            'q' => sprintf("'%s' in parents and appProperties has { key = 'pixeraFolder' and value = '%s' } and mimeType = 'application/vnd.google-apps.folder' and trashed = false", $escapedParent, $marker),
            'fields' => 'files('.self::FILE_FIELDS.')',
            'pageSize' => 1,
            'includeItemsFromAllDrives' => 'false',
            'supportsAllDrives' => 'false',
        ]));

        $existing = $findResponse->json('files.0');
        if (is_array($existing)) {
            return $this->validateMarkedFolder($existing, $marker, $parent);
        }

        $id = Cache::get($key);
        if (! is_string($id)) {
            $generated = $this->executeAuthenticated($agencyId, $connectionId, fn (PendingRequest $req): Response => $req->get($this->driveEndpoint('/files/generateIds'), ['count' => 1, 'space' => 'drive', 'type' => 'files']));
            $id = $generated->json('ids.0');
            if (! is_string($id) || $id === '') {
                throw new MediaStorageProviderException('Google Drive did not allocate a folder identity.', 'malformed_drive_response', false);
            }
            Cache::put($key, $id, now()->addDays(30));
        }
        $createResponse = $this->executeAuthenticated($agencyId, $connectionId, static fn (PendingRequest $req): Response => $req->post($endpoint.'?fields='.rawurlencode(self::FILE_FIELDS), [
            'id' => $id,
            'name' => $name,
            'mimeType' => 'application/vnd.google-apps.folder',
            'parents' => [$parent],
            'appProperties' => ['pixeraFolder' => $marker],
        ]), [409]);
        if ($createResponse->status() === 409) {
            $createResponse = $this->executeAuthenticated($agencyId, $connectionId, static fn (PendingRequest $req): Response => $req->get($endpoint.'/'.rawurlencode($id), ['fields' => self::FILE_FIELDS]));
        }

        $created = $createResponse->json();
        if (! is_array($created) || ($created['id'] ?? null) !== $id) {
            throw new MediaStorageProviderException('Failed to create Google Drive folder.', 'malformed_drive_response', false, $createResponse->status());
        }

        return $this->validateMarkedFolder($created, $marker, $parent);
    }

    /** @param array<string, mixed> $raw */
    private function validateMarkedFolder(array $raw, string $marker, string $parent): StorageItemDescriptor
    {
        $item = $this->mapDescriptor($raw, $parent);
        if (data_get($raw, 'appProperties.pixeraFolder') !== $marker || ! $item->isFolder || $item->isTrashed || ! $item->canAddChildren) {
            throw new MediaAccessException('The Pixera folder is no longer writable. Select another folder in Google Drive.');
        }

        return $item;
    }

    public function listFolderItems(string $agencyId, string $connectionId, string $folderId, ?string $cursor = null, int $pageSize = 100): array
    {
        $boundedSize = max(1, min(100, $pageSize));
        $escapedFolder = str_replace("'", "\\'", $folderId);
        $endpoint = $this->driveEndpoint('/files');

        $query = array_filter([
            'q' => sprintf("'%s' in parents and trashed = false and mimeType != 'application/vnd.google-apps.shortcut'", $escapedFolder),
            'fields' => 'nextPageToken,files('.self::FILE_FIELDS.')',
            'pageSize' => $boundedSize,
            'pageToken' => $cursor,
            'orderBy' => 'createdTime,name',
            'includeItemsFromAllDrives' => 'false',
            'supportsAllDrives' => 'false',
        ], static fn (mixed $v): bool => $v !== null);

        $response = $this->executeAuthenticated($agencyId, $connectionId, static fn (PendingRequest $req): Response => $req->get($endpoint, $query));
        $files = $response->json('files');

        if (! is_array($files)) {
            throw new MediaStorageProviderException('Malformed file listing response from Google Drive.', 'malformed_drive_response', false, $response->status());
        }

        $items = [];
        foreach ($files as $raw) {
            if (! is_array($raw)) {
                continue;
            }
            if (($raw['mimeType'] ?? '') === 'application/vnd.google-apps.shortcut') {
                continue;
            }
            $items[] = $this->mapDescriptor($raw, $folderId);
        }

        $nextToken = $response->json('nextPageToken');

        return [
            'items' => $items,
            'nextCursor' => is_string($nextToken) && trim($nextToken) !== '' ? $nextToken : null,
        ];
    }

    public function getFileMetadata(string $agencyId, string $connectionId, string $externalFileId): StorageItemDescriptor
    {
        $endpoint = $this->driveEndpoint('/files/'.rawurlencode($externalFileId));
        $response = $this->executeAuthenticated($agencyId, $connectionId, static fn (PendingRequest $req): Response => $req->get($endpoint, [
            'fields' => self::FILE_FIELDS,
            'supportsAllDrives' => 'false',
        ]));

        $raw = $response->json();
        if (! is_array($raw) || ! isset($raw['id'])) {
            throw new MediaStorageProviderException('Malformed file metadata response from Google Drive.', 'malformed_drive_response', false, $response->status());
        }

        return $this->mapDescriptor($raw);
    }

    public function getInitialSyncCursor(string $agencyId, string $connectionId): string
    {
        $endpoint = $this->driveEndpoint('/changes/startPageToken');
        $response = $this->executeAuthenticated($agencyId, $connectionId, static fn (PendingRequest $req): Response => $req->get($endpoint, [
            'supportsAllDrives' => 'false',
        ]));

        $token = $response->json('startPageToken');
        if (! is_string($token) || trim($token) === '') {
            throw new MediaStorageProviderException('Google Drive did not return a startPageToken.', 'malformed_cursor_response', false, $response->status());
        }

        return $token;
    }

    public function listChanges(string $agencyId, string $connectionId, ?string $cursor = null, int $pageSize = 100): StorageChangeBatch
    {
        $pageToken = $cursor ?? $this->getInitialSyncCursor($agencyId, $connectionId);
        $endpoint = $this->driveEndpoint('/changes');

        try {
            $response = $this->executeAuthenticated($agencyId, $connectionId, static fn (PendingRequest $req): Response => $req->get($endpoint, [
                'pageToken' => $pageToken,
                'pageSize' => max(1, min(100, $pageSize)),
                'spaces' => 'drive',
                'includeItemsFromAllDrives' => 'false',
                'supportsAllDrives' => 'false',
                'fields' => 'nextPageToken,newStartPageToken,changes(fileId,removed,file('.self::FILE_FIELDS.'))',
            ]));
        } catch (MediaStorageProviderException $e) {
            if ($e->httpStatus === 410) {
                throw new MediaStorageProviderException('Google Drive change page token has expired and requires bounded recovery.', 'drive_cursor_expired', false, 410);
            }
            throw $e;
        }

        $changes = $response->json('changes');
        if (! is_array($changes)) {
            throw new MediaStorageProviderException('Malformed changes feed response from Google Drive.', 'malformed_changes_response', false, $response->status());
        }

        $items = [];
        $removedIds = [];

        foreach ($changes as $change) {
            if (! is_array($change)) {
                continue;
            }
            $fileId = (string) ($change['fileId'] ?? '');
            $removed = (bool) ($change['removed'] ?? false);
            $file = $change['file'] ?? null;

            if ($removed || ! is_array($file)) {
                if ($fileId !== '') {
                    $removedIds[] = $fileId;
                }

                continue;
            }

            if ((bool) ($file['trashed'] ?? false)) {
                $removedIds[] = (string) ($file['id'] ?? $fileId);
                $items[] = $this->mapDescriptor($file);

                continue;
            }

            $items[] = $this->mapDescriptor($file);
        }

        $nextPageToken = $response->json('nextPageToken');
        $newStartPageToken = $response->json('newStartPageToken');

        $nextCursor = is_string($nextPageToken) && trim($nextPageToken) !== ''
            ? $nextPageToken
            : (is_string($newStartPageToken) && trim($newStartPageToken) !== '' ? $newStartPageToken : $pageToken);

        return new StorageChangeBatch(
            items: $items,
            removedFileIds: array_values(array_unique(array_filter($removedIds, static fn (string $id): bool => $id !== ''))),
            nextCursor: $nextCursor,
            hasMore: is_string($nextPageToken) && trim($nextPageToken) !== '',
        );
    }

    public function downloadToPrivateTemp(string $agencyId, string $connectionId, string $externalFileId, string $destinationPath): StorageItemDescriptor
    {
        return $this->downloadBoundedToPrivateTemp(
            agencyId: $agencyId,
            connectionId: $connectionId,
            externalFileId: $externalFileId,
            destinationPath: $destinationPath,
        );
    }

    public function downloadBoundedToPrivateTemp(
        string $agencyId,
        string $connectionId,
        string $externalFileId,
        string $destinationPath,
        ?int $maxBytes = null,
        ?int $expectedConnectionGeneration = null,
        ?string $expectedChecksum = null,
    ): StorageItemDescriptor {
        $initialConn = $this->assertActiveConnection($agencyId, $connectionId, $expectedConnectionGeneration);
        $capturedGen = $expectedConnectionGeneration ?? (int) $initialConn->lifecycle_generation;

        $metadata = $this->getFileMetadata($agencyId, $connectionId, $externalFileId);
        if ($metadata->isFolder || $metadata->isTrashed || $metadata->accessRevoked) {
            throw new MediaAccessException('Target Google Drive file is unavailable for private download.');
        }

        /** @var list<string> $allowedMimes */
        $allowedMimes = config('media.storage.allowed_mime_types', ['image/jpeg', 'image/png', 'image/webp']);
        if (! in_array($metadata->mimeType, $allowedMimes, true)) {
            throw new MediaAccessException(sprintf('Remote Drive MIME type [%s] is not permitted for private download.', $metadata->mimeType));
        }

        $configuredMaxBytes = max(1024, $maxBytes ?? (int) config('media.storage.max_upload_bytes', 26214400));
        if ($metadata->byteSize > $configuredMaxBytes) {
            throw new MediaAccessException('Remote Drive file size exceeds maximum permitted download bound.');
        }

        $hardLimit = $metadata->byteSize > 0
            ? min($configuredMaxBytes, $metadata->byteSize)
            : $configuredMaxBytes;

        $dir = dirname($destinationPath);
        if (! is_dir($dir) && ! @mkdir($dir, 0750, true) && ! is_dir($dir)) {
            throw new MediaAccessException('Unable to prepare private temporary download directory.');
        }

        $minReserve = max(0, (int) config('media.thumbnail_cache.min_free_disk_bytes', 21474836480));
        $freeSpace = @disk_free_space($dir);
        if ($freeSpace !== false && $freeSpace < ($minReserve + $hardLimit)) {
            throw new MediaAccessException('Insufficient temporary disk capacity to stage bounded download.');
        }

        if ($expectedChecksum !== null && $metadata->contentChecksum !== null && ! hash_equals(strtolower($expectedChecksum), strtolower($metadata->contentChecksum))) {
            throw new MediaAccessException('Remote Google Drive file checksum changed after asset version registration.');
        }

        $endpoint = $this->driveEndpoint('/files/'.rawurlencode($externalFileId));
        $partialPath = $destinationPath.'.dl-'.bin2hex(random_bytes(8));
        $handle = null;

        try {
            $response = $this->executeAuthenticated($agencyId, $connectionId, static fn (PendingRequest $req): Response => $req
                ->withOptions(['stream' => true])
                ->get($endpoint, [
                    'alt' => 'media',
                    'supportsAllDrives' => 'false',
                ]));

            if (! $response->successful()) {
                throw new MediaStorageProviderException('Google Drive binary download failed.', 'download_failed', false, $response->status());
            }

            $body = $response->toPsrResponse()->getBody();
            $handle = @fopen($partialPath, 'wb');
            if ($handle === false) {
                throw new MediaAccessException('Unable to open temporary download target for bounded streaming.');
            }

            $bytesWritten = 0;
            while (! $body->eof()) {
                $chunk = $body->read(65536);
                if ($chunk === '') {
                    continue;
                }
                $chunkLen = strlen($chunk);
                $bytesWritten += $chunkLen;
                if ($bytesWritten > $hardLimit) {
                    throw new MediaAccessException('Streamed Google Drive download exceeded declared bounded byte limit.');
                }
                $written = @fwrite($handle, $chunk);
                if ($written === false || $written !== $chunkLen) {
                    throw new MediaAccessException('Failed writing streamed bytes to private temporary storage.');
                }
            }

            @fclose($handle);
            $handle = null;

            clearstatcache(true, $partialPath);
            if (! is_file($partialPath) || $bytesWritten <= 0) {
                throw new MediaStorageProviderException('Google Drive binary download produced empty output.', 'empty_download', false, $response->status());
            }

            if ($metadata->byteSize > 0 && $bytesWritten !== $metadata->byteSize) {
                throw new MediaAccessException('Downloaded byte count did not match Google Drive file size metadata.');
            }

            $verifyDigest = $expectedChecksum ?? $metadata->contentChecksum;
            if ($verifyDigest !== null) {
                if (str_starts_with($verifyDigest, 'sha256:')) {
                    $actualSha = hash_file('sha256', $partialPath);
                    if ($actualSha === false || ! hash_equals(strtolower(substr($verifyDigest, 7)), strtolower($actualSha))) {
                        throw new MediaAccessException('Downloaded file SHA-256 digest did not match expected asset version.');
                    }
                } elseif (str_starts_with($verifyDigest, 'md5:')) {
                    $actualMd5 = md5_file($partialPath);
                    if ($actualMd5 === false || ! hash_equals(strtolower(substr($verifyDigest, 4)), strtolower($actualMd5))) {
                        throw new MediaAccessException('Downloaded file MD5 digest did not match expected asset version.');
                    }
                }
            }

            $this->assertActiveConnection($agencyId, $connectionId, $capturedGen);

            if (! @rename($partialPath, $destinationPath)) {
                throw new MediaAccessException('Failed to finalize bounded temporary download file.');
            }

            return $metadata;
        } catch (\Throwable $e) {
            if (is_resource($handle)) {
                @fclose($handle);
            }
            if (is_file($partialPath)) {
                @unlink($partialPath);
            }
            if (is_file($destinationPath)) {
                @unlink($destinationPath);
            }
            throw $e;
        }
    }

    public function initiateResumableUpload(
        string $agencyId,
        string $connectionId,
        string $folderId,
        string $filename,
        string $mimeType,
        int $totalBytes,
        ?string $uploadIntentId = null,
        ?string $expectedChecksum = null,
    ): string {
        $endpoint = $this->uploadEndpoint('/files');

        $payload = [
            'name' => $filename,
            'parents' => [$folderId],
        ];
        if ($uploadIntentId !== null && trim($uploadIntentId) !== '') {
            $appProps = ['pixeraUploadIntentId' => trim($uploadIntentId)];
            if ($expectedChecksum !== null && trim($expectedChecksum) !== '') {
                $appProps['pixeraChecksum'] = strtolower(trim($expectedChecksum));
            }
            $payload['appProperties'] = $appProps;
        }

        $response = $this->executeAuthenticated($agencyId, $connectionId, static fn (PendingRequest $req): Response => $req
            ->withHeaders([
                'X-Upload-Content-Type' => $mimeType,
                'X-Upload-Content-Length' => (string) $totalBytes,
            ])
            ->post($endpoint.'?uploadType=resumable&supportsAllDrives=false&fields='.rawurlencode(self::FILE_FIELDS), $payload));

        $location = trim((string) $response->header('Location'));
        if ($location === '') {
            throw new MediaStorageProviderException('Google Drive did not return a resumable upload Location header.', 'missing_upload_location', false, $response->status());
        }

        return $this->hostPolicy->assertResumableUploadSessionUri($location);
    }

    public function findUploadedFileByIntent(
        string $agencyId,
        string $connectionId,
        string $folderId,
        string $uploadIntentId,
    ): ?StorageItemDescriptor {
        $escapedFolder = str_replace("'", "\\'", $folderId);
        $escapedIntent = str_replace("'", "\\'", $uploadIntentId);
        $endpoint = $this->driveEndpoint('/files');

        $response = $this->executeAuthenticated($agencyId, $connectionId, static fn (PendingRequest $req): Response => $req->get($endpoint, [
            'q' => sprintf("'%s' in parents and appProperties has { key='pixeraUploadIntentId' and value='%s' } and trashed = false", $escapedFolder, $escapedIntent),
            'fields' => 'files('.self::FILE_FIELDS.')',
            'pageSize' => 1,
            'includeItemsFromAllDrives' => 'false',
            'supportsAllDrives' => 'false',
        ]));

        $raw = $response->json('files.0');

        return is_array($raw) && isset($raw['id']) ? $this->mapDescriptor($raw, $folderId) : null;
    }

    /**
     * @return array{completed: bool, uploadedBytes: int, item: ?StorageItemDescriptor}
     */
    public function uploadChunk(
        string $agencyId,
        string $connectionId,
        string $sessionUri,
        string $sourcePath,
        int $offset,
        int $length,
        int $totalBytes,
        string $mimeType,
    ): array {
        $validatedUri = $this->hostPolicy->assertResumableUploadSessionUri($sessionUri);

        if ($offset < 0 || $length <= 0 || ($offset + $length) > $totalBytes) {
            throw new MediaAccessException('Invalid resumable upload chunk range.');
        }

        $isFinal = ($offset + $length) === $totalBytes;
        if (! $isFinal && ($length % 262144) !== 0) {
            throw new MediaAccessException('Non-final resumable upload chunks must align to 256 KiB boundaries.');
        }

        $handle = @fopen($sourcePath, 'rb');
        if ($handle === false) {
            throw new MediaAccessException('Unable to read staged upload source file.');
        }

        try {
            if (@fseek($handle, $offset) !== 0) {
                throw new MediaAccessException('Unable to seek staged upload source offset.');
            }
            $chunk = @fread($handle, $length);
            if (! is_string($chunk) || strlen($chunk) !== $length) {
                throw new MediaAccessException('Unable to read full resumable upload chunk.');
            }
        } finally {
            @fclose($handle);
        }

        $endByte = $offset + $length - 1;
        $rangeHeader = sprintf('bytes %d-%d/%d', $offset, $endByte, $totalBytes);

        $response = $this->executeAuthenticated(
            $agencyId,
            $connectionId,
            static fn (PendingRequest $req): Response => $req
                ->withHeaders([
                    'Content-Range' => $rangeHeader,
                ])
                ->withBody($chunk, $mimeType)
                ->put($validatedUri),
            allowedStatusCodes: [200, 201, 308, 404, 410],
        );

        if (in_array($response->status(), [404, 410], true)) {
            throw new MediaAccessException('Google Drive upload session is no longer available.');
        }

        if ($response->status() === 308) {
            $acked = $this->parseAckedRangeEnd((string) $response->header('Range'));

            return [
                'completed' => false,
                'uploadedBytes' => $acked !== null ? ($acked + 1) : ($offset + $length),
                'item' => null,
            ];
        }

        $raw = $response->json();
        if (! is_array($raw) || ! isset($raw['id'])) {
            throw new MediaStorageProviderException('Google Drive upload completed without file metadata.', 'malformed_upload_completion', false, $response->status());
        }

        return [
            'completed' => true,
            'uploadedBytes' => $totalBytes,
            'item' => $this->mapDescriptor($raw),
        ];
    }

    /**
     * @return array{completed: bool, uploadedBytes: int, item: ?StorageItemDescriptor, expired: bool}
     */
    public function queryResumableUploadState(string $agencyId, string $connectionId, string $sessionUri, int $totalBytes): array
    {
        $validatedUri = $this->hostPolicy->assertResumableUploadSessionUri($sessionUri);

        $response = $this->executeAuthenticated(
            $agencyId,
            $connectionId,
            static fn (PendingRequest $req): Response => $req
                ->withHeaders([
                    'Content-Range' => sprintf('bytes */%d', $totalBytes),
                ])
                ->withBody('', 'application/octet-stream')
                ->put($validatedUri),
            allowedStatusCodes: [200, 201, 308, 404, 410],
        );

        $status = $response->status();
        if ($status === 404 || $status === 410) {
            return [
                'completed' => false,
                'uploadedBytes' => 0,
                'item' => null,
                'expired' => true,
            ];
        }

        if ($status === 200 || $status === 201) {
            $raw = $response->json();

            return [
                'completed' => true,
                'uploadedBytes' => $totalBytes,
                'item' => is_array($raw) && isset($raw['id']) ? $this->mapDescriptor($raw) : null,
                'expired' => false,
            ];
        }

        $acked = $this->parseAckedRangeEnd((string) $response->header('Range'));

        return [
            'completed' => false,
            'uploadedBytes' => $acked !== null ? ($acked + 1) : 0,
            'item' => null,
            'expired' => false,
        ];
    }

    public function queryResumableUploadOffset(string $agencyId, string $connectionId, string $sessionUri, int $totalBytes): int
    {
        return $this->queryResumableUploadState($agencyId, $connectionId, $sessionUri, $totalBytes)['uploadedBytes'];
    }

    public function uploadFile(string $agencyId, string $connectionId, string $folderId, string $sourcePath, string $filename, string $mimeType): StorageItemDescriptor
    {
        $disk = (string) config('media.storage.private_disk', 'local');
        if (! is_file($sourcePath) || ! is_readable($sourcePath)) {
            throw new MediaAccessException('Upload source file is unreadable.');
        }
        unset($disk);

        $totalBytes = filesize($sourcePath);
        if ($totalBytes === false || $totalBytes <= 0) {
            throw new MediaAccessException('Upload source file must be non-empty.');
        }

        $sessionUri = $this->initiateResumableUpload($agencyId, $connectionId, $folderId, $filename, $mimeType, $totalBytes);
        $chunkSize = max(262144, (int) config('media.google_drive.resumable_chunk_bytes', 262144 * 4));
        $offset = 0;

        while ($offset < $totalBytes) {
            $remaining = $totalBytes - $offset;
            $length = $remaining > $chunkSize ? $chunkSize : $remaining;

            $result = $this->uploadChunk($agencyId, $connectionId, $sessionUri, $sourcePath, $offset, $length, $totalBytes, $mimeType);
            if ($result['completed'] && $result['item'] instanceof StorageItemDescriptor) {
                return $result['item'];
            }

            $confirmedOffset = (int) $result['uploadedBytes'];
            if ($confirmedOffset <= $offset) {
                $state = $this->queryResumableUploadState($agencyId, $connectionId, $sessionUri, $totalBytes);
                if ($state['completed'] && $state['item'] instanceof StorageItemDescriptor) {
                    return $state['item'];
                }
                if ($state['expired'] || $state['uploadedBytes'] <= $offset) {
                    throw new MediaStorageProviderException('Google Drive resumable upload made no verified progress.', 'upload_no_progress', true);
                }
                $confirmedOffset = $state['uploadedBytes'];
            }

            $offset = $confirmedOffset;
        }

        throw new MediaStorageProviderException('Resumable upload ended without completion metadata.', 'upload_incomplete', false);
    }

    private function assertActiveConnection(string $agencyId, string $connectionId, ?int $expectedGeneration = null): AgencyStorageConnection
    {
        $connection = AgencyStorageConnection::query()
            ->where('agency_id', $agencyId)
            ->where('id', $connectionId)
            ->where('status', 'active')
            ->first();

        if ($connection === null) {
            throw new MediaStorageAuthorizationException('Google Drive connection is inactive or revoked.', 'connection_inactive', true);
        }

        if ($expectedGeneration !== null && (int) $connection->lifecycle_generation !== $expectedGeneration) {
            throw new MediaStorageAuthorizationException('Google Drive connection generation changed prior to transfer.', 'connection_superseded', true);
        }

        return $connection;
    }

    /**
     * Register a Google Drive changes notification watch channel via changes.watch.
     *
     * @return array{channelId: string, resourceId: string, expiresAt: DateTimeImmutable}
     */
    public function watchChanges(
        string $agencyId,
        string $connectionId,
        string $pageToken,
        string $channelId,
        string $webhookUrl,
        string $channelSecret,
        int $ttlSeconds = 604800,
    ): array {
        $validatedAddress = $this->hostPolicy->assertApprovedWebhookUrl($webhookUrl);
        $boundedTtl = max(60, min(604800, $ttlSeconds));
        $expirationMs = (int) ((microtime(true) + $boundedTtl) * 1000);
        $endpoint = $this->driveEndpoint('/changes/watch');

        $query = http_build_query([
            'pageToken' => $pageToken,
            'spaces' => 'drive',
            'includeItemsFromAllDrives' => 'false',
            'supportsAllDrives' => 'false',
        ]);

        $response = $this->executeAuthenticated($agencyId, $connectionId, static fn (PendingRequest $req): Response => $req->post($endpoint.'?'.$query, [
            'id' => $channelId,
            'type' => 'web_hook',
            'address' => $validatedAddress,
            'token' => $channelSecret,
            'expiration' => (string) $expirationMs,
        ]));

        $returnedChannelId = (string) ($response->json('id') ?? '');
        $resourceId = (string) ($response->json('resourceId') ?? '');
        $actualExpirationMs = $response->json('expiration');

        if ($returnedChannelId === '' || $resourceId === '') {
            throw new MediaStorageProviderException('Google Drive changes.watch response missed channel identifiers.', 'malformed_watch_response', false, $response->status());
        }

        $expiresAt = is_numeric($actualExpirationMs)
            ? DateTimeImmutable::createFromFormat('U', (string) intdiv((int) $actualExpirationMs, 1000)) ?: new DateTimeImmutable('+'.$boundedTtl.' seconds')
            : new DateTimeImmutable('+'.$boundedTtl.' seconds');

        return [
            'channelId' => $returnedChannelId,
            'resourceId' => $resourceId,
            'expiresAt' => $expiresAt,
        ];
    }

    /**
     * Stop an active Google Drive notification channel via channels.stop.
     */
    public function stopNotificationChannel(
        string $agencyId,
        string $connectionId,
        string $channelId,
        string $resourceId,
    ): void {
        $endpoint = $this->driveEndpoint('/channels/stop');

        try {
            $this->executeAuthenticated($agencyId, $connectionId, static fn (PendingRequest $req): Response => $req->post($endpoint, [
                'id' => $channelId,
                'resourceId' => $resourceId,
            ]));
        } catch (MediaAccessException|MediaStorageProviderException) {
            // Channel already expired or stopped remotely.
        }
    }

    public function revokeConnection(string $agencyId, string $connectionId): void
    {
        $this->tokenManager->revokeAndDisconnect($agencyId, $connectionId);
    }

    /**
     * @param  Closure(PendingRequest): Response  $callback
     * @param  list<int>  $allowedStatusCodes
     */
    private function executeAuthenticated(
        string $agencyId,
        string $connectionId,
        Closure $callback,
        array $allowedStatusCodes = [],
    ): Response {
        $forceRefresh = false;

        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; $attempt++) {
            $accessCredential = $this->tokenManager->validAccessToken($agencyId, $connectionId, $forceRefresh);
            $forceRefresh = false;

            $request = $this->http->withToken($accessCredential)
                ->connectTimeout((int) config('services.google_drive.connect_timeout', 5))
                ->timeout((int) config('services.google_drive.timeout', 30))
                ->withoutRedirecting();

            try {
                $response = $callback($request);
            } catch (ConnectionException) {
                if ($attempt < self::MAX_ATTEMPTS) {
                    $this->backoffWait($attempt);

                    continue;
                }
                throw new MediaStorageProviderException('Google Drive API request timed out.', 'drive_network_timeout', true, null);
            }

            $status = $response->status();
            if ($response->successful() || in_array($status, $allowedStatusCodes, true)) {
                return $response;
            }

            if ($status === 401) {
                if ($attempt === 1) {
                    $forceRefresh = true;

                    continue;
                }
                throw new MediaStorageAuthorizationException('Google Drive authentication was rejected.', 'drive_unauthorized', true);
            }

            if ($status === 403) {
                $reason = (string) ($response->json('error.errors.0.reason') ?? '');
                if (in_array($reason, ['rateLimitExceeded', 'userRateLimitExceeded', 'sharingRateLimitExceeded'], true) && $attempt < self::MAX_ATTEMPTS) {
                    $this->backoffWait($attempt);

                    continue;
                }
                throw new MediaStorageAuthorizationException('Google Drive access permission was denied.', 'drive_forbidden', false);
            }

            if ($status === 404) {
                throw new MediaAccessException('Requested Google Drive file or folder was not found or is inaccessible.');
            }

            if ($status === 429 || $status >= 500) {
                if ($attempt < self::MAX_ATTEMPTS) {
                    $this->backoffWait($attempt);

                    continue;
                }
                throw new MediaStorageProviderException('Google Drive service is temporarily rate-limited or unavailable.', $status === 429 ? 'drive_rate_limited' : 'drive_server_error', true, $status);
            }

            throw new MediaStorageProviderException('Google Drive API returned an unexpected error.', 'drive_unexpected_error', false, $status);
        }

        throw new MediaStorageProviderException('Google Drive request exhausted bounded retry budget.', 'drive_retries_exhausted', true, null);
    }

    /**
     * @param  array<string, mixed>  $raw
     */
    private function mapDescriptor(array $raw, ?string $fallbackParentId = null): StorageItemDescriptor
    {
        $mimeType = (string) ($raw['mimeType'] ?? 'application/octet-stream');
        $parents = $raw['parents'] ?? null;
        $parentId = is_array($parents) && isset($parents[0]) && is_string($parents[0]) ? $parents[0] : $fallbackParentId;

        $sha256 = $raw['sha256Checksum'] ?? null;
        $md5 = $raw['md5Checksum'] ?? null;
        $checksum = is_string($sha256) && trim($sha256) !== ''
            ? 'sha256:'.strtolower(trim($sha256))
            : (is_string($md5) && trim($md5) !== '' ? 'md5:'.strtolower(trim($md5)) : null);

        $modifiedRaw = $raw['modifiedTime'] ?? null;
        $modifiedAt = null;
        if (is_string($modifiedRaw) && trim($modifiedRaw) !== '') {
            try {
                $modifiedAt = new DateTimeImmutable($modifiedRaw);
            } catch (\Throwable) {
                $modifiedAt = null;
            }
        }

        $imageMeta = is_array($raw['imageMediaMetadata'] ?? null) ? $raw['imageMediaMetadata'] : [];
        $width = isset($imageMeta['width']) ? (int) $imageMeta['width'] : null;
        $height = isset($imageMeta['height']) ? (int) $imageMeta['height'] : null;
        $versionRaw = $raw['version'] ?? null;

        return new StorageItemDescriptor(
            externalFileId: (string) $raw['id'],
            parentFolderId: $parentId,
            name: (string) ($raw['name'] ?? 'unnamed'),
            mimeType: $mimeType,
            byteSize: max(0, (int) ($raw['size'] ?? 0)),
            isFolder: $mimeType === 'application/vnd.google-apps.folder',
            contentChecksum: $checksum,
            externalVersion: $versionRaw !== null ? (string) $versionRaw : null,
            modifiedAt: $modifiedAt,
            width: $width !== null && $width > 0 ? $width : null,
            height: $height !== null && $height > 0 ? $height : null,
            isTrashed: (bool) ($raw['trashed'] ?? false),
            accessRevoked: false,
            canAddChildren: data_get($raw, 'capabilities.canAddChildren') === true,
        );
    }

    private function parseAckedRangeEnd(string $rangeHeader): ?int
    {
        if (preg_match('/bytes=0-(\d+)/', $rangeHeader, $matches) === 1) {
            return (int) $matches[1];
        }

        return null;
    }

    private function driveEndpoint(string $suffix): string
    {
        $base = rtrim((string) config('services.google_drive.drive_api_base', 'https://www.googleapis.com/drive/v3'), '/');

        return $this->hostPolicy->assertApprovedGoogleEndpoint($base.$suffix);
    }

    private function uploadEndpoint(string $suffix): string
    {
        $base = rtrim((string) config('services.google_drive.drive_upload_base', 'https://www.googleapis.com/upload/drive/v3'), '/');

        return $this->hostPolicy->assertResumableUploadSessionUri($base.$suffix);
    }

    private function backoffWait(int $attempt): void
    {
        if (app()->environment('testing')) {
            return;
        }

        $baseMs = 200 * (2 ** max(0, $attempt - 1));
        $jitterMs = random_int(10, 80);
        usleep(($baseMs + $jitterMs) * 1000);
    }
}
