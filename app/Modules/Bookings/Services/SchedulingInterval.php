<?php

namespace App\Modules\Bookings\Services;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/** Half-open UTC interval: adjacent events are permitted; zero-length events are not. */
final readonly class SchedulingInterval
{
    public CarbonImmutable $start;

    public CarbonImmutable $end;

    public function __construct(string $start, string $end)
    {
        foreach ([$start, $end] as $timestamp) {
            if (! preg_match('/T\d{2}:\d{2}(?::\d{2})?(?:Z|[+-]\d{2}:\d{2})$/', $timestamp)) {
                throw new InvalidArgumentException('Scheduling timestamps require an explicit UTC offset.');
            }
        }
        $this->start = CarbonImmutable::parse($start)->utc();
        $this->end = CarbonImmutable::parse($end)->utc();
        if ($this->end->lessThanOrEqualTo($this->start)) {
            throw new InvalidArgumentException('The event must end after it starts.');
        }
    }

    public function overlaps(self $other): bool
    {
        return $this->start->lessThan($other->end) && $this->end->greaterThan($other->start);
    }
}
