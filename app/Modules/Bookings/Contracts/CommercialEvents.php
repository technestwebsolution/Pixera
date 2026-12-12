<?php

namespace App\Modules\Bookings\Contracts;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;

interface CommercialEvents
{
    /** @return list<array<string,mixed>> */
    public function confirmed(MemberContext $actor, ?string $after = null): array;
}
