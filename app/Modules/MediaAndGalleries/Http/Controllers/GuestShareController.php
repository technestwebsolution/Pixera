<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Http\Controllers;

use App\Modules\FaceRecognition\Contracts\BiometricDeletion;
use App\Modules\FaceRecognition\Contracts\ConsentLifecycle;
use App\Modules\FaceRecognition\Contracts\FaceCollectionRepository;
use App\Modules\FaceRecognition\Contracts\FaceIndexingRepository;
use App\Modules\FaceRecognition\Contracts\FaceSearchSessionRepository;
use App\Modules\FaceRecognition\DTOs\DeduplicatedSearchPage;
use App\Modules\FaceRecognition\Enums\DeletionPhase;
use App\Modules\FaceRecognition\Exceptions\BiometricAuthorizationException;
use App\Modules\FaceRecognition\Exceptions\FaceProviderException;
use App\Modules\FaceRecognition\Exceptions\SearchInFlightException;
use App\Modules\FaceRecognition\Exceptions\SearchReconciliationRequiredException;
use App\Modules\FaceRecognition\Exceptions\SelfieIdempotencyConflictException;
use App\Modules\FaceRecognition\Models\TemporarySelfie;
use App\Modules\FaceRecognition\Repositories\EloquentConsentLifecycle;
use App\Modules\FaceRecognition\Services\BiometricApprovalPolicy;
use App\Modules\FaceRecognition\Services\GalleryFaceSearchService;
use App\Modules\IdentityAndOrganizations\Models\Agency;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantContext;
use App\Modules\MediaAndGalleries\DTOs\GalleryAccessContext;
use App\Modules\MediaAndGalleries\Enums\GalleryAccessMode;
use App\Modules\MediaAndGalleries\Enums\GalleryAuthorizationKind;
use App\Modules\MediaAndGalleries\Exceptions\MediaAccessException;
use App\Modules\MediaAndGalleries\Exceptions\MediaStorageAuthorizationException;
use App\Modules\MediaAndGalleries\Models\Gallery;
use App\Modules\MediaAndGalleries\Models\GalleryAsset;
use App\Modules\MediaAndGalleries\Models\GalleryGrant;
use App\Modules\MediaAndGalleries\Models\StorageObject;
use App\Modules\MediaAndGalleries\Repositories\EloquentGalleryAccess;
use App\Modules\MediaAndGalleries\Services\GalleryBrowseService;
use App\Modules\MediaAndGalleries\Services\GalleryTheme;
use App\Modules\MediaAndGalleries\Services\PrivateMediaDeliveryService;
use App\Modules\MediaAndGalleries\Support\MediaDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Capability share-link redemption and session-scoped guest gallery delivery.
 * Keeps agency UUIDs, gallery UUIDs, and capability credentials out of URLs and browser storage.
 */
final class GuestShareController
{
    private const SESSION_KEY_PREFIX = 'pixera_guest_shares.';

    private const ERASURE_PREFIX = 'pixera_guest_erasure.';

    private const UNAVAILABLE_MESSAGE = 'This gallery link is no longer available. Please contact your photographer.';

    public function redeemSession(
        Request $request,
        string $shareReference,
        EloquentGalleryAccess $galleryAccess,
        ConsentLifecycle $consents,
        FaceCollectionRepository $collections,
        FaceIndexingRepository $indexing,
        FaceSearchSessionRepository $searches,
    ): JsonResponse {
        $rawCapability = trim((string) $request->header('X-Pixera-Gallery-Token', ''));
        if ($rawCapability === '') {
            return response()->json([
                'message' => 'This gallery link is missing its access key. Please open the complete link shared by your photographer.',
                'code' => 'share_credential_required',
            ], 401);
        }

        try {
            $resolved = $galleryAccess->authorizeByShareCredential($shareReference, $rawCapability);
        } catch (MediaAccessException) {
            $request->session()->forget(self::SESSION_KEY_PREFIX.$shareReference);

            return response()->json([
                'message' => self::UNAVAILABLE_MESSAGE,
                'code' => 'share_unavailable',
            ], 403);
        }

        /** @var GalleryGrant $grant */
        $grant = $resolved['grant'];

        $request->session()->forget(self::ERASURE_PREFIX.$shareReference);
        $request->session()->put(self::SESSION_KEY_PREFIX.$shareReference, [
            'grant_id' => (string) $grant->id,
            'agency_id' => (string) $grant->agency_id,
            'gallery_id' => (string) $grant->gallery_id,
            'token_hash' => (string) $grant->token_hash,
            'tenant_generation' => MediaDatabase::tenantEnabled() ? app(TenantContext::class)->generation() : 1,
        ]);

        return response()->json([
            'data' => $this->buildGuestSummary(
                shareReference: $shareReference,
                grant: $grant,
                gallery: $resolved['gallery'],
                fullContext: $resolved['fullContext'],
                personalizedContext: $resolved['personalizedContext'],
                consents: $consents,
                collections: $collections,
                indexing: $indexing,
                searches: $searches,
            ),
        ]);
    }

