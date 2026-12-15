<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Enums;

enum RecognitionExecutionMode: string
{
    case Disabled = 'disabled';
    case FakeProvider = 'fake-provider';
    case BoundedSandbox = 'bounded-sandbox';
    case ApprovedLive = 'approved-live';
}
