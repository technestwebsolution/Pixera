<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Exceptions;

use RuntimeException;

final class SearchReconciliationRequiredException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?string $searchSessionId = null,
        public readonly ?string $sessionStatus = null,
    ) {
        parent::__construct($message);
    }
}
