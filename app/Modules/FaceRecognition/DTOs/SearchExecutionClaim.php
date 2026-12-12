<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\DTOs;

use App\Modules\FaceRecognition\Models\FaceSearchSession;

final readonly class SearchExecutionClaim
{
    public const string STATE_CLAIMED = 'claimed';

    public const string STATE_REUSE_COMPLETED = 'reuse_completed';

    public const string STATE_IN_FLIGHT = 'in_flight';

    public const string STATE_RECONCILIATION_REQUIRED = 'reconciliation_required';

    public function __construct(
        public string $state,
        public FaceSearchSession $session,
        public ?string $claimToken = null,
        public ?int $claimGeneration = null,
    ) {}
}
