<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Services;

use App\Modules\FaceRecognition\Exceptions\BiometricAuthorizationException;

/**
 * Enforces production threshold approval and blocks sandbox-only overrides from
 * activating or altering biometric indexing or search in production environments.
 */
final class BiometricApprovalPolicy
{
    public function assertBiometricExecutionApproved(bool $useSandboxTestCollection = false): void
    {
        if (! app()->environment('production')) {
            return;
        }

        if ($useSandboxTestCollection) {
            throw new BiometricAuthorizationException('Sandbox test collection overrides cannot be used in production.');
        }

        $sandboxOverride = config('face_recognition.search.sandbox_threshold_override');
        if ($sandboxOverride !== null && trim((string) $sandboxOverride) !== '') {
            throw new BiometricAuthorizationException('Sandbox-only threshold override cannot activate or alter production biometric processing.');
        }

        $selfieVariant = config('face_recognition.search.sandbox_selfie_benchmark_variant');
        if ($selfieVariant !== null && trim((string) $selfieVariant) !== '') {
            throw new BiometricAuthorizationException('Sandbox-only selfie benchmark variant cannot activate or alter production biometric processing.');
        }

        if (config('face_recognition.search.threshold_approved') !== true) {
            throw new BiometricAuthorizationException('Biometric recognition threshold configuration has not been approved for production.');
        }
    }

    /**
     * Resolve effective selfie downscale/JPEG parameters, permitting benchmark variants only outside production.
     *
     * @return array{max_edge: int, jpeg_quality: int, benchmark_variant: ?string}
     */
    public function resolveSelfieEncodingParameters(): array
    {
        $selfieVariant = config('face_recognition.search.sandbox_selfie_benchmark_variant');
        $trimmedVariant = $selfieVariant !== null ? trim((string) $selfieVariant) : '';

        if (app()->environment('production')) {
            if ($trimmedVariant !== '') {
                throw new BiometricAuthorizationException('Sandbox-only selfie benchmark variant cannot activate or alter production biometric processing.');
            }
        } elseif ($trimmedVariant !== '') {
            $variants = config('face_recognition.search.selfie_benchmark_variants', []);
            if (! is_array($variants) || ! isset($variants[$trimmedVariant]) || ! is_array($variants[$trimmedVariant])) {
                throw new BiometricAuthorizationException("Unsupported sandbox selfie benchmark variant [{$trimmedVariant}].");
            }

            $selected = $variants[$trimmedVariant];

            return [
                'max_edge' => max(256, min(2048, (int) ($selected['max_edge'] ?? 1024))),
                'jpeg_quality' => max(75, min(95, (int) ($selected['jpeg_quality'] ?? 90))),
                'benchmark_variant' => $trimmedVariant,
            ];
        }

        return [
            'max_edge' => max(256, min(2048, (int) config('face_recognition.search.selfie_max_edge', 1024))),
            'jpeg_quality' => max(75, min(95, (int) config('face_recognition.search.selfie_jpeg_quality', 90))),
            'benchmark_variant' => null,
        ];
    }

    public function resolveSearchThreshold(): float
    {
        $this->assertBiometricExecutionApproved(false);

        $sandboxOverride = config('face_recognition.search.sandbox_threshold_override');
        if (! app()->environment('production') && $sandboxOverride !== null && trim((string) $sandboxOverride) !== '') {
            if (! is_numeric($sandboxOverride)) {
                throw new BiometricAuthorizationException('Sandbox threshold override must be a finite unit interval number.');
            }
            $override = (float) $sandboxOverride;
            if (! is_finite($override) || $override < 0.0 || $override > 1.0) {
                throw new BiometricAuthorizationException('Sandbox threshold override must fall within [0.0, 1.0].');
            }

            return $override;
        }

        $threshold = (float) config('face_recognition.search.default_threshold', 0.45);
        if (! is_finite($threshold) || $threshold < 0.0 || $threshold > 1.0) {
            throw new BiometricAuthorizationException('Configured default search threshold is outside [0.0, 1.0].');
        }

        return $threshold;
    }
}
