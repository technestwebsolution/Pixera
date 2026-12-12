<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\DTOs;

final readonly class AuthorizedGalleryPage
{
    /**
     * @param  list<AuthorizedGalleryAsset>  $items
     */
    public function __construct(
        public array $items,
        public int $page,
        public int $perPage,
        public int $total,
        public bool $hasMore,
    ) {}
}
