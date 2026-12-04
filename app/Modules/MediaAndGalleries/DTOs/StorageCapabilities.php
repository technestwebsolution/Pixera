<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\DTOs;

final readonly class StorageCapabilities
{
    public function __construct(
        public bool $supportsAutoFolderSync,
        public bool $supportsPushNotifications,
        public bool $supportsResumableUpload,
        public bool $supportsFolderCreation,
        public bool $supportsContentChecksum,
    ) {}
}