    public function showSession(
        Request $request,
        string $shareReference,
        EloquentGalleryAccess $galleryAccess,
        ConsentLifecycle $consents,
        FaceCollectionRepository $collections,
        FaceIndexingRepository $indexing,
        FaceSearchSessionRepository $searches,
    ): JsonResponse {
        if ($request->session()->has(self::ERASURE_PREFIX.$shareReference)) {
            return $this->erasureStatus($request, $shareReference, app(BiometricDeletion::class));
        }
        try {
            $resolved = $this->resolveSessionAuthorization($request, $shareReference, $galleryAccess, null);
        } catch (MediaAccessException $e) {
            return $this->sessionErrorResponse($request, $shareReference, $e->getMessage() === 'missing_session' ? 401 : 403);
        }

        return response()->json([
            'data' => $this->buildGuestSummary(
                shareReference: $shareReference,
                grant: $resolved['grant'],
                gallery: $resolved['gallery'],
                fullContext: $resolved['fullContext'],
                personalizedContext: $resolved['personalizedContext'],
                consents: $consents,
                collections: $collections,
                indexing: $indexing,
                searches: $searches,
            ),
        ]);
    }

    public function destroySession(Request $request, string $shareReference): JsonResponse
    {
        $request->session()->forget(self::ERASURE_PREFIX.$shareReference);
        $request->session()->forget(self::SESSION_KEY_PREFIX.$shareReference);

        return response()->json(['data' => ['closed' => true]]);
    }

    public function requestErasure(Request $request, string $shareReference, EloquentGalleryAccess $access, BiometricDeletion $deletions): JsonResponse
    {
        if (! $request->session()->has(self::ERASURE_PREFIX.$shareReference)) {
            try {
                $resolved = $this->resolveSessionAuthorization($request, $shareReference, $access, GalleryAccessMode::Personalized);
                $context = $resolved['personalizedContext'];
                if (! $context instanceof GalleryAccessContext) {
                    throw new MediaAccessException('Missing personalized grant.');
                }
                $id = $deletions->requestSubjectErasure($context);
                $request->session()->put(self::ERASURE_PREFIX.$shareReference, [
                    'deletion' => $id, 'subject' => $context->subjectId, 'agency' => $context->agencyId,
                    'gallery' => $context->galleryId, 'grant' => $context->authorizationId,
                    'generation' => $context->lifecycleGeneration, 'digest' => $resolved['grant']->token_hash,
                    'tenant' => MediaDatabase::tenantEnabled() ? app(TenantContext::class)->generation() : null,
                ]);
                $request->session()->forget(self::SESSION_KEY_PREFIX.$shareReference);
            } catch (MediaAccessException|BiometricAuthorizationException) {
                return $this->erasureUnavailable();
            }
        }

        $response = $this->erasureStatus($request, $shareReference, $deletions);
        if ($response->isSuccessful()) {
            $response->setStatusCode(202)->header('Location', '/api/v1/guest-shares/'.$shareReference.'/biometric-erasure');
        }

        return $response;
    }

