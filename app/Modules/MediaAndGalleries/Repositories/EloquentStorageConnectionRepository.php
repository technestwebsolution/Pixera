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
use App\Modules\MediaAndGalleries\Support\MediaDatabase as DB;
use DateTimeImmutable;
use Illuminate\Database\QueryException;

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
        ?int $connectionGeneration = null,
    ): StorageSyncCursor {
        return DB::transaction(function () use ($agencyId, $storageConnectionId, $cursorScope, $cursorValue, $linkedFolderId, $connectionGeneration): StorageSyncCursor {
            $resolvedGen = $connectionGeneration ?? (int) (AgencyStorageConnection::query()
                ->where('agency_id', $agencyId)
                ->where('id', $storageConnectionId)
                ->value('lifecycle_generation') ?? 1);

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
                    'connection_generation' => max(1, $resolvedGen),
                    'pending_next_page_token' => null,
                    'cursor_updated_at' => now(),
                ])->save();

                return $existing;
            }

            return StorageSyncCursor::query()->create([
                'agency_id' => $agencyId,
                'storage_connection_id' => $storageConnectionId,
                'linked_folder_id' => $linkedFolderId,
                'cursor_scope' => $cursorScope,
                'connection_generation' => max(1, $resolvedGen),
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
        $generation = (int) (AgencyStorageConnection::query()
            ->where('agency_id', $agencyId)
            ->where('id', $storageConnectionId)
            ->value('lifecycle_generation') ?? 1);

        return StorageNotificationChannel::query()->create([
            'agency_id' => $agencyId,
            'storage_connection_id' => $storageConnectionId,
            'linked_folder_id' => $linkedFolderId,
            'external_channel_id' => $externalChannelId,
            'external_resource_id' => $externalResourceId,
            'channel_secret_hash' => $channelSecretHash,
            'connection_generation' => max(1, $generation),
            'expires_at' => $expiresAt,
            'status' => 'active',
            'registration_status' => 'active',
            'renewal_status' => 'idle',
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
            return DB::transaction(static fn (): StorageSyncWorkIntent => StorageSyncWorkIntent::query()->create([
                'agency_id' => $agencyId,
                'storage_connection_id' => $storageConnectionId,
                'linked_folder_id' => $linkedFolderId,
                'intent_type' => $intentType,
                'dedupe_key' => $dedupeKey,
                'status' => 'pending',
                'attempts' => 0,
                'available_at' => $availableAt ?? now(),
            ]));
        } catch (QueryException) {
            return StorageSyncWorkIntent::query()
                ->where('agency_id', $agencyId)
                ->where('storage_connection_id', $storageConnectionId)
                ->where('dedupe_key', $dedupeKey)
                ->whereIn('status', ['pending', 'claimed'])
                ->firstOrFail();
        }
    }

    /**
     * Enqueue a Phase E/F durable work intent with target and generation fencing metadata.
     *
     * @param  array<string, mixed>|null  $payload
     */
    public function enqueueDetailedWorkIntent(
        string $agencyId,
        string $storageConnectionId,
        string $intentType,
        string $dedupeKey,
        ?string $linkedFolderId = null,
        ?string $targetId = null,
        ?int $assetVersion = null,
        ?string $variant = null,
        ?int $connectionGeneration = null,
        ?int $galleryLifecycleGeneration = null,
        ?array $payload = null,
        ?DateTimeImmutable $availableAt = null,
    ): StorageSyncWorkIntent {
        $existing = StorageSyncWorkIntent::query()
            ->where('agency_id', $agencyId)
            ->where('storage_connection_id', $storageConnectionId)
            ->where('dedupe_key', $dedupeKey)
            ->whereIn('status', ['pending', 'claimed'])
            ->first();

        if ($existing !== null) {
            if ($existing->status === 'claimed') {
                $existing->forceFill(['recheck_requested_at' => now()])->save();
            }

            return $existing;
        }

        try {
            return DB::transaction(static fn (): StorageSyncWorkIntent => StorageSyncWorkIntent::query()->create([
                'agency_id' => $agencyId,
                'storage_connection_id' => $storageConnectionId,
                'linked_folder_id' => $linkedFolderId,
                'target_id' => $targetId,
                'asset_version' => $assetVersion,
                'variant' => $variant,
                'connection_generation' => $connectionGeneration,
                'gallery_lifecycle_generation' => $galleryLifecycleGeneration,
                'payload' => $payload,
                'intent_type' => $intentType,
                'dedupe_key' => $dedupeKey,
                'status' => 'pending',
                'attempts' => 0,
                'claim_generation' => 0,
                'available_at' => $availableAt ?? now(),
            ]));
        } catch (QueryException) {
            $race = StorageSyncWorkIntent::query()
                ->where('agency_id', $agencyId)
                ->where('storage_connection_id', $storageConnectionId)
                ->where('dedupe_key', $dedupeKey)
                ->whereIn('status', ['pending', 'claimed'])
                ->firstOrFail();

            if ($race->status === 'claimed') {
                $race->forceFill(['recheck_requested_at' => now()])->save();
            }

            return $race;
        }
    }

    public function claimNextWorkIntent(string $workerIdentifier, int $leaseTtlSeconds = 300): ?StorageSyncWorkIntent
    {
        return DB::transaction(function () use ($workerIdentifier, $leaseTtlSeconds): ?StorageSyncWorkIntent {
            $now = now();
            $leaseUntil = $now->copy()->addSeconds(max(30, $leaseTtlSeconds));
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

            $expectedGen = (int) $intent->claim_generation;
            $claimNonce = bin2hex(random_bytes(24));

            $updated = StorageSyncWorkIntent::query()
                ->where('id', $intent->id)
                ->where('status', 'pending')
                ->where('claim_generation', $expectedGen)
                ->update([
                    'status' => 'claimed',
                    'claimed_at' => $now,
                    'lease_expires_at' => $leaseUntil,
                    'claimed_by' => $workerIdentifier,
                    'claim_token' => $claimNonce,
                    'claim_generation' => $expectedGen + 1,
                    'attempts' => ((int) $intent->attempts) + 1,
                    'updated_at' => $now,
                ]);

            if ($updated !== 1) {
                return null;
            }

            return $intent->fresh();
        });
    }

    public function claimSpecificWorkIntent(string $workIntentId, string $workerIdentifier, int $leaseTtlSeconds = 300): ?StorageSyncWorkIntent
    {
        $now = now();
        $leaseUntil = $now->copy()->addSeconds(max(30, $leaseTtlSeconds));

        $updated = DB::transaction(static function () use ($workIntentId, $workerIdentifier, $now, $leaseUntil): bool {
            $intent = StorageSyncWorkIntent::query()
                ->where('id', $workIntentId)
                ->where('status', 'pending')
                ->where(function ($sub) use ($now): void {
                    $sub->whereNull('available_at')->orWhere('available_at', '<=', $now);
                })
                ->first();

            if ($intent === null) {
                return false;
            }

            $expectedGen = (int) $intent->claim_generation;
            $claimNonce = bin2hex(random_bytes(24));

            $count = StorageSyncWorkIntent::query()
                ->where('id', $intent->id)
                ->where('status', 'pending')
                ->where('claim_generation', $expectedGen)
                ->update([
                    'status' => 'claimed',
                    'claimed_at' => $now,
                    'lease_expires_at' => $leaseUntil,
                    'claimed_by' => $workerIdentifier,
                    'claim_token' => $claimNonce,
                    'claim_generation' => $expectedGen + 1,
                    'attempts' => ((int) $intent->attempts) + 1,
                    'updated_at' => $now,
                ]);

            return $count === 1;
        });

        return $updated ? StorageSyncWorkIntent::query()->find($workIntentId) : null;
    }

    public function hasValidClaimOwnership(string $agencyId, string $workIntentId, string $claimNonce, int $claimGeneration): bool
    {
        $now = now();

        return StorageSyncWorkIntent::query()
            ->where('agency_id', $agencyId)
            ->where('id', $workIntentId)
            ->where('status', 'claimed')
            ->where('claim_token', $claimNonce)
            ->where('claim_generation', $claimGeneration)
            ->where(function ($q) use ($now): void {
                $q->whereNull('lease_expires_at')->orWhere('lease_expires_at', '>', $now);
            })
            ->exists();
    }

    public function releaseWorkIntentWithBackoffFenced(
        string $agencyId,
        string $workIntentId,
        string $claimNonce,
        int $claimGeneration,
        int $delaySeconds,
        string $errorCode,
    ): bool {
        $now = now();

        return StorageSyncWorkIntent::query()
            ->where('agency_id', $agencyId)
            ->where('id', $workIntentId)
            ->where('status', 'claimed')
            ->where('claim_token', $claimNonce)
            ->where('claim_generation', $claimGeneration)
            ->update([
                'status' => 'pending',
                'claimed_at' => null,
                'lease_expires_at' => null,
                'claimed_by' => null,
                'claim_token' => null,
                'available_at' => $now->copy()->addSeconds(max(1, $delaySeconds)),
                'last_error_code' => substr($errorCode, 0, 64),
                'updated_at' => $now,
            ]) === 1;
    }

    public function releaseWorkIntentWithBackoff(string $agencyId, string $workIntentId, int $delaySeconds, string $errorCode): void
    {
        $now = now();
        StorageSyncWorkIntent::query()
            ->where('agency_id', $agencyId)
            ->where('id', $workIntentId)
            ->where('status', 'claimed')
            ->update([
                'status' => 'pending',
                'claimed_at' => null,
                'lease_expires_at' => null,
                'claimed_by' => null,
                'claim_token' => null,
                'available_at' => $now->copy()->addSeconds(max(1, $delaySeconds)),
                'last_error_code' => substr($errorCode, 0, 64),
                'updated_at' => $now,
            ]);
    }

    public function failWorkIntentFenced(
        string $agencyId,
        string $workIntentId,
        string $claimNonce,
        int $claimGeneration,
        string $errorCode,
    ): bool {
        $now = now();

        return StorageSyncWorkIntent::query()
            ->where('agency_id', $agencyId)
            ->where('id', $workIntentId)
            ->where('status', 'claimed')
            ->where('claim_token', $claimNonce)
            ->where('claim_generation', $claimGeneration)
            ->update([
                'status' => 'failed',
                'lease_expires_at' => null,
                'claim_token' => null,
                'last_error_code' => substr($errorCode, 0, 64),
                'updated_at' => $now,
            ]) === 1;
    }

    public function failWorkIntent(string $agencyId, string $workIntentId, string $errorCode): void
    {
        $now = now();
        StorageSyncWorkIntent::query()
            ->where('agency_id', $agencyId)
            ->where('id', $workIntentId)
            ->whereIn('status', ['pending', 'claimed'])
            ->update([
                'status' => 'failed',
                'lease_expires_at' => null,
                'claim_token' => null,
                'last_error_code' => substr($errorCode, 0, 64),
                'updated_at' => $now,
            ]);
    }

    public function completeWorkIntentFenced(
        string $agencyId,
        string $workIntentId,
        string $claimNonce,
        int $claimGeneration,
    ): bool {
        $now = now();

        return StorageSyncWorkIntent::query()
            ->where('agency_id', $agencyId)
            ->where('id', $workIntentId)
            ->where('status', 'claimed')
            ->where('claim_token', $claimNonce)
            ->where('claim_generation', $claimGeneration)
            ->where(function ($q) use ($now): void {
                $q->whereNull('lease_expires_at')->orWhere('lease_expires_at', '>', $now);
            })
            ->update([
                'status' => 'completed',
                'claim_token' => null,
                'completed_at' => $now,
                'updated_at' => $now,
            ]) === 1;
    }

    /**
     * Atomically verify ownership and complete the current intent while creating a distinct pending successor.
     *
     * @param  array<string, mixed>|null  $successorPayload
     */
    public function completeAndScheduleContinuationFenced(
        string $agencyId,
        StorageSyncWorkIntent $currentIntent,
        string $claimNonce,
        int $claimGeneration,
        ?array $successorPayload = null,
    ): ?StorageSyncWorkIntent {
        return DB::transaction(function () use ($agencyId, $currentIntent, $claimNonce, $claimGeneration, $successorPayload): ?StorageSyncWorkIntent {
            $now = now();
            $completed = StorageSyncWorkIntent::query()
                ->where('agency_id', $agencyId)
                ->where('id', $currentIntent->id)
                ->where('status', 'claimed')
                ->where('claim_token', $claimNonce)
                ->where('claim_generation', $claimGeneration)
                ->where(function ($q) use ($now): void {
                    $q->whereNull('lease_expires_at')->orWhere('lease_expires_at', '>', $now);
                })
                ->update([
                    'status' => 'completed',
                    'claim_token' => null,
                    'completed_at' => $now,
                    'updated_at' => $now,
                ]);

            if ($completed !== 1) {
                return null;
            }

            return $this->enqueueDetailedWorkIntent(
                agencyId: $agencyId,
                storageConnectionId: (string) $currentIntent->storage_connection_id,
                intentType: (string) $currentIntent->intent_type,
                dedupeKey: (string) $currentIntent->dedupe_key,
                linkedFolderId: $currentIntent->linked_folder_id,
                targetId: $currentIntent->target_id,
                assetVersion: $currentIntent->asset_version,
                variant: $currentIntent->variant,
                connectionGeneration: $currentIntent->connection_generation,
                galleryLifecycleGeneration: $currentIntent->gallery_lifecycle_generation,
                payload: array_merge($successorPayload ?? [], [
                    'parent_intent_id' => (string) $currentIntent->id,
                ]),
                availableAt: $now->toDateTimeImmutable(),
            );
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
                'claim_token' => null,
                'completed_at' => now(),
                'updated_at' => now(),
            ]);
    }
}
