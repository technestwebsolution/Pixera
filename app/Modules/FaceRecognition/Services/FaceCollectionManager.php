<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Services;

use App\Modules\FaceRecognition\Contracts\BiometricDeletionRepository;
use App\Modules\FaceRecognition\Contracts\FaceCollectionRepository;
use App\Modules\FaceRecognition\Contracts\FaceRecognitionProvider;
use App\Modules\FaceRecognition\DTOs\DeletionStatusResult;
use App\Modules\FaceRecognition\DTOs\DeletionWorkflowAck;
use App\Modules\FaceRecognition\DTOs\ProviderCollectionKey;
use App\Modules\FaceRecognition\DTOs\ProviderCollectionRef;
use App\Modules\FaceRecognition\Enums\DeletionMode;
use App\Modules\FaceRecognition\Enums\DeletionPhase;
use App\Modules\FaceRecognition\Exceptions\BiometricAuthorizationException;
use App\Modules\FaceRecognition\Exceptions\FaceProviderException;
use App\Modules\FaceRecognition\Models\FaceCollection;
use App\Modules\MediaAndGalleries\Models\Gallery;

/**
 * Manages isolated per-agency, per-gallery, generation-scoped recognition collections
 * backed by FaceCollectionRepository and verified against the configured provider.
 */
final class FaceCollectionManager
{
    public function __construct(
        private readonly FaceCollectionRepository $collections,
        private readonly FaceRecognitionProvider $provider,
        private readonly ?FaceProviderConcurrencyGovernor $governor = null,
    ) {}

    public function buildExternalCollectionId(
        string $agencyId,
        string $galleryId,
        int $indexGeneration,
        bool $useSandboxTestCollection = false,
    ): string {
        $configured = null;
        if ($useSandboxTestCollection) {
            $configured = trim((string) config('face_recognition.sandbox.disposable_collection', ''));
            if ($configured === '') {
                throw new BiometricAuthorizationException('Controlled SightRadar sandbox test collection is not configured.');
            }
        }

        return (new ProviderCollectionKey(
            agencyId: $agencyId,
            galleryId: $galleryId,
            indexGeneration: max(1, $indexGeneration),
            rawOverrideId: $configured,
        ))->externalCollectionId;
    }

    /**
     * Ensure an isolated active collection exists both in PostgreSQL and in the provider,
     * reusing existing generation-matching collections and fencing replaced/deleting ones.
     */
    public function ensureReadyCollection(
        string $agencyId,
        string $galleryId,
        ?string $providerAccountNamespace = null,
        bool $useSandboxTestCollection = false,
    ): FaceCollection {
        app(BiometricApprovalPolicy::class)->assertBiometricExecutionApproved($useSandboxTestCollection);

        $sandboxGuard = app(BoundedSandboxGuard::class);
        $effectiveSandboxCollection = $useSandboxTestCollection || $sandboxGuard->isSandboxEnforced();

        $providerName = $this->provider->providerName();
        $namespace = $providerAccountNamespace
            ?? ($effectiveSandboxCollection
                ? trim((string) config('face_recognition.sandbox.account_namespace', ''))
                : $this->defaultNamespace($providerName));

        if ($namespace === '') {
            throw new BiometricAuthorizationException('The provider account namespace is required for recognition collection work.');
        }

        $this->authorizeGallery($agencyId, $galleryId, $namespace);
        $existing = $this->collections->findActiveCollection($agencyId, $galleryId, $providerName, $namespace);
        $targetExternalId = $existing !== null
            ? (string) $existing->external_collection_id
            : $this->buildExternalCollectionId(
                agencyId: $agencyId,
                galleryId: $galleryId,
                indexGeneration: 1,
                useSandboxTestCollection: $effectiveSandboxCollection,
            );

        $sandboxGuard->assertSandboxScope($agencyId, $galleryId, $targetExternalId, $namespace);

        $collection = $existing ?? $this->collections->createOrReuseActiveCollection(
            agencyId: $agencyId,
            galleryId: $galleryId,
            provider: $providerName,
            providerAccountNamespace: $namespace,
            externalCollectionId: $targetExternalId,
        );

        if ($collection->status !== 'active' || $collection->deletion_phase !== 'not_deleting') {
            throw new BiometricAuthorizationException('Target recognition collection is deleting or inactive.');
        }

        $sandboxGuard->bindBeforeProvisioning($collection);
        if ($collection->provider_verified_at !== null) {
            return $collection;
        }

        // Verify or provision remote collection with explicit identity matching under bounded headroom capacity.
        $key = new ProviderCollectionKey(
            agencyId: $agencyId,
            galleryId: $galleryId,
            indexGeneration: (int) $collection->index_generation,
            rawOverrideId: (string) $collection->external_collection_id,
        );

        $governor = $this->governor ?? app(FaceProviderConcurrencyGovernor::class);
        $permit = $governor->acquirePermit($providerName, $namespace, 'headroom', $agencyId);

        try {
            $remoteRef = $this->provider->ensureCollection($key);
        } finally {
            $governor->releasePermit($permit);
        }

        $this->assertRemoteMatchesCollection($collection, $remoteRef);
        $collection->forceFill(['provider_verified_at' => now()])->save();

        return $collection->fresh();
    }

