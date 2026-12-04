<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Repositories;

use App\Modules\FaceRecognition\Contracts\ConsentLifecycle;
use App\Modules\FaceRecognition\Contracts\FaceCollectionRepository;
use App\Modules\FaceRecognition\Contracts\FaceSearchSessionRepository;
use App\Modules\FaceRecognition\DTOs\DeduplicatedSearchPage;
use App\Modules\FaceRecognition\DTOs\FaceSearchSessionContext;
use App\Modules\FaceRecognition\DTOs\IndexedAssetMapping;
use App\Modules\FaceRecognition\Enums\FaceSearchReason;
use App\Modules\FaceRecognition\Enums\FaceSearchStatus;
use App\Modules\FaceRecognition\Exceptions\BiometricAuthorizationException;
use App\Modules\FaceRecognition\Models\BiometricConsent;
use App\Modules\FaceRecognition\Models\FaceCollection;
use App\Modules\FaceRecognition\Models\FaceSearchMatch;
use App\Modules\FaceRecognition\Models\FaceSearchSession;
use App\Modules\FaceRecognition\Models\TemporarySelfie;
use App\Modules\FaceRecognition\Services\MatchDeduplicator;
use App\Modules\MediaAndGalleries\Contracts\AuthorizedAssetSource;
use App\Modules\MediaAndGalleries\DTOs\AuthorizedGalleryAsset;
use App\Modules\MediaAndGalleries\DTOs\GalleryAccessContext;
use App\Modules\MediaAndGalleries\Enums\GalleryAccessMode;
use App\Modules\MediaAndGalleries\Services\PrivateMediaValidator;
use DateTimeImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class EloquentFaceSearchSessionRepository implements FaceSearchSessionRepository
{
    public function __construct(
        private readonly ConsentLifecycle $consents,
        private readonly FaceCollectionRepository $collections,
        private readonly PrivateMediaValidator $mediaValidator,
        private readonly MatchDeduplicator $deduplicator,
        private readonly AuthorizedAssetSource $assetSource,
    ) {}

    public function stageTemporarySelfie(
        GalleryAccessContext $context,
        string $disk,
        string $relativePath,
        ?DateTimeImmutable $expiresAt = null,
    ): TemporarySelfie {
        $this->consents->assertActiveConsent($context);

        $maxSelfieBytes = (int) config('face_recognition.search.max_selfie_bytes', 10485760);
        $validated = $this->mediaValidator->validateImageFile($disk, $relativePath, $maxSelfieBytes);
        $fullPath = $this->mediaValidator->resolveContainedPath($disk, $relativePath);
        $checksum = hash_file('sha256', $fullPath);
        if ($checksum === false) {
            throw new BiometricAuthorizationException('Unable to verify temporary selfie digest.');
        }

        $consent = $this->requireActiveConsentRecord($context);

        return TemporarySelfie::query()->create([
            'agency_id' => $context->agencyId,
            'gallery_id' => $context->galleryId,
            'subject_id' => $context->subjectId,
            'consent_id' => $consent->id,
            'disk' => $disk,
            'storage_path' => $relativePath,
            'mime_type' => $validated['mime_type'],
            'byte_size' => $validated['byte_size'],
            'width' => $validated['width'],
            'height' => $validated['height'],
            'content_checksum' => $checksum,
            'status' => 'staged',
            'expires_at' => $expiresAt ?? now()->addMinutes(15),
        ]);
    }

    public function createOrFindSession(
        GalleryAccessContext $context,
        string $collectionId,
        string $idempotencyKey,
        ?string $temporarySelfieId = null,
        ?DateTimeImmutable $expiresAt = null,
    ): FaceSearchSession {
        $this->consents->assertActiveConsent($context);

        $existing = FaceSearchSession::query()
            ->where('agency_id', $context->agencyId)
            ->where('gallery_id', $context->galleryId)
            ->where('subject_id', $context->subjectId)
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $consent = $this->requireActiveConsentRecord($context);

        $collection = FaceCollection::query()
            ->where('agency_id', $context->agencyId)
            ->where('gallery_id', $context->galleryId)
            ->where('id', $collectionId)
            ->where('status', 'active')
            ->first();

        if ($collection === null) {
            throw new BiometricAuthorizationException('Active gallery face collection is unavailable.');
        }

        if ($temporarySelfieId !== null) {
            $selfie = TemporarySelfie::query()
                ->where('agency_id', $context->agencyId)
                ->where('gallery_id', $context->galleryId)
                ->where('subject_id', $context->subjectId)
                ->where('id', $temporarySelfieId)
                ->where('status', 'staged')
                ->first();

            if ($selfie === null) {
                throw new BiometricAuthorizationException('Temporary selfie does not belong to authorized subject or was purged.');
            }
        }

        $ttlSeconds = (int) config('face_recognition.search.result_ttl_seconds', 86400);

        try {
            return FaceSearchSession::query()->create([
                'agency_id' => $context->agencyId,
                'gallery_id' => $context->galleryId,
                'subject_id' => $context->subjectId,
                'grant_id' => $context->authorizationId,
                'consent_id' => $consent->id,
                'collection_id' => $collection->id,
                'temporary_selfie_id' => $temporarySelfieId,
                'provider' => (string) $collection->provider,
                'provider_account_namespace' => (string) $collection->provider_account_namespace,
                'index_generation' => (int) $collection->index_generation,
                'lifecycle_generation' => $context->lifecycleGeneration,
                'idempotency_key' => $idempotencyKey,
                'status' => FaceSearchStatus::Queued->value,
                'expires_at' => $expiresAt ?? now()->addSeconds($ttlSeconds),
            ]);
        } catch (QueryException) {
            return FaceSearchSession::query()
                ->where('agency_id', $context->agencyId)
                ->where('gallery_id', $context->galleryId)
                ->where('subject_id', $context->subjectId)
                ->where('idempotency_key', $idempotencyKey)
                ->firstOrFail();
        }
    }

    public function completeWithDeduplicatedMatches(
        GalleryAccessContext $context,
        string $searchSessionId,
        FaceSearchStatus $status,
        ?FaceSearchReason $reason,
        array $candidates,
    ): FaceSearchSession {
        $this->consents->assertActiveConsent($context);

        return DB::transaction(function () use ($context, $searchSessionId, $status, $reason, $candidates): FaceSearchSession {
            $session = FaceSearchSession::query()
                ->where('agency_id', $context->agencyId)
                ->where('gallery_id', $context->galleryId)
                ->where('subject_id', $context->subjectId)
                ->where('grant_id', $context->authorizationId)
                ->where('id', $searchSessionId)
                ->first();

            if ($session === null) {
                throw new BiometricAuthorizationException('Face search session was not found for authorized subject.');
            }

            $collection = FaceCollection::query()
                ->where('agency_id', $context->agencyId)
                ->where('gallery_id', $context->galleryId)
                ->where('id', $session->collection_id)
                ->where('status', 'active')
                ->first();

            if ($collection === null || (int) $collection->index_generation !== (int) $session->index_generation) {
                throw new BiometricAuthorizationException('Face search session belongs to a stale index generation.');
            }

            $sessionContext = new FaceSearchSessionContext(
                searchSessionId: (string) $session->id,
                agencyId: (string) $session->agency_id,
                galleryId: (string) $session->gallery_id,
                subjectId: (string) $session->subject_id,
                authorizationId: (string) $session->grant_id,
                provider: (string) $session->provider,
                providerAccountNamespace: (string) $session->provider_account_namespace,
                collectionId: (string) $session->collection_id,
                indexGeneration: (int) $session->index_generation,
                lifecycleGeneration: (int) $session->lifecycle_generation,
            );

            /** @var array<string, IndexedAssetMapping> $mappings */
            $mappings = [];
            foreach ($candidates as $candidate) {
                if (isset($mappings[$candidate->providerPhotoId])) {
                    continue;
                }

                $resolved = $this->collections->resolveIndexedAssetMapping(
                    provider: (string) $collection->provider,
                    providerAccountNamespace: (string) $collection->provider_account_namespace,
                    externalCollectionId: (string) $collection->external_collection_id,
                    providerPhotoId: $candidate->providerPhotoId,
                );

                if ($resolved !== null && $resolved->collectionId === (string) $collection->id) {
                    $mappings[$candidate->providerPhotoId] = $resolved;
                }
            }

            $deduplicated = $this->deduplicator->buildAuthorizedPage(
                context: $context,
                session: $sessionContext,
                candidates: $candidates,
                indexedMappings: $mappings,
                page: 1,
                perPage: 50,
            );

            $rank = 1;
            $deduplicatedCount = 0;
            foreach ($deduplicated->items as $entry) {
                /** @var AuthorizedGalleryAsset $asset */
                $asset = $entry['asset'];
                $score = $entry['similarityScore'];

                FaceSearchMatch::query()->updateOrCreate(
                    [
                        'agency_id' => $context->agencyId,
                        'search_session_id' => $session->id,
                        'gallery_asset_id' => $asset->assetId,
                    ],
                    [
                        'gallery_id' => $context->galleryId,
                        'matched_asset_version' => $asset->assetVersion,
                        'similarity_score' => $score,
                        'rank_order' => $rank++,
                    ],
                );
                $deduplicatedCount++;
            }

            $session->forceFill([
                'status' => $status->value,
                'reason' => $reason?->value,
                'match_count' => $deduplicatedCount,
                'completed_at' => now(),
            ])->save();

            if ($session->temporary_selfie_id !== null) {
                TemporarySelfie::query()
                    ->where('agency_id', $context->agencyId)
                    ->where('id', $session->temporary_selfie_id)
                    ->where('status', 'staged')
                    ->update([
                        'status' => 'consumed',
                        'updated_at' => now(),
                    ]);
            }

            return $session->fresh();
        });
    }

    public function paginateAuthorizedMatches(
        GalleryAccessContext $context,
        string $searchSessionId,
        int $page = 1,
        int $perPage = 20,
    ): DeduplicatedSearchPage {
        if ($page < 1 || $perPage < 1 || $perPage > 50) {
            throw new InvalidArgumentException('Invalid search result pagination bounds.');
        }

        if ($context->accessMode !== GalleryAccessMode::Personalized) {
            throw new BiometricAuthorizationException('Personalized gallery mode is required for face match pagination.');
        }

        $this->consents->assertActiveConsent($context);

        $session = FaceSearchSession::query()
            ->where('agency_id', $context->agencyId)
            ->where('gallery_id', $context->galleryId)
            ->where('subject_id', $context->subjectId)
            ->where('grant_id', $context->authorizationId)
            ->where('id', $searchSessionId)
            ->first();

        if ($session === null) {
            throw new BiometricAuthorizationException('Face search session does not belong to authorized subject.');
        }

        if ((int) $session->lifecycle_generation !== $context->lifecycleGeneration) {
            throw new BiometricAuthorizationException('Face search session belongs to a retired lifecycle generation.');
        }

        if ($session->expires_at !== null && $session->expires_at->lessThanOrEqualTo(now())) {
            throw new BiometricAuthorizationException('Face search session has expired.');
        }

        $activeCollection = FaceCollection::query()
            ->where('agency_id', $context->agencyId)
            ->where('gallery_id', $context->galleryId)
            ->where('id', $session->collection_id)
            ->where('status', 'active')
            ->first();

        if ($activeCollection === null || (int) $activeCollection->index_generation !== (int) $session->index_generation) {
            throw new BiometricAuthorizationException('Face search session belongs to a stale index generation.');
        }

        // Database-backed bounded query joining current published assets on exact matched_asset_version.
        $baseQuery = FaceSearchMatch::query()
            ->select([
                'face_search_matches.gallery_asset_id',
                'face_search_matches.matched_asset_version',
                'face_search_matches.similarity_score',
                'face_search_matches.rank_order',
                'gallery_assets.storage_object_id',
            ])
            ->join('gallery_assets', function ($join) use ($context): void {
                $join->on('gallery_assets.id', '=', 'face_search_matches.gallery_asset_id')
                    ->on('gallery_assets.agency_id', '=', 'face_search_matches.agency_id')
                    ->on('gallery_assets.gallery_id', '=', 'face_search_matches.gallery_id')
                    ->on('gallery_assets.current_version', '=', 'face_search_matches.matched_asset_version')
                    ->where('gallery_assets.agency_id', '=', $context->agencyId)
                    ->where('gallery_assets.gallery_id', '=', $context->galleryId)
                    ->where('gallery_assets.publication_status', '=', 'published');
            })
            ->where('face_search_matches.agency_id', $context->agencyId)
            ->where('face_search_matches.gallery_id', $context->galleryId)
            ->where('face_search_matches.search_session_id', $session->id);

        $total = (int) (clone $baseQuery)->count();
        $offset = ($page - 1) * $perPage;

        $rows = (clone $baseQuery)
            ->orderByDesc('face_search_matches.similarity_score')
            ->orderBy('face_search_matches.rank_order')
            ->orderBy('face_search_matches.gallery_asset_id')
            ->offset($offset)
            ->limit($perPage)
            ->get();

        $assetIds = [];
        foreach ($rows as $row) {
            $assetIds[] = (string) $row->gallery_asset_id;
        }

        $authorizedMap = [];
        foreach ($this->assetSource->filterAuthorizedPublishedAssets($context, $assetIds) as $authorizedAsset) {
            $authorizedMap[$authorizedAsset->assetId] = $authorizedAsset;
        }

        $items = [];
        foreach ($rows as $row) {
            $assetId = (string) $row->gallery_asset_id;
            if (! isset($authorizedMap[$assetId])) {
                continue;
            }
            $asset = $authorizedMap[$assetId];
            if ($asset->assetVersion !== (int) $row->matched_asset_version) {
                continue;
            }

            $items[] = [
                'asset' => $asset,
                'similarityScore' => (float) $row->similarity_score,
            ];
        }

        return new DeduplicatedSearchPage(
            items: $items,
            page: $page,
            perPage: $perPage,
            total: $total,
            hasMore: ($offset + count($items)) < $total,
        );
    }

    private function requireActiveConsentRecord(GalleryAccessContext $context): BiometricConsent
    {
        $consent = BiometricConsent::query()
            ->where('agency_id', $context->agencyId)
            ->where('gallery_id', $context->galleryId)
            ->where('subject_id', $context->subjectId)
            ->where('grant_id', $context->authorizationId)
            ->where('lifecycle_generation', $context->lifecycleGeneration)
            ->where('status', 'granted')
            ->whereNull('withdrawn_at')
            ->first();

        if ($consent === null) {
            throw new BiometricAuthorizationException('Active biometric consent record was not found.');
        }

        return $consent;
    }
}
