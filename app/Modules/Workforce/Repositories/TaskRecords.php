<?php

namespace App\Modules\Workforce\Repositories;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase as DB;
use App\Modules\Workforce\Services\TaskAccess;
use Illuminate\Database\Query\Builder;

final class TaskRecords
{
    public function __construct(private TaskAccess $access) {}

    public function query(MemberContext $actor): Builder
    {
        $query = DB::table('workforce_tasks')->where('agency_id', $actor->agencyReference);
        if (! $this->access->manages($actor) && ! $this->access->reviews($actor)) {
            $query->where('assigned_membership_id', $actor->membershipReference);
        }

        return $query;
    }

    public function find(MemberContext $actor, string $id, bool $lock = false): object
    {
        return $this->query($actor)->where('id', $id)->when($lock, fn ($q) => $q->lockForUpdate())->firstOrFail();
    }
}
