<?php

declare(strict_types=1);
use App\Jobs\ProvisionTenantDatabase;
use App\Models\User;
use App\Modules\IdentityAndOrganizations\Actions\RegisterAgency;
use App\Modules\IdentityAndOrganizations\Models\Agency;
use App\Modules\IdentityAndOrganizations\Models\AgencyMembership;
use App\Modules\IdentityAndOrganizations\Models\PlatformAdministrator;
use App\Modules\IdentityAndOrganizations\Services\MemberSessions;
use App\Modules\IdentityAndOrganizations\Services\PlatformAccess;
use App\Modules\IdentityAndOrganizations\Services\PlatformSessions;
use App\Modules\IdentityAndOrganizations\Services\ProvisionPlatformAdministrator;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantProvisioning;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\UsesIsolatedIdentityDatabase;

uses(UsesIsolatedIdentityDatabase::class);
beforeEach(function () {
    config(['platform.enabled' => true, 'platform.provisioning_enabled' => true, 'platform.identity_policy' => 'verified_email', 'identity.runtime_enabled' => true, 'identity.administration_enabled' => true]);
    $this->withoutVite();
    Route::middleware(['api', 'web'])->prefix('api/v1/platform')->group(app_path('Modules/IdentityAndOrganizations/Routes/platform.php'));
    Route::middleware(['api', 'web'])->prefix('api/v1')->group(app_path('Modules/IdentityAndOrganizations/Routes/api.php'));
});
function platformOperator($test): User
{
    $context = app(ProvisionPlatformAdministrator::class)->execute('Synthetic Operator', 'operator@example.test', 'synthetic-platform-password', 'synthetic-platform-password');
    $user = User::findOrFail($context->principal);
    $user->forceFill(['email_verified_at' => now()])->save();
    $test->actingAs($user, 'web')->withSession([PlatformSessions::KEY => ['principal' => $context->principal, 'administrator' => $context->administrator]]);

    return $user;
}
function platformAgency(): Agency
{
    app(RegisterAgency::class)->execute(['full_name' => 'Synthetic Agency Admin', 'agency_name' => 'Synthetic Studio', 'email' => 'studio-'.bin2hex(random_bytes(4)).'@example.test', 'password' => 'synthetic-studio-password']);

    return Agency::latest('created_at')->orderByDesc('id')->firstOrFail();
}
test('platform bootstrap creates native hashed identity and explicit authority without email proof', function () {
    $c = app(ProvisionPlatformAdministrator::class)->execute('Operator', ' Operator@Example.Test ', 'synthetic-platform-password', 'synthetic-platform-password');
    $u = User::find($c->principal);
    expect($u->email)->toBe('operator@example.test')->and($u->email_verified_at)->toBeNull()->and(Hash::check('synthetic-platform-password', $u->password))->toBeTrue();
    expect(DB::table('platform_admin_permissions')->count())->toBe(12)->and(DB::table('platform_audit_events')->value('actor_context'))->toBe('trusted_operator_bootstrap');
    expect(PlatformAdministrator::first()->toArray())->toBe([])->and(AgencyMembership::count())->toBe(0);
});
test('sealed bootstrap rejects any subsequent creation even after authority revocation', function () {
    platformOperator($this);
    PlatformAdministrator::query()->update(['status' => 'revoked', 'revoked_at' => now()]);
    try {
        app(ProvisionPlatformAdministrator::class)->execute('Other', 'other@example.test', 'synthetic-platform-password', 'synthetic-platform-password');
        $this->fail();
    } catch (ValidationException) {
    }
    expect(User::count())->toBe(1)->and(PlatformAdministrator::count())->toBe(1);
});
test('existing global identity cannot be converted or have its password overwritten', function () {
    $u = User::factory()->create(['email' => 'existing@example.test']);
    $old = $u->password;
    try {
        app(ProvisionPlatformAdministrator::class)->execute('Other', $u->email, 'synthetic-platform-password', 'synthetic-platform-password');
        $this->fail();
    } catch (ValidationException) {
    }
    expect($u->fresh()->password)->toBe($old)->and(PlatformAdministrator::count())->toBe(0);
});
test('bootstrap rejects invalid credentials atomically', function ($name, $email, $password, $confirmation) {
    expect(fn () => app(ProvisionPlatformAdministrator::class)->execute($name, $email, $password, $confirmation))->toThrow(ValidationException::class);
    expect(User::count())->toBe(0)->and(PlatformAdministrator::count())->toBe(0)->and((bool) DB::table('platform_controls')->value('bootstrap_completed'))->toBeFalse();
})->with([['', 'invalid', 'short', 'different'], ['Operator', 'invalid', 'synthetic-platform-password', 'synthetic-platform-password'], ['Operator', 'valid@example.test', 'short', 'short'], ['Operator', 'valid@example.test', 'synthetic-platform-password', 'different']]);
test('audit failure rolls back bootstrap identity permissions and seal', function () {
    DB::listen(function ($query) {
        if (str_contains($query->sql, 'insert into "platform_audit_events"')) {
            throw new RuntimeException('Synthetic audit unavailable');
        }
    });
    expect(fn () => app(ProvisionPlatformAdministrator::class)->execute('Operator', 'operator@example.test', 'synthetic-platform-password', 'synthetic-platform-password'))->toThrow(RuntimeException::class);
    expect(User::count())->toBe(0)->and(DB::table('platform_admin_permissions')->count())->toBe(0)->and((bool) DB::table('platform_controls')->value('bootstrap_completed'))->toBeFalse();
});
test('interactive command uses secret prompts and returns safe success without verification', function () {
    $this->artisan('pixera:platform-admin:create')->expectsQuestion('Full name', 'Synthetic Operator')->expectsQuestion('Email address', 'operator@example.test')
        ->expectsQuestion('Password', 'synthetic-platform-password')->expectsQuestion('Confirm password', 'synthetic-platform-password')
        ->expectsOutput('Initial platform authority created. Email verification and runtime eligibility remain separate.')->assertSuccessful();
    expect(User::first()->email_verified_at)->toBeNull();
});
test('provisioning command fails closed without explicit enablement', function () {
    config(['platform.provisioning_enabled' => false]);
    $this->artisan('pixera:platform-admin:create')->expectsOutput('Interactive, explicitly enabled initial provisioning is required.')->assertFailed();
    expect(User::count())->toBe(0);
});
test('platform sign in regenerates identity session and clears agency context', function () {
    $u = platformOperator($this);
    $old = session()->getId();
    $this->withSession([MemberSessions::CONTEXT_KEY => ['principal' => $u->id, 'agency' => 'synthetic', 'membership' => 'synthetic']]);
    $this->postJson('/api/v1/platform/auth/session', ['email' => $u->email, 'password' => 'synthetic-platform-password'])->assertOk()->assertJsonPath('data.user.id', $u->id);
    expect(session()->getId())->not->toBe($old)->and(session()->has(MemberSessions::CONTEXT_KEY))->toBeFalse();
    $this->getJson('/api/v1/platform/me')->assertOk();
    $this->deleteJson('/api/v1/platform/auth/session')->assertOk();
    expect(session()->has(PlatformSessions::KEY))->toBeFalse();
    $this->getJson('/api/v1/platform/dashboard')->assertUnauthorized();
});
test('platform proof eligibility rejects unverified identities and agency local exceptions', function () {
    $u = platformOperator($this);
    $u->forceFill(['email_verified_at' => null])->save();
    config(['identity.allow_unverified_local' => true]);
    $this->postJson('/api/v1/platform/auth/session', ['email' => $u->email, 'password' => 'synthetic-platform-password'])->assertUnauthorized();
});
test('unselected platform policy denies login even for a verified provisioned operator', function () {
    $u = platformOperator($this);
    config(['platform.identity_policy' => '']);
    $this->postJson('/api/v1/platform/auth/session', ['email' => $u->email, 'password' => 'synthetic-platform-password'])->assertUnauthorized();
});
test('ordinary agency identity cannot authenticate or access platform with forged member context', function () {
    $a = platformAgency();
    $m = $a->memberships()->first();
    $u = User::find($m->user_id);
    $u->forceFill(['email_verified_at' => now()])->save();
    $this->actingAs($u, 'web')->withSession([MemberSessions::CONTEXT_KEY => ['principal' => $u->id, 'agency' => $a->id, 'membership' => $m->id]]);
    $this->getJson('/api/v1/platform/dashboard')->assertForbidden();
    $this->postJson('/api/v1/platform/auth/session', ['email' => $u->email, 'password' => 'synthetic-studio-password'])->assertUnauthorized();
});
test('incorrect credentials and absent identities return the same generic failure', function () {
    $u = platformOperator($this);
    $one = $this->postJson('/api/v1/platform/auth/session', ['email' => $u->email, 'password' => 'wrong'])->assertUnauthorized()->json();
    $two = $this->postJson('/api/v1/platform/auth/session', ['email' => 'unknown@example.test', 'password' => 'wrong'])->assertUnauthorized()->json();
    expect($one)->toBe($two);
});
test('revoked inactive and permissionless platform identities fail closed', function ($status) {
    $u = platformOperator($this);
    PlatformAdministrator::where('user_id', $u->id)->update(['status' => $status]);
    $this->getJson('/api/v1/platform/dashboard')->assertForbidden();
    expect(session()->has(PlatformSessions::KEY))->toBeFalse();
})->with(['inactive', 'revoked']);
test('each platform operation requires its specific current permission', function () {
    platformOperator($this);
    DB::table('platform_admin_permissions')->where('permission', 'platform.settings.update')->delete();
    $this->patchJson('/api/v1/platform/settings', ['display_name' => 'Changed'])->assertForbidden();
    $this->getJson('/api/v1/platform/settings')->assertOk()->assertJsonPath('data.display_name', 'Pixera');
});
test('platform context cannot establish an agency context even when the operator is a member', function () {
    $u = platformOperator($this);
    $a = platformAgency();
    $this->putJson('/api/v1/auth/agency-context', ['agency_id' => $a->id])->assertForbidden();
    expect(session()->has(MemberSessions::CONTEXT_KEY))->toBeFalse();
});
test('platform dashboard counts real unique global users separately from memberships', function () {
    platformOperator($this);
    $a = platformAgency();
    $this->getJson('/api/v1/platform/dashboard')->assertOk()->assertJsonPath('data.metrics.global_users', 2)->assertJsonPath('data.metrics.memberships', 1)->assertJsonPath('data.metrics.agencies', 1);
    $this->getJson('/api/v1/platform/agencies?search=Synthetic&status=active&per_page=1&sort=name&direction=asc')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.total', 1);
    $this->getJson('/api/v1/platform/agencies?sort=password')->assertUnprocessable();
    $this->getJson('/api/v1/platform/agencies/'.$a->id)->assertOk()->assertJsonMissingPath('data.logo_path')->assertJsonMissingPath('data.password');
});
test('platform agency edits reject privileges and suspend reactivate preserve all identities and assignments', function () {
    platformOperator($this);
    $a = platformAgency();
    $m = $a->memberships()->first();
    $roles = DB::table('agency_membership_roles')->get()->toJson();
    $url = '/api/v1/platform/agencies/'.$a->id;
    $this->withHeader('X-Pixera-Platform-Agency', $a->id);
    $this->patchJson($url, ['name' => 'Updated Studio'])->assertOk()->assertJsonPath('data.name', 'Updated Studio');
    $this->patchJson($url, ['password' => 'synthetic-forbidden'])->assertUnprocessable();
    $this->postJson($url.'/suspend', ['reason' => 'Maintenance review'])->assertOk();
    expect($a->fresh()->status)->toBe('suspended')->and($m->fresh()->status)->toBe('active');
    $this->postJson($url.'/reactivate', ['reason' => 'Review completed'])->assertOk();
    expect($a->fresh()->status)->toBe('active')->and(DB::table('agency_membership_roles')->get()->toJson())->toBe($roles)->and(User::count())->toBe(2);
    $this->getJson('/api/v1/platform/audit-events?agency_id='.$a->id)->assertOk()->assertJsonPath('total', 3);
});
test('platform agency mutations require an explicit matching target and nonblank reason', function () {
    platformOperator($this);
    $a = platformAgency();
    $url = '/api/v1/platform/agencies/'.$a->id;
    $this->postJson($url.'/suspend', ['reason' => 'Valid reason'])->assertConflict();
    $this->withHeader('X-Pixera-Platform-Agency', $a->id)->postJson($url.'/suspend', ['reason' => ''])->assertUnprocessable();
});
test('platform membership lifecycle preserves last administrator and rejects foreign targeting and pending activation', function () {
    platformOperator($this);
    $a = platformAgency();
    $m = $a->memberships()->first();
    $this->withHeader('X-Pixera-Platform-Agency', $a->id);
    $base = '/api/v1/platform/agencies/'.$a->id.'/memberships';
    $this->getJson($base)->assertOk()->assertJsonCount(1, 'data');
    $this->postJson($base.'/'.$m->id.'/deactivate', ['reason' => 'Synthetic review'])->assertUnprocessable()->assertJsonValidationErrors('administration');
    $other = platformAgency();
    $foreign = $other->memberships()->first();
    $this->patchJson($base.'/'.$foreign->id, ['display_name' => 'Not permitted', 'reason' => 'Synthetic review'])->assertNotFound();
    $this->patchJson($base.'/'.$m->id, ['role_ids' => [$foreign->roles()->first()->id], 'reason' => 'Synthetic review'])->assertUnprocessable();
    $pending = User::factory()->create(['identity_status' => 'pending_activation']);
    $pm = AgencyMembership::create(['agency_id' => $a->id, 'user_id' => $pending->id, 'status' => 'suspended', 'onboarding_status' => 'pending_activation']);
    $this->postJson($base.'/'.$pm->id.'/activate', ['reason' => 'Cannot bypass proof'])->assertUnprocessable();
});
test('authorized membership edits affect only the target membership and audit the actual platform actor', function () {
    $u = platformOperator($this);
    $a = platformAgency();
    $member = $a->memberships()->first();
    $member->user->forceFill(['email_verified_at' => now()])->save();
    $global = $member->user->name;
    $this->withHeader('X-Pixera-Platform-Agency', $a->id)->patchJson('/api/v1/platform/agencies/'.$a->id.'/memberships/'.$member->id, ['display_name' => 'Studio Alias', 'reason' => 'Approved correction'])->assertOk();
    expect($member->fresh()->display_name)->toBe('Studio Alias')->and($member->user->fresh()->name)->toBe($global);
    expect(DB::table('platform_audit_events')->where('event', 'platform.membership.updated')->value('actor_user_id'))->toBe($u->id);
});
test('platform settings are allowlisted validated and affect only future agency defaults', function () {
    platformOperator($this);
    $old = platformAgency();
    $this->patchJson('/api/v1/platform/settings', ['default_timezone' => 'Asia/Kolkata', 'default_currency' => 'USD'])->assertUnprocessable();
    $this->patchJson('/api/v1/platform/settings', ['default_timezone' => 'Asia/Kolkata', 'default_currency' => 'INR'])->assertOk();
    expect($old->fresh()->timezone)->toBe('UTC');
    $new = platformAgency();
    expect($new->timezone)->toBe('Asia/Kolkata')->and($new->currency)->toBe('INR');
    $this->patchJson('/api/v1/platform/settings', ['APP_KEY' => 'synthetic-value'])->assertUnprocessable();
    $this->patchJson('/api/v1/platform/settings', ['default_timezone' => 'invalid', 'default_currency' => 'BAD'])->assertUnprocessable();
});
test('audit failure rolls back agency status changes', function () {
    platformOperator($this);
    $a = platformAgency();
    DB::listen(function ($query) {
        if (str_contains($query->sql, 'insert into "platform_audit_events"')) {
            throw new RuntimeException('Synthetic audit failure');
        }
    });
    $this->withHeader('X-Pixera-Platform-Agency', $a->id)->postJson('/api/v1/platform/agencies/'.$a->id.'/suspend', ['reason' => 'Synthetic review'])->assertStatus(503);
    expect($a->fresh()->status)->toBe('active');
});
test('platform login is rate limited without enumerating identities', function () {
    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/api/v1/platform/auth/session', ['email' => 'unknown@example.test', 'password' => 'wrong'])->assertUnauthorized();
    }
    $this->postJson('/api/v1/platform/auth/session', ['email' => 'unknown@example.test', 'password' => 'wrong'])->assertTooManyRequests();
});

