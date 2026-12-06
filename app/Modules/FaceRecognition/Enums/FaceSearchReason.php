<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Enums;

enum FaceSearchReason: string
{
    case Matched = 'matched';
    case NoFace = 'no_face';
    case LowQualitySelfie = 'low_quality_selfie';
    case MultiFace = 'multi_face';
    case PointNotFound = 'point_not_found';
    case LowConfidence = 'low_confidence';
    case NoMatch = 'no_match';
    case AmbiguousOutcome = 'ambiguous_outcome';
}
