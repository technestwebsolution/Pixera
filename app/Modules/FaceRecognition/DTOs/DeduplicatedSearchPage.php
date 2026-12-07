<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\DTOs;

use App\Modules\MediaAndGalleries\DTOs\AuthorizedGalleryAsset;

final readonly class DeduplicatedSearchPage
{
    /**
     * @param  list<array{asset: AuthorizedGalleryAsset, similarityScore: float}>  $items
     * @param  array<string, int|float>  $timingMetrics
     */
    public function __construct(
        public array $items,
        public int $page,
        public int $perPage,
        public int $total,
        public bool $hasMore,
        public ?string $searchSessionId = null,
        public ?string $status = null,
        public ?string $reason = null,
        public ?string $modelVersion = null,
        public ?string $thresholdConfigVersion = null,
        public bool $providerTruncated = false,
        public bool $indexingInProgress = false,
        public array $timingMetrics = [],
    ) {}
}
