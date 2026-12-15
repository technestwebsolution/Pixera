<?php

return [
    'enabled' => (bool) env('FACE_RECOGNITION_ENABLED', false),
    'webhook_enabled' => (bool) env('FACE_RECOGNITION_WEBHOOK_ENABLED', false),
    'provider' => (string) env('FACE_RECOGNITION_PROVIDER', 'fake'),
    'allow_local_fake' => (bool) env('FACE_RECOGNITION_ALLOW_LOCAL_FAKE', false),
    'execution' => [
        'mode' => (string) env('FACE_RECOGNITION_EXECUTION_MODE', 'disabled'),
        'live_approved' => (bool) env('FACE_RECOGNITION_LIVE_APPROVED', false),
        'live_approval_reference' => env('FACE_RECOGNITION_LIVE_APPROVAL_REFERENCE'),
        'test_http_fake_adapter' => (bool) env('FACE_RECOGNITION_TEST_HTTP_FAKE_ADAPTER', false),
    ],
    'batch_enabled' => false,

    'search' => [
        'default_page_size' => 20,
        'max_page_size' => 50,
        // SightRadar POST /v1/collections/{id}/search supports integer `limit` (no cursor pagination).
        'provider_result_limit' => max(1, min(500, (int) env('FACE_RECOGNITION_SEARCH_LIMIT', 100))),
        'default_threshold' => (float) env('FACE_RECOGNITION_SEARCH_THRESHOLD', 0.45),
        'threshold_config_version' => (string) env('FACE_RECOGNITION_THRESHOLD_VERSION', 'bench-pending-v1'),
        // Provisional threshold benchmark requires empirical approval before production go-live.
        'threshold_approved' => (bool) env('FACE_RECOGNITION_THRESHOLD_APPROVED', false),
        // Non-production benchmark tuning override; strictly blocked in production environments.
        'sandbox_threshold_override' => env('FACE_RECOGNITION_SANDBOX_THRESHOLD_OVERRIDE'),
        'max_selfie_bytes' => 10485760, // 10 MiB candidate cap pending Q-13
        'max_selfie_pixels' => (int) env('FACE_RECOGNITION_MAX_SELFIE_PIXELS', 40000000),
        'max_selfie_decoded_bytes' => (int) env('FACE_RECOGNITION_MAX_SELFIE_DECODED_BYTES', 128 * 1024 * 1024),
        'selfie_max_edge' => (int) env('FACE_RECOGNITION_SELFIE_MAX_EDGE', 1024),
        'selfie_jpeg_quality' => (int) env('FACE_RECOGNITION_SELFIE_QUALITY', 90),
        // Non-production benchmark variants ('512_q85', '768_q88', '1024_q90'); blocked in production.
        'sandbox_selfie_benchmark_variant' => env('FACE_RECOGNITION_SANDBOX_SELFIE_VARIANT'),
        'selfie_benchmark_variants' => [
            '512_q85' => ['max_edge' => 512, 'jpeg_quality' => 85],
            '768_q88' => ['max_edge' => 768, 'jpeg_quality' => 88],
            '1024_q90' => ['max_edge' => 1024, 'jpeg_quality' => 90],
        ],
        'selfie_ttl_seconds' => 900,
        'result_ttl_seconds' => 86400,
        'capacity_wait_ms' => (int) env('FACE_RECOGNITION_SEARCH_WAIT_MS', 1200),
        'capacity_poll_interval_ms' => 60,
        // SightRadar /search does not document multi-face gating; live search requires the separately billed /v1/detect preflight.
        'reject_multi_face_selfie' => (bool) env('FACE_RECOGNITION_REJECT_MULTI_FACE', true),
        'selfie_detection_enabled' => (bool) env('FACE_RECOGNITION_SELFIE_DETECTION_ENABLED', false),
        'selfie_detection_credits' => 93,
        'selfie_detection_micro_usd' => 930,
        'consent_version' => 'v1.0-draft',
        'pricing_version' => 'sightradar-v1-2026-12',
        // Verified official SightRadar billing: direct search and face detection each cost 93 credits ($0.00093).
        // A valid one-face search therefore reserves 186 credits; stored-ID search (62 credits) is not used.
        'direct_search_credits' => 93,
        'direct_search_micro_usd' => 930,
        'stored_face_search_credits' => 62,
    ],

    'indexing' => [
        'account_namespace' => (string) env('FACE_RECOGNITION_ACCOUNT_NAMESPACE', 'sightradar-default'),
        // Recognition-dedicated JPEG preparation ceiling; never uses 320/640 gallery thumbnails.
        // Proposed initial target subject to empirical accuracy benchmarking on group/low-light sets.
        'max_prepare_edge' => (int) env('FACE_RECOGNITION_PREPARE_MAX_EDGE', 2048),
        'jpeg_quality' => (int) env('FACE_RECOGNITION_PREPARE_QUALITY', 90),
        'max_input_pixels' => (int) env('FACE_RECOGNITION_MAX_INPUT_PIXELS', 100000000),
        'max_decoded_bytes' => (int) env('FACE_RECOGNITION_MAX_DECODED_BYTES', 128 * 1024 * 1024),
        'max_image_bytes' => 31457280, // Verified SightRadar 30 MB encoded limit
        'pricing_version' => 'sightradar-v1-2026-12',
        'realtime_credits' => 93, // Verified $0.00093 per processed photo ($0.00001/credit)
        'realtime_micro_usd' => 930,
        'pause_on_wallet_exhausted' => true,
        'max_attempts' => (int) env('FACE_RECOGNITION_MAX_ATTEMPTS', 5),
        'base_backoff_seconds' => 15,
        'max_backoff_seconds' => 300,
    ],

    'concurrency' => [
        'provider_max_in_flight' => 10, // Verified SightRadar account-wide concurrency limit
        'indexing_slots' => (int) env('FACE_RECOGNITION_INDEX_SLOTS', 2), // Proposed initial allocation inside 10-slot budget
        'search_slots' => 6,
        'headroom_slots' => 2,
        'lease_ttl_seconds' => (int) env('FACE_RECOGNITION_PERMIT_TTL_SECONDS', 90),
        'max_rps_per_key' => 50, // Verified SightRadar 50 req/sec per API key
    ],

    'sightradar' => [
        'max_rps_per_key' => 50,
        'max_concurrent_in_flight' => 10,
        // Proposed distributed pool allocation inside the 10-slot account ceiling (not yet measured under load).
        'proposed_concurrency_allocation' => [
            'guest_search' => 6,
            'indexing' => 2,
            'headroom' => 2,
        ],
        'max_image_bytes' => 31457280, // 30 MB per SightRadar authentication/limits docs
        'webhook_max_skew_seconds' => 300,
        'pricing_credits' => [
            'realtime' => 93,
            'search_by_selfie' => 93,
            'selfie_registration' => 93,
            'batch' => 62,
            'search_by_id' => 62,
        ],
        'credit_usd_value' => '0.00001',
    ],

    'sandbox' => [
        'enabled' => (bool) env('FACE_RECOGNITION_SANDBOX_MODE', false),
        'run_id' => env('FACE_RECOGNITION_SANDBOX_RUN_ID'),
        'authorized_run_id' => env('FACE_RECOGNITION_SANDBOX_AUTHORIZED_RUN_ID'),
        'account_namespace' => env('FACE_RECOGNITION_SANDBOX_ACCOUNT_NAMESPACE'),
        'agency_id' => env('FACE_RECOGNITION_SANDBOX_AGENCY_ID'),
        'gallery_id' => env('FACE_RECOGNITION_SANDBOX_GALLERY_ID'),
        'disposable_collection' => env('SIGHTRADAR_TEST_COLLECTION'),
        'expires_at' => env('FACE_RECOGNITION_SANDBOX_EXPIRES_AT'),
        'max_indexing_calls' => min(10, max(0, (int) env('FACE_RECOGNITION_SANDBOX_MAX_INDEXING', 10))),
        'max_search_calls' => min(5, max(0, (int) env('FACE_RECOGNITION_SANDBOX_MAX_SEARCHES', 5))),
        'max_credits' => min(1395, max(0, (int) env('FACE_RECOGNITION_SANDBOX_MAX_CREDITS', 1395))),
        'synthetic_checksum_allowlist' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('FACE_RECOGNITION_SANDBOX_CHECKSUMS', '')),
        ))),
    ],
];
