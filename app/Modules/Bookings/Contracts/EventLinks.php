<?php

namespace App\Modules\Bookings\Contracts;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;

interface EventLinks
{
    public function assertAccessible(MemberContext $actor, string $id): void;
}
