<?php

use App\Modules\Bookings\Services\WorkforceSchedule;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\UsesIsolatedIdentityDatabase;

uses(UsesIsolatedIdentityDatabase::class);

it('creates additive bookings tables only in the isolated database', function () {
    foreach (['booking_projects', 'booking_events', 'booking_requirements', 'booking_assignments', 'booking_deliverables', 'booking_notes', 'booking_sequences'] as $table) {
        expect(Schema::hasTable($table))->toBeTrue();
    }
    $this->assertDatabaseCount('booking_projects', 0);
    $this->assertDatabaseCount('users', 0);
});

it('does not query bookings when operational activation is disabled', function () {
    config(['bookings.enabled' => false]);
    DB::enableQueryLog();
    DB::flushQueryLog();

    $result = app(WorkforceSchedule::class)->shoots(new MemberContext(1, 'synthetic-agency', 'synthetic-member'), '2026-12-01', '2026-12-14');

    expect($result)->toBeNull();
    expect(DB::getQueryLog())->toBeEmpty();
    DB::disableQueryLog();
});
