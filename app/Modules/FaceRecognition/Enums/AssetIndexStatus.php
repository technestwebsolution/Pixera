<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Enums;

enum AssetIndexStatus: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Indexed = 'indexed';
    case NoFaces = 'no_faces';
    case Failed = 'failed';
    case Stale = 'stale';
    case Deleted = 'deleted';
}
