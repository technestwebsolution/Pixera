<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Enums;

enum GalleryAuthorizationKind: string
{
    case Guest = 'guest';
    case Account = 'account';
}
