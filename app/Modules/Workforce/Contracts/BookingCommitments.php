<?php

namespace App\Modules\Workforce\Contracts;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;

/** Called under Workforce's agency mutation lock; contains no private leave details. */
interface BookingCommitments
{
    public function overlapsLeave(MemberContext $actor, string $membership, string $from, string $to): bool;
}
