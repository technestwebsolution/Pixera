<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Services\Providers;

use InvalidArgumentException;

/**
 * Verifies official SightRadar webhook signatures:
 * HMAC-SHA256(secret, "<unix-timestamp>.<raw-body>") with replay window <= 300s.
 */
final class SightRadarWebhookVerifier
{
    public function verify(
        string $rawBody,
        string $timestampHeader,
        string $signatureHeader,
        #[\SensitiveParameter] string $secret,
        ?int $nowTimestamp = null,
        int $maxSkewSeconds = 300,
    ): bool {
        if ($secret === '' || $timestampHeader === '' || $signatureHeader === '' || ctype_digit($timestampHeader) === false) {
            return false;
        }
        if ($maxSkewSeconds < 0) {
            throw new InvalidArgumentException('Max skew seconds cannot be negative.');
        }

        $now = $nowTimestamp ?? time();
        $timestamp = (int) $timestampHeader;
        if (abs($now - $timestamp) > $maxSkewSeconds) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestampHeader.'.'.$rawBody, $secret);

        return strlen($signatureHeader) === strlen($expected) && hash_equals($expected, strtolower($signatureHeader));
    }
}
