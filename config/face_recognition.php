<?php

return [
    'enabled' => (bool) env('FACE_RECOGNITION_ENABLED', false),
    'provider' => (string) env('FACE_RECOGNITION_PROVIDER', 'fake'),
    'allow_local_fake' => (bool) env('FACE_RECOGNITION_ALLOW_LOCAL_FAKE', false),
    'batch_enabled' => false,

    'search' => [
        'default_page_size' => 20,
        'max_page_size' => 50,
        'max_selfie_bytes' => 10485760, // 10 MiB candidate cap pending Q-13
        'result_ttl_seconds' => 86400,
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
            'batch' => 62,
            'search_by_id' => 62,
        ],
        'credit_usd_value' => '0.00001',
    ],
];
