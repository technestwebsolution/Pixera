<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\IdentityAndOrganizations\Actions\RegisterAgency;
use App\Modules\IdentityAndOrganizations\Contracts\SimulatedIdentityDelivery;
use App\Modules\IdentityAndOrganizations\DTOs\SimulatedDeliveryReceipt;
use App\Modules\IdentityAndOrganizations\DTOs\SimulatedDeliveryRequest;
use App\Modules\IdentityAndOrganizations\Models\Agency;
use App\Modules\IdentityAndOrganizations\Models\AgencyInvitation;
use App\Modules\IdentityAndOrganizations\Models\AgencyMembership;
use App\Modules\IdentityAndOrganizations\Models\AgencyRole;
use App\Modules\IdentityAndOrganizations\Models\IdentityAuditEvent;
use App\Modules\IdentityAndOrganizations\Services\MemberSessions;
use App\Modules\IdentityAndOrganizations\Services\PermissionCatalog;
use App\Modules\IdentityAndOrganizations\Services\ProvisionRoleTemplates;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\Support\UsesIsolatedIdentityDatabase;

uses(UsesIsolatedIdentityDatabase::class);

beforeEach(function (): void {
    config(['identity.runtime_enabled' => true, 'identity.administration_enabled' => true]);
    $this->withoutVite();
    Route::middleware('web')->group(base_path('routes/web.php'));
    Route::middleware(['api', 'web'])->prefix('api/v1')->group(app_path('Modules/IdentityAndOrganizations/Routes/api.php'));
    (new RegisterAgency)->execute(['full_name' => 'Synthetic Admin', 'agency_name' => 'Synthetic Studio', 'email' => 'admin@example.test', 'password' => 'synthetic-long-password']);
    $this->admin = User::where('email', 'admin@example.test')->firstOrFail();
    $this->admin->forceFill(['email_verified_at' => now()])->save();
    $this->member = AgencyMembership::where('user_id', $this->admin->id)->firstOrFail();
    $this->agency = $this->member->agency_id;
    $this->actingAs($this->admin, 'web')->putJson('/api/v1/auth/agency-context', ['agency_id' => $this->agency])->assertOk();
    $this->withHeaders(['X-Pixera-Agency' => $this->agency]);
    $this->photographer = AgencyRole::where('agency_id', $this->agency)->where('template_key', 'photographer')->firstOrFail();
});
function employeeInput(string $role, array $override = []): array
{
    return array_replace(['full_name' => 'Synthetic Employee', 'email' => 'employee@example.test', 'phone' => null, 'role_ids' => [$role]], $override);
}
function extraMember(string $agency, array $keys = ['dashboard.view']): AgencyMembership
{
    $user = User::factory()->create();
    $member = AgencyMembership::create(['agency_id' => $agency, 'user_id' => $user->id, 'status' => 'active', 'onboarding_status' => 'ready']);
    $role = AgencyRole::create(['agency_id' => $agency, 'name' => 'Synthetic '.bin2hex(random_bytes(5)), 'status' => 'active']);
    $role->permissions()->attach(array_fill_keys($keys, ['agency_id' => $agency]));
    $member->roles()->attach($role->id, ['agency_id' => $agency]);

    return $member;
}
test('new agencies receive four idempotent customizable scoped templates', function () {
    expect(AgencyRole::where('agency_id', $this->agency)->count())->toBe(4);
    expect(IdentityAuditEvent::where('event', 'role.template_created')->where('actor_user_id', $this->admin->id)->count())->toBe(4);
    (new ProvisionRoleTemplates)->execute($this->agency);
    expect(AgencyRole::where('agency_id', $this->agency)->count())->toBe(4);
    $this->getJson('/api/v1/permissions')->assertOk()->assertJsonCount(count(PermissionCatalog::all()), 'data');
    $this->getJson('/api/v1/roles')->assertOk()->assertJsonCount(4, 'data');
});
test('template provisioning preserves custom assignments and requires explicit admin upgrade', function () {
    $role = $this->member->roles()->firstOrFail();
    $role->permissions()->sync(['dashboard.view' => ['agency_id' => $this->agency]]);
    (new ProvisionRoleTemplates)->execute($this->agency);
    expect($role->permissions()->pluck('key')->all())->toBe(['dashboard.view']);
    (new ProvisionRoleTemplates)->execute($this->agency, true);
    expect($role->permissions()->count())->toBe(count(PermissionCatalog::all()));
});
test('settings update preserves global authentication identity and validates preferences', function () {
    $this->getJson('/api/v1/agency/settings')->assertOk()->assertJsonPath('data.id', $this->agency);
    $this->patchJson('/api/v1/agency/settings', ['name' => 'Updated Studio', 'contact_email' => 'contact@example.test', 'timezone' => 'Asia/Kolkata', 'currency' => 'INR'])->assertOk()->assertJsonPath('data.currency', 'INR');
    expect($this->admin->fresh()->email)->toBe('admin@example.test');
    expect(Agency::find($this->agency)->name)->toBe('Updated Studio');
    $this->getJson('/api/v1/agency/audit')->assertOk()->assertJsonFragment(['event' => 'agency.settings_updated']);
});
test('settings reject unsupported input and unsafe preferences', function (array $input, string $key) {
    $this->patchJson('/api/v1/agency/settings', $input)->assertUnprocessable()->assertJsonValidationErrors($key);
})->with([[['timezone' => 'Mars/Olympus'], 'timezone'], [['currency' => 'ZZZ'], 'currency'], [['agency_id' => 'forged'], 'request'], [['logo_path' => 'forged'], 'request'], [['contact_email' => 'invalid'], 'contact_email'], [['contact_email' => 'user@localhost'], 'contact_email'], [['contact_email' => 'user@domain'], 'contact_email'], [['contact_email' => '   '], 'contact_email']]);
test('logos remain private and replacement removal and tenant safe paths work', function () {
    Storage::fake('local');
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aP1cAAAAASUVORK5CYII=');
    $this->postJson('/api/v1/agency/logo', ['logo' => UploadedFile::fake()->createWithContent('logo.png', $png)])->assertNoContent();
    $old = Agency::find($this->agency)->logo_path;
    Storage::disk('local')->assertExists($old);
    $this->get('/api/v1/agency/logo')->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->postJson('/api/v1/agency/logo', ['logo' => UploadedFile::fake()->createWithContent('replacement.png', $png)])->assertNoContent();
    Storage::disk('local')->assertMissing($old);
    $new = Agency::find($this->agency)->logo_path;
    $this->deleteJson('/api/v1/agency/logo')->assertNoContent();
    Storage::disk('local')->assertMissing($new);
    expect(Agency::find($this->agency)->logo_path)->toBeNull();
});
test('unsafe logo formats are rejected', function () {
    Storage::fake('local');
    $this->postJson('/api/v1/agency/logo', ['logo' => UploadedFile::fake()->createWithContent('unsafe.svg', '<svg/>')])->assertUnprocessable()->assertJsonValidationErrors('logo');
    expect(Agency::find($this->agency)->logo_path)->toBeNull();
});
test('failed logo audit retains the original reference and cleans the new file', function () {
    Storage::fake('local');
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aP1cAAAAASUVORK5CYII=');
    $this->postJson('/api/v1/agency/logo', ['logo' => UploadedFile::fake()->createWithContent('logo.png', $png)])->assertNoContent();
    $old = Agency::find($this->agency)->logo_path;
    IdentityAuditEvent::creating(function (): never {
        throw new RuntimeException('Synthetic failure');
    });
    try {
        $this->postJson('/api/v1/agency/logo', ['logo' => UploadedFile::fake()->createWithContent('new.png', $png)])->assertServiceUnavailable();
        expect(Agency::find($this->agency)->logo_path)->toBe($old);
        expect(Storage::disk('local')->allFiles())->toBe([$old]);
    } finally {
        IdentityAuditEvent::flushEventListeners();
    }
});
test('direct employees are pending and cannot sign in or be administratively activated', function () {
    $response = $this->postJson('/api/v1/employees', employeeInput($this->photographer->id))->assertCreated()->assertJsonPath('data.delivery_status', 'simulated')->assertJsonPath('data.acceptance_available', false);
    $user = User::where('email', 'employee@example.test')->firstOrFail();
    expect($user->identity_status)->toBe('pending_activation');
    expect($user->email_verified_at)->toBeNull();
    $member = AgencyMembership::where('user_id', $user->id)->firstOrFail();
    expect($member->status)->toBe('suspended');
    $this->postJson('/api/v1/employees/'.$member->id.'/activate')->assertUnprocessable();
    $this->getJson('/api/v1/employees')->assertOk()->assertJsonMissingPath('data.0.password')->assertJsonMissingPath('data.0.user');
    expect(AgencyInvitation::find($response->json('data.id'))->token_hash)->toHaveLength(64);
    $this->postJson('/api/v1/employees', employeeInput($this->photographer->id))->assertUnprocessable();
});
test('existing global users are invited without changes or implicit membership', function () {
    $user = User::factory()->create(['email' => 'employee@example.test']);
    $before = $user->fresh()->getAttributes();
    $this->postJson('/api/v1/employees', employeeInput($this->photographer->id))->assertCreated()->assertJsonPath('data.onboarding_kind', 'existing_identity');
    expect($user->fresh()->getAttributes())->toBe($before);
    expect(AgencyMembership::where('agency_id', $this->agency)->where('user_id', $user->id)->exists())->toBeFalse();
});
test('pending account creation rolls back on audit failure', function () {
    IdentityAuditEvent::creating(function (): never {
        throw new RuntimeException('Synthetic failure');
    });
    try {
        $this->postJson('/api/v1/employees', employeeInput($this->photographer->id))->assertServiceUnavailable();
        expect(User::where('email', 'employee@example.test')->exists())->toBeFalse();
        expect(AgencyInvitation::count())->toBe(0);
    } finally {
        IdentityAuditEvent::flushEventListeners();
    }
});
test('invitations rotate only hashed material on resend revoke and report expiry honestly', function () {
    $this->freezeTime();
    $response = $this->postJson('/api/v1/invitations', employeeInput($this->photographer->id))->assertCreated();
    $id = $response->json('data.id');
    $inv = AgencyInvitation::find($id);
    $old = $inv->token_hash;
    expect($response->getContent())->not->toContain($old, 'token_hash', 'password', 'local_proof_authorized_at');
    $this->travel(49)->hours();
    $this->getJson('/api/v1/invitations?status=expired')->assertOk()->assertJsonPath('data.0.status', 'expired');
    $this->postJson('/api/v1/invitations/'.$id.'/resend')->assertOk()->assertJsonPath('data.status', 'pending');
    expect($inv->fresh()->token_hash)->not->toBe($old);
    expect($inv->fresh()->local_proof_authorized_at)->toBeNull();
    $this->postJson('/api/v1/invitations/'.$id.'/revoke')->assertOk()->assertJsonPath('data.status', 'revoked');
    $this->postJson('/api/v1/invitations/'.$id.'/resend')->assertUnprocessable();
    $this->postJson('/api/v1/invitations/'.$id.'/accept', ['token' => 'synthetic'])->assertNotFound();
});
test('foreign scoped employee role and invitation identifiers do not disclose another agency', function () {
    $other = Agency::create(['name' => 'Other Studio', 'status' => 'active']);
    $member = extraMember($other->id);
    $role = $member->roles()->firstOrFail();
    $this->getJson('/api/v1/employees/'.$member->id)->assertNotFound();
    $this->patchJson('/api/v1/employees/'.$member->id, ['display_name' => 'Forged'])->assertNotFound();
    $this->postJson('/api/v1/employees/'.$member->id.'/deactivate')->assertNotFound();
    $this->getJson('/api/v1/roles/'.$role->id)->assertNotFound();
    $this->patchJson('/api/v1/roles/'.$role->id, ['name' => 'Forged'])->assertNotFound();
    $this->postJson('/api/v1/invitations', employeeInput($role->id))->assertUnprocessable();
    $this->postJson('/api/v1/invitations/'.$other->id.'/revoke')->assertNotFound();
    expect($member->fresh()->status)->toBe('active');
});
test('custom role CRUD uses supported permissions and protects assigned roles', function () {
    $id = $this->postJson('/api/v1/roles', ['name' => 'Studio Coordinator', 'description' => 'Synthetic', 'permission_keys' => ['dashboard.view', 'employees.view']])->assertCreated()->json('data.id');
    $this->patchJson('/api/v1/roles/'.$id, ['name' => 'Coordinator', 'permission_keys' => ['dashboard.view']])->assertOk();
    $this->postJson('/api/v1/roles', ['name' => 'Invalid', 'permission_keys' => ['platform.admin']])->assertUnprocessable();
    $this->postJson('/api/v1/roles', ['name' => 'Coordinator', 'permission_keys' => []])->assertUnprocessable();
    $this->deleteJson('/api/v1/roles/'.$id)->assertNoContent();
    $this->deleteJson('/api/v1/roles/'.$this->member->roles()->firstOrFail()->id)->assertUnprocessable();
});
test('last administrator continuity uses effective capabilities not names', function (string $operation) {
    $role = $this->member->roles()->firstOrFail();
    $role->update(['name' => 'Custom Continuity Name']);
    match ($operation) {
        'status' => $this->postJson('/api/v1/employees/'.$this->member->id.'/deactivate')->assertUnprocessable(),
        'assign' => $this->patchJson('/api/v1/employees/'.$this->member->id, ['role_ids' => []])->assertUnprocessable(),
        'permission' => $this->patchJson('/api/v1/roles/'.$role->id, ['permission_keys' => ['dashboard.view']])->assertUnprocessable(),
        'role_status' => $this->patchJson('/api/v1/roles/'.$role->id, ['status' => 'inactive'])->assertUnprocessable()
    };
    expect($this->member->fresh()->status)->toBe('active');
    expect($role->fresh()->permissions()->count())->toBe(count(PermissionCatalog::all()));
})->with(['status', 'assign', 'permission', 'role_status']);
test('legitimate administrator transfer is possible and other agency membership is preserved', function () {
    extraMember($this->agency, array_keys(PermissionCatalog::all()));
    $other = Agency::create(['name' => 'Other', 'status' => 'active']);
    $otherMember = AgencyMembership::create(['agency_id' => $other->id, 'user_id' => $this->admin->id, 'status' => 'active']);
    $this->postJson('/api/v1/employees/'.$this->member->id.'/deactivate')->assertOk();
    expect($otherMember->fresh()->status)->toBe('active');
    $this->getJson('/api/v1/employees')->assertForbidden();
});
test('non-admin current permissions control every protected boundary', function () {
    $member = extraMember($this->agency);
    app('session.store')->flush();
    app('auth')->forgetGuards();
    $this->actingAs($member->user, 'web')->putJson('/api/v1/auth/agency-context', ['agency_id' => $this->agency])->assertOk();
    foreach (['/api/v1/agency/settings', '/api/v1/employees', '/api/v1/roles', '/api/v1/invitations', '/api/v1/agency/audit'] as $url) {
        $this->getJson($url)->assertForbidden();
    }
    $this->postJson('/api/v1/roles', ['name' => 'Escalation', 'permission_keys' => []])->assertForbidden();
    $this->getJson('/api/v1/dashboard')->assertOk();
});
test('role editors cannot delegate permissions they do not hold', function () {
    $member = extraMember($this->agency, ['dashboard.view', 'roles.create', 'roles.view']);
    app('session.store')->flush();
    app('auth')->forgetGuards();
    $this->actingAs($member->user, 'web')->putJson('/api/v1/auth/agency-context', ['agency_id' => $this->agency])->assertOk();
    $this->postJson('/api/v1/roles', ['name' => 'Escalation', 'permission_keys' => ['employees.deactivate']])->assertForbidden();
});
test('membership edits preserve global identity and expose searchable paginated agency data only', function () {
    $member = extraMember($this->agency);
    $global = $member->user->fresh()->getAttributes();
    $this->patchJson('/api/v1/employees/'.$member->id, ['display_name' => 'Agency Label', 'contact_phone' => 'synthetic-phone', 'role_ids' => [$this->photographer->id]])->assertOk();
    expect($member->user->fresh()->getAttributes())->toBe($global);
    $this->patchJson('/api/v1/employees/'.$member->id, ['email' => 'forged@example.test'])->assertUnprocessable()->assertJsonValidationErrors('request');
    $this->getJson('/api/v1/employees?search=Agency%20Label&per_page=1&role_id='.$this->photographer->id)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.total', 1);
    $this->getJson('/api/v1/employees?per_page=1000')->assertUnprocessable();
});
test('administration has no access without authentication or selected context', function () {
    app('auth')->forgetGuards();
    $this->getJson('/api/v1/employees')->assertUnauthorized();
});

