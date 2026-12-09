<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Enums;

enum FaceSearchStatus: string
{
    case Queued = 'queued';
    case Running = 'running';
    case Succeeded = 'succeeded';
    case NoFace = 'no_face';
    case LowQualitySelfie = 'low_quality_selfie';
    case MultiFace = 'multi_face';
    case NoMatch = 'no_match';
    case LowConfidence = 'low_confidence';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
    case Expired = 'expired';
}
