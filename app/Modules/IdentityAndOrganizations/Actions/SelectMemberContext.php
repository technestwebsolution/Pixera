<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Actions;

use App\Modules\IdentityAndOrganizations\DTOs\MemberCandidate;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use InvalidArgumentException;

final class SelectMemberContext
{
    /**
     * Validate raw inputs before selecting supplied facts; this does not grant access.
     */
    public function execute(
        mixed $principalReference = null,
        mixed $agencyReference = null,
        mixed $candidates = null,
    ): MemberContext {
        if (! is_int($principalReference) || $principalReference <= 0
            || ! is_string($agencyReference)
            || preg_match('/\A(?![\s\p{Z}]*\z)[^\p{Cc}]+\z/u', $agencyReference) !== 1
            || ! is_array($candidates) || ! array_is_list($candidates)) {
            throw new InvalidArgumentException('Invalid or ambiguous member selection.');
        }

        $selected = null;

        foreach ($candidates as $candidate) {
            if (! $candidate instanceof MemberCandidate || $candidate->principalReference !== $principalReference) {
                throw new InvalidArgumentException('Invalid or ambiguous member selection.');
            }

            if ($candidate->agencyReference === $agencyReference) {
                if ($selected !== null) {
                    throw new InvalidArgumentException('Invalid or ambiguous member selection.');
                }

                $selected = $candidate;
            }
        }

        if ($selected === null || ! $selected->active) {
            throw new InvalidArgumentException('Invalid or ambiguous member selection.');
        }

        return new MemberContext($selected->principalReference, $selected->agencyReference, $selected->membershipReference);
    }
}
