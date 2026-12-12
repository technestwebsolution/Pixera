<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Console;

use GuzzleHttp\Handler\CurlHandler;
use GuzzleHttp\TransferStats;
use GuzzleHttp\TransportSharing;
use Illuminate\Console\Command;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Collection;
use ReflectionProperty;
use Throwable;

/**
 * Unauthenticated, zero-charge readiness probe measuring cold vs. reused HTTPS transfer stages
 * (DNS, TCP, TLS, request prep, TTFB, total) against SightRadar /readyz without requiring or
 * transmitting any API credential.
 */
final class DiagnoseFaceProviderLatencyCommand extends Command
{
    protected $signature = 'face:diagnose-latency
        {--requests=3 : Number of sequential GET /readyz probes (1st cold, subsequent warm; max 5)}
        {--dry-run : Report probe plan without performing any network requests}';

    protected $description = 'Measure cold and reused HTTPS transfer timings against SightRadar GET /readyz without credentials or charges';

    public function handle(HttpFactory $http): int
    {
        $requests = max(1, min(5, (int) $this->option('requests')));
        $origin = VerifyFaceProviderConnectivityCommand::OFFICIAL_ORIGIN;
        $configuredOrigin = rtrim(trim((string) config('services.sightradar.base_url', $origin)), '/');

        if ($configuredOrigin !== $origin) {
            $this->error(sprintf('Latency diagnostics only target the exact official origin [%s].', $origin));

            return self::FAILURE;
        }

        if ($this->option('dry-run')) {
            $this->line((string) json_encode([
                'mode' => 'dry_run',
                'endpoint' => $origin.'/readyz',
                'requests_planned' => $requests,
                'uses_credentials' => false,
                'charges_credits' => 0,
                'os_family' => PHP_OS_FAMILY,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }

        $hasFakeStubs = $this->hasFakeStubs($http);
        $warmHandler = new CurlHandler([
            'max_idle_handles' => 3,
            'transport_sharing' => TransportSharing::HANDLER_PREFER,
        ]);
        $connectTimeout = max(1, min(10, (int) config('services.sightradar.connect_timeout', 5)));
        $timeout = max(2, min(20, (int) config('services.sightradar.timeout', 15)));
        $httpVersion = defined('CURL_HTTP_VERSION_2TLS') ? '2.0' : '1.1';

        $probes = [];
        for ($i = 1; $i <= $requests; $i++) {
            $isCold = $i === 1;
            $captured = [];
            $curlOptions = [
                CURLOPT_FORBID_REUSE => $isCold,
                CURLOPT_FRESH_CONNECT => $isCold,
            ];

            $options = [
                'allow_redirects' => false,
                'verify' => true,
                'version' => $httpVersion,
                'curl' => $curlOptions,
                'on_stats' => static function (TransferStats $stats) use (&$captured): void {
                    $h = $stats->getHandlerStats();
                    if ($h === []) {
                        $captured = [
                            'total_ms' => round($stats->getTransferTime() * 1000, 2),
                            'connection_reused' => null,
                        ];

                        return;
                    }

                    $dnsS = max(0.0, isset($h['namelookup_time_us']) ? ((float) $h['namelookup_time_us']) / 1_000_000 : (float) ($h['namelookup_time'] ?? 0.0));
                    $connS = max($dnsS, isset($h['connect_time_us']) ? ((float) $h['connect_time_us']) / 1_000_000 : (float) ($h['connect_time'] ?? $dnsS));
                    $appS = max($connS, isset($h['appconnect_time_us']) ? ((float) $h['appconnect_time_us']) / 1_000_000 : (float) ($h['appconnect_time'] ?? $connS));
                    $preS = max($appS, isset($h['pretransfer_time_us']) ? ((float) $h['pretransfer_time_us']) / 1_000_000 : (float) ($h['pretransfer_time'] ?? $appS));
                    $startS = max($preS, isset($h['starttransfer_time_us']) ? ((float) $h['starttransfer_time_us']) / 1_000_000 : (float) ($h['starttransfer_time'] ?? $preS));
                    $totalS = max($startS, isset($h['total_time_us']) ? ((float) $h['total_time_us']) / 1_000_000 : (float) ($h['total_time'] ?? $stats->getTransferTime()));
                    $numConn = isset($h['num_connects']) ? (int) $h['num_connects'] : null;
                    $connUs = isset($h['connect_time_us']) ? (int) $h['connect_time_us'] : (int) round($connS * 1_000_000);
                    $appUs = isset($h['appconnect_time_us']) ? (int) $h['appconnect_time_us'] : (int) round($appS * 1_000_000);
                    $totalUs = isset($h['total_time_us']) ? (int) $h['total_time_us'] : (int) round($totalS * 1_000_000);
                    $reused = $numConn !== null
                        ? ($numConn === 0)
                        : ($totalUs > 0 ? ($connUs === 0 && $appUs === 0) : null);

                    $captured = [
                        'dns_ms' => round($dnsS * 1000, 2),
                        'tcp_ms' => round(max(0.0, $connS - $dnsS) * 1000, 2),
                        'tls_ms' => round(max(0.0, $appS - $connS) * 1000, 2),
                        'request_prep_ms' => round(max(0.0, $preS - $appS) * 1000, 2),
                        'ttfb_ms' => round(max(0.0, $startS - $preS) * 1000, 2),
                        'total_ms' => round($totalS * 1000, 2),
                        'http_version' => isset($h['http_version']) ? (string) $h['http_version'] : null,
                        'connection_reused' => $reused,
                        'response_bytes' => (int) ($h['size_download'] ?? 0) + (int) ($h['header_size'] ?? 0),
                    ];
                },
            ];

            try {
                $pending = $http
                    ->baseUrl($origin)
                    ->acceptJson()
                    ->connectTimeout($connectTimeout)
                    ->timeout($timeout)
                    ->withHeaders($isCold ? [] : ['Connection' => 'keep-alive'])
                    ->withOptions($options);

                if (! $hasFakeStubs && ! $isCold) {
                    $pending->setHandler($warmHandler);
                }

                $response = $pending->get('/readyz');
                $requestId = trim((string) ($response->header('X-Request-Id') ?: $response->header('CF-Ray') ?: ''));
                $sanitizedRequestId = $requestId !== '' ? substr(preg_replace('/[^A-Za-z0-9._:-]/', '', $requestId) ?? '', 0, 128) : null;

                $probes[] = array_filter([
                    'attempt' => $i,
                    'connection_mode' => $isCold ? 'cold_fresh' : 'warm_reused',
                    'http_status' => $response->status(),
                    'provider_request_id' => $sanitizedRequestId !== '' ? $sanitizedRequestId : null,
                    ...$captured,
                ], static fn (mixed $v): bool => $v !== null);
            } catch (Throwable $e) {
                $this->error('Readiness latency probe failed: '.substr($e->getMessage(), 0, 180));

                return self::FAILURE;
            }
        }

        $coldTotal = $probes[0]['total_ms'] ?? null;
        $warmTotals = array_column(array_slice($probes, 1), 'total_ms');
        $warmAvg = $warmTotals !== [] ? round(array_sum($warmTotals) / count($warmTotals), 2) : null;

        $this->line((string) json_encode([
            'endpoint' => $origin.'/readyz',
            'os_family' => PHP_OS_FAMILY,
            'php_version' => PHP_VERSION,
            'uses_credentials' => false,
            'charges_credits' => 0,
            'cold_total_ms' => $coldTotal,
            'warm_avg_ms' => $warmAvg,
            'cold_vs_warm_saved_ms' => ($coldTotal !== null && $warmAvg !== null) ? round($coldTotal - $warmAvg, 2) : null,
            'probes' => $probes,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        return self::SUCCESS;
    }

    private function hasFakeStubs(HttpFactory $http): bool
    {
        try {
            $prop = new ReflectionProperty(HttpFactory::class, 'stubCallbacks');
            $stubs = $prop->getValue($http);

            return $stubs instanceof Collection && $stubs->isNotEmpty();
        } catch (Throwable) {
            return true;
        }
    }
}
