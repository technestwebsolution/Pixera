<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\IdentityAndOrganizations\Actions\RegisterAgency;
use App\Modules\IdentityAndOrganizations\Models\AgencyMembership;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

beforeEach(function (): void {
    if (getenv('PIXERA_PGSQL_WRITE_TESTS_APPROVED') !== 'yes') {
        $this->markTestSkipped('Explicit process-only PostgreSQL write-test approval is required.');
    }
    if (! defined('STORIX_PGSQL_TESTING') || DB::connection()->getDriverName() !== 'pgsql' || DB::connection()->getDatabaseName() !== 'storix_testing') {
        throw new RuntimeException('The guarded isolated PostgreSQL runner is required.');
    }
    if (! Schema::hasTable('agency_membership_roles')) {
        $this->markTestIncomplete('The reviewed testing migration must be separately authorized and applied first.');
    }
    DB::beginTransaction();
});

afterEach(function (): void {
    if (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
});

function pgIdentityPayload(): array
{
    return ['full_name' => 'Synthetic PostgreSQL Owner', 'agency_name' => 'Synthetic PostgreSQL Studio',
        'email' => 'pg-'.Str::uuid().'@example.test', 'password' => 'synthetic-long-password'];
}

test('PostgreSQL enforces membership uniqueness on the migrated dedicated testing schema', function () {
    $input = pgIdentityPayload();
    (new RegisterAgency)->execute($input);
    $user = User::where('email', $input['email'])->firstOrFail();
    $membership = AgencyMembership::where('user_id', $user->id)->firstOrFail();
    expect(fn () => DB::transaction(fn () => AgencyMembership::create(['agency_id' => $membership->agency_id, 'user_id' => $user->id, 'status' => 'active'])))
        ->toThrow(QueryException::class);
});

test('PostgreSQL rejects foreign-agency role assignment through composite foreign keys', function () {
    $first = pgIdentityPayload();
    $second = pgIdentityPayload();
    (new RegisterAgency)->execute($first);
    (new RegisterAgency)->execute($second);
    $own = AgencyMembership::where('user_id', User::where('email', $first['email'])->value('id'))->firstOrFail();
    $foreign = AgencyMembership::where('user_id', User::where('email', $second['email'])->value('id'))->firstOrFail();
    $role = $foreign->roles()->firstOrFail();
    expect(fn () => DB::transaction(fn () => DB::table('agency_membership_roles')->insert([
        'agency_id' => $own->agency_id, 'membership_id' => $own->id, 'role_id' => $role->id,
    ])))->toThrow(QueryException::class);
});
