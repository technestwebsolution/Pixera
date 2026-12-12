<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Actions;

use App\Modules\IdentityAndOrganizations\DTOs\MemberCandidate;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\DTOs\MemberSessionDecision;
use App\Modules\IdentityAndOrganizations\Enums\MemberAuthenticationFailure as Failure;
use InvalidArgumentException;

/** Checks supplied snapshots only. The runtime caller must obtain fresh trusted evidence. */
final class ResolveMemberSessionContext
{
    public function __construct(private readonly SelectMemberContext $selector = new SelectMemberContext) {}

    /**
     * A prior context means revalidation, not a tenant switch. A new explicit selection
     * supplies no prior context. A rejected decision always drops the supplied context.
     */
    public function execute(
        mixed $principalReference = null,
        mixed $agencyReference = null,
        mixed $candidates = null,
        mixed $previousContext = null,
    ): MemberSessionDecision {
        if ($principalReference === null) {
            return MemberSessionDecision::unauthenticated(Failure::MissingPrincipal);
        }
        if (! is_int($principalReference) || $principalReference <= 0) {
            return MemberSessionDecision::unauthenticated(Failure::InvalidInput);
        }
        if ($previousContext !== null && ! $previousContext instanceof MemberContext) {
            return MemberSessionDecision::invalid($principalReference, Failure::InvalidInput);
        }
        if ($previousContext !== null && $previousContext->principalReference !== $principalReference) {
            return MemberSessionDecision::invalid($principalReference, Failure::StaleContext);
        }
        if ($agencyReference === null) {
            return $previousContext === null
                ? MemberSessionDecision::identityOnly($principalReference)
                : MemberSessionDecision::invalid($principalReference, Failure::MissingAgencySelection);
        }
        if (! is_string($agencyReference) || ! is_array($candidates) || ! array_is_list($candidates)) {
            return MemberSessionDecision::invalid($principalReference, Failure::InvalidInput);
        }
        if ($previousContext !== null && $previousContext->agencyReference !== $agencyReference) {
            return MemberSessionDecision::invalid($principalReference, Failure::StaleContext);
        }

        $seenAgencies = [];
        $selected = null;
        $hasEligible = false;
        foreach ($candidates as $candidate) {
            if (! $candidate instanceof MemberCandidate) {
                return MemberSessionDecision::invalid($principalReference, Failure::InvalidInput);
            }
            if ($candidate->principalReference !== $principalReference) {
                return MemberSessionDecision::invalid($principalReference, Failure::ForeignPrincipal);
            }
            $key = 'agency:'.$candidate->agencyReference;
            if (isset($seenAgencies[$key])) {
                return MemberSessionDecision::invalid($principalReference, Failure::AmbiguousEvidence);
            }
            $seenAgencies[$key] = true;
            $hasEligible = $hasEligible || $candidate->active;
            if ($candidate->agencyReference === $agencyReference) {
                $selected = $candidate;
            }
        }
        if ($selected !== null && ! $selected->active) {
            return MemberSessionDecision::invalid($principalReference, Failure::IneligibleMembership);
        }
        if ($selected === null) {
            return MemberSessionDecision::invalid($principalReference, $hasEligible ? Failure::InvalidSelection : Failure::NoEligibleMembership);
        }

        try {
            $context = $this->selector->execute($principalReference, $agencyReference, $candidates);
        } catch (InvalidArgumentException) {
            return MemberSessionDecision::invalid($principalReference, Failure::InvalidSelection);
        }
        if ($previousContext !== null && $previousContext->membershipReference !== $context->membershipReference) {
            return MemberSessionDecision::invalid($principalReference, Failure::StaleContext);
        }

        return MemberSessionDecision::selected($context);
    }
}