test('platform suspension invalidates stale agency context without damaging another agency', function () {
    $operator = platformOperator($this);
    $a = platformAgency();
    $m = $a->memberships()->first();
    $other = platformAgency();
    $this->withHeader('X-Pixera-Platform-Agency', $a->id)->postJson('/api/v1/platform/agencies/'.$a->id.'/suspend', ['reason' => 'Operational review'])->assertOk();
    $user = $m->user;
    $user->forceFill(['email_verified_at' => now()])->save();
    $this->postJson('/api/v1/auth/session', ['email' => $user->email, 'password' => 'synthetic-studio-password'])->assertOk();
    $this->withSession([MemberSessions::CONTEXT_KEY => ['principal' => $user->id, 'agency' => $a->id, 'membership' => $m->id]]);
    $this->getJson('/api/v1/dashboard')->assertForbidden();
    expect(session()->has(MemberSessions::CONTEXT_KEY))->toBeFalse()->and($other->fresh()->status)->toBe('active');
});
test('public registration ignores no privilege fields and never provisions platform authority', function () {
    $this->postJson('/api/v1/auth/register', ['full_name' => 'Synthetic Owner', 'agency_name' => 'Synthetic Studio', 'email' => 'registered@example.test', 'password' => 'synthetic-studio-password', 'password_confirmation' => 'synthetic-studio-password', 'platform_admin' => true])->assertUnprocessable();
    expect(PlatformAdministrator::count())->toBe(0);
});
test('agency role endpoints reject platform capability identifiers', function () {
    $a = platformAgency();
    $m = $a->memberships()->first();
    $u = $m->user;
    $u->forceFill(['email_verified_at' => now()])->save();
    $this->actingAs($u, 'web')->withSession([MemberSessions::CONTEXT_KEY => ['principal' => $u->id, 'agency' => $a->id, 'membership' => $m->id]])->withHeader('X-Pixera-Agency', $a->id);
    $this->postJson('/api/v1/roles', ['name' => 'Forbidden platform role', 'permission_keys' => ['platform.agencies.suspend']])->assertUnprocessable();
    expect(PlatformAdministrator::count())->toBe(0);
});
test('platform privilege deletion is revalidated and unsupported domain capabilities deny', function () {
    $u = platformOperator($this);
    $c = app(PlatformAccess::class)->eligible($u);
    expect(fn () => app(PlatformAccess::class)->authorize($c, 'platform.*'))->toThrow(HttpException::class);
    DB::table('platform_admin_permissions')->where('administrator_id', $c->administrator)->where('permission', 'platform.agencies.view')->delete();
    $this->getJson('/api/v1/platform/agencies')->assertForbidden();
});
test('ordinary sessions cannot invoke platform logout or platform settings', function () {
    $u = User::factory()->create();
    $this->actingAs($u, 'web');
    $this->deleteJson('/api/v1/platform/auth/session')->assertForbidden();
    $this->getJson('/api/v1/platform/settings')->assertForbidden();
});

