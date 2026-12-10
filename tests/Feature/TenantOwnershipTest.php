<?php

use App\Modules\IdentityAndOrganizations\Services\Tenancy\TableOwnership;
use Illuminate\Support\Facades\DB;

it('rejects unclassified persistence rather than silently selecting a database', function () {
    expect(fn () => TableOwnership::owner('unregistered_business_records'))->toThrow(InvalidArgumentException::class);
});

it('distinguishes central authority business data and mixed historical audits', function () {
    expect(TableOwnership::owner('agency_memberships as members'))->toBe('central');
    expect(TableOwnership::owner('booking_assignments as assignments'))->toBe('tenant');
    expect(TableOwnership::owner('identity_audit_events'))->toBe('mixed');
    expect(TableOwnership::businessEvent('booking.crew.assigned'))->toBeTrue();
    expect(TableOwnership::businessEvent('employee.pending_account_created'))->toBeFalse();
});

it('blocks live connection aliases before an ordinary isolated test can connect', function () {
    expect(fn () => DB::connection('central')->getPdo())->toThrow(InvalidArgumentException::class);
    expect(fn () => DB::connection('pgsql')->getPdo())->toThrow(InvalidArgumentException::class);
});
