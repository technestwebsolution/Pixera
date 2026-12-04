<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\DTOs;

final readonly class StorageChangeBatch
{
    /**
     * @param  list<StorageItemDescriptor>  $items
     * @param  list<string>  $removedFileIds
     */
    public function __construct(
        public array $items,
        public array $removedFileIds,
        public ?string $nextCursor,
        public bool $hasMore,
    ) {}
}
