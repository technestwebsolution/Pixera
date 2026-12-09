<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Exceptions;

use RuntimeException;

final class MediaStorageProviderException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $errorCode = 'storage_provider_error',
        public readonly bool $retryable = false,
        public readonly ?int $httpStatus = null,
    ) {
        parent::__construct($message);
    }
}
