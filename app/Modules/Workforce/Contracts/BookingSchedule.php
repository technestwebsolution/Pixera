<?php

declare(strict_types=1);

namespace App\Modules\Workforce\Contracts;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;

interface BookingSchedule
{
    /**
     * The owning Bookings module scopes every result to the actor's agency and the inclusive date window.
     * Null means the source is unavailable. An empty list means the authoritative window is empty.
     *
     * @return list<array{id: string, date: string, project: string, event: string, start: ?string, end: ?string, venue: ?string, slots: list<array{id: string, role: string, remaining: int}>}>|null
     */
    public function shoots(MemberContext $actor, string $from, string $to): ?array;
}
