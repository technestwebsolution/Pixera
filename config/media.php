<?php

return [
    'tenant_runtime_enabled' => (bool) env('PIXERA_MEDIA_TENANCY_ENABLED', false),
    'local_uploads' => ['enabled' => (bool) env('PIXERA_GALLERY_LOCAL_UPLOADS_ENABLED', false)],
    'google_drive' => [
        'enabled' => (bool) env('MEDIA_GOOGLE_DRIVE_ENABLED', false),
        'sync_enabled' => (bool) env('MEDIA_DRIVE_SYNC_ENABLED', false),
        'push_notifications_enabled' => (bool) env('MEDIA_DRIVE_PUSH_ENABLED', false),
        'webhook_enabled' => (bool) env('MEDIA_DRIVE_WEBHOOK_ENABLED', false),
        'webhook_url' => env('MEDIA_DRIVE_WEBHOOK_URL'),
        'frontend_url' => env('APP_FRONTEND_URL'),
        'allowed_return_origins' => array_values(array_filter(array_map('trim', explode(',', (string) env('MEDIA_OAUTH_ALLOWED_ORIGINS', ''))))),
        'scopes' => [
            'https://www.googleapis.com/auth/drive.readonly',
            'https://www.googleapis.com/auth/drive.file',
            'https://www.googleapis.com/auth/userinfo.email',
        ],
        'oauth_state_ttl_seconds' => 600,
        'oauth_state_retention_seconds' => 86400,
        'refresh_leeway_seconds' => 120,
        // Google Drive API requires resumable chunks to be exact multiples of 256 KiB (262144 bytes).
        'resumable_chunk_bytes' => 262144 * 4,
    ],
    'provider' => (string) env('MEDIA_STORAGE_PROVIDER', 'fake'),
    'allow_local_fake' => (bool) env('MEDIA_ALLOW_LOCAL_FAKE', false),

    'sync' => [
        'reconciliation_interval_minutes' => (int) env('MEDIA_DRIVE_RECONCILE_MINUTES', 15),
        'reconciliation_jitter_seconds' => (int) env('MEDIA_DRIVE_RECONCILE_JITTER_SECONDS', 90),
        'stale_claim_ttl_seconds' => (int) env('MEDIA_DRIVE_STALE_CLAIM_SECONDS', 300),
        'max_intent_attempts' => (int) env('MEDIA_DRIVE_MAX_ATTEMPTS', 5),
        'inventory_page_size' => 100,
        'max_inventory_pages_per_run' => 20,
        'changes_page_size' => 100,
        'max_changes_pages_per_run' => 20,
        'channel_max_ttl_seconds' => 604800, // Google Drive changes.watch channels expire at most 7 days out.
        'channel_renewal_window_seconds' => 43200, // 12 hours before actual expiration.
        'per_agency_dispatch_cap' => 5,
    ],

    'queues' => [
        'default' => 'default',
        'drive_sync' => 'drive-sync',
        'media_processing' => 'media-processing',
        'media_cleanup' => 'media-cleanup',
        'face_index' => 'face-index',
        'face_webhooks' => 'face-webhooks',
    ],

    'storage' => [
        'private_disk' => 'local',
        'temp_directory' => 'media-temp',
        'thumbnail_directory' => 'media-cache',
        'max_upload_bytes' => 26214400, // 25 MiB candidate limit pending Q-13 approval
        'allowed_mime_types' => ['image/jpeg', 'image/png', 'image/webp'],
        'default_import_publication_status' => env('MEDIA_DEFAULT_IMPORT_PUBLICATION_STATUS', 'published'),
    ],

    'thumbnail_cache' => [
        'max_total_bytes' => 21474836480, // 20 GiB proposed total ceiling
        'max_agency_bytes' => 2147483648, // 2 GiB proposed per-agency cap
        'temp_max_age_seconds' => 3600,
        'min_eviction_age_seconds' => (int) env('MEDIA_THUMBNAIL_MIN_EVICTION_AGE_SECONDS', 30),
        'max_decoded_bytes' => (int) env('MEDIA_THUMBNAIL_MAX_DECODED_BYTES', 96 * 1024 * 1024),
        'min_free_disk_bytes' => 21474836480, // 20 GiB minimum free disk reserve (verified 174+ GiB free locally)
        'format' => (string) env('MEDIA_THUMBNAIL_FORMAT', 'webp'),
        'variants' => [
            'thumb_sm' => ['max_edge' => 320, 'quality' => 80],
            'thumb_md' => ['max_edge' => 640, 'quality' => 84],
            'preview' => ['max_edge' => 1280, 'quality' => 86],
        ],
    ],
];
