<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Services\GoogleDrive;

use App\Modules\MediaAndGalleries\Contracts\MediaStorageProvider;
use App\Modules\MediaAndGalleries\Exceptions\MediaStorageAuthorizationException;
use App\Modules\MediaAndGalleries\Jobs\SyncDriveChangesJob;
use App\Modules\MediaAndGalleries\Models\AgencyStorageConnection;
use App\Modules\MediaAndGalleries\Models\StorageNotificationChannel;
use App\Modules\MediaAndGalleries\Models\StorageSyncCursor;
use App\Modules\MediaAndGalleries\Repositories\EloquentStorageConnectionRepository;
use App\Modules\MediaAndGalleries\Services\Providers\GoogleDriveAdapter;
use App\Modules\MediaAndGalleries\Support\MediaDatabase as DB;
use App\Modules\MediaAndGalleries\Support\QueueRouting;
use Illuminate\Support\Str;
use Throwable;

final class GoogleDriveChannelService
{
    public function __construct(
        private readonly MediaStorageProvider $storageProvider,
        private readonly EloquentStorageConnectionRepository $connections,
        private readonly GoogleHostPolicy $hostPolicy,
    ) {}

    public function registerWatchChannel(
        string $agencyId,
        string $connectionId,
        ?string $webhookUrl = null,
    ): StorageNotificationChannel {
        if (config('media.google_drive.enabled') !== true || config('media.google_drive.push_notifications_enabled') !== true) {
            throw new MediaStorageAuthorizationException('Google Drive push notification channels are disabled.', 'push_channels_disabled', false);
        }

        if (! $this->storageProvider instanceof GoogleDriveAdapter) {
            throw new MediaStorageAuthorizationException('Google Drive adapter is required to register notification channels.', 'provider_unsupported', false);
        }

        $connection = AgencyStorageConnection::query()
            ->where('agency_id', $agencyId)
            ->where('id', $connectionId)
            ->where('status', 'active')
            ->first();

        if ($connection === null) {
            throw new MediaStorageAuthorizationException('Storage connection must be active before registering a watch channel.', 'connection_inactive', true);
        }

        $resolvedUrl = $webhookUrl ?? (string) config('media.google_drive.webhook_url', '');
        $validatedUrl = $this->hostPolicy->assertApprovedWebhookUrl($resolvedUrl);

        $cursor = StorageSyncCursor::query()
            ->where('agency_id', $agencyId)
            ->where('storage_connection_id', $connectionId)
            ->where('cursor_scope', 'drive_changes')
            ->whereNull('linked_folder_id')
            ->first();

        $startCursor = $cursor?->cursor_value;
        if (! is_string($startCursor) || trim($startCursor) === '') {
            $startCursor = $this->storageProvider->getInitialSyncCursor($agencyId, $connectionId);
            $this->connections->saveSyncCursor($agencyId, $connectionId, 'drive_changes', $startCursor, null, (int) $connection->lifecycle_generation);
        }

        $externalChannelId = 'pixera-drv-'.Str::uuid();
        $channelEntropy = bin2hex(random_bytes(32));
        $secretHash = hash('sha256', $channelEntropy);
        $ttlSeconds = max(60, min(604800, (int) config('media.sync.channel_max_ttl_seconds', 604800)));

        // Persist the pending channel record BEFORE the watch call so an early initial sync
        // notification arriving before watchChanges returns is still cleanly authenticated.
        $channel = StorageNotificationChannel::query()->create([
            'agency_id' => $agencyId,
            'storage_connection_id' => $connection->id,
            'linked_folder_id' => null,
            'external_channel_id' => $externalChannelId,
            'external_resource_id' => null,
            'channel_secret_hash' => $secretHash,
            'connection_generation' => (int) $connection->lifecycle_generation,
            'expires_at' => now()->addSeconds($ttlSeconds),
            'status' => 'active',
            'registration_status' => 'pending',
            'renewal_status' => 'idle',
        ]);

        try {
            $watch = $this->storageProvider->watchChanges(
                agencyId: $agencyId,
                connectionId: (string) $connection->id,
                pageToken: $startCursor,
                channelId: $externalChannelId,
                webhookUrl: $validatedUrl,
                channelSecret: $channelEntropy,
                ttlSeconds: $ttlSeconds,
            );

            $channel->forceFill([
                'external_resource_id' => $watch['resourceId'],
                'expires_at' => $watch['expiresAt'],
                'registration_status' => 'active',
                'last_error_code' => null,
            ])->save();

            return $channel->fresh();
        } catch (Throwable $e) {
            $channel->forceFill([
                'status' => 'failed',
                'registration_status' => 'failed',
                'last_error_code' => 'watch_registration_failed',
            ])->save();

            throw $e;
        }
    }