    public function erasureStatus(Request $request, string $shareReference, BiometricDeletion $deletions): JsonResponse
    {
        $receipt = $request->session()->get(self::ERASURE_PREFIX.$shareReference);
        $tenant = MediaDatabase::tenantEnabled() ? app(TenantContext::class) : null;
        if (! is_array($receipt) || $receipt['tenant'] !== $tenant?->generation()
            || ($tenant && $tenant->agency() !== $receipt['agency'])) {
            return $this->erasureUnavailable();
        }

        $grant = GalleryGrant::query()->whereKey($receipt['grant'])->where('agency_id', $receipt['agency'])
            ->where('gallery_id', $receipt['gallery'])->where('subject_id', $receipt['subject'])
            ->where('share_reference', $shareReference)->where('authorization_kind', GalleryAuthorizationKind::Guest->value)
            ->where('lifecycle_generation', $receipt['generation'])->whereNotNull('revoked_at')
            ->whereHas('gallery', fn ($query) => $query->where('agency_id', $receipt['agency'])
                ->where('lifecycle_generation', $receipt['generation'])->where('status', 'published'))
            ->first();
        if (! $grant || $grant->expires_at?->isPast() || ! hash_equals((string) $grant->token_hash, $receipt['digest'])
            || ! Agency::query()->whereKey($receipt['agency'])->where('status', 'active')->exists()) {
            return $this->erasureUnavailable();
        }

        $context = new GalleryAccessContext($receipt['agency'], $receipt['gallery'], $receipt['subject'],
            GalleryAuthorizationKind::Guest, $receipt['grant'], GalleryAccessMode::Personalized,
            $receipt['generation'], false, true, $grant->expires_at);
        try {
            $status = $deletions->deletionStatus($context, $receipt['deletion']);
        } catch (BiometricAuthorizationException) {
            return $this->erasureUnavailable();
        }

        $clean = ! TemporarySelfie::query()->where('agency_id', $context->agencyId)->where('gallery_id', $context->galleryId)
            ->where('subject_id', $context->subjectId)->where('grant_id', $context->authorizationId)
            ->whereNull('cleanup_verified_at')->exists();

        return response()->json(['data' => ['erasure' => [
            'access_revoked' => true, 'selfies_removed' => $clean,
            'verified' => $clean && $status->phase === DeletionPhase::Completed && $status->verifiedZero,
        ]]], 200, ['Cache-Control' => 'private, no-store']);
    }

    private function erasureUnavailable(): JsonResponse
    {
        return response()->json(['message' => 'Erasure request unavailable.'], 404, ['Cache-Control' => 'private, no-store']);
    }

    public function showFullGallery(
        Request $request,
        string $shareReference,
        EloquentGalleryAccess $galleryAccess,
        GalleryBrowseService $browse,
    ): JsonResponse {
        if (config('media.google_drive.enabled') !== true && config('face_recognition.enabled') !== true && config('media.local_uploads.enabled') !== true) {
            return response()->json(['message' => 'Media integration is currently disabled.'], 503);
        }

        $validated = $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        try {
            $resolved = $this->resolveSessionAuthorization($request, $shareReference, $galleryAccess, GalleryAccessMode::Full);
            $context = $resolved['context'];
            if (! $context instanceof GalleryAccessContext) {
                return response()->json(['message' => self::UNAVAILABLE_MESSAGE, 'code' => 'share_unavailable'], 403);
            }

            $page = $browse->browseFullGallery(
                context: $context,
                page: (int) ($validated['page'] ?? 1),
                perPage: (int) ($validated['per_page'] ?? 24),
            );

            return response()->json([
                'data' => array_map(static fn ($asset): array => [
                    'asset_id' => $asset->assetId,
                    'asset_version' => $asset->assetVersion,
                    'mime_type' => $asset->mimeType,
                    'width' => $asset->width,
                    'height' => $asset->height,
                    'download_allowed' => $asset->downloadAllowed,
                    'watermark_required' => $asset->watermarkRequired,
                ], $page->items),
                'meta' => [
                    'page' => $page->page,
                    'per_page' => $page->perPage,
                    'total' => $page->total,
                    'has_more' => $page->hasMore,
                ],
            ]);
        } catch (MediaAccessException $e) {
            if ($e->getMessage() === 'missing_session') {
                return $this->sessionErrorResponse($request, $shareReference, 401);
            }

            return response()->json(['message' => $e->getMessage(), 'code' => 'share_unavailable'], 403);
        }
    }

