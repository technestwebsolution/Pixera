<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Exceptions;

use RuntimeException;

/** Normalized non-sensitive provider error; never embeds API keys or raw HTTP secrets. */
final class FaceProviderException extends RuntimeException
{
    public function __construct(
        public readonly string $category,
        string $message,
        public readonly int $statusCode = 0,
        public readonly ?string $providerErrorCode = null,
        public readonly bool $isAmbiguous = false,
    ) {
        parent::__construct($message);
    }

    public static function disabled(string $provider): self
    {
        return new self('disabled', sprintf('Face recognition provider [%s] is disabled.', $provider), 503);
    }

    public static function unauthorized(?string $errorCode = null): self
    {
        return new self('unauthorized', 'Face recognition provider authentication failed.', 401, $errorCode);
    }

    public static function insufficientCredits(?string $errorCode = null): self
    {
        return new self('insufficient_credits', 'Face recognition provider balance is exhausted.', 402, $errorCode);
    }

    public static function rateLimited(?string $errorCode = null): self
    {
        return new self('rate_limited', 'Face recognition provider rate limit exceeded.', 429, $errorCode);
    }

    public static function payloadTooLarge(?string $errorCode = null): self
    {
        return new self('payload_too_large', 'Image exceeds face recognition provider size limit.', 413, $errorCode);
    }

    public static function conflict(string $message, ?string $errorCode = null): self
    {
        return new self('conflict', $message, 409, $errorCode);
    }

    public static function notFound(string $message): self
    {
        return new self('not_found', $message, 404);
    }

    public static function invalidInput(string $message, ?string $errorCode = null): self
    {
        return new self('invalid_input', $message, 400, $errorCode);
    }

    public static function malformedResponse(string $message): self
    {
        return new self('malformed_response', $message, 502);
    }

    public static function contextMismatch(string $message): self
    {
        return new self('context_mismatch', $message, 502);
    }

    public static function ambiguousTimeout(string $message): self
    {
        return new self('ambiguous_timeout', $message, 504, null, true);
    }

    public static function upstream(string $message, int $statusCode = 502): self
    {
        return new self('upstream_error', $message, $statusCode);
    }
}
