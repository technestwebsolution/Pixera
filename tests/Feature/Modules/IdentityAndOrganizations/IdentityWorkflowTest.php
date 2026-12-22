<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\IdentityAndOrganizations\Actions\RegisterAgency;
use App\Modules\IdentityAndOrganizations\Contracts\AgencyWorkspace;
use App\Modules\IdentityAndOrganizations\Contracts\MembershipAccess;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Models\Agency;
use App\Modules\IdentityAndOrganizations\Models\AgencyMembership;
use App\Modules\IdentityAndOrganizations\Models\AgencyRole;
use App\Modules\IdentityAndOrganizations\Models\IdentityAuditEvent;
use App\Modules\IdentityAndOrganizations\Services\MemberSessions;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Tests\Support\UsesIsolatedIdentityDatabase;

uses(UsesIsolatedIdentityDatabase::class);

beforeEach(function (): void {
    config(['identity.runtime_enabled' => true]);
    $this->withoutVite();
    Route::middleware('web')->group(base_path('routes/web.php'));
    Route::middleware(['api', 'web'])->prefix('api/v1')->group(app_path('Modules/IdentityAndOrganizations/Routes/api.php'));
});

function studioRegistration(array $overrides = []): array
{
    return array_replace(['full_name' => 'Synthetic Owner', 'agency_name' => 'Synthetic Studio', 'email' => 'owner@example.test',
        'phone' => '+919876543210', 'password' => 'synthetic-long-password', 'password_confirmation' => 'synthetic-long-password'], $overrides);
}

function registerVerifiedStudio(string $email = 'owner@example.test'): array
{
    (new RegisterAgency)->execute(studioRegistration(['email' => $email]));
    $user = User::where('email', $email)->firstOrFail();
    $user->forceFill(['email_verified_at' => now()])->save();

    return [$user, AgencyMembership::where('user_id', $user->id)->firstOrFail()];
}

test('public registration atomically provisions an unverified global identity and scoped initial administrator', function () {
    $this->postJson('/api/v1/auth/register', studioRegistration())->assertCreated()->assertJsonMissingPath('data.password');
    $user = User::where('email', 'owner@example.test')->firstOrFail();
    $membership = AgencyMembership::where('user_id', $user->id)->firstOrFail();
    $role = $membership->roles()->firstOrFail();

    expect(Hash::check('synthetic-long-password', $user->getAuthPassword()))->toBeTrue();
    expect($user->email_verified_at)->toBeNull();
    expect($user->getAttributes())->not->toHaveKeys(['agency_id', 'is_admin']);
    expect($membership->status)->toBe('active');
    expect($membership->agency->status)->toBe('active');
    expect($membership->agency->contact_email)->toBe('owner@example.test');
    expect($role->agency_id)->toBe($membership->agency_id);
    expect($role->permissions()->pluck('key')->all())->toBe(['dashboard.view']);
    expect(IdentityAuditEvent::where('actor_user_id', $user->id)->where('agency_id', $membership->agency_id)->count())->toBe(1);
    $this->assertGuest('web');
});

test('registration starts the gated email verification workflow without authenticating the new identity', function () {
    config(['identity.lifecycle_enabled' => true]);

    $this->postJson('/api/v1/auth/register', studioRegistration())->assertCreated();

    $user = User::where('email', 'owner@example.test')->firstOrFail();
    $verification = DB::table('identity_email_verifications')->where('user_id', $user->id)->first();

    expect($verification)->not->toBeNull()
        ->and($verification->delivery_status)->toBe('simulated')
        ->and($user->email_verified_at)->toBeNull();
    $this->assertGuest('web');
});

test('registration rejects unsupported privilege inputs', function (string $key) {
    $this->postJson('/api/v1/auth/register', studioRegistration([$key => 'synthetic-forged-value']))->assertUnprocessable()->assertJsonValidationErrors('request');
    expect(User::count())->toBe(0);
    expect(Agency::count())->toBe(0);
})->with(['role_id', 'agency_id', 'is_admin', 'membership_status', 'platform_permissions']);

