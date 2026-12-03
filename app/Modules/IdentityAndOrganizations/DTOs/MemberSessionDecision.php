<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\DTOs;

use App\Modules\IdentityAndOrganizations\Enums\MemberAuthenticationFailure;
use App\Modules\IdentityAndOrganizations\Enums\MemberSessionState;
use InvalidArgumentException;

/** Pure supplied-evidence result; never proof of authentication or authorization. */
final readonly class MemberSessionDecision
{
    private function __construct(
        public MemberSessionState $state,
        public ?int $principalReference,
        public ?MemberContext $context,
        public ?MemberAuthenticationFailure $failure,
    ) {}

    public static function unauthenticated(MemberAuthenticationFailure $failure): self
    {
        if (! in_array($failure, [MemberAuthenticationFailure::MissingPrincipal, MemberAuthenticationFailure::InvalidInput], true)) {
            throw new InvalidArgumentException('Inconsistent member session decision.');
        }

        return new self(MemberSessionState::Unauthenticated, null, null, $failure);
    }

    public static function identityOnly(int $principalReference): self
    {
        self::validatePrincipal($principalReference);

        return new self(MemberSessionState::IdentityOnly, $principalReference, null, MemberAuthenticationFailure::MissingAgencySelection);
    }

    public static function invalid(int $principalReference, MemberAuthenticationFailure $failure): self
    {
        self::validatePrincipal($principalReference);

        if (! in_array($failure, [
            MemberAuthenticationFailure::InvalidInput,
            MemberAuthenticationFailure::MissingAgencySelection,
            MemberAuthenticationFailure::NoEligibleMembership,
            MemberAuthenticationFailure::InvalidSelection,
            MemberAuthenticationFailure::ForeignPrincipal,
            MemberAuthenticationFailure::IneligibleMembership,
            MemberAuthenticationFailure::AmbiguousEvidence,
            MemberAuthenticationFailure::StaleContext,
            MemberAuthenticationFailure::QueryFailure,
        ], true)) {
            throw new InvalidArgumentException('Inconsistent member session decision.');
        }

        return new self(MemberSessionState::InvalidContext, $principalReference, null, $failure);
    }

    public static function selected(MemberContext $context): self
    {
        return new self(MemberSessionState::Selected, $context->principalReference, $context, null);
    }

    private static function validatePrincipal(int $principalReference): void
    {
        if ($principalReference <= 0) {
            throw new InvalidArgumentException('Invalid principal reference.');
        }
    }
}