test('agency detail activity cannot bypass audit permissions', function () {
    platformOperator($this);
    $a = platformAgency();
    DB::table('platform_admin_permissions')->where('permission', 'platform.audit.view')->delete();
    $this->getJson('/api/v1/platform/agencies/'.$a->id)->assertOk()->assertJsonPath('data.recent_activity', [])->assertJsonPath('data.agency_activity', []);
    $this->getJson('/api/v1/platform/audit-events')->assertForbidden();
});
test('principal substituted platform session is cleared without tenant authority', function () {
    platformOperator($this);
    $other = User::factory()->create();
    $this->withSession([PlatformSessions::KEY => ['principal' => $other->id, 'administrator' => 1]])->getJson('/api/v1/platform/me')->assertForbidden();
    expect(session()->has(PlatformSessions::KEY))->toBeFalse();
});

test('dual-authority operator reauthenticates explicitly before returning to agency membership', function () {
    $u = platformOperator($this);
    $a = platformAgency();
    $admin = $a->memberships()->first();
    $member = AgencyMembership::create(['agency_id' => $a->id, 'user_id' => $u->id, 'status' => 'active', 'onboarding_status' => 'ready']);
    $member->roles()->attach($admin->roles()->first()->id, ['agency_id' => $a->id]);
    $this->getJson('/api/v1/me')->assertUnauthorized();
    $this->getJson('/api/v1/agencies')->assertUnauthorized();
    $this->postJson('/api/v1/auth/session', ['email' => $u->email, 'password' => 'synthetic-platform-password'])->assertOk();
    expect(session()->has(PlatformSessions::KEY))->toBeFalse()->and(session()->has(MemberSessions::CONTEXT_KEY))->toBeFalse();
    $this->getJson('/api/v1/platform/me')->assertForbidden();
    $this->putJson('/api/v1/auth/agency-context', ['agency_id' => $a->id])->assertOk();
    $this->getJson('/api/v1/dashboard')->assertOk();
});

