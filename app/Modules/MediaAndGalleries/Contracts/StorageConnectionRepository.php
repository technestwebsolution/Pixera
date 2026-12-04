<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Contracts;

use App\Modules\MediaAndGalleries\Models\AgencyStorageConnection;
use App\Modules\MediaAndGalleries\Models\StorageLinkedFolder;
use App\Modules\MediaAndGalleries\Models\StorageNotificationChannel;
use App\Modules\MediaAndGalleries\Models\StorageSyncCursor;
use App\Modules\MediaAndGalleries\Models\StorageSyncWorkIntent;
use DateTimeImmutable;

interface StorageConnectionRepository
{
    public function findActiveForAgency(string $agencyId): ?AgencyStorageConnection;

    /**
     * @param  list<string>  $grantedScopes
     */
    public function connectActive(
        string $agencyId,
        string $provider,
        string $externalAccountId,
        ?string $externalAccountEmail,
        ?string $accessCredential,
        ?string $refreshCredential,
        ?DateTimeImmutable $credentialExpiresAt,
        array $grantedScopes,
        ?int $connectedByUserId = null,
    ): AgencyStorageConnection;

    public function linkFolder(
        string $agencyId,
        string $storageConnectionId,
        string $externalFolderId,
        string $folderName,
    ): StorageLinkedFolder;

    public function saveSyncCursor(
        string $agencyId,
        string $storageConnectionId,
        string $cursorScope,
        string $cursorValue,
        ?string $linkedFolderId = null,
    ): StorageSyncCursor;

    public function registerNotificationChannel(
        string $agencyId,
        string $storageConnectionId,
        string $externalChannelId,
        ?string $externalResourceId,
        string $channelSecretHash,
        DateTimeImmutable $expiresAt,
        ?string $linkedFolderId = null,
    ): StorageNotificationChannel;

    public function findChannelByExternalId(string $externalChannelId): ?StorageNotificationChannel;

    public function enqueueWorkIntent(
        string $agencyId,
        string $storageConnectionId,
        string $intentType,
        string $dedupeKey,
        ?string $linkedFolderId = null,
        ?DateTimeImmutable $availableAt = null,
    ): StorageSyncWorkIntent;

    public function claimNextWorkIntent(string $workerIdentifier): ?StorageSyncWorkIntent;

    public function completeWorkIntent(string $agencyId, string $workIntentId): void;
}
