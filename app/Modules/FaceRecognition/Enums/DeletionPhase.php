<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Enums;

enum DeletionPhase: string
{
    case NotDeleting = 'not_deleting';
    case DeletionPending = 'deletion_pending';
    case Deleting = 'deleting';
    case Completed = 'completed';
    case Blocked = 'blocked';
}
