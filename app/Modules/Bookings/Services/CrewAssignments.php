<?php

namespace App\Modules\Bookings\Services;

use App\Modules\IdentityAndOrganizations\Contracts\AgencyWorkspace;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\AgencyAudit;
use App\Modules\IdentityAndOrganizations\Services\LeadDirectory;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase as DB;
use App\Modules\IdentityAndOrganizations\Services\WorkforceDirectory;
use App\Modules\Workforce\Services\ApprovedLeaveConflicts;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

final class CrewAssignments
{
    public function __construct(
        private AgencyWorkspace $workspace,
        private WorkforceDirectory $directory,
        private LeadDirectory $members,
        private ApprovedLeaveConflicts $leave,
        private AgencyAudit $audit,
    ) {}

    public function assign(MemberContext $actor, string $eventId, array $input, ?string $projectId = null): string
    {
        abort_unless(config('bookings.enabled'), 404);
        $data = Validator::make($input, ['membership_id' => ['required', 'uuid'], 'role' => ['required', 'string', 'max:150'], 'expected_revision' => ['required', 'integer', 'min:1']])->validate();

        return DB::transaction(function () use ($actor, $eventId, $data, $projectId): string {
            // Shares Workforce's agency lock so assignment and leave decisions serialize.
            $this->directory->lockAgency($actor);
            abort_unless($this->workspace->allows($actor, 'projects.view') && $this->workspace->allows($actor, 'projects.crew.manage'), 403);
            $this->members->member($actor, $data['membership_id']);
            $event = DB::table('booking_events')->where('agency_id', $actor->agencyReference)->where('id', $eventId)->lockForUpdate()->firstOrFail();
            abort_if($projectId !== null && $event->project_id !== $projectId, 404);
            abort_unless((int) $event->revision === $data['expected_revision'], 409, 'Reload the changed event.');
            abort_unless(in_array($event->status, ['scheduled', 'in_progress'], true), 409, 'Only active scheduled events accept assignments.');
            $project = DB::table('booking_projects')->where('agency_id', $actor->agencyReference)->where('id', $event->project_id)->firstOrFail();
            abort_if($project->archived_at !== null || in_array($project->status, ['draft', 'cancelled', 'completed'], true), 409);
            $start = CarbonImmutable::parse($event->starts_at)->utc();
            $end = CarbonImmutable::parse($event->ends_at)->utc();
            abort_if($this->conflicts($actor, $data['membership_id'], $start, $end), 409, 'The member has a conflicting event or approved leave.');
            $requirement = DB::table('booking_requirements')->where('agency_id', $actor->agencyReference)->where('event_id', $eventId)->where('role', $data['role'])->firstOrFail();
            $filled = DB::table('booking_assignments')->where('agency_id', $actor->agencyReference)->where('event_id', $eventId)->where('role', $data['role'])->whereNull('removed_at')->count();
            abort_if($filled >= $requirement->quantity, 409, 'This crew requirement is already filled.');
            $id = (string) Str::uuid();
            DB::table('booking_assignments')->insert(['id' => $id, 'agency_id' => $actor->agencyReference, 'event_id' => $eventId, 'membership_id' => $data['membership_id'], 'role' => $data['role'], 'created_by' => $actor->principalReference, 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
            DB::table('booking_events')->where('id', $eventId)->where('agency_id', $actor->agencyReference)->increment('revision');
            $this->audit->record($actor, 'booking.crew.assigned', 'booking_project', $event->project_id, ['assignment_id' => $id]);

            return $id;
        });
    }

    private function conflicts(MemberContext $actor, string $membership, CarbonImmutable $start, CarbonImmutable $end): bool
    {
        $overlap = DB::table('booking_assignments as assignments')->join('booking_events as events', function ($join): void {
            $join->on('events.id', '=', 'assignments.event_id')->on('events.agency_id', '=', 'assignments.agency_id');
        })->where('assignments.agency_id', $actor->agencyReference)->where('assignments.membership_id', $membership)
            ->whereNull('assignments.removed_at')->whereIn('events.status', ['scheduled', 'in_progress'])
            ->where('events.starts_at', '<', $end->toIso8601String())->where('events.ends_at', '>', $start->toIso8601String())->exists();

        return $overlap || $this->leave->overlaps($actor, $membership, $start, $end);
    }

    public function remove(MemberContext $actor, string $project, string $id, int $revision): void
    {
        DB::transaction(function () use ($actor, $project, $id, $revision): void {
            $this->directory->lockAgency($actor);
            abort_unless(config('bookings.enabled') && $this->workspace->allows($actor, 'projects.view') && $this->workspace->allows($actor, 'projects.crew.manage'), 403);
            $assignment = DB::table('booking_assignments')->where('agency_id', $actor->agencyReference)->where('id', $id)->whereNull('removed_at')->firstOrFail();
            $event = DB::table('booking_events')->where('agency_id', $actor->agencyReference)->where('project_id', $project)->where('id', $assignment->event_id)->firstOrFail();
            abort_unless((int) $event->revision === $revision, 409);
            DB::table('booking_assignments')->where('id', $id)->where('agency_id', $actor->agencyReference)->update(['removed_at' => now('UTC'), 'updated_at' => now('UTC')]);
            DB::table('booking_events')->where('id', $event->id)->where('agency_id', $actor->agencyReference)->increment('revision');
            $this->audit->record($actor, 'booking.crew.removed', 'booking_project', $project, ['assignment_id' => $id]);
        });
    }
}
