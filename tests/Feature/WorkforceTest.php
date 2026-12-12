<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\IdentityAndOrganizations\Actions\RegisterAgency;
use App\Modules\IdentityAndOrganizations\Models\AgencyMembership;
use App\Modules\IdentityAndOrganizations\Models\AgencyRole;
use App\Modules\IdentityAndOrganizations\Models\IdentityAuditEvent;
use App\Modules\Workforce\Contracts\BookingSchedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Support\UsesIsolatedIdentityDatabase;

uses(UsesIsolatedIdentityDatabase::class);

beforeEach(function (): void {
    config(['identity.runtime_enabled' => true, 'identity.administration_enabled' => true,
        'identity.settings_configuration_enabled' => true, 'workforce.enabled' => true, 'workforce.attendance_enabled' => true]);
    $this->withoutVite();
    Route::middleware(['api', 'web'])->prefix('api/v1')->group(app_path('Modules/IdentityAndOrganizations/Routes/api.php'));
    Route::middleware(['api', 'web'])->prefix('api/v1/workforce')->group(app_path('Modules/Workforce/Routes/api.php'));
    Route::middleware('web')->group(app_path('Modules/Workforce/Routes/web.php'));
    (new RegisterAgency)->execute(['full_name' => 'Workforce Tester', 'agency_name' => 'Synthetic studio',
        'email' => 'crew@example.test', 'password' => 'synthetic-workforce-test-value']);
    $this->actor = User::where('email', 'crew@example.test')->firstOrFail();
    $this->actor->forceFill(['email_verified_at' => now()])->save();
    $this->member = AgencyMembership::where('user_id', $this->actor->id)->firstOrFail();
    $this->agency = $this->member->agency_id;
});

function selectWorkforceAgency($test): void
{
    $test->actingAs($test->actor, 'web')->putJson('/api/v1/auth/agency-context', ['agency_id' => $test->agency])->assertOk();
    $test->withHeader('X-Pixera-Agency', $test->agency);
}

test('seven guarded browser pages accept direct access only after agency selection', function (): void {
    $paths = ['/crew', '/crew/one-day', '/crew/freelancer-requests', '/crew/attendance',
        '/crew/attendance/month', '/crew/attendance/leave', '/crew/attendance/holidays'];
    foreach ($paths as $path) {
        $this->getJson($path)->assertUnauthorized();
    }
    $this->actingAs($this->actor, 'web')->getJson('/crew')->assertForbidden();
    selectWorkforceAgency($this);
    foreach ($paths as $path) {
        $this->get($path)->assertOk()->assertSee('id="app"', false);
    }
});

test('gated schedule returns the exact calendar window and rejects a stale agency or missing permission', function (): void {
    selectWorkforceAgency($this);
    $this->getJson('/api/v1/workforce/crew/schedule?date=2026-12-29')->assertOk()
        ->assertJsonCount(14, 'data.dates')->assertJsonPath('data.dates.13', '2027-01-11')->assertJsonPath('data.bookings_available', false);
    $this->getJson('/api/v1/workforce/crew/day?date=2026-12-29')->assertOk()->assertJsonCount(1, 'data.dates');
    $this->getJson('/api/v1/workforce/crew/requests')->assertOk()->assertJsonPath('data.waiting_count', null);
    $this->withHeader('X-Pixera-Agency', 'invalid')->getJson('/api/v1/workforce/attendance/today')->assertConflict();
    DB::table('agency_role_permissions')->where('agency_id', $this->agency)->where('permission_key', 'crew.view')->delete();
    $this->withHeader('X-Pixera-Agency', $this->agency)->getJson('/crew')->assertForbidden();
});

test('office attendance uses server time, records configured shift and supports idempotent close', function (): void {
    selectWorkforceAgency($this);
    $this->patchJson('/api/v1/settings/studio', ['expected_revision' => 0,
        'shift_start' => '09:00', 'shift_end' => '17:00', 'office_location' => 'Test office'])->assertOk();
    $this->getJson('/api/v1/settings/studio')->assertOk()->assertJsonPath('data.office_location', 'Test office');
    DB::table('agencies')->where('id', $this->agency)->update(['timezone' => 'Asia/Kolkata']);
    $this->travelTo(now('UTC')->setDate(2026, 12, 4)->setTime(20, 0));
    $endpoint = '/api/v1/workforce/attendance/';
    $id = (string) Str::uuid();
    $this->postJson($endpoint.'out', ['session' => $id])->assertNotFound();
    $this->postJson($endpoint.'in', ['session' => $id, 'checked_in_at' => '2020-01-01'])->assertUnprocessable();
    $this->postJson($endpoint.'in', ['session' => $id])->assertNoContent();
    $this->postJson($endpoint.'in', ['session' => $id])->assertNoContent();
    $this->postJson($endpoint.'in', ['session' => (string) Str::uuid()])->assertConflict();
    $this->getJson($endpoint.'today')->assertOk()->assertJsonPath('data.date', '2026-12-05')
        ->assertJsonPath('data.rows.0.checked_out_at', null);
    $this->travel(90)->minutes();
    $this->postJson($endpoint.'out', ['session' => $id])->assertNoContent();
    $this->postJson($endpoint.'out', ['session' => $id])->assertNoContent();
    $this->getJson($endpoint.'month?month=2026-12')->assertOk()->assertJsonCount(1, 'data.rows')
        ->assertJsonPath('data.rows.0.local_date', '2026-12-05')->assertJsonPath('data.export_available', false);
    $this->assertDatabaseHas('workforce_attendance', ['local_date' => '2026-12-05', 'shift_start' => '09:00', 'id' => $id]);
    expect(IdentityAuditEvent::whereIn('event', ['workforce.checked_in', 'workforce.checked_out'])->count())->toBe(2);
});

