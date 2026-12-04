<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\DTOs;

use App\Modules\MediaAndGalleries\DTOs\AuthorizedGalleryAsset;

final readonly class DeduplicatedSearchPage
{
    /**
     * @param  list<array{asset: AuthorizedGalleryAsset, similarityScore: float}>  $items
     */
    public function __construct(
        public array $items,
        public int $page,
        public int $perPage,
        public int $total,
        public bool $hasMore,
    ) {}
}
