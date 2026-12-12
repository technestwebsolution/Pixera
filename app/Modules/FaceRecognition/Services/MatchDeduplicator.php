<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Services;

use App\Modules\FaceRecognition\Contracts\ConsentLifecycle;
use App\Modules\FaceRecognition\DTOs\DeduplicatedSearchPage;
use App\Modules\FaceRecognition\DTOs\FaceMatchCandidate;
use App\Modules\FaceRecognition\DTOs\FaceSearchSessionContext;
use App\Modules\FaceRecognition\DTOs\IndexedAssetMapping;
use App\Modules\FaceRecognition\Exceptions\BiometricAuthorizationException;
use App\Modules\MediaAndGalleries\Contracts\AuthorizedAssetSource;
use App\Modules\MediaAndGalleries\Contracts\GalleryAccess;
use App\Modules\MediaAndGalleries\DTOs\AuthorizedGalleryAsset;
use App\Modules\MediaAndGalleries\DTOs\GalleryAccessContext;
use App\Modules\MediaAndGalleries\Enums\GalleryAccessMode;
use InvalidArgumentException;

/**
 * Enforces M06 gallery/publication/subject/asset-version scope, M07 active consent,
 * collection/namespace/generation isolation, multi-face deduplication, and bounded pagination.
 *
 * Future Phase C+ database-backed pagination strategy:
 * Once Phase C persistence is introduced, deduplicated match rows are persisted once when the
 * search job finishes (`unique(agency_id, search_session_id, asset_id)` retaining the highest
 * similarity score), and subsequent page requests execute a single SQL keyset/offset query
 * ordered by `(similarity_score DESC, asset_id ASC)` joined against current `media_assets`
 * (`published = true` and `current_version = matched_asset_version`), avoiding reloading and
 * sorting all matches in PHP memory on every page request.
 */
final class MatchDeduplicator
{
    public function __construct(
        private readonly GalleryAccess $galleryAccess,
        private readonly AuthorizedAssetSource $assetSource,
        private readonly ConsentLifecycle $consents,
    ) {}

    /**
     * @param  list<FaceMatchCandidate>  $candidates
     * @param  array<string, IndexedAssetMapping>  $indexedMappings  Trusted collection-scoped mappings keyed by providerPhotoId
     * @return list<array{asset: AuthorizedGalleryAsset, similarityScore: float}>
     */
    public function deduplicateAndRank(
        GalleryAccessContext $context,
        FaceSearchSessionContext $session,
        array $candidates,
        array $indexedMappings,
    ): array {
        if ($context->accessMode !== GalleryAccessMode::Personalized) {
            throw new BiometricAuthorizationException('Personalized gallery mode is required for face match results.');
        }
        if ($session->agencyId !== $context->agencyId
            || $session->galleryId !== $context->galleryId
            || $session->subjectId !== $context->subjectId
            || $session->authorizationId !== $context->authorizationId
            || $session->lifecycleGeneration !== $context->lifecycleGeneration) {
            throw new BiometricAuthorizationException('Search session does not match the authorized gallery context.');
        }

        $this->galleryAccess->assertSubjectEligible($context);
        $this->consents->assertActiveConsent($context);

        /** @var array<string, array{score: float, assetVersion: int}> $bestByAsset */
        $bestByAsset = [];
        foreach ($candidates as $candidate) {
            $mapping = $indexedMappings[$candidate->providerPhotoId] ?? null;
            if (! $mapping instanceof IndexedAssetMapping || ! $this->mappingMatchesSession($mapping, $session)) {
                continue;
            }

            if (! isset($bestByAsset[$mapping->assetId]) || $candidate->similarityScore > $bestByAsset[$mapping->assetId]['score']) {
                $bestByAsset[$mapping->assetId] = [
                    'score' => $candidate->similarityScore,
                    'assetVersion' => $mapping->assetVersion,
                ];
            }
        }

        if ($bestByAsset === []) {
            return [];
        }

        $authorizedAssets = $this->assetSource->filterAuthorizedPublishedAssets($context, array_keys($bestByAsset));

        /** @var array<string, AuthorizedGalleryAsset> $authorizedById */
        $authorizedById = [];
        foreach ($authorizedAssets as $asset) {
            // Reject foreign tenant/gallery assets and stale asset versions after photo modification.
            if ($asset->agencyId === $context->agencyId
                && $asset->galleryId === $context->galleryId
                && $asset->assetVersion === ($bestByAsset[$asset->assetId]['assetVersion'] ?? -1)) {
                $authorizedById[$asset->assetId] = $asset;
            }
        }

        /** @var list<array{asset: AuthorizedGalleryAsset, similarityScore: float}> $ranked */
        $ranked = [];
        foreach ($bestByAsset as $assetId => $matchInfo) {
            if (isset($authorizedById[$assetId])) {
                $ranked[] = ['asset' => $authorizedById[$assetId], 'similarityScore' => $matchInfo['score']];
            }
        }

        usort(
            $ranked,
            static function (array $left, array $right): int {
                $scoreCmp = $right['similarityScore'] <=> $left['similarityScore'];

                return $scoreCmp !== 0 ? $scoreCmp : strcmp($left['asset']->assetId, $right['asset']->assetId);
            },
        );

        return $ranked;
    }

    /**
     * @param  list<FaceMatchCandidate>  $candidates
     * @param  array<string, IndexedAssetMapping>  $indexedMappings  Trusted collection-scoped mappings keyed by providerPhotoId
     */
    public function buildAuthorizedPage(
        GalleryAccessContext $context,
        FaceSearchSessionContext $session,
        array $candidates,
        array $indexedMappings,
        int $page = 1,
        int $perPage = 20,
    ): DeduplicatedSearchPage {
        if ($page < 1 || $perPage < 1 || $perPage > 50) {
            throw new InvalidArgumentException('Invalid pagination bounds.');
        }

        $ranked = $this->deduplicateAndRank($context, $session, $candidates, $indexedMappings);

        if ($ranked === []) {
            return new DeduplicatedSearchPage([], $page, $perPage, 0, false);
        }

        $total = count($ranked);
        $offset = ($page - 1) * $perPage;
        $slice = array_slice($ranked, $offset, $perPage);

        return new DeduplicatedSearchPage(
            items: $slice,
            page: $page,
            perPage: $perPage,
            total: $total,
            hasMore: ($offset + count($slice)) < $total,
        );
    }

    private function mappingMatchesSession(IndexedAssetMapping $mapping, FaceSearchSessionContext $session): bool
    {
        return $mapping->agencyId === $session->agencyId
            && $mapping->galleryId === $session->galleryId
            && $mapping->provider === $session->provider
            && $mapping->providerAccountNamespace === $session->providerAccountNamespace
            && $mapping->collectionId === $session->collectionId
            && $mapping->indexGeneration === $session->indexGeneration;
    }
}