    public function renewChannel(StorageNotificationChannel $existing, ?string $webhookUrl = null): StorageNotificationChannel
    {
        if (config('media.google_drive.enabled') !== true || config('media.google_drive.push_notifications_enabled') !== true) {
            throw new MediaStorageAuthorizationException('Google Drive push notification channels are disabled.', 'push_channels_disabled', false);
        }

        $existing->forceFill(['renewal_status' => 'renewing'])->save();

        try {
            $replacement = $this->registerWatchChannel(
                agencyId: (string) $existing->agency_id,
                connectionId: (string) $existing->storage_connection_id,
                webhookUrl: $webhookUrl,
            );

            $replacement->forceFill([
                'renewed_from_channel_id' => $existing->id,
                'renewal_status' => 'renewed',
            ])->save();

            // Stop previous channel ONLY after overlapping replacement channel is active.
            if ($this->storageProvider instanceof GoogleDriveAdapter && is_string($existing->external_resource_id) && $existing->external_resource_id !== '') {
                $this->storageProvider->stopNotificationChannel(
                    agencyId: (string) $existing->agency_id,
                    connectionId: (string) $existing->storage_connection_id,
                    channelId: (string) $existing->external_channel_id,
                    resourceId: $existing->external_resource_id,
                );
            }

            $existing->forceFill([
                'status' => 'stopped',
                'registration_status' => 'stopped',
                'renewal_status' => 'renewed',
                'stopped_at' => now(),
            ])->save();

            return $replacement->fresh();
        } catch (Throwable $e) {
            $existing->forceFill([
                'renewal_status' => 'failed',
                'last_error_code' => 'channel_renewal_failed',
            ])->save();

            throw $e;
        }
    }

    public function renewExpiringChannels(?string $webhookUrl = null): int
    {
        if (config('media.google_drive.enabled') !== true || config('media.google_drive.push_notifications_enabled') !== true) {
            return 0;
        }

        $windowSeconds = max(300, (int) config('media.sync.channel_renewal_window_seconds', 43200));
        $cutoff = now()->addSeconds($windowSeconds);

        $expiring = StorageNotificationChannel::query()
            ->where('status', 'active')
            ->where('registration_status', 'active')
            ->where('expires_at', '<=', $cutoff)
            ->orderBy('expires_at')
            ->get();

        $renewedCount = 0;
        foreach ($expiring as $channel) {
            $connection = AgencyStorageConnection::query()
                ->where('agency_id', $channel->agency_id)
                ->where('id', $channel->storage_connection_id)
                ->first();

            if ($connection === null || $connection->status !== 'active' || (int) $connection->lifecycle_generation !== (int) $channel->connection_generation) {
                $channel->forceFill([
                    'status' => 'expired',
                    'registration_status' => 'expired',
                    'stopped_at' => now(),
                ])->save();

                continue;
            }

            $this->renewChannel($channel, $webhookUrl);
            $renewedCount++;
        }

        return $renewedCount;
    }

