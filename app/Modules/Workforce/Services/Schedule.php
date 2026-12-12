<?php

declare(strict_types=1);

namespace App\Modules\Workforce\Services;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\WorkforceDirectory;
use App\Modules\Workforce\Contracts\BookingSchedule;
use App\Modules\Workforce\Repositories\WorkforceRecords;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;
use stdClass;

final class Schedule
{
    public function __construct(
        private readonly WorkforceDirectory $directory,
        private readonly WorkforceRecords $records,
        private readonly ?BookingSchedule $bookings = null,
    ) {}

    public function calendar(MemberContext $actor, ?string $date, int $days): array
    {
        $timezone = $this->directory->timezone($actor);
        $today = CarbonImmutable::now($timezone)->startOfDay();
        $first = $date ? CarbonImmutable::parse($date, $timezone) : $today;
        $dates = array_map(fn (int $offset): string => $first->addDays($offset)->toDateString(), range(0, $days - 1));

        $shoots = $this->bookings?->shoots($actor, $dates[0], $dates[$days - 1]);

        return [
            'dates' => $dates, 'today' => $today->toDateString(), 'bookings_available' => $shoots !== null,
            'shoots' => $shoots,
            'roster' => $days > 1 ? $this->roster($actor, $dates[0], $dates[$days - 1]) : null,
        ];
    }

    private function roster(MemberContext $actor, string $from, string $to): array
    {
        $people = $this->directory->people($actor)->where('members.status', 'active')
            ->where('members.onboarding_status', 'ready')->where('people.identity_status', 'active')
            ->orderBy('people.name')->orderBy('members.id')->paginate(50, ['members.id', 'people.name']);
        $leave = $this->records->leave($actor)->where('status', 'approved')
            ->whereIn('membership_id', $people->pluck('id'))->where('from_date', '<=', $to)->where('to_date', '>=', $from)
            ->get(['membership_id', 'from_date', 'to_date'])->groupBy('membership_id');
        /** @var LengthAwarePaginator<int, stdClass> $people */
        $people->through(function (stdClass $person) use ($leave): array {
            return ['id' => $person->id, 'name' => $person->name,
                'leave' => $leave->get($person->id, collect())->map(fn (stdClass $row): array => [
                    'from' => $row->from_date, 'to' => $row->to_date,
                ])->all()];
        });

        return $people->toArray();
    }
}
