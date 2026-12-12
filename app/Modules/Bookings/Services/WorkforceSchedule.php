<?php

namespace App\Modules\Bookings\Services;

use App\Modules\IdentityAndOrganizations\Contracts\AgencyWorkspace;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase as DB;
use App\Modules\IdentityAndOrganizations\Services\WorkforceDirectory;
use App\Modules\Workforce\Contracts\BookingCommitments;
use App\Modules\Workforce\Contracts\BookingSchedule;
use Carbon\CarbonImmutable;
use stdClass;

final class WorkforceSchedule implements BookingCommitments, BookingSchedule
{
    public function __construct(private WorkforceDirectory $directory, private AgencyWorkspace $workspace) {}

    public function shoots(MemberContext $actor, string $from, string $to): ?array
    {
        if (! config('bookings.enabled')) {
            return null;
        }
        abort_unless($this->workspace->allows($actor, 'crew.view'), 403);
        $timezone = $this->directory->timezone($actor);
        $start = CarbonImmutable::parse($from, $timezone)->startOfDay()->utc();
        $end = CarbonImmutable::parse($to, $timezone)->addDay()->startOfDay()->utc();
        abort_unless($start->lessThan($end) && $start->diffInDays($end) <= 93, 422);
        $events = DB::table('booking_events as events')
            ->join('booking_projects as projects', function ($join): void {
                $join->on('projects.id', '=', 'events.project_id')->on('projects.agency_id', '=', 'events.agency_id');
            })
            ->where('events.agency_id', $actor->agencyReference)
            ->whereNull('projects.archived_at')->whereNotIn('projects.status', ['draft', 'cancelled'])
            ->whereIn('events.status', ['scheduled', 'in_progress', 'completed'])
            ->where('events.starts_at', '<', $end->toIso8601String())->where('events.ends_at', '>', $start->toIso8601String())
            ->orderBy('events.starts_at')->orderBy('events.id')
            ->limit(501)->get(['events.id', 'events.title', 'events.starts_at', 'events.ends_at', 'events.venue', 'projects.title as project']);
        abort_if($events->count() > 500, 422, 'Narrow the selected scheduling range.');
        $requirements = DB::table('booking_requirements')->where('agency_id', $actor->agencyReference)
            ->whereIn('event_id', $events->pluck('id'))->get()->groupBy('event_id');
        $assigned = DB::table('booking_assignments')->where('agency_id', $actor->agencyReference)
            ->whereIn('event_id', $events->pluck('id'))->whereNull('removed_at')
            ->selectRaw('event_id, role, COUNT(*) as quantity')->groupBy('event_id', 'role')->get()->groupBy('event_id');

        $assignments = DB::table('booking_assignments as a')->where('a.agency_id', $actor->agencyReference)->whereIn('a.event_id', $events->pluck('id'))->whereNull('a.removed_at')->get(['a.event_id', 'a.membership_id', 'a.role']);
        $names = $this->directory->names($actor, $assignments->pluck('membership_id'));
        $members = $assignments->each(function (object $row) use ($names): void {
            $row->name = $names[$row->membership_id] ?? 'Studio member';
        })->groupBy('event_id');

        return $events->map(function (stdClass $event) use ($timezone, $requirements, $assigned, $members): array {
            return ['id' => $event->id, 'date' => CarbonImmutable::parse($event->starts_at)->setTimezone($timezone)->toDateString(),
                'assigned' => $members->get($event->id, collect())->map(fn (stdClass $member): array => ['membership_id' => $member->membership_id, 'name' => $member->name, 'role' => $member->role])->all(),
                'end_date' => CarbonImmutable::parse($event->ends_at)->subMicrosecond()->setTimezone($timezone)->toDateString(), 'project' => $event->project, 'event' => $event->title,
                'start' => CarbonImmutable::parse($event->starts_at)->setTimezone($timezone)->toIso8601String(),
                'end' => CarbonImmutable::parse($event->ends_at)->setTimezone($timezone)->toIso8601String(), 'venue' => $event->venue,
                'slots' => $requirements->get($event->id, collect())->map(fn (stdClass $requirement): array => [
                    'id' => $requirement->id, 'role' => $requirement->role,
                    'remaining' => max(0, $requirement->quantity - ($assigned->get($event->id, collect())->firstWhere('role', $requirement->role)->quantity ?? 0)),
                ])->all()];
        })->all();
    }

    public function overlapsLeave(MemberContext $actor, string $membership, string $from, string $to): bool
    {
        if (! config('bookings.enabled')) {
            return false;
        }
        $zone = $this->directory->timezone($actor);
        $start = CarbonImmutable::parse($from, $zone)->startOfDay()->utc();
        $end = CarbonImmutable::parse($to, $zone)->addDay()->startOfDay()->utc();

        return DB::table('booking_assignments as a')->join('booking_events as e', function ($join): void {
            $join->on('e.id', '=', 'a.event_id')->on('e.agency_id', '=', 'a.agency_id');
        })->where('a.agency_id', $actor->agencyReference)->where('a.membership_id', $membership)->whereNull('a.removed_at')->whereIn('e.status', ['scheduled', 'in_progress'])->where('e.starts_at', '<', $end->toIso8601String())->where('e.ends_at', '>', $start->toIso8601String())->exists();
    }
}
