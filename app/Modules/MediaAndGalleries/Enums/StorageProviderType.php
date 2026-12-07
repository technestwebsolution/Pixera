<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Enums;

enum StorageProviderType: string
{
    case GoogleDrive = 'google_drive';
    case CloudflareR2 = 'cloudflare_r2';
    case AmazonS3 = 'amazon_s3';
    case Fake = 'fake';
}
