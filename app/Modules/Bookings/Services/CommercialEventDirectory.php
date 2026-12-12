<?php

namespace App\Modules\Bookings\Services;

use App\Modules\Bookings\Contracts\CommercialEvents;
use App\Modules\Bookings\Repositories\Projects;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase as DB;
use App\Modules\IdentityAndOrganizations\Services\WorkforceDirectory;
use Carbon\CarbonImmutable;

final class CommercialEventDirectory implements CommercialEvents
{
    public function __construct(private Projects $records, private BookingAccess $access, private WorkforceDirectory $directory) {}

    public function confirmed(MemberContext $actor, ?string $after = null): array
    {
        $this->access->authorize($actor, 'projects.financial.view');
        $rows = $this->records->query($actor)->whereIn('status', ['confirmed', 'in_progress', 'post_production', 'completed'])->whereNotNull('commercial_snapshot')->whereNotNull('client_id')->when($after, fn ($query) => $query->where('id', '>', $after))->orderBy('id')->limit(100)->get();
        $dates = DB::table('booking_events')->where('agency_id', $actor->agencyReference)->whereIn('project_id', $rows->pluck('id'))->where('status', '!=', 'cancelled')->selectRaw('project_id,MIN(starts_at) as first_shoot')->groupBy('project_id')->pluck('first_shoot', 'project_id');
        $zone = $this->directory->timezone($actor);

        return $rows->map(function ($row) use ($dates, $zone): array {
            $data = (array) $row;
            $data['start_date'] = isset($dates[$row->id]) ? CarbonImmutable::parse($dates[$row->id])->setTimezone($zone)->toDateString() : null;

            return $data;
        })->all();
    }
}