test('registration rejects invalid fields without partial persistence', function (array $override, string $field) {
    $this->postJson('/api/v1/auth/register', studioRegistration($override))->assertUnprocessable()->assertJsonValidationErrors($field);
    expect(User::count())->toBe(0);
})->with([
    [['full_name' => ''], 'full_name'], [['agency_name' => []], 'agency_name'], [['email' => 'invalid'], 'email'], [['email' => 'owner@localhost'], 'email'],
    [['password_confirmation' => 'different'], 'password'], [['password' => 'short', 'password_confirmation' => 'short'], 'password'],
    [['password' => str_repeat('x', 73), 'password_confirmation' => str_repeat('x', 73)], 'password'],
    [['phone' => []], 'phone'], [['email' => []], 'email'],
]);

test('duplicate registration never merges an existing global identity or creates another agency', function () {
    $this->postJson('/api/v1/auth/register', studioRegistration())->assertCreated();
    $this->postJson('/api/v1/auth/register', studioRegistration(['agency_name' => 'Another Studio']))->assertUnprocessable();

    expect(User::count())->toBe(1);
    expect(Agency::count())->toBe(1);
});

test('registration audit failure rolls back user agency membership and role provisioning', function () {
    IdentityAuditEvent::creating(function (): never {
        throw new RuntimeException('Synthetic audit failure.');
    });
    try {
        expect(fn () => (new RegisterAgency)->execute(studioRegistration()))->toThrow(RuntimeException::class);
        expect(User::count())->toBe(0);
        expect(Agency::count())->toBe(0);
        expect(AgencyMembership::count())->toBe(0);
        expect(AgencyRole::count())->toBe(0);
        expect(DB::table('permissions')->count())->toBe(0);
    } finally {
        IdentityAuditEvent::flushEventListeners();
    }
});

test('native login rotates the session and requires explicit selection before dashboard access', function () {
    [$user, $membership] = registerVerifiedStudio();
    $this->withSession(['synthetic' => true]);
    $before = app('session.store')->getId();
    $this->postJson('/api/v1/auth/session', ['email' => $user->email, 'password' => 'synthetic-long-password'])
        ->assertOk()->assertJsonPath('data.context', null)->assertJsonMissingPath('data.user.password');
    expect(app('session.store')->getId())->not->toBe($before);
    $this->getJson('/api/v1/dashboard')->assertForbidden();
    $this->getJson('/api/v1/agencies')->assertOk()->assertJsonPath('data.0.id', $membership->agency_id);
    $this->getJson('/api/v1/dashboard')->assertForbidden();
    $this->putJson('/api/v1/auth/agency-context', ['agency_id' => $membership->agency_id])->assertOk();
    $this->getJson('/api/v1/dashboard')->assertOk()->assertJsonPath('data.user.id', $user->id)->assertJsonPath('data.agency.id', $membership->agency_id)->assertJsonPath('data.roles.0', 'Agency Admin');
    $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.context.agency_id', $membership->agency_id);
});

test('incorrect and unknown credentials have the same generic external failure', function () {
    [$user] = registerVerifiedStudio();
    $wrong = $this->postJson('/api/v1/auth/session', ['email' => $user->email, 'password' => 'incorrect'])->assertUnauthorized()->json();
    $unknown = $this->postJson('/api/v1/auth/session', ['email' => 'unknown@example.test', 'password' => 'incorrect'])->assertUnauthorized()->json();

    expect($wrong)->toBe($unknown);
    expect($wrong)->not->toHaveKeys(['exception', 'trace', 'failure']);
    $this->assertGuest('web');
});

