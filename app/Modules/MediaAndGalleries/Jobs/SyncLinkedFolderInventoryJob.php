<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Jobs;

use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantContext;
use App\Modules\MediaAndGalleries\Exceptions\MediaStorageAuthorizationException;
use App\Modules\MediaAndGalleries\Exceptions\MediaStorageProviderException;
use App\Modules\MediaAndGalleries\Jobs\Middleware\UseMediaTenant;
use App\Modules\MediaAndGalleries\Repositories\EloquentStorageConnectionRepository;
use App\Modules\MediaAndGalleries\Services\GoogleDrive\GoogleDriveSyncService;
use App\Modules\MediaAndGalleries\Support\MediaDatabase;
use App\Modules\MediaAndGalleries\Support\MediaDatabase as DB;
use App\Modules\MediaAndGalleries\Support\QueueRouting;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

final class SyncLinkedFolderInventoryJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tenantGeneration = 1;

    /** @return list<object> */
    public function middleware(): array
    {
        return [new UseMediaTenant($this->agencyId, $this->tenantGeneration)];
    }

    public int $tries = 5;

    public int $timeout = 90;

    public function __construct(
        public readonly string $agencyId,
        public readonly string $connectionId,
        public readonly string $linkedFolderId,
        public readonly ?string $workIntentId = null,
        public readonly bool $forceFullRecovery = false,
    ) {
        if (MediaDatabase::tenantEnabled()) {
            $context = app(TenantContext::class);
            abort_unless($context->agency() === $this->agencyId, 409);
            $this->tenantGeneration = $context->generation();
        }
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [15, 40, 100, 240];
    }

    public function handle(
        GoogleDriveSyncService $syncService,
        EloquentStorageConnectionRepository $connections,
    ): void {
        if (config('media.google_drive.enabled') !== true || config('media.google_drive.sync_enabled') !== true) {
            return;
        }

        if ($this->workIntentId === null) {
            $syncService->runInitialFolderInventory($this->agencyId, $this->linkedFolderId, $this->forceFullRecovery);

            return;
        }

        $workerId = 'job:sync-inventory:'.gethostname().':'.getmypid();
        $claimed = $connections->claimSpecificWorkIntent(
            $this->workIntentId,
            $workerId,
            max(30, (int) config('media.sync.stale_claim_ttl_seconds', 300)),
        );
        if ($claimed === null) {
            return;
        }

        $claimNonce = (string) $claimed->claim_token;
        $claimGen = (int) $claimed->claim_generation;

        if ($claimed->agency_id !== $this->agencyId
            || $claimed->storage_connection_id !== $this->connectionId
            || $claimed->linked_folder_id !== $this->linkedFolderId) {
            $connections->failWorkIntentFenced((string) $claimed->agency_id, (string) $claimed->id, $claimNonce, $claimGen, 'intent_scope_mismatch');

            return;
        }

        $claimContext = ['id' => (string) $claimed->id, 'token' => $claimNonce, 'generation' => $claimGen];
        $payload = is_array($claimed->payload) ? $claimed->payload : [];
        $effectiveForceRecovery = $this->forceFullRecovery || (bool) ($payload['force_full_recovery'] ?? false);

        try {
            $summary = $syncService->runInitialFolderInventory($this->agencyId, $this->linkedFolderId, $effectiveForceRecovery, true, $claimContext);

            if ($summary['hasMore']) {
                $successor = $connections->completeAndScheduleContinuationFenced(
                    agencyId: $this->agencyId,
                    currentIntent: $claimed,
                    claimNonce: $claimNonce,
                    claimGeneration: $claimGen,
                    successorPayload: ['trigger' => 'inventory_page_budget_continuation', 'force_full_recovery' => $effectiveForceRecovery],
                );

                if ($successor !== null) {
                    $agencyId = $this->agencyId;
                    $connectionId = $this->connectionId;
                    $folderId = $this->linkedFolderId;
                    $successorId = (string) $successor->id;
                    $forceRecovery = $effectiveForceRecovery;
                    DB::afterCommit(static function () use ($agencyId, $connectionId, $folderId, $successorId, $forceRecovery): void {
                        self::dispatch($agencyId, $connectionId, $folderId, $successorId, $forceRecovery)
                            ->onConnection(QueueRouting::connectionFor('drive_sync'))
                            ->onQueue(QueueRouting::queueName('drive_sync'));
                    });
                }
            } else {
                $connections->completeWorkIntentFenced($this->agencyId, (string) $claimed->id, $claimNonce, $claimGen);
            }
        } catch (MediaStorageAuthorizationException $e) {
            $connections->failWorkIntentFenced($this->agencyId, (string) $claimed->id, $claimNonce, $claimGen, $e->errorCode);
            $this->fail($e);
        } catch (MediaStorageProviderException $e) {
            if ($e->retryable) {
                $connections->releaseWorkIntentWithBackoffFenced($this->agencyId, (string) $claimed->id, $claimNonce, $claimGen, 30 + random_int(1, 20), $e->errorCode);
                $this->release(30);

                return;
            }
            $connections->failWorkIntentFenced($this->agencyId, (string) $claimed->id, $claimNonce, $claimGen, $e->errorCode);
            $this->fail($e);
        } catch (Throwable $e) {
            $connections->releaseWorkIntentWithBackoffFenced($this->agencyId, (string) $claimed->id, $claimNonce, $claimGen, 45, 'inventory_unexpected_error');
            throw $e;
        }
    }
}
