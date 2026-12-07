<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Exceptions;

use RuntimeException;

final class SelfieIdempotencyConflictException extends RuntimeException {}
