<?php

return [
    'google_drive' => [
        'enabled' => (bool) env('MEDIA_GOOGLE_DRIVE_ENABLED', false),
        'scopes' => [
            'https://www.googleapis.com/auth/drive.readonly',
            'https://www.googleapis.com/auth/drive.file',
            'https://www.googleapis.com/auth/userinfo.email',
        ],
    ],
    'provider' => (string) env('MEDIA_STORAGE_PROVIDER', 'fake'),
    'allow_local_fake' => (bool) env('MEDIA_ALLOW_LOCAL_FAKE', false),

    'storage' => [
        'private_disk' => 'local',
        'temp_directory' => 'media-temp',
        'thumbnail_directory' => 'media-cache',
        'max_upload_bytes' => 26214400, // 25 MiB candidate limit pending Q-13 approval
        'allowed_mime_types' => ['image/jpeg', 'image/png', 'image/webp'],
    ],

    'thumbnail_cache' => [
        'max_total_bytes' => 21474836480, // 20 GiB proposed ceiling
        'max_agency_bytes' => 2147483648, // 2 GiB proposed per-agency cap
        'temp_max_age_seconds' => 3600,
        'min_free_disk_bytes' => 10737418240, // 10 GiB safety floor
        'variants' => [
            'thumb_sm' => ['max_edge' => 480, 'quality' => 82],
            'thumb_md' => ['max_edge' => 1024, 'quality' => 85],
            'preview' => ['max_edge' => 2048, 'quality' => 88],
        ],
    ],
];
