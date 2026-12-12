<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Services\GoogleDrive;

use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantContext;
use App\Modules\MediaAndGalleries\Jobs\GenerateAssetThumbnailsJob;
use App\Modules\MediaAndGalleries\Jobs\ProcessFaceIndexIntentJob;
use App\Modules\MediaAndGalleries\Jobs\ProcessFaceRemovalIntentJob;
use App\Modules\MediaAndGalleries\Jobs\SyncDriveChangesJob;
use App\Modules\MediaAndGalleries\Jobs\SyncLinkedFolderInventoryJob;
use App\Modules\MediaAndGalleries\Models\AgencyStorageConnection;
use App\Modules\MediaAndGalleries\Models\StorageLinkedFolder;
use App\Modules\MediaAndGalleries\Models\StorageSyncCursor;
use App\Modules\MediaAndGalleries\Models\StorageSyncWorkIntent;
use App\Modules\MediaAndGalleries\Repositories\EloquentStorageConnectionRepository;
use App\Modules\MediaAndGalleries\Services\MediaTenantOperations;
use App\Modules\MediaAndGalleries\Support\MediaDatabase;
use App\Modules\MediaAndGalleries\Support\QueueRouting;

final class StorageSyncReconciliationService
{
    public function __construct(
        private readonly EloquentStorageConnectionRepository $connections,
        private readonly GoogleDriveChannelService $channels,
    ) {}

    /**
     * Run periodic Drive reconciliation, stale claim recovery, channel renewal,
     * and per-agency fair queue dispatch.
     *
     * @return array{stale_released: int, stale_failed: int, channels_renewed: int, changes_enqueued: int, inventories_enqueued: int, dispatched: int}
     */
    public function reconcile(bool $dispatchJobs = true): array
    {
        if (MediaDatabase::tenantEnabled() && ! app(TenantContext::class)->hasSelection()) {
            return app(MediaTenantOperations::class)->sum(fn () => $this->reconcile($dispatchJobs)) + ['stale_released' => 0, 'stale_failed' => 0, 'channels_renewed' => 0, 'changes_enqueued' => 0, 'inventories_enqueued' => 0, 'dispatched' => 0];
        }
        $faceEnabled = config('face_recognition.enabled') === true;
        $driveEnabled = config('media.google_drive.enabled') === true && config('media.google_drive.sync_enabled') === true;

        if (! $driveEnabled && ! $faceEnabled) {
            return [
                'stale_released' => 0,
                'stale_failed' => 0,
                'channels_renewed' => 0,
                'changes_enqueued' => 0,
                'inventories_enqueued' => 0,
                'dispatched' => 0,
            ];
        }

        [$staleReleased, $staleFailed] = $this->recoverStaleClaims();
        $channelsRenewed = $driveEnabled ? $this->channels->renewExpiringChannels() : 0;
        $inventoriesEnqueued = $driveEnabled ? $this->enqueueInterruptedInventories() : 0;
        $changesEnqueued = $driveEnabled ? $this->enqueueDueIncrementalReconciliations() : 0;
        $dispatched = $dispatchJobs ? $this->dispatchDueWorkFairly($driveEnabled, $faceEnabled) : 0;

        return [
            'stale_released' => $staleReleased,
            'stale_failed' => $staleFailed,
            'channels_renewed' => $channelsRenewed,
            'changes_enqueued' => $changesEnqueued,
            'inventories_enqueued' => $inventoriesEnqueued,
            'dispatched' => $dispatched,
        ];
    }

    /**
     * @return array{0: int, 1: int}
     */
    public function recoverStaleClaims(): array
    {
        $now = now();
        $ttl = max(30, (int) config('media.sync.stale_claim_ttl_seconds', 300));
        $maxAttempts = max(1, (int) config('media.sync.max_intent_attempts', 5));
        $fallbackCutoff = $now->copy()->subSeconds($ttl);

        $stale = StorageSyncWorkIntent::query()
            ->where('status', 'claimed')
            ->where(function ($q) use ($now, $fallbackCutoff): void {
                $q->where('lease_expires_at', '<=', $now)
                    ->orWhere(function ($inner) use ($fallbackCutoff): void {
                        $inner->whereNull('lease_expires_at')->where('claimed_at', '<=', $fallbackCutoff);
                    });
            })
            ->get();

        $released = 0;
        $failed = 0;

        foreach ($stale as $intent) {
            $claimNonce = (string) ($intent->claim_token ?? '');
            $claimGen = (int) $intent->claim_generation;

            if ((int) $intent->attempts >= $maxAttempts) {
                if ($claimNonce !== '') {
                    if ($this->connections->failWorkIntentFenced((string) $intent->agency_id, (string) $intent->id, $claimNonce, $claimGen, 'max_attempts_exceeded')) {
                        $failed++;
                    }
                } else {
                    $this->connections->failWorkIntent((string) $intent->agency_id, (string) $intent->id, 'max_attempts_exceeded');
                    $failed++;
                }

                continue;
            }

            $backoffSeconds = $this->exponentialBackoffWithJitter((int) $intent->attempts);
            if ($claimNonce !== '') {
                if ($this->connections->releaseWorkIntentWithBackoffFenced((string) $intent->agency_id, (string) $intent->id, $claimNonce, $claimGen, $backoffSeconds, 'stale_claim_recovered')) {
                    $released++;
                }
            } else {
                $this->connections->releaseWorkIntentWithBackoff((string) $intent->agency_id, (string) $intent->id, $backoffSeconds, 'stale_claim_recovered');
                $released++;
            }
        }

        return [$released, $failed];
    }

