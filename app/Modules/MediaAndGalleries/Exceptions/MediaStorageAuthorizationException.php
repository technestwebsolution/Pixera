<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Exceptions;

use RuntimeException;

final class MediaStorageAuthorizationException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $errorCode = 'storage_authorization_failed',
        public readonly bool $requiresReconnect = true,
    ) {
        parent::__construct($message);
    }
}