test('platform membership list and detail reads record scoped actor audit evidence', function () {
    $operator = platformOperator($this);
    $agency = platformAgency();
    $member = AgencyMembership::where('agency_id', $agency->id)->firstOrFail();

    $this->getJson('/api/v1/platform/agencies/'.$agency->id.'/memberships')->assertOk();
    $this->getJson('/api/v1/platform/agencies/'.$agency->id.'/memberships/'.$member->id)->assertOk();

    $events = DB::table('platform_audit_events')->whereIn('event', ['platform.memberships.viewed', 'platform.membership.viewed'])->get();
    expect($events)->toHaveCount(2);
    foreach ($events as $event) {
        expect($event->actor_user_id)->toBe($operator->id)
            ->and($event->agency_id)->toBe($agency->id)
            ->and($event->actor_context)->toBe('platform');
    }
    expect($events->firstWhere('event', 'platform.membership.viewed')->target_reference)->toBe($member->id);
});

test('platform membership reads release no data when mandatory audit persistence fails', function () {
    platformOperator($this);
    $agency = platformAgency();
    $member = AgencyMembership::where('agency_id', $agency->id)->firstOrFail();
    DB::statement('DROP TABLE platform_audit_events');

    $this->getJson('/api/v1/platform/agencies/'.$agency->id.'/memberships')->assertServiceUnavailable()->assertJsonMissingPath('data');
    $this->getJson('/api/v1/platform/agencies/'.$agency->id.'/memberships/'.$member->id)->assertServiceUnavailable()->assertJsonMissingPath('data');
});

