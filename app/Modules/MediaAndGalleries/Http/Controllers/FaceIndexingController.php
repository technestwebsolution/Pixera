<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Http\Controllers;

use App\Modules\FaceRecognition\Contracts\BiometricExclusionPolicy;
use App\Modules\FaceRecognition\Contracts\FaceCollectionRepository;
use App\Modules\FaceRecognition\Contracts\FaceIndexingRepository;
use App\Modules\FaceRecognition\Services\BiometricApprovalPolicy;
use App\Modules\FaceRecognition\Services\FaceCollectionManager;
use App\Modules\IdentityAndOrganizations\Contracts\AgencyWorkspace;
use App\Modules\IdentityAndOrganizations\Services\RequestMemberContext;
use App\Modules\MediaAndGalleries\Jobs\ProcessFaceIndexIntentJob;
use App\Modules\MediaAndGalleries\Models\AgencyStorageConnection;
use App\Modules\MediaAndGalleries\Models\Gallery;
use App\Modules\MediaAndGalleries\Models\GalleryAsset;
use App\Modules\MediaAndGalleries\Services\FaceIndexingIntentPreparer;
use App\Modules\MediaAndGalleries\Support\QueueRouting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Exposes gallery face-indexing progress metrics and permission-gated control actions
 * while blocking unsafe retries of ambiguous paid operations.
 */
final class FaceIndexingController
{
    public function status(
        Request $request,
        string $gallery,
        RequestMemberContext $contexts,
        FaceCollectionRepository $collections,
        FaceIndexingRepository $indexing,
    ): JsonResponse {
        $actor = $contexts->current($request);
        if ($actor === null) {
            return response()->json(['message' => 'Agency context is required.'], 409);
        }

        $galleryModel = Gallery::query()
            ->where('agency_id', $actor->agencyReference)
            ->where('id', $gallery)
            ->first();

        if ($galleryModel === null) {
            return response()->json(['message' => 'Gallery was not found.'], 404);
        }
        if ((bool) ($galleryModel->is_locked ?? false) && ! app(AgencyWorkspace::class)->isAdministrator($actor)) {
            return response()->json(['message' => 'This gallery is locked. Only an agency administrator can access it.'], 403);
        }

        $enabled = config('face_recognition.enabled') === true;
        $processingApproved = app(BiometricApprovalPolicy::class)->canDispatchForGallery(
            $actor->agencyReference,
            (string) $galleryModel->id,
        );
        $providerName = (string) config('face_recognition.provider', 'fake');
        $namespace = config('face_recognition.execution.mode') === 'bounded-sandbox'
            ? trim((string) config('face_recognition.sandbox.account_namespace', ''))
            : FaceCollectionManager::defaultNamespace($providerName);
        $activeCollection = $collections->findActiveCollection(
            $actor->agencyReference,
            (string) $galleryModel->id,
            $providerName,
            $namespace,
        );

        $activeGeneration = $activeCollection !== null ? (int) $activeCollection->index_generation : 1;
        $counts = $indexing->galleryStateCounts(
            $actor->agencyReference,
            (string) $galleryModel->id,
            $activeGeneration,
        );

        $eligibleCount = GalleryAsset::query()
            ->where('agency_id', $actor->agencyReference)
            ->where('gallery_id', $galleryModel->id)
            ->where('publication_status', 'published')
            ->where('biometric_excluded', false)
            ->count();

        $excludedAssetCount = GalleryAsset::query()
            ->where('agency_id', $actor->agencyReference)
            ->where('gallery_id', $galleryModel->id)
            ->where('biometric_excluded', true)
            ->count();

        $searchAvailable = app(BiometricApprovalPolicy::class)->canSearchForGallery(
            $actor->agencyReference,
            (string) $galleryModel->id,
        );
        $readyForSearch = $enabled
            && $processingApproved
            && $searchAvailable
            && $galleryModel->face_recognition_enabled
            && $galleryModel->biometric_indexing_authorized
            && $activeCollection !== null
            && $activeCollection->status === 'active'
            && $activeCollection->deletion_phase === 'not_deleting'
            && $activeCollection->provider_verified_at !== null
            && $counts['indexed'] > 0
            && $counts['reconciliation_required'] === 0;

        return response()->json([
            'data' => [
                'integration_enabled' => $enabled,
                'processing_approved' => $processingApproved,
                'search_available' => $searchAvailable,
                'biometric_indexing_authorized' => (bool) $galleryModel->biometric_indexing_authorized,
                'face_recognition_enabled' => (bool) $galleryModel->face_recognition_enabled,
                'indexing_paused' => (bool) $galleryModel->face_indexing_paused,
                'paused_reason' => $galleryModel->face_indexing_paused_reason,
                'gallery_indexing_ready' => $readyForSearch,
                'indexing_in_progress' => $counts['pending'] > 0 || $counts['processing'] > 0,
                'collection' => $activeCollection !== null ? [
                    'status' => $activeCollection->status,
                    'provider_verified' => $activeCollection->provider_verified_at !== null,
                ] : null,
                'counts' => [
                    'total_eligible' => $eligibleCount,
                    'pending' => $counts['pending'],
                    'processing' => $counts['processing'],
                    'indexed' => $counts['indexed'],
                    'no_faces' => $counts['no_faces'],
                    'rejected_quality' => $counts['rejected_quality'],
                    'failed' => $counts['failed'],
                    'reconciliation_required' => $counts['reconciliation_required'],
                    'excluded' => max($excludedAssetCount, $counts['excluded']),
                ],
            ],
        ]);
    }

