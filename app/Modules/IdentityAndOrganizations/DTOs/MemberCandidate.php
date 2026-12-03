<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\DTOs;

use InvalidArgumentException;

/** Supplied membership facts, not independently verified runtime authority. */
final readonly class MemberCandidate
{
    public int $principalReference;

    public string $agencyReference;

    public string $membershipReference;

    public bool $active;

    /**
     * Validate raw values so coercive callers cannot manufacture membership facts.
     */
    public function __construct(
        mixed $principalReference = null,
        mixed $agencyReference = null,
        mixed $membershipReference = null,
        mixed $active = null,
    ) {
        if (! is_bool($active)) {
            throw new InvalidArgumentException('Invalid membership active status.');
        }

        $context = new MemberContext($principalReference, $agencyReference, $membershipReference);

        $this->principalReference = $context->principalReference;
        $this->agencyReference = $context->agencyReference;
        $this->membershipReference = $context->membershipReference;
        $this->active = $active;
    }
}