test('tenant provisioning retry uses scoped platform authority and the existing platform agency header', function () {
    $agency = platformAgency();
    $operator = platformOperator($this);
    config(['tenancy.enabled' => true, 'tenancy.central_connection' => 'sqlite']);
    $tenant = app(TenantProvisioning::class)->reserve($agency->id);
    DB::table('tenant_databases')->where('id', $tenant)->update(['status' => 'failed', 'failure_code' => 'provisioning_failed']);
    DB::table('tenant_provisioning_operations')->where('tenant_id', $tenant)->update(['status' => 'failed', 'attempts' => 3]);
    Queue::fake();
    $url = '/api/v1/platform/agencies/'.$agency->id.'/tenant/retry';
    $this->withHeader('X-Pixera-Platform-Agency', 'different-agency')->postJson($url, ['reason' => 'Synthetic authorized retry'])->assertConflict();
    $this->withHeader('X-Pixera-Platform-Agency', $agency->id)->postJson($url, ['reason' => 'Synthetic authorized retry'])->assertAccepted()->assertJsonPath('data.status', 'pending')->assertJsonMissingPath('data.secret_reference');
    expect(DB::table('tenant_provisioning_operations')->where('tenant_id', $tenant)->value('attempts'))->toBe(0);
    Queue::assertPushedOn('tenant-provisioning', ProvisionTenantDatabase::class);
    expect(DB::table('platform_audit_events')->where('event', 'platform.tenant.provisioning_retried')->exists())->toBeTrue();
    $admin = PlatformAdministrator::where('user_id', $operator->id)->value('id');
    DB::table('platform_admin_permissions')->where('administrator_id', $admin)->where('permission', 'platform.agencies.update')->delete();
    $this->postJson($url, ['reason' => 'Synthetic unauthorized retry'])->assertForbidden();
});