    public function streamThumbnail(
        Request $request,
        string $shareReference,
        string $asset,
        EloquentGalleryAccess $galleryAccess,
        PrivateMediaDeliveryService $delivery,
    ): JsonResponse|BinaryFileResponse {
        if (config('media.google_drive.enabled') !== true && config('face_recognition.enabled') !== true && config('media.local_uploads.enabled') !== true) {
            return response()->json(['message' => 'Media integration is currently disabled.'], 503);
        }

        $validated = $request->validate([
            'version' => ['required', 'integer', 'min:1'],
            'variant' => ['nullable', 'string', 'in:thumb_sm,thumb_md,preview'],
            'mode' => ['nullable', 'string', 'in:full,personalized_selfie'],
            'search_session_id' => ['required_if:mode,personalized_selfie', 'nullable', 'uuid'],
        ]);

        $requestedMode = ($validated['mode'] ?? 'full') === 'personalized_selfie'
            ? GalleryAccessMode::Personalized
            : GalleryAccessMode::Full;

        try {
            $resolved = $this->resolveSessionAuthorization($request, $shareReference, $galleryAccess, $requestedMode);
            $context = $resolved['context'];
            if (! $context instanceof GalleryAccessContext) {
                return response()->json(['message' => self::UNAVAILABLE_MESSAGE], 403);
            }

            $handle = $delivery->openAuthorizedThumbnail(
                context: $context,
                assetId: $asset,
                expectedVersion: (int) $validated['version'],
                variantName: (string) ($validated['variant'] ?? 'thumb_md'),
                searchSessionId: isset($validated['search_session_id']) ? (string) $validated['search_session_id'] : null,
            );

            $response = response()->file($handle->localPath, [
                'Content-Type' => $handle->mimeType,
                'X-Content-Type-Options' => 'nosniff',
            ]);
            $response->setPrivate();
            $response->headers->set('Cache-Control', 'private, no-store, max-age=0');

            return $response;
        } catch (MediaAccessException|MediaStorageAuthorizationException $e) {
            if ($e->getMessage() === 'missing_session') {
                return $this->sessionErrorResponse($request, $shareReference, 401);
            }

            return response()->json(['message' => $e->getMessage()], 403);
        }
    }

