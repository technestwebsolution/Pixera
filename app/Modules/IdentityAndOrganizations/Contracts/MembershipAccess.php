<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Contracts;

use App\Modules\IdentityAndOrganizations\DTOs\MemberCandidate;

interface MembershipAccess
{
    /** @return list<MemberCandidate> */
    public function candidatesForPrincipal(int $principalReference): array;
}