    public function requestIndexing(
        Request $request,
        string $gallery,
        RequestMemberContext $contexts,
        FaceIndexingIntentPreparer $preparer,
        BiometricExclusionPolicy $exclusionPolicy,
        FaceIndexingRepository $indexing,
    ): JsonResponse {
        if (config('face_recognition.enabled') !== true) {
            return response()->json(['message' => 'Face recognition indexing is currently disabled.', 'code' => 'face_recognition_disabled'], 503);
        }

        $actor = $contexts->current($request);
        if ($actor === null) {
            return response()->json(['message' => 'Agency context is required.'], 409);
        }

        $galleryModel = Gallery::query()
            ->where('agency_id', $actor->agencyReference)
            ->where('id', $gallery)
            ->first();

        if ($galleryModel === null) {
            return response()->json(['message' => 'Gallery was not found.'], 404);
        }
        if ((bool) ($galleryModel->is_locked ?? false) && ! app(AgencyWorkspace::class)->isAdministrator($actor)) {
            return response()->json(['message' => 'This gallery is locked. Only an agency administrator can access it.'], 403);
        }

        if (! $galleryModel->face_recognition_enabled || ! $galleryModel->biometric_indexing_authorized) {
            return response()->json(['message' => 'Face indexing is not authorized for this gallery.', 'code' => 'biometric_unauthorized'], 403);
        }

        if (! app(BiometricApprovalPolicy::class)->canDispatchForGallery($actor->agencyReference, (string) $galleryModel->id)) {
            return response()->json([
                'message' => 'Face recognition processing is not approved for this runtime.',
                'code' => 'face_recognition_execution_unavailable',
            ], 503);
        }

        if ($galleryModel->face_indexing_paused) {
            return response()->json(['message' => 'Gallery face indexing is currently paused.', 'code' => 'indexing_paused'], 409);
        }

        $connection = $galleryModel->storage_connection_id !== null
            ? AgencyStorageConnection::query()
                ->where('agency_id', $actor->agencyReference)
                ->where('id', $galleryModel->storage_connection_id)
                ->first()
            : null;
        if ($connection === null || $connection->status !== 'active') {
            return response()->json(['message' => 'An active storage connection is required before requesting indexing.', 'code' => 'connection_inactive'], 409);
        }

        $assets = GalleryAsset::query()
            ->where('agency_id', $actor->agencyReference)
            ->where('gallery_id', $galleryModel->id)
            ->where('publication_status', 'published')
            ->where('biometric_excluded', false)
            ->get();

        $queued = 0;
        $skippedExcluded = 0;

        foreach ($assets as $asset) {
            if ($exclusionPolicy->isAssetExcludedFromIndexing($actor->agencyReference, (string) $galleryModel->id, (string) $asset->id, (int) $asset->current_version)) {
                $skippedExcluded++;

                continue;
            }

            if ($indexing->isAssetIndexTerminalOrReconciling(
                $actor->agencyReference,
                (string) $galleryModel->id,
                (string) $asset->id,
                (int) $asset->current_version,
            )) {
                continue;
            }

            $intent = $preparer->prepareForAsset(
                agencyId: $actor->agencyReference,
                gallery: $galleryModel,
                asset: $asset,
                connectionGeneration: (int) $connection->lifecycle_generation,
                reason: 'manual_indexing_request',
            );
            if ($intent !== null) {
                $queued++;
            }
        }

        return response()->json([
            'data' => [
                'queued' => $queued,
                'skipped_excluded' => $skippedExcluded,
            ],
        ], 202);
    }

    public function pause(Request $request, string $gallery, RequestMemberContext $contexts): JsonResponse
    {
        $actor = $contexts->current($request);
        if ($actor === null) {
            return response()->json(['message' => 'Agency context is required.'], 409);
        }

        $galleryModel = Gallery::query()
            ->where('agency_id', $actor->agencyReference)
            ->where('id', $gallery)
            ->first();

        if ($galleryModel === null) {
            return response()->json(['message' => 'Gallery was not found.'], 404);
        }
        if ((bool) ($galleryModel->is_locked ?? false) && ! app(AgencyWorkspace::class)->isAdministrator($actor)) {
            return response()->json(['message' => 'This gallery is locked. Only an agency administrator can access it.'], 403);
        }

        $galleryModel->forceFill([
            'face_indexing_paused' => true,
            'face_indexing_paused_reason' => 'paused_by_studio',
            'face_indexing_paused_at' => now(),
        ])->save();

        return response()->json([
            'data' => [
                'indexing_paused' => true,
                'paused_reason' => $galleryModel->face_indexing_paused_reason,
            ],
        ]);
    }

