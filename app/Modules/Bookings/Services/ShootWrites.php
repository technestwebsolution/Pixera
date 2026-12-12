<?php

namespace App\Modules\Bookings\Services;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase as DB;
use App\Modules\IdentityAndOrganizations\Services\WorkforceDirectory;
use App\Modules\Workforce\Services\ApprovedLeaveConflicts;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

final class ShootWrites
{
    public function __construct(private BookingAccess $access, private WorkforceDirectory $directory, private ApprovedLeaveConflicts $leave) {}

    public function save(MemberContext $actor, string $project, array $input, ?string $id = null): string
    {
        $data = Validator::make($input, BookingRules::shoot() + ['expected_revision' => [$id ? 'required' : 'sometimes', 'integer', 'min:1'], 'confirm_reschedule' => ['sometimes', 'accepted']])->validate();
        $interval = new SchedulingInterval($data['starts_at'], $data['ends_at']);
        abort_unless($data['timezone'] === $this->directory->timezone($actor), 422, 'Use the agency timezone.');

        return $this->access->run($actor, $project, 'projects.events.manage', function (object $parent) use ($actor, $project, $data, $id, $interval): string {
            $this->access->editable($parent);
            $old = $id ? DB::table('booking_events')->where('agency_id', $actor->agencyReference)->where('project_id', $project)->where('id', $id)->firstOrFail() : null;
            if ($old) {
                $this->access->revision($old, $data['expected_revision']);
                abort_if(in_array($old->status, ['cancelled', 'completed'], true), 409);
                $assigned = DB::table('booking_assignments')->where('agency_id', $actor->agencyReference)->where('event_id', $id)->whereNull('removed_at')->pluck('membership_id');
                if ($assigned->isNotEmpty()) {
                    abort_unless($data['confirm_reschedule'] ?? false, 422, 'Confirm rescheduling this assigned shoot.');
                    foreach ($assigned as $membership) {
                        $this->available($actor, $membership, $interval, $id);
                    }
                }
            }
            $id ??= (string) Str::uuid();
            $values = array_intersect_key($data, array_flip(['title', 'event_type', 'timezone', 'venue', 'address', 'instructions']));
            $values += ['starts_at' => $interval->start->toIso8601String(), 'ends_at' => $interval->end->toIso8601String(), 'updated_at' => now('UTC')];
            if ($old) {
                DB::table('booking_events')->where('id', $id)->where('agency_id', $actor->agencyReference)->update($values + ['revision' => $old->revision + 1]);
            } else {
                DB::table('booking_events')->insert($values + ['id' => $id, 'agency_id' => $actor->agencyReference, 'project_id' => $project, 'status' => $parent->status === 'draft' ? 'draft' : 'scheduled', 'created_at' => now('UTC')]);
            }
            if (array_key_exists('requirements', $data)) {
                $this->requirements($actor, $id, $data['requirements']);
            }
            $this->access->record($actor, $project, $old ? 'shoot.rescheduled' : 'shoot.created', ['shoot_id' => $id, 'previous_start' => $old?->starts_at, 'previous_end' => $old?->ends_at, 'starts_at' => $interval->start->toIso8601String(), 'ends_at' => $interval->end->toIso8601String()]);

            return $id;
        });
    }

    public function available(MemberContext $actor, string $membership, SchedulingInterval $interval, ?string $except = null): void
    {
        $eligible = $this->directory->people($actor)->where('members.id', $membership)->where('members.status', 'active')->where('members.onboarding_status', 'ready')->where('people.identity_status', 'active')->exists();
        abort_unless($eligible, 422, 'Select an active studio member.');
        $overlap = DB::table('booking_assignments as a')->join('booking_events as e', function ($join): void {
            $join->on('e.id', '=', 'a.event_id')->on('e.agency_id', '=', 'a.agency_id');
        })->where('a.agency_id', $actor->agencyReference)->where('a.membership_id', $membership)->whereNull('a.removed_at')
            ->whereIn('e.status', ['scheduled', 'in_progress'])->when($except, fn ($query) => $query->where('e.id', '!=', $except))
            ->where('e.starts_at', '<', $interval->end->toIso8601String())->where('e.ends_at', '>', $interval->start->toIso8601String())->exists();
        abort_if($overlap || $this->leave->overlaps($actor, $membership, $interval->start, $interval->end), 409, 'This member has an overlapping assignment or approved leave.');
    }

    private function requirements(MemberContext $actor, string $shoot, array $rows): void
    {
        abort_unless(count(array_unique(array_column($rows, 'role'))) === count($rows), 422, 'Use one requirement per crew role.');
        $assignments = DB::table('booking_assignments')->where('agency_id', $actor->agencyReference)->where('event_id', $shoot)->whereNull('removed_at')->selectRaw('role, COUNT(*) as quantity')->groupBy('role')->get();
        foreach ($assignments as $assigned) {
            $matching = collect($rows)->firstWhere('role', $assigned->role);
            abort_unless($matching && $matching['quantity'] >= $assigned->quantity, 409, 'Remove assignments before reducing their requirement.');
        }
        foreach ($rows as $row) {
            $this->directory->masterItem($actor, 'crew_roles', $row['role']);
        }
        DB::table('booking_requirements')->where('agency_id', $actor->agencyReference)->where('event_id', $shoot)->delete();
        foreach ($rows as $row) {
            DB::table('booking_requirements')->insert($row + ['id' => (string) Str::uuid(), 'agency_id' => $actor->agencyReference, 'event_id' => $shoot]);
        }
    }

    public function transition(MemberContext $actor, string $project, string $id, array $input): void
    {
        $data = Validator::make($input, ['expected_revision' => ['required', 'integer'], 'status' => ['required', 'in:scheduled,in_progress,completed,cancelled'], 'reason' => ['required_if:status,cancelled', 'nullable', 'string', 'min:5', 'max:500']])->validate();
        $this->access->run($actor, $project, 'projects.events.manage', function (object $parent) use ($actor, $project, $id, $data): void {
            $this->access->editable($parent);
            $row = DB::table('booking_events')->where('agency_id', $actor->agencyReference)->where('project_id', $project)->where('id', $id)->firstOrFail();
            $this->access->revision($row, $data['expected_revision']);
            $allowed = ['draft' => ['scheduled', 'cancelled'], 'scheduled' => ['in_progress', 'cancelled'], 'in_progress' => ['completed', 'cancelled'], 'completed' => [], 'cancelled' => []];
            abort_unless(in_array($data['status'], $allowed[$row->status], true), 409, 'Unsupported shoot transition.');
            abort_if($parent->status === 'draft' && $data['status'] !== 'cancelled', 409, 'Confirm the Event first.');
            DB::table('booking_events')->where('agency_id', $actor->agencyReference)->where('id', $id)->update(['status' => $data['status'], 'cancellation_reason' => $data['reason'] ?? null, 'revision' => $row->revision + 1, 'updated_at' => now('UTC')]);
            $this->access->record($actor, $project, 'shoot.'.$data['status'], ['shoot_id' => $id]);
        });
    }
}
