<?php

declare(strict_types=1);

namespace Tests\Fakes\MediaAndGalleries;

use App\Modules\MediaAndGalleries\Contracts\AuthorizedAssetSource;
use App\Modules\MediaAndGalleries\DTOs\AuthorizedGalleryAsset;
use App\Modules\MediaAndGalleries\DTOs\AuthorizedGalleryPage;
use App\Modules\MediaAndGalleries\DTOs\GalleryAccessContext;
use App\Modules\MediaAndGalleries\DTOs\IndexableAssetDescriptor;
use App\Modules\MediaAndGalleries\DTOs\PrivateAssetHandle;
use App\Modules\MediaAndGalleries\Exceptions\MediaAccessException;
use RuntimeException;

final class InMemoryAuthorizedAssetSource implements AuthorizedAssetSource
{
    /** @var array<string, list<IndexableAssetDescriptor>> */
    private array $indexable = [];

    /** @var array<string, AuthorizedGalleryAsset> */
    private array $publishedAssets = [];

    public function seedIndexable(IndexableAssetDescriptor $asset): void
    {
        $this->indexable[$asset->agencyId.'|'.$asset->galleryId][] = $asset;
    }

    public function seedPublished(AuthorizedGalleryAsset $asset): void
    {
        $this->publishedAssets[$asset->agencyId.'|'.$asset->galleryId.'|'.$asset->assetId] = $asset;
    }

    public function unpublish(string $agencyId, string $galleryId, string $assetId): void
    {
        unset($this->publishedAssets[$agencyId.'|'.$galleryId.'|'.$assetId]);
    }

    public function listIndexableAssets(string $agencyId, string $galleryId, int $offset, int $limit): array
    {
        return array_slice($this->indexable[$agencyId.'|'.$galleryId] ?? [], $offset, $limit);
    }

    public function openPrivateStream(string $agencyId, string $galleryId, string $assetId, int $assetVersion): PrivateAssetHandle
    {
        throw new RuntimeException('Synthetic stream handle not seeded.');
    }

    public function paginatePublishedAssets(GalleryAccessContext $context, int $page = 1, int $perPage = 20): AuthorizedGalleryPage
    {
        $prefix = $context->agencyId.'|'.$context->galleryId.'|';
        $matching = [];
        foreach ($this->publishedAssets as $key => $asset) {
            if (str_starts_with($key, $prefix)) {
                $matching[] = $asset;
            }
        }
        usort($matching, static fn (AuthorizedGalleryAsset $a, AuthorizedGalleryAsset $b): int => strcmp($a->assetId, $b->assetId));

        $total = count($matching);
        $offset = ($page - 1) * $perPage;
        $slice = array_slice($matching, $offset, $perPage);

        return new AuthorizedGalleryPage(
            items: $slice,
            page: $page,
            perPage: $perPage,
            total: $total,
            hasMore: ($offset + count($slice)) < $total,
        );
    }

    public function filterAuthorizedPublishedAssets(GalleryAccessContext $context, array $assetIds): array
    {
        $authorized = [];
        foreach ($assetIds as $assetId) {
            $key = $context->agencyId.'|'.$context->galleryId.'|'.$assetId;
            if (isset($this->publishedAssets[$key])) {
                $authorized[] = $this->publishedAssets[$key];
            }
        }

        return $authorized;
    }

    public function assertAssetEligibleForBiometricIndexing(
        string $agencyId,
        string $galleryId,
        string $assetId,
        int $assetVersion,
    ): void {
        foreach ($this->indexable[$agencyId.'|'.$galleryId] ?? [] as $asset) {
            if ($asset->assetId === $assetId && $asset->assetVersion === $assetVersion) {
                return;
            }
        }

        throw new MediaAccessException('Synthetic asset version is not eligible for biometric indexing.');
    }
}
