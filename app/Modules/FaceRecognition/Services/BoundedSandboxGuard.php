<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Services;

use App\Modules\FaceRecognition\Exceptions\BiometricAuthorizationException;
use App\Modules\FaceRecognition\Models\FaceCollection;
use App\Modules\FaceRecognition\Models\FaceSandboxRunBudget;
use App\Modules\MediaAndGalleries\Support\MediaDatabase as DB;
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
        return config('face_recognition.sandbox.enabled') === true;
    }

    public function assertSandboxScope(string $agencyId, string $galleryId, ?string $externalCollectionId = null): void
    {
        if (! $this->isSandboxEnforced()) {
            return;
        }

        if (app()->environment('production')) {
            throw new BiometricAuthorizationException('Bounded sandbox recognition mode cannot execute in production.');
        }

        $this->requireAuthorizedRunIdentity();

        $allowedAgency = trim((string) config('face_recognition.sandbox.agency_id', ''));
        $allowedGallery = trim((string) config('face_recognition.sandbox.gallery_id', ''));
        $allowedCollection = trim((string) config('face_recognition.sandbox.disposable_collection', ''));

        if ($allowedAgency === '' || $allowedGallery === '' || $allowedCollection === '') {
            throw new BiometricAuthorizationException('Sandbox agency, gallery, and disposable collection must all be configured.');
        }

        if ($agencyId !== $allowedAgency || $galleryId !== $allowedGallery) {
            throw new BiometricAuthorizationException('Target agency or gallery is outside the authorized sandbox scope.');
        }

        if ($externalCollectionId !== null && $externalCollectionId !== $allowedCollection) {
            throw new BiometricAuthorizationException('Target provider collection does not match the authorized disposable sandbox collection.');
        }
    }

    public function assertSyntheticImageAllowed(string $sha256Checksum, ?string $verifiedSourceChecksum = null): void
    {
        if (! $this->isSandboxEnforced()) {
            return;
        }

        /** @var array<int, string> $allowlist */
        $allowlist = (array) config('face_recognition.sandbox.synthetic_checksum_allowlist', []);
        $normalized = array_values(array_filter(array_map(static fn (mixed $v): string => strtolower(trim((string) $v)), $allowlist)));

        if ($normalized === []) {
            throw new BiometricAuthorizationException('Synthetic sandbox fixture checksum allowlist cannot be empty.');
        }

        $candidates = array_values(array_filter([
            strtolower(trim($sha256Checksum)),
            $verifiedSourceChecksum !== null ? strtolower(trim($verifiedSourceChecksum)) : '',
        ]));

        foreach ($candidates as $candidate) {
            if (in_array($candidate, $normalized, true)) {
                return;
            }
        }

        throw new BiometricAuthorizationException('Image checksum is not in the authorized synthetic sandbox fixture allowlist.');
    }

    public function reserveRunBudget(
        string $operationKind,
        int $credits,
        ?string $agencyId = null,
        ?string $galleryId = null,
        ?string $externalCollectionId = null,
    ): void {
        if (! $this->isSandboxEnforced()) {
            return;
        }

        if (! in_array($operationKind, ['index', 'search'], true)) {
            throw new BiometricAuthorizationException('Unsupported sandbox billable operation type.');
        }

        $runId = $this->requireAuthorizedRunIdentity();
        $resolvedAgency = $agencyId ?? trim((string) config('face_recognition.sandbox.agency_id', ''));
        $resolvedGallery = $galleryId ?? trim((string) config('face_recognition.sandbox.gallery_id', ''));
        $resolvedCollection = $externalCollectionId ?? trim((string) config('face_recognition.sandbox.disposable_collection', ''));

        $this->assertSandboxScope($resolvedAgency, $resolvedGallery, $resolvedCollection);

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

    public function assertDisposableCollectionOwnershipBeforeCleanup(FaceCollection $collection): void
    {
        if (! $this->isSandboxEnforced()) {
            return;
        }

        $this->assertSandboxScope(
            (string) $collection->agency_id,
            (string) $collection->gallery_id,
            (string) $collection->external_collection_id,
        );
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
