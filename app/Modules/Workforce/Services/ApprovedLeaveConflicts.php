<?php

namespace App\Modules\Workforce\Services;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\WorkforceDirectory;
use App\Modules\Workforce\Repositories\WorkforceRecords;
use Carbon\CarbonImmutable;

/** Public scheduling boundary: exposes a conflict boolean, never private leave reasons. */
final class ApprovedLeaveConflicts
{
    public function __construct(private WorkforceRecords $records, private WorkforceDirectory $directory) {}

    public function overlaps(MemberContext $actor, string $membership, CarbonImmutable $start, CarbonImmutable $end): bool
    {
        $timezone = $this->directory->timezone($actor);

        return $this->records->leave($actor)->where('membership_id', $membership)->where('status', 'approved')
            ->where('from_date', '<=', $end->subMicrosecond()->setTimezone($timezone)->toDateString())
            ->where('to_date', '>=', $start->setTimezone($timezone)->toDateString())->exists();
    }
}
