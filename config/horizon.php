<?php

use Illuminate\Support\Str;

/**
 * Laravel Horizon topology configuration prepared for Ubuntu 24.04 (Hostinger KVM 4: 4 vCPU, 16 GB RAM).
 *
 * Runtime note: laravel/horizon requires ext-pcntl and ext-posix (unavailable natively on Windows PHP),
 * so Horizon is excluded from Windows local execution via composer.windows.json while retained for Linux.
 * All supervisor timeouts stay strictly below config/queue.php retry_after ceilings.
 */
return [
    'name' => env('HORIZON_NAME', 'Pixera'),
    'domain' => env('HORIZON_DOMAIN'),
    'path' => env('HORIZON_PATH', 'horizon'),
    'use' => env('HORIZON_REDIS_CONNECTION', 'default'),
    'prefix' => env('HORIZON_PREFIX', Str::slug((string) env('APP_NAME', 'Pixera'), '_').'_horizon:'),
    'middleware' => ['web'],

    'waits' => [
        'redis:drive-sync' => 60,
        'redis:media-processing' => 90,
        'redis:media-cleanup' => 120,
        'redis:face-index' => 180,
        'redis:face-webhooks' => 60,
    ],

    'trim' => [
        'recent' => 60,
        'pending' => 60,
        'completed' => 60,
        'recent_failed' => 10080,
        'failed' => 10080,
        'monitored' => 10080,
    ],

    'silenced' => [],
    'silenced_tags' => [],
    'metrics' => ['trim_snapshots' => ['job' => 24, 'queue' => 24]],
    'fast_termination' => false,
    'memory_limit' => 128,

    'defaults' => [
        'supervisor-default' => [
            'connection' => 'redis',
            'queue' => ['default'],
            'balance' => 'auto',
            'autoScalingStrategy' => 'time',
            'maxProcesses' => 1,
            'maxTime' => 0,
            'maxJobs' => 0,
            'memory' => 128,
            'tries' => 3,
            'timeout' => 90,
            'nice' => 0,
        ],
        'supervisor-drive-sync' => [
            'connection' => 'redis-drive-sync',
            'queue' => ['drive-sync'],
            'balance' => 'auto',
            'autoScalingStrategy' => 'time',
            'minProcesses' => 1,
            'maxProcesses' => 2,
            'balanceMaxShift' => 1,
            'balanceCooldown' => 5,
            'maxTime' => 3600,
            'maxJobs' => 500,
            'memory' => 192,
            'tries' => 5,
            'timeout' => 120,
            'nice' => 0,
        ],
        'supervisor-media-processing' => [
            'connection' => 'redis-media',
            'queue' => ['media-processing'],
            'balance' => 'simple',
            'maxProcesses' => 1,
            'maxTime' => 1800,
            'maxJobs' => 250,
            'memory' => 256,
            'tries' => 4,
            'timeout' => 120,
            'nice' => 5,
        ],
        'supervisor-media-cleanup' => [
            'connection' => 'redis-cleanup',
            'queue' => ['media-cleanup'],
            'balance' => 'simple',
            'maxProcesses' => 1,
            'maxTime' => 1800,
            'maxJobs' => 500,
            'memory' => 128,
            'tries' => 5,
            'timeout' => 90,
            'nice' => 10,
        ],
        // Remains inactive (maxProcesses = 0) while FACE_RECOGNITION_ENABLED=false;
        // on approved Linux activation, set maxProcesses <= 2 under the 10-slot account concurrency ceiling.
        'supervisor-face-recognition' => [
            'connection' => 'redis-face-index',
            'queue' => ['face-index'],
            'balance' => 'simple',
            'maxProcesses' => (bool) env('FACE_RECOGNITION_ENABLED', false) ? max(1, min(2, (int) env('FACE_RECOGNITION_INDEX_SLOTS', 2))) : 0,
            'maxTime' => 3600,
            'maxJobs' => 500,
            'memory' => 256,
            'tries' => 5,
            'timeout' => 120,
            'nice' => 5,
        ],
        // Remains inactive (maxProcesses = 0) while webhook ingestion is disabled;
        // strictly satisfies job timeout (60s) < supervisor timeout (90s) < redis-face-webhooks retry_after (150s).
        'supervisor-face-webhooks' => [
            'connection' => 'redis-face-webhooks',
            'queue' => ['face-webhooks'],
            'balance' => 'simple',
            'maxProcesses' => ((bool) env('FACE_RECOGNITION_ENABLED', false) && (bool) env('FACE_RECOGNITION_WEBHOOK_ENABLED', false)) ? 1 : 0,
            'maxTime' => 3600,
            'maxJobs' => 500,
            'memory' => 192,
            'tries' => 3,
            'timeout' => 90,
            'nice' => 5,
        ],
    ],

    'environments' => (static function (): array {
        $biometricEnabled = (bool) env('FACE_RECOGNITION_ENABLED', false);
        $webhookEnabled = $biometricEnabled && (bool) env('FACE_RECOGNITION_WEBHOOK_ENABLED', false);
        $biometricSupervisors = array_filter([
            'supervisor-face-recognition' => $biometricEnabled ? [
                'maxProcesses' => max(1, min(2, (int) env('FACE_RECOGNITION_INDEX_SLOTS', 2))),
            ] : null,
            'supervisor-face-webhooks' => $webhookEnabled ? [
                'maxProcesses' => 1,
            ] : null,
        ]);

        return [
            'production' => array_merge([
                'supervisor-default' => [
                    'maxProcesses' => 1,
                ],
                'supervisor-drive-sync' => [
                    'minProcesses' => 1,
                    'maxProcesses' => 2,
                ],
                'supervisor-media-processing' => [
                    'maxProcesses' => 1,
                ],
                'supervisor-media-cleanup' => [
                    'maxProcesses' => 1,
                ],
            ], $biometricSupervisors),

            'staging' => array_merge([
                'supervisor-default' => [
                    'maxProcesses' => 1,
                ],
                'supervisor-drive-sync' => [
                    'minProcesses' => 1,
                    'maxProcesses' => 2,
                ],
                'supervisor-media-processing' => [
                    'maxProcesses' => 1,
                ],
                'supervisor-media-cleanup' => [
                    'maxProcesses' => 1,
                ],
            ], $biometricSupervisors),

            'local' => array_merge([
                'supervisor-default' => [
                    'maxProcesses' => 1,
                ],
                'supervisor-drive-sync' => [
                    'maxProcesses' => 1,
                ],
                'supervisor-media-processing' => [
                    'maxProcesses' => 1,
                ],
                'supervisor-media-cleanup' => [
                    'maxProcesses' => 1,
                ],
            ], $biometricSupervisors),
        ];
    })(),
];
