<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Console;

use App\Modules\FaceRecognition\Exceptions\FaceProviderException;
use App\Modules\FaceRecognition\Services\FaceProviderConcurrencyGovernor;
use App\Modules\FaceRecognition\Services\Providers\SightRadarAdapter;
use Illuminate\Console\Command;
use Illuminate\Http\Client\Factory as HttpFactory;
use Throwable;

/**
 * Narrowly scoped, read-only SightRadar connectivity & wallet balance probe.
 * Operates independently of biometric indexing/search flags when explicitly authorized
 * with --authorize-live-readonly outside production environments.
 */
final class VerifyFaceProviderConnectivityCommand extends Command
{
    public const string OFFICIAL_ORIGIN = 'https://api.sightradar.com';

    protected $signature = 'face:verify-connectivity
        {--dry-run : Validate configuration and official endpoint offline without performing any HTTP request}
        {--authorize-live-readonly : Explicitly authorize read-only GET /readyz and GET /v1/wallet calls}';

    protected $description = 'Safely verify read-only SightRadar API connectivity and wallet balance without paid operations';

    public function handle(FaceProviderConcurrencyGovernor $governor, HttpFactory $http): int
    {
        if (app()->environment('production')) {
            $this->error('Read-only developer connectivity probing is forbidden in production environments.');

            return self::FAILURE;
        }

        $providerName = trim((string) config('face_recognition.provider', 'fake')) ?: 'fake';
        $rawOrigin = trim((string) config('services.sightradar.base_url', ''));
        $normalizedOrigin = rtrim($rawOrigin, '/');
        $credential = config('services.sightradar.api_key');
        $credentialPresent = is_string($credential) && trim($credential) !== '';
        $originValid = $normalizedOrigin === self::OFFICIAL_ORIGIN;
        $namespace = trim((string) config('face_recognition.indexing.account_namespace', 'sightradar-default')) ?: 'sightradar-default';

        if ($this->option('dry-run')) {
            $this->line((string) json_encode([
                'mode' => 'dry_run',
                'provider' => $providerName,
                'official_origin_valid' => $originValid,
                'endpoint' => $originValid ? self::OFFICIAL_ORIGIN.'/v1/wallet' : 'invalid_origin',
                'credential_present' => $credentialPresent,
                'face_recognition_enabled' => (bool) config('face_recognition.enabled', false),
                'face_recognition_webhook_enabled' => (bool) config('face_recognition.webhook_enabled', false),
                'media_google_drive_enabled' => (bool) config('media.google_drive.enabled', false),
                'live_network_executed' => false,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return $providerName === 'sightradar' && $originValid && $credentialPresent
                ? self::SUCCESS
                : self::FAILURE;
        }

        if (! $this->option('authorize-live-readonly')) {
            $this->error('Live read-only verification requires --authorize-live-readonly (or use --dry-run offline).');

            return self::FAILURE;
        }

        if ($providerName !== 'sightradar') {
            $this->error('Live connectivity verification rejects fake/non-SightRadar providers.');

            return self::FAILURE;
        }

        if (! $originValid) {
            $this->error(sprintf('Configured SightRadar base URL must match the exact official origin [%s].', self::OFFICIAL_ORIGIN));

            return self::FAILURE;
        }

        if (! $credentialPresent) {
            $this->error('SightRadar API credential is not configured in the private environment.');

            return self::FAILURE;
        }

        $connectTimeout = max(1, min(15, (int) config('services.sightradar.connect_timeout', 5)));
        $timeout = max(2, min(30, (int) config('services.sightradar.timeout', 15)));

        $adapter = new SightRadarAdapter(
            http: $http,
            baseUrl: self::OFFICIAL_ORIGIN,
            credential: (string) $credential,
            connectTimeout: $connectTimeout,
            timeout: $timeout,
            governor: $governor,
            accountNamespace: $namespace,
        );

        $permit = null;
        $startedNs = hrtime(true);

        try {
            $permit = $governor->acquirePermit('sightradar', $namespace, 'headroom');

            $ready = $adapter->healthCheck();
            if (! $ready) {
                $latencyMs = round((hrtime(true) - $startedNs) / 1_000_000, 2);
                $this->line((string) json_encode([
                    'mode' => 'live_read_only',
                    'provider' => 'sightradar',
                    'origin' => self::OFFICIAL_ORIGIN,
                    'available' => false,
                    'authenticated' => false,
                    'http_status' => 503,
                    'charges_credits' => 0,
                    'latency_ms' => $latencyMs,
                    'error' => 'SightRadar readiness endpoint (/readyz) returned unhealthy status.',
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

                return self::FAILURE;
            }

            $wallet = $adapter->usageAndBalance();
            $latencyMs = round((hrtime(true) - $startedNs) / 1_000_000, 2);

            if ($wallet->creditsRemaining === null) {
                $this->error('SightRadar wallet verification did not return balance_credits.');

                return self::FAILURE;
            }

            $this->line((string) json_encode([
                'mode' => 'live_read_only',
                'provider' => 'sightradar',
                'origin' => self::OFFICIAL_ORIGIN,
                'available' => true,
                'authenticated' => true,
                'http_status' => 200,
                'balance_credits' => $wallet->creditsRemaining,
                'estimated_usd' => number_format($wallet->creditsRemaining * 0.00001, 5, '.', ''),
                'charges_credits' => 0,
                'latency_ms' => $latencyMs,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        } catch (FaceProviderException $e) {
            $latencyMs = round((hrtime(true) - $startedNs) / 1_000_000, 2);
            $this->line((string) json_encode([
                'mode' => 'live_read_only',
                'provider' => 'sightradar',
                'origin' => self::OFFICIAL_ORIGIN,
                'available' => $e->statusCode !== 0 && $e->statusCode !== 504,
                'authenticated' => ! in_array($e->statusCode, [401, 403], true),
                'http_status' => $e->statusCode > 0 ? $e->statusCode : null,
                'charges_credits' => 0,
                'latency_ms' => $latencyMs,
                'error' => $this->sanitizeMessage($e->getMessage(), (string) $credential),
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return self::FAILURE;
        } catch (Throwable $e) {
            $this->error('Connectivity probe aborted: '.$this->sanitizeMessage($e->getMessage(), (string) $credential));

            return self::FAILURE;
        } finally {
            if ($permit !== null) {
                $governor->releasePermit($permit);
            }
        }
    }

    private function sanitizeMessage(string $message, string $credential): string
    {
        $cleaned = str_replace($credential, '[REDACTED]', $message);
        $cleaned = preg_replace('/Bearer\s+[A-Za-z0-9._\-]+/i', 'Bearer [REDACTED]', $cleaned) ?? $cleaned;

        return substr($cleaned, 0, 240);
    }
}