    private function enqueueInterruptedInventories(): int
    {
        $ttl = max(30, (int) config('media.sync.stale_claim_ttl_seconds', 300));
        $cutoff = now()->subSeconds($ttl);

        $stuckFolders = StorageLinkedFolder::query()
            ->where('sync_status', 'active')
            ->whereIn('sync_phase', ['inventory_pending', 'inventory_running'])
            ->where(function ($q) use ($cutoff): void {
                $q->whereNull('sync_started_at')->orWhere('sync_started_at', '<=', $cutoff);
            })
            ->get();

        $enqueued = 0;
        foreach ($stuckFolders as $folder) {
            $connection = AgencyStorageConnection::query()
                ->where('agency_id', $folder->agency_id)
                ->where('id', $folder->storage_connection_id)
                ->where('status', 'active')
                ->first();

            if ($connection === null) {
                $folder->forceFill([
                    'sync_phase' => 'reauth_required',
                    'last_error_code' => 'connection_inactive',
                ])->save();

                continue;
            }

            $this->connections->enqueueDetailedWorkIntent(
                agencyId: (string) $folder->agency_id,
                storageConnectionId: (string) $connection->id,
                intentType: 'drive_initial_inventory',
                dedupeKey: 'inventory:'.$folder->id.':g'.$connection->lifecycle_generation,
                linkedFolderId: (string) $folder->id,
                connectionGeneration: (int) $connection->lifecycle_generation,
            );
            $enqueued++;
        }

        return $enqueued;
    }

    private function enqueueDueIncrementalReconciliations(): int
    {
        $intervalMinutes = max(1, (int) config('media.sync.reconciliation_interval_minutes', 15));
        $jitterMax = max(0, (int) config('media.sync.reconciliation_jitter_seconds', 90));
        $cutoff = now()->subMinutes($intervalMinutes);

        $activeConnections = AgencyStorageConnection::query()
            ->where('status', 'active')
            ->where('provider', 'google_drive')
            ->get();

        $enqueued = 0;
        foreach ($activeConnections as $connection) {
            $hasFolder = StorageLinkedFolder::query()
                ->where('agency_id', $connection->agency_id)
                ->where('storage_connection_id', $connection->id)
                ->where('sync_status', 'active')
                ->exists();

            if (! $hasFolder) {
                continue;
            }

            $cursor = StorageSyncCursor::query()
                ->where('agency_id', $connection->agency_id)
                ->where('storage_connection_id', $connection->id)
                ->where('cursor_scope', 'drive_changes')
                ->whereNull('linked_folder_id')
                ->first();

            $isDue = $cursor === null
                || $cursor->pending_next_page_token !== null
                || $cursor->last_reconciled_at === null
                || $cursor->last_reconciled_at->lessThanOrEqualTo($cutoff);

            if (! $isDue) {
                continue;
            }

            $jitterSeconds = $cursor?->pending_next_page_token !== null || $jitterMax === 0
                ? 0
                : random_int(0, $jitterMax);

            $this->connections->enqueueDetailedWorkIntent(
                agencyId: (string) $connection->agency_id,
                storageConnectionId: (string) $connection->id,
                intentType: 'drive_sync_changes',
                dedupeKey: 'changes:pending',
                connectionGeneration: (int) $connection->lifecycle_generation,
                payload: ['trigger' => 'scheduled_reconciliation'],
                availableAt: now()->addSeconds($jitterSeconds)->toDateTimeImmutable(),
            );
            $enqueued++;
        }

        return $enqueued;
    }

