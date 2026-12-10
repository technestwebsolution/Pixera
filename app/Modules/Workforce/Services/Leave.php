<?php

declare(strict_types=1);

namespace App\Modules\Workforce\Services;

use App\Modules\IdentityAndOrganizations\Contracts\AgencyWorkspace;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase as DB;
use App\Modules\IdentityAndOrganizations\Services\WorkforceDirectory;
use App\Modules\Workforce\Contracts\BookingCommitments;
use App\Modules\Workforce\Repositories\WorkforceRecords;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class Leave
{
    public function __construct(
        private readonly WorkforceRecords $records,
        private readonly WorkforceDirectory $directory,
        private readonly WorkforceMutation $mutation,
        private readonly AgencyWorkspace $workspace,
        private readonly BookingCommitments $bookings,
    ) {}

    public function listing(MemberContext $actor): array
    {
        $review = $this->workspace->allows($actor, 'leave.review');
        $requests = $this->records->leave($actor)
            ->when(! config('tenancy.enabled'), fn ($query) => $query->joinSub($this->directory->people($actor)->select('members.id', 'people.name'), 'roster', 'roster.id', '=', 'membership_id'))
            ->when(! $review, fn ($query) => $query->where('membership_id', $actor->membershipReference))
            ->orderByDesc('from_date')->orderBy('workforce_leave.id')->paginate(25, [
                'workforce_leave.id', config('tenancy.enabled') ? DB::raw('NULL as name') : 'roster.name', 'membership_id', 'from_date', 'to_date', 'leave_type', 'reason', 'status', 'revision',
            ]);
        $names = config('tenancy.enabled') ? $this->directory->names($actor, $requests->pluck('membership_id')) : [];
        $requests->through(function (object $row) use ($actor, $names): object {
            if (config('tenancy.enabled')) {
                $row->name = $names[$row->membership_id] ?? 'Studio member';
            }
            $row->own = $row->membership_id === $actor->membershipReference;
            unset($row->membership_id);

            return $row;
        });

        return ['requests' => $requests, 'types_available' => config('identity.settings_configuration_enabled'),
            'types' => config('identity.settings_configuration_enabled')
                ? $this->directory->leaveTypes($actor)->orderBy('sort_order')->orderBy('name')->orderBy('id')->paginate(100, ['id', 'name'], 'type_page') : null,
            'can_decide' => $review && $this->workspace->allows($actor, 'leave.decide')];
    }

    public function request(MemberContext $actor, array $input): void
    {
        abort_unless(config('identity.settings_configuration_enabled'), 404);
        $this->mutation->run($actor, 'leave.view', function () use ($actor, $input): void {
            $type = $this->directory->leaveTypes($actor)->where('id', $input['leave_type_id'])->first(['id', 'name']);
            if (! $type) {
                throw ValidationException::withMessages(['leave_type_id' => 'Select an active studio leave type.']);
            }
            $overlap = $this->records->leave($actor)->where('membership_id', $actor->membershipReference)
                ->whereIn('status', ['pending', 'approved'])->where('from_date', '<=', $input['to_date'])
                ->where('to_date', '>=', $input['from_date'])->exists();
            if ($overlap) {
                throw ValidationException::withMessages(['from_date' => 'This overlaps an existing leave request.']);
            }

            $id = (string) Str::uuid();
            DB::table('workforce_leave')->insert($input + [
                'id' => $id, 'agency_id' => $actor->agencyReference,
                'membership_id' => $actor->membershipReference, 'leave_type' => $type->name, 'status' => 'pending',
            ]);
            $this->mutation->audit($actor, 'leave_requested', 'leave', $id);
        });
    }

    public function decide(MemberContext $actor, string $id, string $status, int $revision): void
    {
        $permission = $status === 'cancelled' ? 'leave.view' : 'leave.decide';
        $this->mutation->run($actor, $permission, function () use ($actor, $id, $status, $revision): void {
            if ($status !== 'cancelled') {
                abort_unless($this->workspace->allows($actor, 'leave.review'), 403);
            }
            $query = $this->records->leave($actor)->where('id', $id)
                ->where('membership_id', $status === 'cancelled' ? '=' : '<>', $actor->membershipReference);
            $record = (clone $query)->first();
            if ($record === null) {
                abort(404);
            }
            abort_unless($record->status === 'pending' && (int) $record->revision === $revision, 409);

            if ($status === 'approved') {
                abort_if($this->bookings->overlapsLeave($actor, $record->membership_id, $record->from_date, $record->to_date), 409, 'Resolve existing shoot assignments before approving this leave.');
            }
            $query->update(['status' => $status, 'revision' => $revision + 1]);
            $this->mutation->audit($actor, 'leave_'.$status, 'leave', $id);
        });
    }
}
