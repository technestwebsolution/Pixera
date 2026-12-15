<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Http\Controllers;

use App\Modules\FaceRecognition\Contracts\ConsentLifecycle;
use App\Modules\FaceRecognition\Contracts\FaceCollectionRepository;
use App\Modules\FaceRecognition\Contracts\FaceIndexingRepository;
use App\Modules\FaceRecognition\Contracts\FaceSearchSessionRepository;
use App\Modules\FaceRecognition\DTOs\DeduplicatedSearchPage;
use App\Modules\FaceRecognition\Exceptions\BiometricAuthorizationException;
use App\Modules\FaceRecognition\Exceptions\FaceProviderException;
use App\Modules\FaceRecognition\Exceptions\SearchInFlightException;
use App\Modules\FaceRecognition\Exceptions\SearchReconciliationRequiredException;
use App\Modules\FaceRecognition\Exceptions\SelfieIdempotencyConflictException;
use App\Modules\FaceRecognition\Models\TemporarySelfie;
use App\Modules\FaceRecognition\Repositories\EloquentConsentLifecycle;
use App\Modules\FaceRecognition\Services\BiometricApprovalPolicy;
use App\Modules\FaceRecognition\Services\GalleryFaceSearchService;
use App\Modules\MediaAndGalleries\Contracts\GalleryAccess;
use App\Modules\MediaAndGalleries\DTOs\GalleryAccessContext;
use App\Modules\MediaAndGalleries\Enums\GalleryAccessMode;
use App\Modules\MediaAndGalleries\Exceptions\MediaAccessException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * M07 guest biometric capability endpoints: context discovery, consent grant/withdrawal,
 * temporary selfie search submission, and zero-cost paginated match retrieval.
 */
