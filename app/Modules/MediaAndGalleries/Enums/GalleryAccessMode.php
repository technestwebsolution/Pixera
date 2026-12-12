<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Enums;

enum GalleryAccessMode: string
{
    case Full = 'full';
    case Personalized = 'personalized';
}