    public function streamAsset(
        Request $request,
        string $shareReference,
        string $asset,
        EloquentGalleryAccess $galleryAccess,
        PrivateMediaDeliveryService $delivery,
    ): JsonResponse|BinaryFileResponse {
        if (config('media.google_drive.enabled') !== true && config('face_recognition.enabled') !== true && config('media.local_uploads.enabled') !== true) {
            return response()->json(['message' => 'Media integration is currently disabled.'], 503);
        }

        $validated = $request->validate([
            'version' => ['required', 'integer', 'min:1'],
            'mode' => ['nullable', 'string', 'in:full,personalized_selfie'],
            'search_session_id' => ['required_if:mode,personalized_selfie', 'nullable', 'uuid'],
            'download' => ['nullable', 'boolean'],
        ]);

        $requestedMode = ($validated['mode'] ?? 'full') === 'personalized_selfie'
            ? GalleryAccessMode::Personalized
            : GalleryAccessMode::Full;

        try {
            $resolved = $this->resolveSessionAuthorization($request, $shareReference, $galleryAccess, $requestedMode);
            $context = $resolved['context'];
            if (! $context instanceof GalleryAccessContext) {
                return response()->json(['message' => self::UNAVAILABLE_MESSAGE], 403);
            }

            $handle = $delivery->openAuthorizedDelivery(
                context: $context,
                assetId: $asset,
                expectedVersion: (int) $validated['version'],
                searchSessionId: isset($validated['search_session_id']) ? (string) $validated['search_session_id'] : null,
            );

            app()->terminating(static function () use ($handle): void {
                $handle->close();
            });

            $headers = [
                'Content-Type' => $handle->mimeType,
                'X-Content-Type-Options' => 'nosniff',
            ];

            if ((bool) ($validated['download'] ?? false)) {
                $assetRow = GalleryAsset::query()
                    ->where('agency_id', $context->agencyId)
                    ->where('gallery_id', $context->galleryId)
                    ->where('id', $asset)
                    ->with('storageObject')
                    ->first();

                $rawName = $assetRow?->storageObject instanceof StorageObject
                    ? (string) $assetRow->storageObject->original_filename
                    : 'photo.jpg';
                $safeFilename = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($rawName)) ?: 'photo.jpg';
                $headers['Content-Disposition'] = 'attachment; filename="'.$safeFilename.'"';
            }

            $response = response()->file($handle->localPath, $headers);
            $response->setPrivate();
            $response->headers->set('Cache-Control', 'private, no-store, max-age=0');

            return $response;
        } catch (MediaAccessException|MediaStorageAuthorizationException $e) {
            if ($e->getMessage() === 'missing_session') {
                return $this->sessionErrorResponse($request, $shareReference, 401);
            }

            return response()->json(['message' => $e->getMessage()], 403);
        }
    }

    public function grantConsent(
        Request $request,
        string $shareReference,
        EloquentGalleryAccess $galleryAccess,
        EloquentConsentLifecycle $consents,
    ): JsonResponse {
        if (config('face_recognition.enabled') !== true) {
            return response()->json(['message' => 'Face recognition search is currently disabled.', 'code' => 'face_recognition_disabled'], 503);
        }

        $validated = $request->validate([
            'consent_version' => ['nullable', 'string', 'max:32'],
        ]);

        try {
            $resolved = $this->resolveSessionAuthorization($request, $shareReference, $galleryAccess, GalleryAccessMode::Personalized);
            $context = $resolved['context'];
            if (! $context instanceof GalleryAccessContext) {
                return response()->json(['message' => self::UNAVAILABLE_MESSAGE, 'code' => 'consent_unavailable'], 403);
            }

            $canonicalVersion = trim((string) config('face_recognition.search.consent_version', 'v1.0-draft')) ?: 'v1.0-draft';
            $suppliedVersion = trim((string) ($validated['consent_version'] ?? ''));
            if ($suppliedVersion !== '' && $suppliedVersion !== $canonicalVersion) {
                return response()->json([
                    'message' => 'Biometric consent notice version mismatch. Please refresh and review the current notice.',
                    'code' => 'consent_version_mismatch',
                    'expected_consent_version' => $canonicalVersion,
                ], 422);
            }

            $ipHash = hash('sha256', (string) ($request->ip() ?? ''));
            $uaDigest = hash('sha256', (string) ($request->userAgent() ?? ''));

            $consent = $consents->grantConsent(
                context: $context,
                consentVersion: $canonicalVersion,
                ipHash: $ipHash,
                userAgentDigest: $uaDigest,
            );

            return response()->json([
                'data' => [
                    'consent_id' => (string) $consent->id,
                    'status' => (string) $consent->status,
                    'consent_version' => (string) $consent->consent_version,
                    'granted_at' => $consent->granted_at?->toIso8601String(),
                ],
            ], 201);
        } catch (MediaAccessException|BiometricAuthorizationException $e) {
            if ($e->getMessage() === 'missing_session') {
                return $this->sessionErrorResponse($request, $shareReference, 401);
            }

            return response()->json(['message' => $e->getMessage(), 'code' => 'consent_unavailable'], 403);
        }
    }

    public function withdrawConsent(
        Request $request,
        string $shareReference,
        EloquentGalleryAccess $galleryAccess,
        EloquentConsentLifecycle $consents,
    ): JsonResponse {
        try {
            $resolved = $this->resolveSessionAuthorization($request, $shareReference, $galleryAccess, GalleryAccessMode::Personalized);
            $context = $resolved['context'];
            if (! $context instanceof GalleryAccessContext) {
                return response()->json(['message' => self::UNAVAILABLE_MESSAGE], 403);
            }

            $consents->withdrawConsent($context);

            $pendingCleanup = TemporarySelfie::query()
                ->where('agency_id', $context->agencyId)
                ->where('gallery_id', $context->galleryId)
                ->where('subject_id', $context->subjectId)
                ->whereIn('physical_cleanup_status', ['not_requested', 'deletion_requested', 'cleanup_pending', 'cleanup_failed'])
                ->exists();

            return response()->json([
                'data' => [
                    'withdrawn' => true,
                    'consent_active' => false,
                    'cleanup_verified' => ! $pendingCleanup,
                ],
            ]);
        } catch (MediaAccessException|BiometricAuthorizationException $e) {
            if ($e->getMessage() === 'missing_session') {
                return $this->sessionErrorResponse($request, $shareReference, 401);
            }

            return response()->json(['message' => $e->getMessage()], 403);
        }
    }

    public function submitSearch(
        Request $request,
        string $shareReference,
        EloquentGalleryAccess $galleryAccess,
        GalleryFaceSearchService $searchService,
    ): JsonResponse {
        if (config('face_recognition.enabled') !== true) {
            return response()->json(['message' => 'Face recognition search is currently disabled.', 'code' => 'face_recognition_disabled'], 503);
        }

        $uploadStartNs = hrtime(true);
        $validated = $request->validate([
            'selfie' => ['required', 'file'],
            'idempotency_key' => ['nullable', 'string', 'max:128'],
        ]);

        $selfieFile = $request->file('selfie');
        if (! $selfieFile instanceof UploadedFile) {
            return response()->json(['message' => 'A valid selfie photograph upload is required.', 'code' => 'invalid_selfie'], 422);
        }

        $idempotencyKey = trim((string) ($validated['idempotency_key'] ?? $request->header('X-Idempotency-Key', '')));
        if ($idempotencyKey === '') {
            $idempotencyKey = 'guest-'.Str::uuid();
        }
        $uploadMs = round((hrtime(true) - $uploadStartNs) / 1_000_000, 2);

        try {
            $resolved = $this->resolveSessionAuthorization($request, $shareReference, $galleryAccess, GalleryAccessMode::Personalized);
            $context = $resolved['context'];
            if (! $context instanceof GalleryAccessContext) {
                return response()->json(['message' => self::UNAVAILABLE_MESSAGE, 'code' => 'gallery_access_denied'], 403);
            }

            $page = $searchService->executeGuestSelfieSearch(
                context: $context,
                uploadedSelfie: $selfieFile,
                idempotencyKey: $idempotencyKey,
                uploadMs: $uploadMs,
            );

            return response()->json($this->formatSearchPageResponse($page));
        } catch (SelfieIdempotencyConflictException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'code' => 'selfie_idempotency_conflict',
            ], 409);
        } catch (SearchInFlightException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'code' => 'search_in_progress',
                'meta' => [
                    'search_session_id' => $e->searchSessionId,
                    'status' => $e->sessionStatus ?? 'running',
                ],
            ], 202);
        } catch (SearchReconciliationRequiredException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'code' => 'search_reconciliation_required',
                'meta' => [
                    'search_session_id' => $e->searchSessionId,
                    'status' => $e->sessionStatus ?? 'failed',
                ],
            ], 503);
        } catch (BiometricAuthorizationException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => 'biometric_authorization_failed'], 403);
        } catch (MediaAccessException $e) {
            if ($e->getMessage() === 'missing_session') {
                return $this->sessionErrorResponse($request, $shareReference, 401);
            }

            $isAuthError = str_contains($e->getMessage(), 'grant')
                || str_contains($e->getMessage(), 'Gallery')
                || str_contains($e->getMessage(), 'Agency')
                || str_contains($e->getMessage(), 'subject');

            return response()->json([
                'message' => $e->getMessage(),
                'code' => $isAuthError ? 'gallery_access_denied' : 'invalid_selfie',
            ], $isAuthError ? 403 : 422);
        } catch (FaceProviderException $e) {
            if ($e->category === 'rate_limited') {
                return response()->json([
                    'message' => 'Face recognition search is temporarily busy. Please try again shortly.',
                    'code' => 'recognition_busy',
                ], 429, ['Retry-After' => '2']);
            }
            if ($e->category === 'malformed_response' || $e->category === 'conflict' || $e->isAmbiguous) {
                return response()->json([
                    'message' => 'Search outcome is pending verification; please refresh shortly before retrying.',
                    'code' => 'search_reconciliation_required',
                ], 503);
            }

            return response()->json([
                'message' => 'Face recognition search is temporarily unavailable.',
                'code' => 'recognition_temporarily_unavailable',
            ], 503);
        }
    }

    public function showSearchPage(
        Request $request,
        string $shareReference,
        string $searchSession,
        EloquentGalleryAccess $galleryAccess,
        GalleryFaceSearchService $searchService,
    ): JsonResponse {
        if (config('face_recognition.enabled') !== true) {
            return response()->json(['message' => 'Face recognition search is currently disabled.', 'code' => 'face_recognition_disabled'], 503);
        }

        $validated = $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        try {
            $resolved = $this->resolveSessionAuthorization($request, $shareReference, $galleryAccess, GalleryAccessMode::Personalized);
            $context = $resolved['context'];
            if (! $context instanceof GalleryAccessContext) {
                return response()->json(['message' => self::UNAVAILABLE_MESSAGE, 'code' => 'search_session_unavailable'], 403);
            }

            $defaultPerPage = max(1, min(50, (int) config('face_recognition.search.default_page_size', 20)));
            $page = $searchService->paginateAuthorizedMatches(
                context: $context,
                searchId: $searchSession,
                page: (int) ($validated['page'] ?? 1),
                perPage: (int) ($validated['per_page'] ?? $defaultPerPage),
            );

            return response()->json($this->formatSearchPageResponse($page));
        } catch (MediaAccessException|BiometricAuthorizationException $e) {
            if ($e->getMessage() === 'missing_session') {
                return $this->sessionErrorResponse($request, $shareReference, 401);
            }

            return response()->json(['message' => $e->getMessage(), 'code' => 'search_session_unavailable'], 403);
        }
    }

    /**
     * @return array{
     *     grant: GalleryGrant,
     *     gallery: Gallery,
     *     fullContext: ?GalleryAccessContext,
     *     personalizedContext: ?GalleryAccessContext,
     *     context: ?GalleryAccessContext
     * }
     */
    private function resolveSessionAuthorization(
        Request $request,
        string $shareReference,
        EloquentGalleryAccess $galleryAccess,
        ?GalleryAccessMode $requestedMode,
    ): array {
        $entry = $request->session()->get(self::SESSION_KEY_PREFIX.$shareReference);
        if (! is_array($entry)
            || ! is_string($entry['grant_id'] ?? null)
            || ! is_string($entry['agency_id'] ?? null)
            || ! is_string($entry['gallery_id'] ?? null)
            || ! is_string($entry['token_hash'] ?? null)) {
            throw new MediaAccessException('missing_session');
        }

        if (MediaDatabase::tenantEnabled()) {
            $context = app(TenantContext::class);
            if (($entry['tenant_generation'] ?? 1) !== $context->generation() || $entry['agency_id'] !== $context->agency()) {
                throw new MediaAccessException('missing_session');
            }
        }

        return $galleryAccess->authorizeShareSessionGrant(
            shareReference: $shareReference,
            grantId: $entry['grant_id'],
            agencyId: $entry['agency_id'],
            galleryId: $entry['gallery_id'],
            tokenHash: $entry['token_hash'],
            requestedMode: $requestedMode,
        );
    }

    private function sessionErrorResponse(Request $request, string $shareReference, int $status): JsonResponse
    {
        $request->session()->forget(self::SESSION_KEY_PREFIX.$shareReference);

        if ($status === 401) {
            return response()->json([
                'message' => 'Open the full gallery share link from your photographer to continue.',
                'code' => 'share_session_required',
            ], 401);
        }

        return response()->json([
            'message' => self::UNAVAILABLE_MESSAGE,
            'code' => 'share_unavailable',
        ], 403);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildGuestSummary(
        string $shareReference,
        GalleryGrant $grant,
        Gallery $gallery,
        ?GalleryAccessContext $fullContext,
        ?GalleryAccessContext $personalizedContext,
        ConsentLifecycle $consents,
        FaceCollectionRepository $collections,
        FaceIndexingRepository $indexing,
        FaceSearchSessionRepository $searches,
    ): array {
        $agencyId = (string) $gallery->agency_id;
        $galleryId = (string) $gallery->id;
        $studioName = (string) (Agency::query()->where('id', $agencyId)->value('name') ?? 'Pixera Studio');
        $recognitionEnabled = config('face_recognition.enabled') === true;
        $processingApproved = app(BiometricApprovalPolicy::class)->canDispatchForGallery($agencyId, $galleryId);
        $searchAvailable = app(BiometricApprovalPolicy::class)->canSearchForGallery($agencyId, $galleryId);
        $galleryAuthorized = (bool) $gallery->face_recognition_enabled && (bool) $gallery->biometric_indexing_authorized;

        $consentActive = false;
        $collectionReady = false;
        $indexingInProgress = false;
        $latestSession = null;

        if ($personalizedContext instanceof GalleryAccessContext) {
            $consentActive = $consents->hasActiveConsent($personalizedContext);

            $providerName = (string) config('face_recognition.provider', 'fake');
            $namespace = config('face_recognition.execution.mode') === 'bounded-sandbox'
                ? trim((string) config('face_recognition.sandbox.account_namespace', ''))
                : ($providerName === 'fake'
                    ? 'fake-default'
                    : (trim((string) config('face_recognition.indexing.account_namespace', 'sightradar-default')) ?: 'sightradar-default'));

            $activeCollection = $collections->findActiveCollection($agencyId, $galleryId, $providerName, $namespace);
            $collectionReady = $recognitionEnabled
                && $processingApproved
                && $searchAvailable
                && $galleryAuthorized
                && $activeCollection !== null
                && $activeCollection->status === 'active'
                && $activeCollection->deletion_phase === 'not_deleting'
                && $activeCollection->provider_verified_at !== null;

            if ($activeCollection !== null) {
                $counts = $indexing->galleryStateCounts($agencyId, $galleryId, (int) $activeCollection->index_generation);
                $indexingInProgress = $counts['pending'] > 0 || $counts['processing'] > 0;
                $collectionReady = $collectionReady
                    && $counts['indexed'] > 0
                    && $counts['reconciliation_required'] === 0;
            }

            if ($consentActive) {
                $session = $searches->findLatestAuthorizedSession($personalizedContext);
                if ($session !== null) {
                    $latestSession = [
                        'search_session_id' => (string) $session->id,
                        'status' => (string) $session->status,
                        'reason' => $session->reason,
                        'match_count' => (int) $session->match_count,
                        'provider_truncated' => (bool) $session->provider_truncated,
                    ];
                }
            }
        }

        $fullAvailable = $fullContext !== null && (bool) $gallery->full_gallery_enabled;
        $photoCount = 0;
        $coverThumbnailUrl = null;
        if ($fullAvailable) {
            $photoCount = GalleryAsset::query()
                ->where('agency_id', $agencyId)
                ->where('gallery_id', $galleryId)
                ->where('publication_status', 'published')
                ->count();

            $cover = GalleryAsset::query()
                ->where('agency_id', $agencyId)
                ->where('gallery_id', $galleryId)
                ->where('publication_status', 'published')
                ->orderBy('sort_order')
                ->orderBy('id')
                ->first(['id', 'current_version']);

            if ($cover !== null) {
                $coverThumbnailUrl = sprintf(
                    '/api/v1/guest-shares/%s/assets/%s/thumbnail?version=%d&variant=preview&mode=full',
                    rawurlencode($shareReference),
                    rawurlencode((string) $cover->id),
                    (int) $cover->current_version,
                );
            }
        }

        return [
            'share_reference' => $shareReference,
            'studio_name' => $studioName,
            'gallery_title' => (string) $gallery->title,
            'event_date' => $gallery->event_date?->toDateString(),
            'theme' => GalleryTheme::normalize($gallery->theme ?? null),
            'photo_count' => $photoCount,
            'cover_thumbnail_url' => $coverThumbnailUrl,
            'full_gallery_available' => $fullAvailable,
            'personalized_mode_permitted' => $personalizedContext !== null,
            'download_allowed' => (bool) $grant->download_allowed,
            'watermark_required' => (bool) $grant->watermark_required,
            'expires_at' => $grant->expires_at?->toIso8601String(),
            'recognition_enabled' => $recognitionEnabled,
            'processing_approved' => $processingApproved,
            'gallery_biometric_authorized' => $galleryAuthorized,
            'search_available' => $searchAvailable,
            'collection_ready' => $collectionReady,
            'indexing_in_progress' => $indexingInProgress,
            'consent_active' => $consentActive,
            'consent_version' => (string) config('face_recognition.search.consent_version', 'v1.0-draft'),
            'threshold_approved' => (bool) config('face_recognition.search.threshold_approved', false),
            'max_selfie_bytes' => (int) config('face_recognition.search.max_selfie_bytes', 10485760),
            'default_page_size' => (int) config('face_recognition.search.default_page_size', 24),
            'latest_session' => $latestSession,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatSearchPageResponse(DeduplicatedSearchPage $page): array
    {
        return [
            'data' => array_map(static fn (array $entry): array => [
                'asset_id' => $entry['asset']->assetId,
                'asset_version' => $entry['asset']->assetVersion,
                'mime_type' => $entry['asset']->mimeType,
                'width' => $entry['asset']->width,
                'height' => $entry['asset']->height,
                'download_allowed' => $entry['asset']->downloadAllowed,
                'watermark_required' => $entry['asset']->watermarkRequired,
                'similarity_score' => round($entry['similarityScore'], 4),
            ], $page->items),
            'meta' => [
                'search_session_id' => $page->searchSessionId,
                'status' => $page->status,
                'reason' => $page->reason,
                'page' => $page->page,
                'per_page' => $page->perPage,
                'total' => $page->total,
                'has_more' => $page->hasMore,
                'provider_truncated' => $page->providerTruncated,
                'indexing_in_progress' => $page->indexingInProgress,
            ],
        ];
    }
}