final class GuestSelfieSearchController
{
    public function context(
        Request $request,
        string $gallery,
        GalleryAccess $galleryAccess,
        ConsentLifecycle $consents,
        FaceCollectionRepository $collections,
        FaceIndexingRepository $indexing,
        FaceSearchSessionRepository $searches,
    ): JsonResponse {
        $validated = $request->validate([
            'agency_id' => ['required', 'uuid'],
        ]);

        $rawCapability = trim((string) $request->header('X-Pixera-Gallery-Token', ''));
        if ($rawCapability === '') {
            return response()->json(['message' => 'Gallery access capability credential is required.'], 401);
        }

        $agencyId = (string) $validated['agency_id'];

        $fullContext = null;
        try {
            $fullContext = $galleryAccess->authorizeByCapabilityToken($agencyId, $gallery, $rawCapability, GalleryAccessMode::Full);
        } catch (MediaAccessException) {
            $fullContext = null;
        }

        $personalizedContext = null;
        try {
            $personalizedContext = $galleryAccess->authorizeByCapabilityToken($agencyId, $gallery, $rawCapability, GalleryAccessMode::Personalized);
        } catch (MediaAccessException) {
            $personalizedContext = null;
        }

        if ($fullContext === null && $personalizedContext === null) {
            return response()->json(['message' => 'Gallery access capability is invalid, revoked, or expired.'], 403);
        }

        $meta = $galleryAccess->authorizedGalleryMetadata($agencyId, $gallery);
        $recognitionEnabled = config('face_recognition.enabled') === true;
        $processingApproved = app(BiometricApprovalPolicy::class)->canDispatchForGallery($agencyId, $gallery);
        $searchAvailable = app(BiometricApprovalPolicy::class)->canSearchForGallery($agencyId, $gallery);
        $galleryAuthorized = (bool) ($meta['face_recognition_enabled'] ?? false)
            && $meta['biometric_indexing_authorized'];

        $consentActive = false;
        $collectionReady = false;
        $indexingInProgress = false;
        $latestSession = null;

        if ($personalizedContext instanceof GalleryAccessContext) {
            $consentActive = $consents->hasActiveConsent($personalizedContext);

            $providerName = (string) config('face_recognition.provider', 'fake');
            $namespace = (string) config('face_recognition.sandbox.account_namespace', '');
            if (config('face_recognition.execution.mode') !== 'bounded-sandbox' || $namespace === '') {
                $namespace = $providerName === 'fake'
                    ? 'fake-default'
                    : (trim((string) config('face_recognition.indexing.account_namespace', 'sightradar-default')) ?: 'sightradar-default');
            }

            $activeCollection = $collections->findActiveCollection($agencyId, $gallery, $providerName, $namespace);
            $collectionReady = $recognitionEnabled
                && $processingApproved
                && $searchAvailable
                && $galleryAuthorized
                && $activeCollection !== null
                && $activeCollection->status === 'active'
                && $activeCollection->deletion_phase === 'not_deleting'
                && $activeCollection->provider_verified_at !== null;

            if ($activeCollection !== null) {
                $counts = $indexing->galleryStateCounts($agencyId, $gallery, (int) $activeCollection->index_generation);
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

        return response()->json([
            'data' => [
                'gallery_id' => $gallery,
                'gallery_title' => $meta['title'] ?? 'Gallery',
                'full_gallery_available' => $fullContext !== null && ($meta['full_gallery_enabled'] ?? false),
                'personalized_mode_permitted' => $personalizedContext !== null,
                'recognition_enabled' => $recognitionEnabled,
                'processing_approved' => $processingApproved,
                'search_available' => $searchAvailable,
                'gallery_biometric_authorized' => $galleryAuthorized,
                'collection_ready' => $collectionReady,
                'indexing_in_progress' => $indexingInProgress,
                'consent_active' => $consentActive,
                'consent_version' => (string) config('face_recognition.search.consent_version', 'v1.0-draft'),
                'threshold_approved' => (bool) config('face_recognition.search.threshold_approved', false),
                'max_selfie_bytes' => (int) config('face_recognition.search.max_selfie_bytes', 10485760),
                'default_page_size' => (int) config('face_recognition.search.default_page_size', 20),
                'latest_session' => $latestSession,
            ],
        ]);
    }

    public function grantConsent(
        Request $request,
        string $gallery,
        GalleryAccess $galleryAccess,
        EloquentConsentLifecycle $consents,
    ): JsonResponse {
        if (config('face_recognition.enabled') !== true) {
            return response()->json(['message' => 'Face recognition search is currently disabled.', 'code' => 'face_recognition_disabled'], 503);
        }

        $validated = $request->validate([
            'agency_id' => ['required', 'uuid'],
            'consent_version' => ['nullable', 'string', 'max:32'],
        ]);

        $rawCapability = trim((string) $request->header('X-Pixera-Gallery-Token', ''));
        if ($rawCapability === '') {
            return response()->json(['message' => 'Gallery access capability credential is required.'], 401);
        }

        try {
            $context = $galleryAccess->authorizeByCapabilityToken(
                agencyId: (string) $validated['agency_id'],
                galleryId: $gallery,
                rawCapability: $rawCapability,
                requestedMode: GalleryAccessMode::Personalized,
            );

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
            return response()->json(['message' => $e->getMessage(), 'code' => 'consent_unavailable'], 403);
        }
    }

    public function withdrawConsent(
        Request $request,
        string $gallery,
        GalleryAccess $galleryAccess,
        EloquentConsentLifecycle $consents,
    ): JsonResponse {
        $validated = $request->validate([
            'agency_id' => ['required', 'uuid'],
        ]);

        $rawCapability = trim((string) $request->header('X-Pixera-Gallery-Token', ''));
        if ($rawCapability === '') {
            return response()->json(['message' => 'Gallery access capability credential is required.'], 401);
        }

        try {
            $context = $galleryAccess->authorizeByCapabilityToken(
                agencyId: (string) $validated['agency_id'],
                galleryId: $gallery,
                rawCapability: $rawCapability,
                requestedMode: GalleryAccessMode::Personalized,
            );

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
            return response()->json(['message' => $e->getMessage()], 403);
        }
    }

    public function submitSearch(
        Request $request,
        string $gallery,
        GalleryAccess $galleryAccess,
        GalleryFaceSearchService $searchService,
    ): JsonResponse {
        if (config('face_recognition.enabled') !== true) {
            return response()->json(['message' => 'Face recognition search is currently disabled.', 'code' => 'face_recognition_disabled'], 503);
        }

        $uploadStartNs = hrtime(true);
        $validated = $request->validate([
            'agency_id' => ['required', 'uuid'],
            'selfie' => ['required', 'file'],
            'idempotency_key' => ['nullable', 'string', 'max:128'],
        ]);

        $rawCapability = trim((string) $request->header('X-Pixera-Gallery-Token', ''));
        if ($rawCapability === '') {
            return response()->json(['message' => 'Gallery access capability credential is required.'], 401);
        }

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
            $context = $galleryAccess->authorizeByCapabilityToken(
                agencyId: (string) $validated['agency_id'],
                galleryId: $gallery,
                rawCapability: $rawCapability,
                requestedMode: GalleryAccessMode::Personalized,
            );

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
        string $gallery,
        string $searchSession,
        GalleryAccess $galleryAccess,
        GalleryFaceSearchService $searchService,
    ): JsonResponse {
        if (config('face_recognition.enabled') !== true) {
            return response()->json(['message' => 'Face recognition search is currently disabled.', 'code' => 'face_recognition_disabled'], 503);
        }

        $validated = $request->validate([
            'agency_id' => ['required', 'uuid'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $rawCapability = trim((string) $request->header('X-Pixera-Gallery-Token', ''));
        if ($rawCapability === '') {
            return response()->json(['message' => 'Gallery access capability credential is required.'], 401);
        }

        try {
            $context = $galleryAccess->authorizeByCapabilityToken(
                agencyId: (string) $validated['agency_id'],
                galleryId: $gallery,
                rawCapability: $rawCapability,
                requestedMode: GalleryAccessMode::Personalized,
            );

            $defaultPerPage = max(1, min(50, (int) config('face_recognition.search.default_page_size', 20)));
            $page = $searchService->paginateAuthorizedMatches(
                context: $context,
                searchId: $searchSession,
                page: (int) ($validated['page'] ?? 1),
                perPage: (int) ($validated['per_page'] ?? $defaultPerPage),
            );

            return response()->json($this->formatSearchPageResponse($page));
        } catch (MediaAccessException|BiometricAuthorizationException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => 'search_session_unavailable'], 403);
        }
    }

    /**
     * Strictly strip any internal provider photo identifiers, faceprint IDs, storage keys, or raw scores beyond display use.
     *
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
