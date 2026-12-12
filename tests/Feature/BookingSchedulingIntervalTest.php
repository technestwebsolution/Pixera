<?php

use App\Modules\Bookings\Services\SchedulingInterval;

it('allows adjacent events while detecting overnight and enclosing conflicts', function () {
    $night = new SchedulingInterval('2026-12-07T22:00:00+05:30', '2026-12-08T03:00:00+05:30');
    $adjacent = new SchedulingInterval('2026-12-08T03:00:00+05:30', '2026-12-08T04:00:00+05:30');
    $overlap = new SchedulingInterval('2026-12-07T23:00:00+05:30', '2026-12-08T01:00:00+05:30');

    expect($night->overlaps($adjacent))->toBeFalse();
    expect($night->overlaps($overlap))->toBeTrue();
    expect($overlap->overlaps($night))->toBeTrue();
    expect($night->start->format('Y-m-d H:i:s'))->toBe('2026-12-07 16:30:00');
});

it('rejects missing offsets and empty or inverted intervals', function (string $start, string $end) {
    expect(fn () => new SchedulingInterval($start, $end))->toThrow(InvalidArgumentException::class);
})->with([
    ['2026-12-07T09:00:00', '2026-12-07T10:00:00'],
    ['2026-12-07T09:00:00Z', '2026-12-07T09:00:00Z'],
    ['2026-12-07T10:00:00Z', '2026-12-07T09:00:00Z'],
]);
