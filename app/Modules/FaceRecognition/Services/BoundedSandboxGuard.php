<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Services;

use App\Modules\FaceRecognition\Enums\RecognitionExecutionMode;
use App\Modules\FaceRecognition\Exceptions\BiometricAuthorizationException;
use App\Modules\FaceRecognition\Models\FaceCollection;
use App\Modules\FaceRecognition\Models\FaceSandboxRunBudget;
use App\Modules\MediaAndGalleries\Models\GalleryAsset;
use App\Modules\MediaAndGalleries\Support\MediaDatabase as DB;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Str;

/**
 * Enforces durable, transactionally locked sandbox boundaries (explicit authorized run ID,
 * dedicated agency/gallery, disposable collection, synthetic checksum allowlist, and hard
 * 10-index / 5-search / 1,395-credit cumulative budget) without relying on volatile cache.
 */
final class BoundedSandboxGuard
{
    public const int HARD_MAX_INDEXING_CALLS = 10;

    public const int HARD_MAX_SEARCH_CALLS = 5;

    public const int HARD_MAX_CREDITS = 1395;

    public function isSandboxEnforced(): bool
    {
        return $this->mode() === RecognitionExecutionMode::BoundedSandbox
            && config('face_recognition.sandbox.enabled') === true;
    }

    public function assertAuthorizedRunConfiguration(): void
    {
        if ($this->mode() !== RecognitionExecutionMode::BoundedSandbox) {
            if (config('face_recognition.sandbox.enabled') === true) {
                throw new BiometricAuthorizationException('Sandbox configuration is present without bounded sandbox execution mode.');
            }

            return;
        }

        if (config('face_recognition.sandbox.enabled') !== true) {
            throw new BiometricAuthorizationException('Bounded sandbox execution requires sandbox mode to be enabled.');
        }

        if (app()->environment('production')) {
            throw new BiometricAuthorizationException('Bounded sandbox recognition mode cannot execute in production.');
        }

        $this->requireAuthorizedRunIdentity();
        $allowedAgency = trim((string) config('face_recognition.sandbox.agency_id', ''));
        $allowedGallery = trim((string) config('face_recognition.sandbox.gallery_id', ''));
        $allowedCollection = trim((string) config('face_recognition.sandbox.disposable_collection', ''));
        $allowedNamespace = trim((string) config('face_recognition.sandbox.account_namespace', ''));
        $providerNamespace = trim((string) config('face_recognition.indexing.account_namespace', ''));
        $expiresAt = trim((string) config('face_recognition.sandbox.expires_at', ''));

        if (in_array($allowedCollection, ['pixera-test-event-001', 'pixera-g5-col-85269672'], true)) {
            throw new BiometricAuthorizationException('Historical collections are protected.');
        }

        if ($allowedAgency === '' || $allowedGallery === '' || $allowedCollection === '' || $allowedNamespace === '') {
            throw new BiometricAuthorizationException('Sandbox provider account, agency, gallery, and disposable collection must all be configured.');
        }

        if ($allowedNamespace !== $providerNamespace) {
            throw new BiometricAuthorizationException('Sandbox provider account namespace does not match the configured provider namespace.');
        }

        if (preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/i', $allowedAgency) !== 1
            || preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/i', $allowedGallery) !== 1) {
            throw new BiometricAuthorizationException('Sandbox agency and gallery identifiers must be UUIDs.');
        }

        if (preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})\z/', $expiresAt) !== 1) {
            throw new BiometricAuthorizationException('Sandbox run requires an explicit ISO 8601 expiry with a timezone.');
        }

        try {
            $expiry = new DateTimeImmutable($expiresAt);
        } catch (\Throwable $exception) {
            throw new BiometricAuthorizationException('Sandbox run expiry is invalid.', 0, $exception);
        }

        if ($expiry <= new DateTimeImmutable('now', new DateTimeZone('UTC'))) {
            throw new BiometricAuthorizationException('Sandbox run has expired.');
        }

        $this->assertConfiguredBudgetIsBounded();
        $this->assertChecksumAllowlistConfigured();
    }

    public function assertSandboxScope(
        string $agencyId,
        string $galleryId,
        ?string $externalCollectionId = null,
        ?string $providerAccountNamespace = null,
    ): void {
        if ($this->mode() !== RecognitionExecutionMode::BoundedSandbox) {
            if (config('face_recognition.sandbox.enabled') === true) {
                throw new BiometricAuthorizationException('Sandbox configuration is present without bounded sandbox execution mode.');
            }

            return;
        }

        $this->assertAuthorizedRunConfiguration();

        $allowedAgency = trim((string) config('face_recognition.sandbox.agency_id', ''));
        $allowedGallery = trim((string) config('face_recognition.sandbox.gallery_id', ''));
        $allowedCollection = trim((string) config('face_recognition.sandbox.disposable_collection', ''));
        $allowedNamespace = trim((string) config('face_recognition.sandbox.account_namespace', ''));

        if ($agencyId !== $allowedAgency || $galleryId !== $allowedGallery) {
            throw new BiometricAuthorizationException('Target agency or gallery is outside the authorized sandbox scope.');
        }

        if ($externalCollectionId !== null && $externalCollectionId !== $allowedCollection) {
            throw new BiometricAuthorizationException('Target provider collection does not match the authorized disposable sandbox collection.');
        }

        if ($providerAccountNamespace !== null && $providerAccountNamespace !== $allowedNamespace) {
            throw new BiometricAuthorizationException('Target provider account namespace does not match the authorized sandbox namespace.');
        }
    }

    public function assertSyntheticImageAllowed(string $sha256Checksum, ?string $verifiedSourceChecksum = null): void
    {
        if ($this->mode() !== RecognitionExecutionMode::BoundedSandbox) {
            if (config('face_recognition.sandbox.enabled') === true) {
                throw new BiometricAuthorizationException('Sandbox configuration is present without bounded sandbox execution mode.');
            }

            return;
        }

        $this->assertAuthorizedRunConfiguration();

        /** @var array<int, string> $allowlist */
        $allowlist = (array) config('face_recognition.sandbox.synthetic_checksum_allowlist', []);
        $normalized = array_values(array_filter(array_map(static fn (mixed $v): string => strtolower(trim((string) $v)), $allowlist)));

        if ($normalized === []) {
            throw new BiometricAuthorizationException('Synthetic sandbox fixture checksum allowlist cannot be empty.');
        }

        $preparedChecksum = strtolower(trim($sha256Checksum));
        $sourceChecksum = strtolower(trim((string) $verifiedSourceChecksum));

        if (preg_match('/\A[0-9a-f]{64}\z/', $preparedChecksum) !== 1
            || preg_match('/\A[0-9a-f]{64}\z/', $sourceChecksum) !== 1) {
            throw new BiometricAuthorizationException('Sandbox indexing and search require both original and prepared image SHA-256 checksums.');
        }

        if (! in_array($preparedChecksum, $normalized, true) || ! in_array($sourceChecksum, $normalized, true)) {
            throw new BiometricAuthorizationException('Original and prepared image checksums must both be in the authorized synthetic sandbox fixture allowlist.');
        }
    }

    public function reserveRunBudget(
        string $operationKind,
        int $credits,
        ?string $agencyId = null,
        ?string $galleryId = null,
        ?string $externalCollectionId = null,
        ?string $providerAccountNamespace = null,
    ): void {
        if ($this->mode() !== RecognitionExecutionMode::BoundedSandbox) {
            if (config('face_recognition.sandbox.enabled') === true) {
                throw new BiometricAuthorizationException('Sandbox configuration is present without bounded sandbox execution mode.');
            }

            return;
        }

        $this->assertAuthorizedRunConfiguration();

        if ($credits < 93 || ! in_array($operationKind, ['index', 'search'], true)) {
            throw new BiometricAuthorizationException('Unsupported sandbox billable operation type.');
        }

        $runId = $this->requireAuthorizedRunIdentity();
        $resolvedAgency = $agencyId ?? trim((string) config('face_recognition.sandbox.agency_id', ''));
        $resolvedGallery = $galleryId ?? trim((string) config('face_recognition.sandbox.gallery_id', ''));
        $resolvedCollection = $externalCollectionId ?? trim((string) config('face_recognition.sandbox.disposable_collection', ''));
        $resolvedNamespace = $providerAccountNamespace ?? trim((string) config('face_recognition.sandbox.account_namespace', ''));

        $this->assertSandboxScope($resolvedAgency, $resolvedGallery, $resolvedCollection, $resolvedNamespace);

        $configuredMaxIndexing = min(self::HARD_MAX_INDEXING_CALLS, max(0, (int) config('face_recognition.sandbox.max_indexing_calls', self::HARD_MAX_INDEXING_CALLS)));
        $configuredMaxSearches = min(self::HARD_MAX_SEARCH_CALLS, max(0, (int) config('face_recognition.sandbox.max_search_calls', self::HARD_MAX_SEARCH_CALLS)));
        $configuredMaxCredits = min(self::HARD_MAX_CREDITS, max(0, (int) config('face_recognition.sandbox.max_credits', self::HARD_MAX_CREDITS)));
        $charge = max(0, $credits);

        DB::transaction(function () use (
            $runId,
            $resolvedAgency,
            $resolvedGallery,
            $resolvedCollection,
            $operationKind,
            $charge,
            $configuredMaxIndexing,
            $configuredMaxSearches,
            $configuredMaxCredits,
        ): void {
            $now = now();

            $budget = $this->lockBudget($runId, $resolvedAgency, $resolvedGallery, $resolvedCollection, $configuredMaxIndexing, $configuredMaxSearches, $configuredMaxCredits);

            $maxIndexing = min(self::HARD_MAX_INDEXING_CALLS, (int) $budget->max_indexing_calls, $configuredMaxIndexing);
            $maxSearches = min(self::HARD_MAX_SEARCH_CALLS, (int) $budget->max_search_calls, $configuredMaxSearches);
            $maxCredits = min(self::HARD_MAX_CREDITS, (int) $budget->max_credits, $configuredMaxCredits);

            $nextIndex = (int) $budget->indexing_calls + ($operationKind === 'index' ? 1 : 0);
            $nextSearch = (int) $budget->search_calls + ($operationKind === 'search' ? 1 : 0);
            $nextCredits = (int) $budget->credits_reserved + $charge;

            if ($nextIndex > $maxIndexing || $nextSearch > $maxSearches || $nextCredits > $maxCredits) {
                throw new BiometricAuthorizationException(sprintf(
                    'Bounded sandbox test budget exceeded (index=%d/%d, search=%d/%d, credits=%d/%d).',
                    $nextIndex,
                    $maxIndexing,
                    $nextSearch,
                    $maxSearches,
                    $nextCredits,
                    $maxCredits,
                ));
            }

            $budget->forceFill([
                'indexing_calls' => $nextIndex,
                'search_calls' => $nextSearch,
                'credits_reserved' => $nextCredits,
                'last_reserved_at' => $now,
            ])->save();
        });
    }

    private function lockBudget(string $runId, string $resolvedAgency, string $resolvedGallery, string $resolvedCollection,
        int $configuredMaxIndexing, int $configuredMaxSearches, int $configuredMaxCredits): FaceSandboxRunBudget
    {
        $now = now();
        DB::table('face_sandbox_run_budgets')->insertOrIgnore([
            'id' => (string) Str::uuid(),
            'run_id' => $runId,
            'agency_id' => $resolvedAgency,
            'gallery_id' => $resolvedGallery,
            'external_collection_id' => $resolvedCollection,
            'indexing_calls' => 0,
            'search_calls' => 0,
            'credits_reserved' => 0,
            'max_indexing_calls' => $configuredMaxIndexing,
            'max_search_calls' => $configuredMaxSearches,
            'max_credits' => $configuredMaxCredits,
            'last_reserved_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $budget = FaceSandboxRunBudget::query()
            ->where('run_id', $runId)
            ->lockForUpdate()
            ->firstOrFail();

        if ($budget->agency_id !== $resolvedAgency
            || $budget->gallery_id !== $resolvedGallery
            || $budget->external_collection_id !== $resolvedCollection) {
            throw new BiometricAuthorizationException('Authorized sandbox run ID is already bound to a different target scope.');
        }

        return $budget;
    }

    public function bindBeforeProvisioning(FaceCollection $collection): void
    {
        if (! $this->isSandboxEnforced()) {
            return;
        }
        $this->assertSandboxScope($collection->agency_id, $collection->gallery_id, $collection->external_collection_id, $collection->provider_account_namespace);
        if ($collection->provider_verified_at !== null) {
            $this->assertDisposableCollectionOwnershipBeforeCleanup($collection);

            return;
        }
        DB::transaction(function () use ($collection): void {
            FaceCollection::query()->whereKey($collection->id)->lockForUpdate()->firstOrFail();
            $run = $this->requireAuthorizedRunIdentity();
            if (FaceSandboxRunBudget::query()->where('external_collection_id', $collection->external_collection_id)->where('run_id', '!=', $run)->exists()) {
                throw new BiometricAuthorizationException('A disposable collection cannot be reused by another run.');
            }
            $this->lockBudget($run, $collection->agency_id, $collection->gallery_id, $collection->external_collection_id,
                (int) config('face_recognition.sandbox.max_indexing_calls'), (int) config('face_recognition.sandbox.max_search_calls'), (int) config('face_recognition.sandbox.max_credits'));
        });
    }

    public function assertDisposableCollectionOwnershipBeforeCleanup(FaceCollection $collection): void
    {
        $external = (string) $collection->external_collection_id;
        $namespace = (string) $collection->provider_account_namespace;
        if (! $collection->exists || $external === '' || $namespace === ''
            || in_array($external, ['pixera-test-event-001', 'pixera-g5-col-85269672'], true)
            || $collection->provider !== config('face_recognition.provider')
            || ! FaceCollection::query()->whereKey($collection->getKey())
                ->where('agency_id', $collection->agency_id)->where('gallery_id', $collection->gallery_id)
                ->where('provider', $collection->provider)->where('provider_account_namespace', $namespace)
                ->where('external_collection_id', $external)->where('index_generation', $collection->index_generation)
                ->whereNotNull('provider_verified_at')->exists()) {
            throw new BiometricAuthorizationException('Verified collection ownership is required.');
        }
        $runs = FaceSandboxRunBudget::query()->where('external_collection_id', $external);
        if (! app()->environment('demo', 'sandbox') && $this->mode() !== RecognitionExecutionMode::BoundedSandbox
            && ! config('face_recognition.sandbox.enabled') && ! $runs->exists()) {
            app(BiometricApprovalPolicy::class)->assertBiometricExecutionApproved();
            if ($collection->provider === 'fake' || $namespace === config('face_recognition.indexing.account_namespace')) {
                return;
            }
            throw new BiometricAuthorizationException('Provider namespace mismatch.');
        }

        if (app()->environment('production') || $collection->provider !== 'sightradar'
            || $namespace !== config('face_recognition.indexing.account_namespace')
            || $namespace !== config('face_recognition.sandbox.account_namespace')
            || $collection->agency_id !== config('face_recognition.sandbox.agency_id')
            || $collection->gallery_id !== config('face_recognition.sandbox.gallery_id')
            || $external !== config('face_recognition.sandbox.disposable_collection')
            || $runs->count() !== 1
            || ! $runs->where('run_id', $this->requireAuthorizedRunIdentity())
                ->where('agency_id', $collection->agency_id)->where('gallery_id', $collection->gallery_id)->exists()) {
            throw new BiometricAuthorizationException('No exact disposable collection ownership for this run.');
        }
    }

    public function permitsPhotoRemoval(string $agencyId, string $galleryId, string $assetId, int $version): bool
    {
        $asset = GalleryAsset::query()->where('agency_id', $agencyId)->where('gallery_id', $galleryId)
            ->whereKey($assetId)->first(['current_version', 'biometric_excluded', 'publication_status']);

        return $asset !== null && $version > 0 && ($asset->current_version > $version
            || ($asset->current_version === $version && ($asset->biometric_excluded || $asset->publication_status === 'unavailable')));
    }

    private function assertConfiguredBudgetIsBounded(): void
    {
        $indexing = (int) config('face_recognition.sandbox.max_indexing_calls', self::HARD_MAX_INDEXING_CALLS);
        $searches = (int) config('face_recognition.sandbox.max_search_calls', self::HARD_MAX_SEARCH_CALLS);
        $credits = (int) config('face_recognition.sandbox.max_credits', self::HARD_MAX_CREDITS);

        if ($indexing < 1 || $indexing > self::HARD_MAX_INDEXING_CALLS
            || $searches < 1 || $searches > self::HARD_MAX_SEARCH_CALLS
            || $credits < 1 || $credits > self::HARD_MAX_CREDITS) {
            throw new BiometricAuthorizationException('Sandbox attempts and credits must be positive and within the fixed 10/5/1,395 hard limits.');
        }
    }

    private function assertChecksumAllowlistConfigured(): void
    {
        /** @var array<int, string> $allowlist */
        $allowlist = (array) config('face_recognition.sandbox.synthetic_checksum_allowlist', []);
        $normalized = array_values(array_filter(array_map(static fn (mixed $value): string => strtolower(trim((string) $value)), $allowlist)));

        if ($normalized === []) {
            throw new BiometricAuthorizationException('Synthetic sandbox fixture checksum allowlist cannot be empty.');
        }

        foreach ($normalized as $checksum) {
            if (preg_match('/\A[0-9a-f]{64}\z/', $checksum) !== 1) {
                throw new BiometricAuthorizationException('Sandbox checksum allowlist entries must be SHA-256 digests.');
            }
        }
    }

    private function mode(): RecognitionExecutionMode
    {
        $mode = RecognitionExecutionMode::tryFrom((string) config('face_recognition.execution.mode', RecognitionExecutionMode::Disabled->value));

        if ($mode === null) {
            throw new BiometricAuthorizationException('Face recognition execution mode is invalid.');
        }

        return $mode;
    }

    private function requireAuthorizedRunIdentity(): string
    {
        $runId = trim((string) config('face_recognition.sandbox.run_id', ''));
        $authorizedRunId = trim((string) config('face_recognition.sandbox.authorized_run_id', ''));

        if ($runId === '' || strtolower($runId) === 'default-run' || preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{7,95}$/', $runId) !== 1) {
            throw new BiometricAuthorizationException('Explicit non-default sandbox run_id (8-96 safe characters) is required.');
        }

        if ($authorizedRunId === '' || ! hash_equals($authorizedRunId, $runId)) {
            throw new BiometricAuthorizationException('Configured sandbox run_id does not match the explicitly authorized run identity.');
        }

        return $runId;
    }
}
