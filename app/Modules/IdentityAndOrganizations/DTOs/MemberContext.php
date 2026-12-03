<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\DTOs;

use InvalidArgumentException;

/** Selected references only; possession never proves authentication or authorization. */
final readonly class MemberContext
{
    public int $principalReference;

    public string $agencyReference;

    public string $membershipReference;

    /**
     * Check raw inputs before assignment, including calls from coercive PHP files.
     */
    public function __construct(
        mixed $principalReference = null,
        mixed $agencyReference = null,
        mixed $membershipReference = null,
    ) {
        if (! is_int($principalReference) || $principalReference <= 0
            || ! is_string($agencyReference) || ! is_string($membershipReference)
            || preg_match('/\A(?![\s\p{Z}]*\z)[^\p{Cc}]+\z/u', $agencyReference) !== 1
            || preg_match('/\A(?![\s\p{Z}]*\z)[^\p{Cc}]+\z/u', $membershipReference) !== 1) {
            throw new InvalidArgumentException('Invalid member context references.');
        }

        $this->principalReference = $principalReference;
        $this->agencyReference = $agencyReference;
        $this->membershipReference = $membershipReference;
    }
}