test('pending identities cannot authenticate even with a known synthetic test password', function () {
    $this->postJson('/api/v1/employees', employeeInput($this->photographer->id))->assertCreated();
    $user = User::where('email', 'employee@example.test')->firstOrFail();
    $user->forceFill(['password' => 'synthetic-long-password', 'email_verified_at' => now()])->save();
    app('session.store')->flush();
    app('auth')->forgetGuards();
    $this->postJson('/api/v1/auth/session', ['email' => $user->email, 'password' => 'synthetic-long-password'])->assertUnauthorized();
    $this->assertGuest('web');
});
test('revoking a role permission is reflected at the next protected request', function () {
    $member = extraMember($this->agency, ['dashboard.view', 'employees.view']);
    app('session.store')->flush();
    app('auth')->forgetGuards();
    $this->actingAs($member->user, 'web')->putJson('/api/v1/auth/agency-context', ['agency_id' => $this->agency])->assertOk();
    $this->getJson('/api/v1/employees')->assertOk();
    $member->roles()->firstOrFail()->permissions()->detach('employees.view');
    $this->getJson('/api/v1/employees')->assertForbidden();
    $this->getJson('/api/v1/dashboard')->assertOk();
});
test('context is discarded when membership or global identity is no longer eligible', function (string $source) {
    if ($source === 'membership') {
        $this->member->update(['status' => 'suspended']);
    } else {
        $this->admin->forceFill(['identity_status' => 'pending_activation'])->save();
    }
    $this->getJson('/api/v1/employees')->assertForbidden();
    expect(app('session.store')->has(MemberSessions::CONTEXT_KEY))->toBeFalse();
})->with(['membership', 'identity']);
test('foreign logo references fail closed and are never deleted through current agency', function () {
    Storage::fake('local');
    $path = 'agencies/foreign/logos/synthetic.png';
    Storage::disk('local')->put($path, 'synthetic');
    Agency::find($this->agency)->forceFill(['logo_path' => $path])->save();
    $this->getJson('/api/v1/agency/logo')->assertNotFound();
    $this->deleteJson('/api/v1/agency/logo')->assertNoContent();
    Storage::disk('local')->assertExists($path);
});
test('cross-agency role pivots and duplicate memberships are rejected by SQLite constraints without claiming PostgreSQL proof', function () {
    $other = Agency::create(['name' => 'Other', 'status' => 'active']);
    $otherMember = extraMember($other->id);
    $role = $otherMember->roles()->firstOrFail();
    expect(fn () => $this->member->roles()->attach($role->id, ['agency_id' => $this->agency]))->toThrow(QueryException::class);
    expect(fn () => AgencyMembership::create(['agency_id' => $this->agency, 'user_id' => $this->admin->id, 'status' => 'active']))->toThrow(QueryException::class);
});
test('foreign role assignment rejects the complete mutation and preserves the previous agency label', function () {
    $other = Agency::create(['name' => 'Other', 'status' => 'active']);
    $role = extraMember($other->id)->roles()->firstOrFail();
    $member = extraMember($this->agency);
    $before = $member->display_name;
    $this->patchJson('/api/v1/employees/'.$member->id, ['display_name' => 'Do not persist', 'role_ids' => [$role->id]])->assertUnprocessable();
    expect($member->fresh()->display_name)->toBe($before);
});
test('synthetic delivery failure rolls back onboarding with no orphaned identity or invitation', function () {
    $this->app->bind(SimulatedIdentityDelivery::class, fn () => new class implements SimulatedIdentityDelivery
    {
        public function dispatch(SimulatedDeliveryRequest $request): SimulatedDeliveryReceipt
        {
            throw new RuntimeException('Synthetic unavailable delivery');
        }
    });
    $this->postJson('/api/v1/invitations', employeeInput($this->photographer->id))->assertServiceUnavailable();
    expect(User::where('email', 'employee@example.test')->exists())->toBeFalse();
    expect(AgencyInvitation::count())->toBe(0);
});
test('template provisioning never overwrites a custom same-name role', function () {
    $role = $this->photographer;
    $role->update(['template_key' => null, 'description' => 'Custom existing description']);
    $role->permissions()->detach();
    (new ProvisionRoleTemplates)->execute($this->agency);
    expect(AgencyRole::where('agency_id', $this->agency)->count())->toBe(4);
    expect($role->fresh()->description)->toBe('Custom existing description');
    expect($role->permissions()->count())->toBe(0);
});
test('unsupported privilege fields never reach employee or role persistence', function (string $kind, array $input) {
    $body = $kind === 'employees' ? employeeInput($this->photographer->id, $input) : array_merge(['name' => 'Synthetic', 'permission_keys' => []], $input);
    $this->postJson('/api/v1/'.$kind, $body)->assertUnprocessable()->assertJsonValidationErrors('request');
})->with([['employees', ['password' => 'synthetic-forbidden']], ['employees', ['agency_id' => 'synthetic-forged']], ['roles', ['is_initial_admin' => true]], ['roles', ['template_key' => 'administrator']]]);
test('anonymous and identity-only access cannot read protected administration pages', function () {
    app('session.store')->flush();
    app('auth')->forgetGuards();
    $this->getJson('/api/v1/roles')->assertUnauthorized();
    $this->actingAs($this->admin, 'web')->get('/settings/agency')->assertRedirect('/agencies');
    $this->getJson('/api/v1/agency/settings')->assertForbidden();
});

