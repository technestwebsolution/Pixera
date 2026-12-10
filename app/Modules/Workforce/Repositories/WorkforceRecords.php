<?php

declare(strict_types=1);

namespace App\Modules\Workforce\Repositories;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase as DB;
use Illuminate\Database\Query\Builder;

final class WorkforceRecords
{
    public function attendance(MemberContext $actor): Builder
    {
        return $this->scoped('workforce_attendance', $actor);
    }

    public function leave(MemberContext $actor): Builder
    {
        return $this->scoped('workforce_leave', $actor);
    }

    public function holidays(MemberContext $actor): Builder
    {
        return $this->scoped('workforce_holidays', $actor)->whereNull('workforce_holidays.archived_at');
    }

    private function scoped(string $table, MemberContext $actor): Builder
    {
        return DB::table($table)->where($table.'.agency_id', $actor->agencyReference);
    }
}
