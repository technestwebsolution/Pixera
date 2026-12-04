<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Repositories;

use App\Modules\MediaAndGalleries\Contracts\StorageConnectionRepository;
use App\Modules\MediaAndGalleries\Exceptions\MediaAccessException;
use App\Modules\MediaAndGalleries\Models\AgencyStorageConnection;
use App\Modules\MediaAndGalleries\Models\StorageLinkedFolder;
use App\Modules\MediaAndGalleries\Models\StorageNotificationChannel;
use App\Modules\MediaAndGalleries\Models\StorageSyncCursor;
use App\Modules\MediaAndGalleries\Models\StorageSyncWorkIntent;
use DateTimeImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

final class EloquentStorageConnectionRepository implements StorageConnectionRepository
{
    public function findActiveForAgency(string $agencyId): ?AgencyStorageConnection
    {
        return AgencyStorageConnection::query()
            ->where('agency_id', $agencyId)
            ->where('status', 'active')
            ->first();
    }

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
    ): AgencyStorageConnection {
        return AgencyStorageConnection::query()->create([
            'agency_id' => $agencyId,
            'provider' => $provider,
            'external_account_id' => $externalAccountId,
            'external_account_email' => $externalAccountEmail,
            'encrypted_access_credential' => $accessCredential,
            'encrypted_refresh_credential' => $refreshCredential,
            'credential_expires_at' => $credentialExpiresAt,
            'granted_scopes' => $grantedScopes,
            'status' => 'active',
            'connected_by_user_id' => $connectedByUserId,
            'last_verified_at' => now(),
        ]);
    }

    public function linkFolder(
        string $agencyId,
        string $storageConnectionId,
        string $externalFolderId,
        string $folderName,
    ): StorageLinkedFolder {
        return DB::transaction(function () use ($agencyId, $storageConnectionId, $externalFolderId, $folderName): StorageLinkedFolder {
            $connection = AgencyStorageConnection::query()
                ->where('agency_id', $agencyId)
                ->where('id', $storageConnectionId)
                ->first();

            if ($connection === null) {
                throw new MediaAccessException('Storage connection does not belong to agency.');
            }

            return StorageLinkedFolder::query()->updateOrCreate(
                [
                    'agency_id' => $agencyId,
                    'storage_connection_id' => $storageConnectionId,
                    'external_folder_id' => $externalFolderId,
                ],
                [
                    'folder_name' => $folderName,
                    'sync_status' => 'active',
                    'last_error_code' => null,
                ],
            );
        });
    }

    public function saveSyncCursor(
        string $agencyId,
        string $storageConnectionId,
        string $cursorScope,
        string $cursorValue,
        ?string $linkedFolderId = null,
    ): StorageSyncCursor {
        return DB::transaction(function () use ($agencyId, $storageConnectionId, $cursorScope, $cursorValue, $linkedFolderId): StorageSyncCursor {
            $query = StorageSyncCursor::query()
                ->where('agency_id', $agencyId)
                ->where('storage_connection_id', $storageConnectionId)
                ->where('cursor_scope', $cursorScope);

            if ($linkedFolderId === null) {
                $query->whereNull('linked_folder_id');
            } else {
                $query->where('linked_folder_id', $linkedFolderId);
            }

            $existing = $query->first();
            if ($existing !== null) {
                $existing->forceFill([
                    'cursor_value' => $cursorValue,
                    'cursor_updated_at' => now(),
                ])->save();

                return $existing;
            }

            return StorageSyncCursor::query()->create([
                'agency_id' => $agencyId,
                'storage_connection_id' => $storageConnectionId,
                'linked_folder_id' => $linkedFolderId,
                'cursor_scope' => $cursorScope,
                'cursor_value' => $cursorValue,
                'cursor_updated_at' => now(),
            ]);
        });
    }

    public function registerNotificationChannel(
        string $agencyId,
        string $storageConnectionId,
        string $externalChannelId,
        ?string $externalResourceId,
        string $channelSecretHash,
        DateTimeImmutable $expiresAt,
        ?string $linkedFolderId = null,
    ): StorageNotificationChannel {
        return StorageNotificationChannel::query()->create([
            'agency_id' => $agencyId,
            'storage_connection_id' => $storageConnectionId,
            'linked_folder_id' => $linkedFolderId,
            'external_channel_id' => $externalChannelId,
            'external_resource_id' => $externalResourceId,
            'channel_secret_hash' => $channelSecretHash,
            'expires_at' => $expiresAt,
            'status' => 'active',
        ]);
    }

    public function findChannelByExternalId(string $externalChannelId): ?StorageNotificationChannel
    {
        return StorageNotificationChannel::query()
            ->where('external_channel_id', $externalChannelId)
            ->first();
    }

    public function enqueueWorkIntent(
        string $agencyId,
        string $storageConnectionId,
        string $intentType,
        string $dedupeKey,
        ?string $linkedFolderId = null,
        ?DateTimeImmutable $availableAt = null,
    ): StorageSyncWorkIntent {
        $existing = StorageSyncWorkIntent::query()
            ->where('agency_id', $agencyId)
            ->where('storage_connection_id', $storageConnectionId)
            ->where('dedupe_key', $dedupeKey)
            ->whereIn('status', ['pending', 'claimed'])
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        try {
            return StorageSyncWorkIntent::query()->create([
                'agency_id' => $agencyId,
                'storage_connection_id' => $storageConnectionId,
                'linked_folder_id' => $linkedFolderId,
                'intent_type' => $intentType,
                'dedupe_key' => $dedupeKey,
                'status' => 'pending',
                'attempts' => 0,
                'available_at' => $availableAt ?? now(),
            ]);
        } catch (QueryException) {
            return StorageSyncWorkIntent::query()
                ->where('agency_id', $agencyId)
                ->where('storage_connection_id', $storageConnectionId)
                ->where('dedupe_key', $dedupeKey)
                ->whereIn('status', ['pending', 'claimed'])
                ->firstOrFail();
        }
    }

    public function claimNextWorkIntent(string $workerIdentifier): ?StorageSyncWorkIntent
    {
        return DB::transaction(function () use ($workerIdentifier): ?StorageSyncWorkIntent {
            $now = now();
            $query = StorageSyncWorkIntent::query()
                ->where('status', 'pending')
                ->where(function ($sub) use ($now): void {
                    $sub->whereNull('available_at')->orWhere('available_at', '<=', $now);
                })
                ->orderBy('available_at')
                ->orderBy('created_at');

            if (DB::getDriverName() === 'pgsql') {
                $query->lock('for update skip locked');
            }

            $intent = $query->first();
            if ($intent === null) {
                return null;
            }

            $updated = StorageSyncWorkIntent::query()
                ->where('id', $intent->id)
                ->where('status', 'pending')
                ->update([
                    'status' => 'claimed',
                    'claimed_at' => $now,
                    'claimed_by' => $workerIdentifier,
                    'attempts' => ((int) $intent->attempts) + 1,
                    'updated_at' => $now,
                ]);

            if ($updated !== 1) {
                return null;
            }

            return $intent->fresh();
        });
    }

    public function completeWorkIntent(string $agencyId, string $workIntentId): void
    {
        StorageSyncWorkIntent::query()
            ->where('agency_id', $agencyId)
            ->where('id', $workIntentId)
            ->whereIn('status', ['pending', 'claimed'])
            ->update([
                'status' => 'completed',
                'completed_at' => now(),
                'updated_at' => now(),
            ]);
    }
}
