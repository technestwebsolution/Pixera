<?php

namespace App\Modules\Bookings\Services;

use App\Modules\Bookings\Contracts\EventLinks;
use App\Modules\Bookings\Repositories\Projects;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;

final class AccessibleEventLinks implements EventLinks
{
    public function __construct(private BookingAccess $access, private Projects $projects) {}

    public function assertAccessible(MemberContext $actor, string $id): void
    {
        $this->access->authorize($actor);
        $this->projects->query($actor)->where('id', $id)->firstOrFail();
    }
}