test('unverified account login is denied outside the explicitly enabled local exception', function () {
    (new RegisterAgency)->execute(studioRegistration());
    config(['identity.allow_unverified_local' => true]);
    $this->postJson('/api/v1/auth/session', ['email' => 'owner@example.test', 'password' => 'synthetic-long-password'])->assertUnauthorized();
    $this->assertGuest('web');
});

test('the local exception allows native login without claiming verified email ownership', function () {
    (new RegisterAgency)->execute(studioRegistration());
    app()->instance('env', 'local');
    config(['identity.allow_unverified_local' => true]);
    $this->withSession(['_token' => 'synthetic-csrf-value'])->postJson('/api/v1/auth/session', ['email' => 'owner@example.test', 'password' => 'synthetic-long-password'], ['X-CSRF-TOKEN' => 'synthetic-csrf-value'])
        ->assertOk()->assertJsonPath('data.user.email_verified_at', null)->assertJsonPath('data.context', null);
});

test('foreign agency selection is rejected and clears an existing selected context', function () {
    [$user, $own] = registerVerifiedStudio();
    [, $foreign] = registerVerifiedStudio('foreign@example.test');
    $this->actingAs($user, 'web')->putJson('/api/v1/auth/agency-context', ['agency_id' => $own->agency_id])->assertOk();
    $this->putJson('/api/v1/auth/agency-context', ['agency_id' => $foreign->agency_id])->assertForbidden();
    $this->getJson('/api/v1/dashboard')->assertForbidden();
    expect(app('session.store')->has(MemberSessions::CONTEXT_KEY))->toBeFalse();
});

test('revocation and inactive agencies invalidate current dashboard context', function (string $target) {
    [$user, $membership] = registerVerifiedStudio();
    $this->actingAs($user, 'web')->putJson('/api/v1/auth/agency-context', ['agency_id' => $membership->agency_id])->assertOk();
    if ($target === 'agency') {
        $membership->agency->update(['status' => 'suspended']);
    } else {
        $membership->update(['status' => 'removed']);
    }
    $this->getJson('/api/v1/dashboard')->assertForbidden();
    expect(app('session.store')->has(MemberSessions::CONTEXT_KEY))->toBeFalse();
})->with(['agency', 'membership']);

test('a role name or removed permission cannot grant dashboard access', function () {
    [$user, $membership] = registerVerifiedStudio();
    $membership->roles()->firstOrFail()->permissions()->detach();
    $this->actingAs($user, 'web')->putJson('/api/v1/auth/agency-context', ['agency_id' => $membership->agency_id])->assertOk();
    $this->getJson('/api/v1/dashboard')->assertForbidden();
});

test('membership query failure fails closed and removes the selected context', function () {
    [$user, $membership] = registerVerifiedStudio();
    $this->actingAs($user, 'web')->putJson('/api/v1/auth/agency-context', ['agency_id' => $membership->agency_id])->assertOk();
    app()->instance(MembershipAccess::class, new class implements MembershipAccess
    {
        public function candidatesForPrincipal(int $principalReference): array
        {
            throw new RuntimeException('Synthetic repository failure.');
        }
    });
    $this->getJson('/api/v1/dashboard')->assertForbidden()->assertJsonMissingPath('exception');
    expect(app('session.store')->has(MemberSessions::CONTEXT_KEY))->toBeFalse();
});

test('logout invalidates authentication context and rotates the csrf token', function () {
    [$user, $membership] = registerVerifiedStudio();
    $this->actingAs($user, 'web')->withSession(['_token' => 'synthetic-old-csrf'])->putJson('/api/v1/auth/agency-context', ['agency_id' => $membership->agency_id])->assertOk();
    $this->deleteJson('/api/v1/auth/session')->assertOk();
    expect(app('session.store')->token())->not->toBe('synthetic-old-csrf');
    expect(app('session.store')->has(MemberSessions::CONTEXT_KEY))->toBeFalse();
    $this->getJson('/api/v1/dashboard')->assertUnauthorized();
    $this->getJson('/api/v1/me')->assertUnauthorized();
});

