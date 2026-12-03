<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Actions;

use App\Modules\IdentityAndOrganizations\Contracts\MembershipAccess;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\DTOs\MemberSessionDecision;
use App\Modules\IdentityAndOrganizations\Enums\MemberAuthenticationFailure;
use Throwable;

final class ResolveTrustedMemberContext
{
    public function __construct(private readonly MembershipAccess $memberships, private readonly ResolveMemberSessionContext $resolver) {}

    public function execute(mixed $principalReference = null, mixed $agencyReference = null, ?MemberContext $previousContext = null): MemberSessionDecision
    {
        if (! is_int($principalReference) || $principalReference <= 0 || $agencyReference === null) {
            return $this->resolver->execute($principalReference, $agencyReference, null, $previousContext);
        }

        try {
            $candidates = $this->memberships->candidatesForPrincipal($principalReference);
        } catch (Throwable) {
            return MemberSessionDecision::invalid($principalReference, MemberAuthenticationFailure::QueryFailure);
        }

        return $this->resolver->execute($principalReference, $agencyReference, $candidates, $previousContext);
    }
}