    private function dispatchDueWorkFairly(bool $driveEnabled = true, bool $faceEnabled = false): int
    {
        $perAgencyCap = max(1, (int) config('media.sync.per_agency_dispatch_cap', 5));
        $now = now();
        $allowedTypes = [];
        if ($driveEnabled) {
            $allowedTypes = array_merge($allowedTypes, ['drive_sync_changes', 'drive_initial_inventory', 'drive_full_recovery', 'generate_thumbnail']);
        }
        if ($faceEnabled) {
            $allowedTypes = array_merge($allowedTypes, ['face_index_prepare', 'face_index_remove']);
        }
        if ($allowedTypes === []) {
            return 0;
        }

        $dueIntents = StorageSyncWorkIntent::query()
            ->where('status', 'pending')
            ->whereIn('intent_type', $allowedTypes)
            ->where(function ($query): void {
                $query->where('intent_type', '!=', 'face_index_prepare')
                    ->orWhereNull('payload->requires_index_request')
                    ->orWhere('payload->requires_index_request', false);
            })
            ->where(function ($q) use ($now): void {
                $q->whereNull('available_at')->orWhere('available_at', '<=', $now);
            })
            ->orderBy('available_at')
            ->orderBy('created_at')
            ->get()
            ->groupBy('agency_id');

        if ($dueIntents->isEmpty()) {
            return 0;
        }

        $dispatched = 0;
        for ($round = 0; $round < $perAgencyCap; $round++) {
            $anyDispatchedInRound = false;
            foreach ($dueIntents as $agencyIntents) {
                $intent = $agencyIntents->get($round);
                if (! $intent instanceof StorageSyncWorkIntent) {
                    continue;
                }
                if ($this->dispatchIntentJob($intent)) {
                    $dispatched++;
                    $anyDispatchedInRound = true;
                }
            }
            if (! $anyDispatchedInRound) {
                break;
            }
        }

        return $dispatched;
    }

    private function dispatchIntentJob(StorageSyncWorkIntent $intent): bool
    {
        $driveConnection = QueueRouting::connectionFor('drive_sync');
        $driveQueue = QueueRouting::queueName('drive_sync');
        $mediaConnection = QueueRouting::connectionFor('media_processing');
        $mediaQueue = QueueRouting::queueName('media_processing');
        $faceConnection = QueueRouting::connectionFor('face_index');
        $faceQueue = QueueRouting::queueName('face_index');

        if ($intent->intent_type === 'drive_sync_changes') {
            SyncDriveChangesJob::dispatch(
                (string) $intent->agency_id,
                (string) $intent->storage_connection_id,
                (string) $intent->id,
            )->onConnection($driveConnection)->onQueue($driveQueue);

            return true;
        }

        if ($intent->intent_type === 'face_index_prepare') {
            ProcessFaceIndexIntentJob::dispatch(
                (string) $intent->agency_id,
                (string) $intent->id,
            )->onConnection($faceConnection)->onQueue($faceQueue);

            return true;
        }

        if ($intent->intent_type === 'face_index_remove') {
            ProcessFaceRemovalIntentJob::dispatch(
                (string) $intent->agency_id,
                (string) $intent->id,
            )->onConnection($faceConnection)->onQueue($faceQueue);

            return true;
        }

        if ($intent->intent_type === 'drive_initial_inventory' || $intent->intent_type === 'drive_full_recovery') {
            if ($intent->linked_folder_id === null) {
                return false;
            }
            SyncLinkedFolderInventoryJob::dispatch(
                (string) $intent->agency_id,
                (string) $intent->storage_connection_id,
                (string) $intent->linked_folder_id,
                (string) $intent->id,
                $intent->intent_type === 'drive_full_recovery',
            )->onConnection($driveConnection)->onQueue($driveQueue);

            return true;
        }

        if ($intent->intent_type === 'generate_thumbnail' && is_array($intent->payload)) {
            $galleryId = (string) ($intent->payload['gallery_id'] ?? '');
            $assetId = (string) ($intent->payload['asset_id'] ?? '');
            $version = (int) ($intent->asset_version ?? 0);
            $variant = (string) ($intent->variant ?? 'thumb_sm');
            if ($galleryId !== '' && $assetId !== '' && $version > 0) {
                GenerateAssetThumbnailsJob::dispatch(
                    (string) $intent->agency_id,
                    $galleryId,
                    $assetId,
                    $version,
                    $variant,
                    (string) $intent->id,
                )->onConnection($mediaConnection)->onQueue($mediaQueue);

                return true;
            }
        }

        return false;
    }

    private function exponentialBackoffWithJitter(int $attempts): int
    {
        $base = 15 * (2 ** max(0, min(5, $attempts - 1)));
        $jitter = random_int(1, 15);

        return $base + $jitter;
    }
}