test('stale agency form headers cannot redirect an update after switching context', function () {
    $this->withHeaders(['X-Pixera-Agency' => 'foreign-synthetic']);
    $this->patchJson('/api/v1/agency/settings', ['name' => 'Do not change'])->assertConflict();
    expect(Agency::find($this->agency)->name)->toBe('Synthetic Studio');
});

test('role reactivation cannot restore capabilities the acting member cannot delegate', function () {
    $limited = extraMember($this->agency, ['dashboard.view', 'roles.update']);
    $dormant = AgencyRole::create(['agency_id' => $this->agency, 'name' => 'Dormant privileged role', 'status' => 'inactive']);
    $dormant->permissions()->attach('roles.assign', ['agency_id' => $this->agency]);
    $limited->roles()->attach($dormant->id, ['agency_id' => $this->agency]);
    app('session.store')->flush();
    app('auth')->forgetGuards();
    $this->actingAs($limited->user, 'web')->putJson('/api/v1/auth/agency-context', ['agency_id' => $this->agency])->assertOk();

    $this->patchJson('/api/v1/roles/'.$dormant->id, ['status' => 'active'])->assertForbidden();

    expect($dormant->fresh()->status)->toBe('inactive');
    expect(IdentityAuditEvent::where('event', 'role.updated')->where('target_reference', $dormant->id)->exists())->toBeFalse();
});

test('last administrator protection does not count an identity barred from signing in', function (bool $localFlag) {
    config(['identity.allow_unverified_local' => $localFlag]);
    $unverified = extraMember($this->agency, PermissionCatalog::critical());
    $unverified->user->forceFill(['email_verified_at' => null])->save();
    $role = $this->member->roles()->firstOrFail();

    $this->patchJson('/api/v1/roles/'.$role->id, ['permission_keys' => ['dashboard.view']])
        ->assertUnprocessable()->assertJsonValidationErrors('administration');

    expect($role->fresh()->permissions()->count())->toBe(count(PermissionCatalog::all()));
})->with([false, true]);