    /**
     * Validate Google Drive webhook headers and enqueue durable change sync work.
     *
     * @param  array{channel_id: string, channel_secret: string, resource_id: string, resource_state: string, message_number: ?int}  $headers
     * @return array{accepted: bool, action: string, work_intent_id: ?string}
     */
    public function handleWebhookNotification(array $headers): array
    {
        if (config('media.google_drive.enabled') !== true || config('media.google_drive.webhook_enabled') !== true) {
            throw new MediaStorageAuthorizationException('Google Drive webhook receiver is disabled.', 'webhook_disabled', false);
        }

        $channelId = trim($headers['channel_id']);
        $providedSecret = $headers['channel_secret'];
        $resourceId = trim($headers['resource_id']);
        $resourceState = strtolower(trim($headers['resource_state']));
        $messageNumber = $headers['message_number'];

        if ($channelId === '' || $providedSecret === '' || $resourceId === '' || $resourceState === '') {
            throw new MediaStorageAuthorizationException('Missing required Google Drive notification headers.', 'invalid_webhook_headers', false);
        }

        $channel = StorageNotificationChannel::query()
            ->where('external_channel_id', $channelId)
            ->first();

        if ($channel === null) {
            throw new MediaStorageAuthorizationException('Unknown Google Drive notification channel.', 'unknown_channel', false);
        }

        if (! hash_equals((string) $channel->channel_secret_hash, hash('sha256', $providedSecret))) {
            throw new MediaStorageAuthorizationException('Invalid Google Drive channel credential.', 'invalid_channel_credential', false);
        }

        $allowStoppedOverlap = $channel->status === 'stopped'
            && $channel->stopped_at !== null
            && $channel->stopped_at->greaterThan(now()->subMinutes(5));

        if (! in_array($channel->status, ['active'], true) && ! $allowStoppedOverlap) {
            throw new MediaStorageAuthorizationException('Google Drive notification channel is inactive.', 'channel_inactive', false);
        }

        if ($channel->expires_at->lessThanOrEqualTo(now())) {
            $channel->forceFill([
                'status' => 'expired',
                'registration_status' => 'expired',
            ])->save();

            throw new MediaStorageAuthorizationException('Google Drive notification channel has expired.', 'channel_expired', false);
        }

        $connection = AgencyStorageConnection::query()
            ->where('agency_id', $channel->agency_id)
            ->where('id', $channel->storage_connection_id)
            ->where('status', 'active')
            ->where('lifecycle_generation', $channel->connection_generation)
            ->first();

        if ($connection === null) {
            throw new MediaStorageAuthorizationException('Storage connection for notification channel is inactive or superseded.', 'connection_superseded', false);
        }

        if ($channel->external_resource_id !== null && $channel->external_resource_id !== '' && ! hash_equals((string) $channel->external_resource_id, $resourceId)) {
            throw new MediaStorageAuthorizationException('Notification resource identifier does not match channel.', 'resource_mismatch', false);
        }

        $notificationMeta = DB::transaction(function () use ($channel, $resourceId, $resourceState, $messageNumber): array {
            $locked = StorageNotificationChannel::query()
                ->where('id', $channel->id)
                ->lockForUpdate()
                ->firstOrFail();

            $updates = [
                'last_notification_at' => now(),
                'last_resource_state' => $resourceState,
            ];

            if ($locked->external_resource_id === null || $locked->external_resource_id === '') {
                $updates['external_resource_id'] = $resourceId;
            }

            $duplicateOrOutOfOrder = false;
            if ($messageNumber !== null) {
                if ($locked->last_message_number !== null && $messageNumber <= (int) $locked->last_message_number) {
                    $duplicateOrOutOfOrder = true;
                } else {
                    $updates['last_message_number'] = $messageNumber;
                }
            }

            $locked->forceFill($updates)->save();

            return ['duplicate_or_out_of_order' => $duplicateOrOutOfOrder];
        });

        if ($resourceState === 'sync') {
            return [
                'accepted' => true,
                'action' => 'sync_handshake_acknowledged',
                'work_intent_id' => null,
            ];
        }

        if ($notificationMeta['duplicate_or_out_of_order']) {
            return [
                'accepted' => true,
                'action' => 'duplicate_or_out_of_order_acknowledged',
                'work_intent_id' => null,
            ];
        }

        $intent = $this->connections->enqueueDetailedWorkIntent(
            agencyId: (string) $connection->agency_id,
            storageConnectionId: (string) $connection->id,
            intentType: 'drive_sync_changes',
            dedupeKey: 'changes:pending',
            linkedFolderId: $channel->linked_folder_id,
            connectionGeneration: (int) $connection->lifecycle_generation,
            payload: [
                'trigger' => 'webhook',
                'channel_id' => $channel->id,
                'resource_state' => $resourceState,
            ],
        );

        SyncDriveChangesJob::dispatch(
            (string) $connection->agency_id,
            (string) $connection->id,
            (string) $intent->id,
        )->onConnection(QueueRouting::connectionFor('drive_sync'))
            ->onQueue(QueueRouting::queueName('drive_sync'));

        return [
            'accepted' => true,
            'action' => 'sync_enqueued',
            'work_intent_id' => (string) $intent->id,
        ];
    }
}