test('office check in fails closed without configuration or activation', function (): void {
    selectWorkforceAgency($this);
    $endpoint = '/api/v1/workforce/attendance/in';
    $input = ['session' => (string) Str::uuid()];
    $this->postJson($endpoint, $input)->assertConflict();
    config(['workforce.attendance_enabled' => false]);
    $this->postJson($endpoint, $input)->assertNotFound();
    $this->assertDatabaseCount('workforce_attendance', 0);
});

test('leave uses active scoped Settings types, rejects overlaps and prevents self approval', function (): void {
    selectWorkforceAgency($this);
    $this->postJson('/api/v1/workforce/leave', ['from_date' => '2026-12-08', 'to_date' => '2026-12-09',
        'leave_type_id' => (string) Str::uuid(), 'reason' => 'Private fixture'])->assertUnprocessable();
    $type = $this->postJson('/api/v1/settings/lists/leave_types', ['expected_revision' => 0, 'name' => 'Personal'])->assertCreated()->json('data.id');
    $input = ['from_date' => '2026-12-08', 'to_date' => '2026-12-09', 'leave_type_id' => $type, 'reason' => 'Private fixture'];
    $this->postJson('/api/v1/workforce/leave', $input)->assertNoContent();
    $this->postJson('/api/v1/workforce/leave', $input)->assertUnprocessable()->assertJsonValidationErrors('from_date');
    $id = $this->getJson('/api/v1/workforce/leave')->assertOk()->assertJsonPath('data.requests.data.0.own', true)->json('data.requests.data.0.id');
    $this->patchJson('/api/v1/workforce/leave/'.$id, ['expected_revision' => 1, 'status' => 'approved'])->assertNotFound();
    $this->patchJson('/api/v1/workforce/leave/'.$id, ['expected_revision' => 1, 'status' => 'cancelled'])->assertNoContent();
    $this->assertDatabaseHas('workforce_leave', ['id' => $id, 'status' => 'cancelled']);
    expect(IdentityAuditEvent::where('event', 'workforce.leave_requested')->firstOrFail()->changes)->toBe([]);
});

test('holidays support scoped create, revision checked edit, and archive', function (): void {
    selectWorkforceAgency($this);
    $endpoint = '/api/v1/workforce/holidays';
    $input = ['date' => '2026-12-08', 'name' => 'Studio closure'];
    $this->postJson($endpoint, $input)->assertNoContent();
    $this->postJson($endpoint, $input)->assertUnprocessable()->assertJsonValidationErrors('date');
    $id = $this->getJson($endpoint)->assertOk()->assertJsonPath('data.total', 1)->json('data.data.0.id');
    $this->patchJson($endpoint.'/'.Str::uuid(), $input + ['expected_revision' => 1])->assertNotFound();
    $this->patchJson($endpoint.'/'.$id, ['expected_revision' => 1, 'name' => 'Updated closure', 'date' => '2026-12-09'])->assertNoContent();
    $this->deleteJson($endpoint.'/'.$id, ['expected_revision' => 1])->assertConflict();
    $this->deleteJson($endpoint.'/'.$id, ['expected_revision' => 2])->assertNoContent();
    $this->getJson($endpoint)->assertOk()->assertJsonPath('data.total', 0);
    $this->assertDatabaseHas('workforce_holidays', ['id' => $id, 'revision' => 3]);
});

test('booking read contract distinguishes unavailable from authoritative empty days', function (): void {
    $bookings = Mockery::mock(BookingSchedule::class);
    $bookings->shouldReceive('shoots')->once()->withArgs(
        fn ($actor, $from, $to) => $actor->agencyReference === $this->agency && $from === '2026-12-05' && $to === '2026-12-05',
    )->andReturn([]);
    app()->instance(BookingSchedule::class, $bookings);

    selectWorkforceAgency($this);
    $this->getJson('/api/v1/workforce/crew/day?date=2026-12-05')->assertOk()
        ->assertJsonPath('data.bookings_available', true)->assertJsonPath('data.shoots', []);
});

