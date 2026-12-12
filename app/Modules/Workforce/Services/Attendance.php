<?php

declare(strict_types=1);

namespace App\Modules\Workforce\Services;

use App\Modules\IdentityAndOrganizations\Contracts\AgencyWorkspace;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase as DB;
use App\Modules\IdentityAndOrganizations\Services\WorkforceDirectory;
use App\Modules\Workforce\Repositories\WorkforceRecords;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;

final class Attendance
{
    public function __construct(
        private readonly WorkforceRecords $records,
        private readonly WorkforceDirectory $directory,
        private readonly WorkforceMutation $mutation,
        private readonly AgencyWorkspace $workspace,
    ) {}

    public function today(MemberContext $actor): array
    {
        $timezone = $this->directory->timezone($actor);
        $date = CarbonImmutable::now($timezone)->toDateString();
        $settings = $this->directory->preferences($actor);
        $own = $this->records->attendance($actor)->where('membership_id', $actor->membershipReference);
        $open = (clone $own)->whereNull('checked_out_at')->value('id');
        $rows = $this->namedRows($actor, $this->history($actor, $date, $date)->get($this->columns()));
        $leave = $this->approvedLeave($actor, $date, $date)->distinct()->count('membership_id');

        return [
            'date' => $date, 'timezone' => $timezone, 'rows' => $rows,
            'recorded_count' => $rows->pluck('membership_id')->unique()->count(),
            'expectations_available' => false, 'on_leave_count' => $leave,
            'office_location' => $settings?->office_location,
            'shift_start' => $settings?->shift_start, 'shift_end' => $settings?->shift_end,
            'open_session' => $open,
            'can_record' => config('workforce.attendance_enabled') && $this->workspace->allows($actor, 'attendance.record'),
        ];
    }

    public function month(MemberContext $actor, string $month): array
    {
        $timezone = $this->directory->timezone($actor);
        $first = CarbonImmutable::parse($month.'-01', $timezone);

        $from = $first->toDateString();
        $to = $first->endOfMonth()->toDateString();
        $history = $this->history($actor, $from, $to);
        $people = (clone $history)->reorder()->select(config('tenancy.enabled') ? ['membership_id'] : ['membership_id', 'roster.name'])->distinct()
            ->when(! config('tenancy.enabled'), fn ($query) => $query->orderBy('roster.name'))->orderBy('membership_id')->paginate(50);
        $ids = $people->pluck('membership_id');
        $rows = $this->namedRows($actor, (clone $history)->whereIn('membership_id', $ids)->get($this->columns()));

        return ['timezone' => $timezone, 'month' => $month, 'rows' => $rows,
            'people_total' => $people->total(), 'people_last_page' => $people->lastPage(),
            'recorded_days' => (clone $history)->reorder()->distinct()->count('local_date'),
            'holidays' => $this->records->holidays($actor)->whereBetween('date', [$from, $to])->pluck('date'),
            'leave' => $this->approvedLeave($actor, $from, $to)->whereIn('membership_id', $ids)->get(['membership_id', 'from_date', 'to_date']),
            'export_available' => false, 'overtime_available' => false];
    }

    public function checkIn(MemberContext $actor, string $id): void
    {
        abort_unless(config('workforce.attendance_enabled'), 404);
        $this->mutation->run($actor, 'attendance.record', function (string $timezone) use ($actor, $id): void {
            $own = $this->records->attendance($actor)->where('membership_id', $actor->membershipReference);
            if ((clone $own)->where('id', $id)->exists()) {
                return;
            }
            $now = CarbonImmutable::now('UTC');
            $date = $now->setTimezone($timezone)->toDateString();
            abort_if((clone $own)->where(fn ($query) => $query->whereNull('checked_out_at')->orWhere('local_date', $date))->exists(), 409);
            $settings = $this->directory->preferences($actor);
            if ($settings?->office_location === null) {
                abort(409, 'Configure the office location before checking in.');
            }
            DB::table('workforce_attendance')->insert([
                'id' => $id, 'agency_id' => $actor->agencyReference, 'membership_id' => $actor->membershipReference,
                'local_date' => $date, 'checked_in_at' => $now, 'timezone' => $timezone,
                'location' => $settings->office_location, 'shift_start' => $settings->shift_start, 'shift_end' => $settings->shift_end,
            ]);
            $this->mutation->audit($actor, 'checked_in', 'attendance', $id);
        });
    }

    public function checkOut(MemberContext $actor, string $id): void
    {
        abort_unless(config('workforce.attendance_enabled'), 404);
        $this->mutation->run($actor, 'attendance.record', function () use ($actor, $id): void {
            $session = $this->records->attendance($actor)->where('membership_id', $actor->membershipReference)->where('id', $id);
            $current = (clone $session)->first();
            if ($current === null) {
                abort(404);
            }
            if ($current->checked_out_at !== null) {
                return;
            }
            $now = CarbonImmutable::now('UTC');
            abort_if($now->lt(CarbonImmutable::parse($current->checked_in_at, 'UTC')), 409);
            $session->update(['checked_out_at' => $now]);
            $this->mutation->audit($actor, 'checked_out', 'attendance', $id);
        });
    }

    private function history(MemberContext $actor, string $from, string $to): Builder
    {
        if (config('tenancy.enabled')) {
            return $this->records->attendance($actor)->whereBetween('local_date', [$from, $to])
                ->when(! $this->workspace->allows($actor, 'attendance.team'), fn ($query) => $query->where('membership_id', $actor->membershipReference))
                ->orderBy('local_date')->orderBy('membership_id');
        }

        return $this->records->attendance($actor)->joinSub(
            $this->directory->people($actor)->select('members.id', 'people.name'),
            'roster', 'roster.id', '=', 'workforce_attendance.membership_id',
        )->whereBetween('local_date', [$from, $to])
            ->when(! $this->workspace->allows($actor, 'attendance.team'),
                fn ($query) => $query->where('membership_id', $actor->membershipReference))
            ->orderBy('local_date')->orderBy('roster.name')->orderBy('membership_id');
    }

    private function columns(): array
    {
        return ['membership_id', config('tenancy.enabled') ? DB::raw('NULL as name') : 'roster.name', 'local_date', 'checked_in_at', 'checked_out_at', 'timezone', 'location'];
    }

    private function namedRows(MemberContext $actor, Collection $rows): Collection
    {
        if (config('tenancy.enabled')) {
            $names = $this->directory->names($actor, $rows->pluck('membership_id'));
            $rows->each(function (object $row) use ($names): void {
                $row->name = $names[$row->membership_id] ?? 'Studio member';
            });
        }

        return $rows;
    }

    private function approvedLeave(MemberContext $actor, string $from, string $to): Builder
    {
        return $this->records->leave($actor)->where('status', 'approved')
            ->where('from_date', '<=', $to)->where('to_date', '>=', $from)
            ->when(! $this->workspace->allows($actor, 'attendance.team'),
                fn ($query) => $query->where('membership_id', $actor->membershipReference));
    }
}
