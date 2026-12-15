<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Services;

use App\Modules\FaceRecognition\Enums\RecognitionExecutionMode;
use App\Modules\FaceRecognition\Exceptions\BiometricAuthorizationException;

/** Keeps provider execution behind an explicit mode and scoped approval. */
final class BiometricApprovalPolicy
{
    public function __construct(private readonly BoundedSandboxGuard $sandboxGuard) {}

    public function executionMode(): RecognitionExecutionMode
    {
        $configuredMode = (string) config('face_recognition.execution.mode', RecognitionExecutionMode::Disabled->value);
        $mode = RecognitionExecutionMode::tryFrom($configuredMode);

        if ($mode === null) {
            throw new BiometricAuthorizationException('Face recognition execution mode is invalid.');
        }

        return $mode;
    }

    public function assertBiometricExecutionApproved(bool $useSandboxTestCollection = false): void
    {
        if (config('face_recognition.enabled') !== true) {
            throw new BiometricAuthorizationException('Face recognition is disabled.');
        }

        $mode = $this->executionMode();
        $provider = trim((string) config('face_recognition.provider', ''));

        if ($useSandboxTestCollection && $mode !== RecognitionExecutionMode::BoundedSandbox) {
            throw new BiometricAuthorizationException('A sandbox collection requires the bounded synthetic sandbox execution mode.');
        }

        if ($mode === RecognitionExecutionMode::Disabled) {
            throw new BiometricAuthorizationException('Face recognition execution is disabled.');
        }

        if ($mode === RecognitionExecutionMode::FakeProvider) {
            $testingFakeProvider = app()->environment('testing')
                && ($provider === 'fake'
                    || ($provider === 'sightradar' && config('face_recognition.execution.test_http_fake_adapter') === true));
            $localFakeProvider = app()->environment('local')
                && $provider === 'fake'
                && config('face_recognition.allow_local_fake') === true;

            if (! $testingFakeProvider && ! $localFakeProvider) {
                throw new BiometricAuthorizationException('Fake-provider execution is limited to automated tests or explicitly enabled local fake demos.');
            }

            if (config('face_recognition.sandbox.enabled') === true) {
                throw new BiometricAuthorizationException('Sandbox flags cannot be active in fake-provider execution mode.');
            }

            return;
        }

        if ($mode === RecognitionExecutionMode::BoundedSandbox) {
            if (config('face_recognition.sandbox.enabled') !== true) {
                throw new BiometricAuthorizationException('Bounded sandbox mode requires the dedicated sandbox configuration.');
            }

            if (! in_array($provider, ['sightradar'], true)) {
                throw new BiometricAuthorizationException('Bounded sandbox mode requires the explicitly configured SightRadar provider.');
            }

            $this->sandboxGuard->assertAuthorizedRunConfiguration();

            return;
        }

        if (! app()->environment('staging', 'production')) {
            throw new BiometricAuthorizationException('Approved live processing is limited to an explicitly approved staging or production runtime.');
        }

        if ($provider !== 'sightradar') {
            throw new BiometricAuthorizationException('Approved live processing requires the configured SightRadar provider.');
        }

        if (config('face_recognition.sandbox.enabled') === true) {
            throw new BiometricAuthorizationException('Sandbox authorization cannot be used for live customer processing.');
        }

        $approvalReference = trim((string) config('face_recognition.execution.live_approval_reference', ''));
        if (config('face_recognition.execution.live_approved') !== true || $approvalReference === '') {
            throw new BiometricAuthorizationException('Live biometric processing requires an explicit approval flag and reference.');
        }

        if (config('face_recognition.search.threshold_approved') !== true) {
            throw new BiometricAuthorizationException('The live recognition threshold has not been approved.');
        }

        $this->assertNoSandboxOverrides();
    }

    public function canDispatchForGallery(string $agencyId, string $galleryId): bool
    {
        try {
            $this->assertBiometricExecutionApproved();

            if ($this->executionMode() === RecognitionExecutionMode::BoundedSandbox) {
                $this->sandboxGuard->assertSandboxScope(
                    $agencyId,
                    $galleryId,
                    (string) config('face_recognition.sandbox.disposable_collection', ''),
                    (string) config('face_recognition.sandbox.account_namespace', ''),
                );
            }

            return true;
        } catch (BiometricAuthorizationException) {
            return false;
        }
    }

    public function shouldRunSingleFaceDetection(): bool
    {
        $this->assertBiometricExecutionApproved();

        if (config('face_recognition.search.selfie_detection_enabled') === true) {
            return true;
        }

        $mode = $this->executionMode();
        $provider = trim((string) config('face_recognition.provider', ''));
        $offlineTest = app()->environment('testing')
            && $mode === RecognitionExecutionMode::FakeProvider
            && ($provider === 'fake'
                || ($provider === 'sightradar' && config('face_recognition.execution.test_http_fake_adapter') === true));
        $localFake = app()->environment('local')
            && $mode === RecognitionExecutionMode::FakeProvider
            && $provider === 'fake'
            && config('face_recognition.allow_local_fake') === true;

        if ($offlineTest || $localFake) {
            return false;
        }

        throw new BiometricAuthorizationException('SightRadar selfie search requires the separately budgeted single-face detection step.');
    }

    public function canSearchForGallery(string $agencyId, string $galleryId): bool
    {
        try {
            if (! $this->canDispatchForGallery($agencyId, $galleryId)) {
                return false;
            }

            $this->shouldRunSingleFaceDetection();

            return true;
        } catch (BiometricAuthorizationException) {
            return false;
        }
    }

    /**
     * Resolve the benchmark-controlled selfie encoding without allowing it to alter live processing.
     *
     * @return array{max_edge: int, jpeg_quality: int, benchmark_variant: ?string}
     */
    public function resolveSelfieEncodingParameters(): array
    {
        $selfieVariant = config('face_recognition.search.sandbox_selfie_benchmark_variant');
        $trimmedVariant = $selfieVariant !== null ? trim((string) $selfieVariant) : '';
        $tuningAllowed = $this->isSandboxTuningAllowed();

        if ($trimmedVariant !== '' && ! $tuningAllowed) {
            throw new BiometricAuthorizationException('Sandbox-only selfie benchmark variants cannot alter ordinary live or disabled processing.');
        }

        if ($trimmedVariant !== '') {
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
        $this->assertBiometricExecutionApproved();

        $sandboxOverride = config('face_recognition.search.sandbox_threshold_override');
        if ($sandboxOverride !== null && trim((string) $sandboxOverride) !== '') {
            if (! $this->isSandboxTuningAllowed()) {
                throw new BiometricAuthorizationException('Sandbox-only threshold overrides cannot alter ordinary live processing.');
            }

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

    private function assertNoSandboxOverrides(): void
    {
        $threshold = config('face_recognition.search.sandbox_threshold_override');
        $variant = config('face_recognition.search.sandbox_selfie_benchmark_variant');

        if (($threshold !== null && trim((string) $threshold) !== '')
            || ($variant !== null && trim((string) $variant) !== '')) {
            throw new BiometricAuthorizationException('Sandbox-only threshold and encoding overrides cannot be active for live customer processing.');
        }
    }

    private function isSandboxTuningAllowed(): bool
    {
        $mode = $this->executionMode();

        return $mode === RecognitionExecutionMode::BoundedSandbox
            || ($mode === RecognitionExecutionMode::FakeProvider && app()->environment('testing'));
    }
}