    public function verifyCurrentCollectionRef(
        string $agencyId,
        string $galleryId,
        int $expectedIndexGeneration,
        ?string $providerAccountNamespace = null,
    ): ProviderCollectionRef {
        $providerName = $this->provider->providerName();
        $namespace = $providerAccountNamespace ?? $this->defaultNamespace($providerName);

        $collection = $this->collections->findActiveCollection($agencyId, $galleryId, $providerName, $namespace);
        if ($collection === null) {
            throw new BiometricAuthorizationException('Active recognition collection does not exist for target gallery.');
        }
        if ((int) $collection->index_generation !== $expectedIndexGeneration) {
            throw new BiometricAuthorizationException('Recognition collection index generation has been superseded.');
        }
        if ($collection->status !== 'active' || $collection->deletion_phase !== 'not_deleting') {
            throw new BiometricAuthorizationException('Target recognition collection is currently deleting or unavailable.');
        }

        return new ProviderCollectionRef(
            provider: $providerName,
            externalCollectionId: (string) $collection->external_collection_id,
            status: (string) $collection->status,
            faceCount: (int) $collection->indexed_photo_count,
            photoCount: (int) $collection->indexed_photo_count,
            agencyId: $agencyId,
            galleryId: $galleryId,
            providerAccountNamespace: $namespace,
            indexGeneration: (int) $collection->index_generation,
        );
    }

    public function replaceCollection(
        string $agencyId,
        string $galleryId,
        ?string $providerAccountNamespace = null,
    ): FaceCollection {
        app(BiometricApprovalPolicy::class)->assertBiometricExecutionApproved(false);

        $providerName = $this->provider->providerName();
        $namespace = $providerAccountNamespace ?? $this->defaultNamespace($providerName);
        $this->authorizeGallery($agencyId, $galleryId, $namespace);
        $current = $this->collections->findActiveCollection($agencyId, $galleryId, $providerName, $namespace);
        $nextGeneration = $current !== null ? ((int) $current->index_generation + 1) : 1;

        $newExternalId = $this->buildExternalCollectionId($agencyId, $galleryId, $nextGeneration);
        app(BoundedSandboxGuard::class)->assertSandboxScope($agencyId, $galleryId, $newExternalId);

        $replacement = $this->collections->advanceGenerationAndReplace(
            agencyId: $agencyId,
            galleryId: $galleryId,
            provider: $providerName,
            providerAccountNamespace: $namespace,
            newExternalCollectionId: $newExternalId,
        );

        $governor = $this->governor ?? app(FaceProviderConcurrencyGovernor::class);
        $permit = $governor->acquirePermit($providerName, $namespace, 'headroom', $agencyId);

        try {
            $remoteRef = $this->provider->ensureCollection(new ProviderCollectionKey(
                agencyId: $agencyId,
                galleryId: $galleryId,
                indexGeneration: (int) $replacement->index_generation,
                rawOverrideId: (string) $replacement->external_collection_id,
            ));
        } finally {
            $governor->releasePermit($permit);
        }

        $this->assertRemoteMatchesCollection($replacement, $remoteRef);

        $replacement->forceFill(['provider_verified_at' => now()])->save();

        return $replacement->fresh();
    }

