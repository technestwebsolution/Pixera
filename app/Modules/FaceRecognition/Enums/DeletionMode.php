<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Enums;

enum DeletionMode: string
{
    case Soft = 'soft';
    case Immediate = 'immediate';
    case Compliance = 'compliance';
}