test('csrf is required for browser registration outside the test-only middleware bypass', function () {
    app()->instance('env', 'local');
    $this->postJson('/api/v1/auth/register', studioRegistration())->assertStatus(419)->assertJsonMissingPath('trace');
    expect(User::count())->toBe(0);
});

test('public registration is rate limited', function () {
    for ($attempt = 0; $attempt < 3; $attempt++) {
        $this->postJson('/api/v1/auth/register', studioRegistration(['email' => 'invalid']))->assertUnprocessable();
    }
    $this->postJson('/api/v1/auth/register', studioRegistration())->assertTooManyRequests();
    expect(User::count())->toBe(0);
});

test('login attempts are rate limited independently of account existence', function () {
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->postJson('/api/v1/auth/session', ['email' => 'unknown@example.test', 'password' => 'incorrect'])->assertUnauthorized();
    }
    $this->postJson('/api/v1/auth/session', ['email' => 'unknown@example.test', 'password' => 'incorrect'])->assertTooManyRequests();
});

test('database constraints reject duplicate memberships', function () {
    [$user, $membership] = registerVerifiedStudio();
    expect(fn () => AgencyMembership::create(['agency_id' => $membership->agency_id, 'user_id' => $user->id, 'status' => 'active']))->toThrow(UniqueConstraintViolationException::class);
});

test('composite foreign keys reject a foreign agency role assignment', function () {
    [, $membership] = registerVerifiedStudio();
    [, $foreign] = registerVerifiedStudio('foreign@example.test');
    $foreignRole = $foreign->roles()->firstOrFail();
    expect(fn () => DB::table('agency_membership_roles')->insert(['agency_id' => $membership->agency_id, 'membership_id' => $membership->id, 'role_id' => $foreignRole->id]))->toThrow(QueryException::class);
});

test('existing whitespace passwords are preserved at the HTTP sign-in boundary', function () {
    $user = User::factory()->create(['password' => '   ']);
    $this->postJson('/api/v1/auth/session', ['email' => $user->email, 'password' => '   '])->assertOk()->assertJsonPath('data.context', null);
});

test('the browser dashboard route enforces authentication selection and current permission', function () {
    [$user, $membership] = registerVerifiedStudio();
    $this->get('/dashboard')->assertRedirect('/login');
    $this->actingAs($user, 'web')->get('/dashboard')->assertRedirect('/agencies');
    $this->putJson('/api/v1/auth/agency-context', ['agency_id' => $membership->agency_id])->assertOk();
    $this->get('/dashboard')->assertOk()->assertViewIs('app');
    $this->deleteJson('/api/v1/auth/session')->assertOk();
    $this->get('/dashboard')->assertRedirect('/login');
});

test('API failures never expose internal exception details and registration is rolled back', function () {
    IdentityAuditEvent::creating(function (): never {
        throw new RuntimeException('Synthetic internal detail must not be returned.');
    });
    try {
        $this->postJson('/api/v1/auth/register', studioRegistration())->assertStatus(503)
            ->assertExactJson(['message' => 'The service is temporarily unavailable. Please try again later.']);
        expect(User::count())->toBe(0);
        expect(Agency::count())->toBe(0);
    } finally {
        IdentityAuditEvent::flushEventListeners();
    }
});

test('inactive or foreign tenant roles never grant dashboard permission', function (string $mode) {
    [$user, $membership] = registerVerifiedStudio();
    $ownRole = $membership->roles()->firstOrFail();
    if ($mode === 'inactive') {
        $ownRole->update(['status' => 'inactive']);
    } else {
        $membership->roles()->detach();
        [, $other] = registerVerifiedStudio('foreign@example.test');
        $foreignRole = $other->roles()->firstOrFail();
        $forged = new MemberContext($user->id, $membership->agency_id, $other->id);
        expect(app(AgencyWorkspace::class)->allows($forged, 'dashboard.view'))->toBeFalse();
    }
    $this->actingAs($user, 'web')->putJson('/api/v1/auth/agency-context', ['agency_id' => $membership->agency_id])->assertOk();
    $this->getJson('/api/v1/dashboard')->assertForbidden();
})->with(['inactive', 'foreign']);