test('a foreign agency cannot read or archive a holiday even when its identifier is known', function (): void {
    selectWorkforceAgency($this);
    $endpoint = '/api/v1/workforce/holidays';
    $this->postJson($endpoint, ['name' => 'Private studio holiday', 'date' => '2026-12-08'])->assertNoContent();
    $holiday = $this->getJson($endpoint)->assertOk()->json('data.data.0.id');
    $this->deleteJson('/api/v1/auth/session')->assertOk();
    (new RegisterAgency)->execute(['full_name' => 'Second Tester', 'agency_name' => 'Separate Studio',
        'email' => 'second-crew@example.test', 'password' => 'synthetic-second-workforce-test']);
    $this->actor = User::where('email', 'second-crew@example.test')->firstOrFail();
    $this->actor->forceFill(['email_verified_at' => now()])->save();
    $this->agency = AgencyMembership::where('user_id', $this->actor->id)->value('agency_id');
    selectWorkforceAgency($this);
    $this->getJson($endpoint)->assertOk()->assertJsonPath('data.total', 0);
    $this->deleteJson($endpoint.'/'.$holiday, ['expected_revision' => 1])->assertNotFound();
    $this->assertDatabaseHas('workforce_holidays', ['id' => $holiday, 'archived_at' => null]);
});

test('audit failure rolls back a holiday write', function (): void {
    selectWorkforceAgency($this);
    IdentityAuditEvent::creating(static function (IdentityAuditEvent $event): void {
        if ($event->event === 'workforce.holiday_added') {
            throw new RuntimeException('Synthetic audit failure');
        }
    });
    $this->postJson('/api/v1/workforce/holidays', ['name' => 'Fixture', 'date' => '2026-12-08'])->assertServiceUnavailable();
    $this->assertDatabaseCount('workforce_holidays', 0);
});

test('a permitted reviewer can approve another member and approved leave reaches the schedule without reasons', function (): void {
    selectWorkforceAgency($this);
    $reviewer = $this->actor;
    $type = $this->postJson('/api/v1/settings/lists/leave_types', ['expected_revision' => 0, 'name' => 'Personal'])->assertCreated()->json('data.id');
    $member = User::factory()->create(['email_verified_at' => now()]);
    $membership = AgencyMembership::create(['agency_id' => $this->agency, 'user_id' => $member->id,
        'status' => 'active', 'onboarding_status' => 'ready']);
    $role = AgencyRole::create(['agency_id' => $this->agency,
        'name' => 'Leave requester', 'status' => 'active']);
    $role->permissions()->attach(['leave.view' => ['agency_id' => $this->agency]]);
    $membership->roles()->attach($role->id, ['agency_id' => $this->agency]);

    $this->deleteJson('/api/v1/auth/session')->assertOk();
    $this->actor = $member;
    selectWorkforceAgency($this);
    $this->postJson('/api/v1/workforce/leave', ['from_date' => '2026-12-10', 'to_date' => '2026-12-11',
        'reason' => 'Private fixture reason', 'leave_type_id' => $type])->assertNoContent();
    $id = $this->getJson('/api/v1/workforce/leave')->assertOk()->json('data.requests.data.0.id');
    $this->patchJson('/api/v1/workforce/leave/'.$id, ['status' => 'approved', 'expected_revision' => 1])->assertForbidden();

    $this->deleteJson('/api/v1/auth/session')->assertOk();
    $this->actor = $reviewer;
    selectWorkforceAgency($this);
    $this->patchJson('/api/v1/workforce/leave/'.$id, ['status' => 'approved', 'expected_revision' => 1])->assertNoContent();
    $this->getJson('/api/v1/workforce/crew/schedule?date=2026-12-09')->assertOk()
        ->assertJsonFragment(['from' => '2026-12-10', 'to' => '2026-12-11'])
        ->assertJsonMissing(['reason' => 'Private fixture reason']);
});

test('disabled Workforce exposes only authenticated agency shells without reading workforce tables', function (): void {
    selectWorkforceAgency($this);
    config(['workforce.enabled' => false]);
    DB::enableQueryLog();
    DB::flushQueryLog();
    foreach (['/crew', '/crew/one-day', '/crew/freelancer-requests', '/crew/attendance',
        '/crew/attendance/month', '/crew/attendance/leave', '/crew/attendance/holidays'] as $path) {
        $this->get($path)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    }
    $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.workspace.workforce_enabled', false);
    $this->getJson('/api/v1/workforce/crew/schedule')->assertNotFound();
    expect(collect(DB::getQueryLog())->filter(fn ($query) => str_contains($query['query'], 'workforce_')))->toBeEmpty();
    DB::disableQueryLog();
    $this->deleteJson('/api/v1/auth/session')->assertOk();
    $this->getJson('/crew')->assertUnauthorized();
});