    public function resume(Request $request, string $gallery, RequestMemberContext $contexts): JsonResponse
    {
        if (config('face_recognition.enabled') !== true) {
            return response()->json(['message' => 'Face recognition indexing is currently disabled.', 'code' => 'face_recognition_disabled'], 503);
        }

        $actor = $contexts->current($request);
        if ($actor === null) {
            return response()->json(['message' => 'Agency context is required.'], 409);
        }

        $galleryModel = Gallery::query()
            ->where('agency_id', $actor->agencyReference)
            ->where('id', $gallery)
            ->first();

        if ($galleryModel === null) {
            return response()->json(['message' => 'Gallery was not found.'], 404);
        }
        if ((bool) ($galleryModel->is_locked ?? false) && ! app(AgencyWorkspace::class)->isAdministrator($actor)) {
            return response()->json(['message' => 'This gallery is locked. Only an agency administrator can access it.'], 403);
        }

        $galleryModel->forceFill([
            'face_indexing_paused' => false,
            'face_indexing_paused_reason' => null,
            'face_indexing_paused_at' => null,
        ])->save();

        return response()->json([
            'data' => [
                'indexing_paused' => false,
                'paused_reason' => null,
            ],
        ]);
    }

    public function retryFailed(
        Request $request,
        string $gallery,
        RequestMemberContext $contexts,
        FaceIndexingRepository $indexing,
        FaceIndexingIntentPreparer $preparer,
    ): JsonResponse {
        if (config('face_recognition.enabled') !== true) {
            return response()->json(['message' => 'Face recognition indexing is currently disabled.', 'code' => 'face_recognition_disabled'], 503);
        }

        $actor = $contexts->current($request);
        if ($actor === null) {
            return response()->json(['message' => 'Agency context is required.'], 409);
        }

        $galleryModel = Gallery::query()
            ->where('agency_id', $actor->agencyReference)
            ->where('id', $gallery)
            ->first();

        if ($galleryModel === null) {
            return response()->json(['message' => 'Gallery was not found.'], 404);
        }
        if ((bool) ($galleryModel->is_locked ?? false) && ! app(AgencyWorkspace::class)->isAdministrator($actor)) {
            return response()->json(['message' => 'This gallery is locked. Only an agency administrator can access it.'], 403);
        }

        if (! $galleryModel->face_recognition_enabled || ! $galleryModel->biometric_indexing_authorized || $galleryModel->face_indexing_paused) {
            return response()->json(['message' => 'Face indexing cannot retry while paused or unauthorized.', 'code' => 'indexing_unavailable'], 409);
        }

        $connection = $galleryModel->storage_connection_id !== null
            ? AgencyStorageConnection::query()
                ->where('agency_id', $actor->agencyReference)
                ->where('id', $galleryModel->storage_connection_id)
                ->first()
            : null;
        if ($connection === null || $connection->status !== 'active') {
            return response()->json(['message' => 'An active storage connection is required to retry failed indexing.', 'code' => 'connection_inactive'], 409);
        }

        // Explicitly ONLY select confirmed `failed` states; never blindly retry `reconciliation_required` ambiguous states.
        $failedStates = $indexing->listRetryableFailedAssets($actor->agencyReference, (string) $galleryModel->id);

        $retried = 0;
        foreach ($failedStates as $state) {
            $asset = GalleryAsset::query()
                ->where('agency_id', $actor->agencyReference)
                ->where('gallery_id', $galleryModel->id)
                ->where('id', $state['gallery_asset_id'])
                ->where('publication_status', 'published')
                ->where('biometric_excluded', false)
                ->first();

            if ($asset === null || (int) $asset->current_version !== $state['asset_version']) {
                continue;
            }

            $intent = $preparer->prepareForAsset(
                agencyId: $actor->agencyReference,
                gallery: $galleryModel,
                asset: $asset,
                connectionGeneration: (int) $connection->lifecycle_generation,
                reason: 'manual_retry_confirmed_failure',
            );

            if ($intent !== null) {
                if ($intent->status === 'failed') {
                    // Replace exhausted prior work intent with a fresh attempt cleanly via new intent row.
                    $intent->forceFill(['dedupe_key' => $intent->dedupe_key.':failed:'.$intent->id])->save();
                    $intent = $preparer->prepareForAsset(
                        agencyId: $actor->agencyReference,
                        gallery: $galleryModel,
                        asset: $asset,
                        connectionGeneration: (int) $connection->lifecycle_generation,
                        reason: 'manual_retry_confirmed_failure',
                    );
                }
                if ($intent !== null) {
                    $retried++;
                    ProcessFaceIndexIntentJob::dispatch($actor->agencyReference, (string) $intent->id)
                        ->onConnection(QueueRouting::connectionFor('face_index'))
                        ->onQueue(QueueRouting::queueName('face_index'));
                }
            }
        }

        $counts = $indexing->galleryStateCounts($actor->agencyReference, (string) $galleryModel->id, 0);

        return response()->json([
            'data' => [
                'retried' => $retried,
                'reconciliation_skipped' => $counts['reconciliation_required'],
            ],
        ], 202);
    }
}