test('database refresh preflight rejects unsafe inherited configuration before connecting', function (string $key, string $value) {
    $original = config($key);
    config([$key => $value]);
    try {
        expect(fn () => $this->assertIsolatedIdentityDatabase())->toThrow(RuntimeException::class, 'Identity workflow tests require uncached isolated in-memory SQLite.');
    } finally {
        config([$key => $original]);
    }
})->with([
    ['database.default', 'pgsql'],
    ['database.connections.sqlite.database', 'unsafe-file.sqlite'],
    ['database.connections.sqlite.url', 'unsafe-url'],
]);

test('registration and sign in use one case-insensitive global email identity', function () {
    $this->postJson('/api/v1/auth/register', studioRegistration(['email' => 'Owner@Example.Test']))->assertCreated();
    $user = User::firstOrFail();
    expect($user->email)->toBe('owner@example.test');
    $user->forceFill(['email_verified_at' => now()])->save();
    $this->postJson('/api/v1/auth/register', studioRegistration(['email' => 'OWNER@example.test']))->assertUnprocessable();
    expect(User::count())->toBe(1)->and(Agency::count())->toBe(1);
    $this->postJson('/api/v1/auth/session', ['email' => 'OWNER@EXAMPLE.TEST', 'password' => 'synthetic-long-password'])
        ->assertOk()->assertJsonPath('data.user.id', $user->id)->assertJsonPath('data.context', null);
});

test('legacy mixed-case identities are preserved and never duplicated by registration', function () {
    $legacy = User::factory()->create(['email' => 'Legacy@Example.Test', 'password' => 'synthetic-long-password']);
    $before = $legacy->fresh()->getAttributes();

    $this->postJson('/api/v1/auth/register', studioRegistration(['email' => 'legacy@example.test']))->assertUnprocessable();
    expect(fn () => app(RegisterAgency::class)->execute(studioRegistration(['email' => 'legacy@example.test'])))
        ->toThrow(ValidationException::class);
    $this->postJson('/api/v1/auth/session', ['email' => 'LEGACY@EXAMPLE.TEST', 'password' => 'synthetic-long-password'])->assertOk();

    expect(User::count())->toBe(1)->and(Agency::count())->toBe(0);
    expect($legacy->fresh()->email)->toBe($before['email']);
});

test('ambiguous legacy email identities cannot authenticate or select the first matching user', function () {
    User::factory()->create(['email' => 'Duplicate@example.test', 'password' => 'synthetic-long-password']);
    User::factory()->create(['email' => 'duplicate@example.test', 'password' => 'synthetic-long-password']);

    $this->postJson('/api/v1/auth/session', ['email' => 'duplicate@example.test', 'password' => 'synthetic-long-password'])->assertUnauthorized();
    $this->assertGuest('web');
    $this->getJson('/api/v1/dashboard')->assertUnauthorized();
});

test('unknown or invalid zero identity cannot authenticate through a numeric fallback', function () {
    $invalid = User::factory()->create(['id' => 0, 'email' => 'zero@example.test', 'password' => 'synthetic-long-password']);
    expect($invalid->id)->toBe(0);

    $this->postJson('/api/v1/auth/session', ['email' => 'unmatched@example.test', 'password' => 'synthetic-long-password'])->assertUnauthorized();
    $this->assertGuest('web');
    $this->postJson('/api/v1/auth/session', ['email' => 'zero@example.test', 'password' => 'synthetic-long-password'])->assertUnauthorized();
    $this->assertGuest('web');
});
