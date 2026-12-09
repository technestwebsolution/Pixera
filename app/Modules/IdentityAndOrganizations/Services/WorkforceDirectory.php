<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Services;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class WorkforceDirectory
{
    public function lockAgency(MemberContext $actor): object
    {
        $agency = DB::table('agencies')->where('id', $actor->agencyReference)->lockForUpdate()->first(['id', 'timezone']);
        abort_unless($agency !== null, 403);

        return $agency;
    }

    public function timezone(MemberContext $actor): string
    {
        return DB::table('agencies')->where('id', $actor->agencyReference)->value('timezone') ?? 'UTC';
    }

    public function people(MemberContext $actor): Builder
    {
        return DB::table('agency_memberships as members')
            ->join('users as people', 'people.id', '=', 'members.user_id')
            ->where('members.agency_id', $actor->agencyReference);
    }

    public function preferences(MemberContext $actor): ?object
    {
        if (! config('identity.settings_configuration_enabled')) {
            return null;
        }

        return DB::table('agency_settings')->where('agency_id', $actor->agencyReference)
            ->first(['shift_start', 'shift_end', 'office_location']);
    }

    public function leaveTypes(MemberContext $actor): Builder
    {
        return DB::table('agency_master_items')->where('agency_id', $actor->agencyReference)
            ->where('category', 'leave_types')->whereNull('archived_at');
    }
}