    public function reconcileDisposableDeletion(FaceCollection $collection): string
    {
        app(BoundedSandboxGuard::class)->assertDisposableCollectionOwnershipBeforeCleanup($collection);
        $deletions = app(BiometricDeletionRepository::class);
        $record = $deletions->requestCollectionErasure($collection->agency_id, $collection->gallery_id, $collection->id, DeletionMode::Compliance);
        if ($record->verified_zero && $record->phase === DeletionPhase::Completed->value) {
            return 'verified_zero';
        }

        // Only the transaction that created the durable fence can dispatch DELETE.
        if ($record->wasRecentlyCreated) {
            $ack = $this->deleteCollectionWithHeadroom($collection);
            if ($ack->providerCollectionId !== $collection->external_collection_id || $ack->restorable
                || ! in_array($ack->mode, ['compliance', 'immediate'], true)) {
                throw new BiometricAuthorizationException('Unconfirmed compliance deletion.');
            }
            $record->forceFill(['external_workflow_id' => $ack->workflowId])->save();

            return 'pending';
        }

        $status = $this->collectionDeletionStatusWithHeadroom($collection);
        if ($status->providerCollectionId !== $collection->external_collection_id
            || ($record->external_workflow_id !== null && $record->external_workflow_id !== $status->workflowId)) {
            throw new BiometricAuthorizationException('Unrelated deletion status.');
        }
        if ($status->phase !== DeletionPhase::Completed || ! $status->verifiedZero) {
            return 'pending';
        }
        $deletions->markVerifiedZero($collection->agency_id, $record->id, $status);

        return 'verified_zero';
    }

    public function deleteCollectionWithHeadroom(
        FaceCollection $collection,
        DeletionMode $mode = DeletionMode::Compliance,
    ): DeletionWorkflowAck {
        app(BoundedSandboxGuard::class)->assertDisposableCollectionOwnershipBeforeCleanup($collection);

        $governor = $this->governor ?? app(FaceProviderConcurrencyGovernor::class);
        $permit = $governor->acquirePermit(
            (string) $collection->provider,
            (string) $collection->provider_account_namespace,
            'headroom',
            (string) $collection->agency_id,
        );

        try {
            return $this->provider->deleteCollection(new ProviderCollectionRef(
                provider: (string) $collection->provider,
                externalCollectionId: (string) $collection->external_collection_id,
                status: (string) $collection->status,
                agencyId: (string) $collection->agency_id,
                galleryId: (string) $collection->gallery_id,
                providerAccountNamespace: (string) $collection->provider_account_namespace,
                indexGeneration: (int) $collection->index_generation,
            ), $mode);
        } finally {
            $governor->releasePermit($permit);
        }
    }

    public function collectionDeletionStatusWithHeadroom(FaceCollection $collection): DeletionStatusResult
    {
        app(BoundedSandboxGuard::class)->assertDisposableCollectionOwnershipBeforeCleanup($collection);
        $governor = $this->governor ?? app(FaceProviderConcurrencyGovernor::class);
        $permit = $governor->acquirePermit(
            (string) $collection->provider,
            (string) $collection->provider_account_namespace,
            'headroom',
            (string) $collection->agency_id,
        );

        try {
            return $this->provider->collectionDeletionStatus(new ProviderCollectionRef(
                provider: (string) $collection->provider,
                externalCollectionId: (string) $collection->external_collection_id,
                status: (string) $collection->status,
                agencyId: (string) $collection->agency_id,
                galleryId: (string) $collection->gallery_id,
                providerAccountNamespace: (string) $collection->provider_account_namespace,
                indexGeneration: (int) $collection->index_generation,
            ));
        } finally {
            $governor->releasePermit($permit);
        }
    }

    private function authorizeGallery(string $agencyId, string $galleryId, string $namespace): void
    {
        if ($namespace !== $this->defaultNamespace($this->provider->providerName())
            || ! Gallery::query()->where('agency_id', $agencyId)->whereKey($galleryId)
                ->where('face_recognition_enabled', true)->where('biometric_indexing_authorized', true)
                ->where('face_indexing_paused', false)->whereIn('status', ['draft', 'published'])
                ->where(fn ($expiry) => $expiry->whereNull('expires_at')->orWhere('expires_at', '>', now()))->exists()) {
            throw new BiometricAuthorizationException('Gallery indexing authorization required.');
        }
    }

    public static function defaultNamespace(string $providerName): string
    {
        if ($providerName === 'fake') {
            return 'fake-default';
        }

        return trim((string) config('face_recognition.indexing.account_namespace', 'sightradar-default')) ?: 'sightradar-default';
    }

    private function assertRemoteMatchesCollection(FaceCollection $collection, ProviderCollectionRef $remote): void
    {
        if ($remote->externalCollectionId !== $collection->external_collection_id) {
            throw FaceProviderException::contextMismatch('Provider collection identity did not match expected local collection.');
        }
        if ($remote->status !== 'active' && $remote->status !== 'creating') {
            throw new BiometricAuthorizationException(sprintf('Provider collection [%s] is not active (status=%s).', $remote->externalCollectionId, $remote->status));
        }
    }
}
