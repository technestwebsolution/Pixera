<?php

declare(strict_types=1);
use App\Models\User;
use App\Modules\IdentityAndOrganizations\Actions\ManageInvitations;
use App\Modules\IdentityAndOrganizations\Actions\RecoverIdentityPassword;
use App\Modules\IdentityAndOrganizations\Actions\RegisterAgency;
use App\Modules\IdentityAndOrganizations\Actions\VerifyIdentityEmail;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Jobs\DeliverIdentityMail;
use App\Modules\IdentityAndOrganizations\Mail\IdentityLifecycleMail;
use App\Modules\IdentityAndOrganizations\Models\Agency;
use App\Modules\IdentityAndOrganizations\Models\AgencyInvitation;
use App\Modules\IdentityAndOrganizations\Models\AgencyMembership;
use App\Modules\IdentityAndOrganizations\Models\AgencyRole;
use App\Modules\IdentityAndOrganizations\Models\IdentityAuditEvent;
use App\Modules\IdentityAndOrganizations\Services\IdentityLifecycleGate;
use App\Modules\IdentityAndOrganizations\Services\MemberSessions;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Database\QueryException;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Tests\Support\UsesIsolatedIdentityDatabase;

uses(UsesIsolatedIdentityDatabase::class);
beforeEach(function (): void {
    config(['identity.runtime_enabled' => true, 'identity.administration_enabled' => true, 'identity.lifecycle_enabled' => true,
        'identity.email_link_proof_approved' => true, 'identity.smtp_sending_enabled' => true, 'identity.delivery_mode' => 'smtp',
        'mail.mailers.smtp.scheme' => 'smtps', 'mail.mailers.smtp.require_tls' => true, 'mail.mailers.smtp.url' => null, 'app.url' => 'http://pixera.test']);
    $this->withoutVite();
    $this->realQueue = app('queue');
    Mail::fake();
    Queue::fake([DeliverIdentityMail::class]);
    Route::middleware('web')->group(base_path('routes/web.php'));
    Route::middleware(['api', 'web'])->prefix('api/v1')->group(app_path('Modules/IdentityAndOrganizations/Routes/api.php'));
    (new RegisterAgency)->execute(['full_name' => 'Synthetic Owner', 'agency_name' => 'Synthetic Studio', 'email' => 'owner@example.test', 'password' => 'synthetic-long-password']);
    $this->owner = User::where('email', 'owner@example.test')->firstOrFail();
    $this->owner->forceFill(['email_verified_at' => now()])->save();
    $this->member = AgencyMembership::where('user_id', $this->owner->id)->firstOrFail();
    $this->agency = $this->member->agency_id;
    $this->role = AgencyRole::where('agency_id', $this->agency)->where('template_key', 'photographer')->firstOrFail();
    $this->actingAs($this->owner, 'web')->putJson('/api/v1/auth/agency-context', ['agency_id' => $this->agency])->assertOk();
    $this->withHeaders(['X-Pixera-Agency' => $this->agency]);
});
function lifecycleInvitation(object $test, string $email = 'employee@example.test'): string
{
    return $test->postJson('/api/v1/invitations', ['full_name' => 'Synthetic Recipient', 'email' => $email, 'role_ids' => [$test->role->id]])->assertCreated()->assertJsonPath('data.delivery_status', 'pending')->json('data.id');
}
function lifecycleMailProof(object $test): array
{
    $job = Queue::pushed(DeliverIdentityMail::class)->last();
    app()->call([$job, 'handle']);
    $mail = Mail::sent(IdentityLifecycleMail::class)->last();
    expect($mail)->toBeInstanceOf(IdentityLifecycleMail::class);
    $url = $mail->content()->with['actionUrl'];
    parse_str((string) parse_url($url, PHP_URL_FRAGMENT), $proof);

    return [$proof, $job, $mail, $url];
}
function lifecycleGuest(): void
{
    app('session.store')->flush();
    app('auth')->forgetGuards();
}
function activationBody(string $id, string $token): array
{
    return ['invitation_id' => $id, 'token' => $token, 'password' => 'synthetic-employee-chosen-password', 'password_confirmation' => 'synthetic-employee-chosen-password'];
}
test('activation consumes a purpose-bound invitation with employee-controlled password and explicit selection still required', function () {
    $id = lifecycleInvitation($this);
    [$proof] = lifecycleMailProof($this);
    $invite = AgencyInvitation::find($id);
    $user = User::find($invite->intended_user_id);
    expect($invite->token_hash)->not->toBe($proof['token']);
    expect($user->identity_status)->toBe('pending_activation');
    expect($user->email_verified_at)->toBeNull();
    lifecycleGuest();
    $this->postJson('/api/v1/auth/activation', activationBody($id, $proof['token']))->assertOk()->assertJsonMissingPath('token');
    $user->refresh();
    expect($user->identity_status)->toBe('active');
    expect($user->email_verified_at)->not->toBeNull();
    expect(Hash::check('synthetic-employee-chosen-password', $user->password))->toBeTrue();
    expect(AgencyInvitation::find($id)->status)->toBe('accepted');
    expect(AgencyMembership::where('user_id', $user->id)->firstOrFail()->onboarding_status)->toBe('ready');
    $this->assertGuest('web');
    $this->postJson('/api/v1/auth/session', ['email' => $user->email, 'password' => 'synthetic-employee-chosen-password'])->assertOk();
    $this->getJson('/api/v1/dashboard')->assertForbidden();
    $this->putJson('/api/v1/auth/agency-context', ['agency_id' => $this->agency])->assertOk();
    $this->getJson('/api/v1/dashboard')->assertOk();
    $this->postJson('/api/v1/auth/activation', activationBody($id, $proof['token']))->assertUnprocessable();
});
test('invalid expired revoked purpose-substituted and modified authority links never activate', function (string $case) {
    $this->freezeTime();
    $id = lifecycleInvitation($this);
    [$proof] = lifecycleMailProof($this);
    $invite = AgencyInvitation::find($id);
    match ($case) {
        'wrong_token' => $proof['token'] = str_repeat('a', 64),
        'expired' => $this->travel(49)->hours(),
        'revoked' => $this->postJson('/api/v1/invitations/'.$id.'/revoke')->assertOk(),
        'purpose' => $invite->update(['token_purpose' => 'invitation']),
        'email' => $invite->update(['recipient_email' => 'foreign@example.test']),
        'authority' => $invite->update(['permission_snapshot' => ['dashboard.view', 'roles.assign']])
    };
    lifecycleGuest();
    $this->postJson('/api/v1/auth/activation', activationBody($id, $proof['token']))->assertUnprocessable();
    expect(User::find($invite->intended_user_id)->identity_status)->toBe('pending_activation');
})->with(['wrong_token', 'expired', 'revoked', 'purpose', 'email', 'authority']);
test('activation rejects increased role permissions and changed invitation role assignments', function (string $change) {
    $id = lifecycleInvitation($this);
    [$proof] = lifecycleMailProof($this);
    $invite = AgencyInvitation::find($id);
    if ($change === 'permissions') {
        $this->role->permissions()->attach('employees.view', ['agency_id' => $this->agency]);
    } else {
        $alternate = AgencyRole::where('agency_id', $this->agency)->where('template_key', 'editor')->firstOrFail();
        $invite->roles()->sync([$alternate->id => ['agency_id' => $this->agency]]);
    }
    lifecycleGuest();
    $this->postJson('/api/v1/auth/activation', activationBody($id, $proof['token']))->assertUnprocessable();
    expect(User::find($invite->intended_user_id)->identity_status)->toBe('pending_activation');
})->with(['permissions', 'roles']);
test('revoked inviter cannot authorize activation after a link has been issued', function () {
    $id = lifecycleInvitation($this);
    [$proof] = lifecycleMailProof($this);
    $this->member->update(['status' => 'suspended']);
    lifecycleGuest();
    $this->postJson('/api/v1/auth/activation', activationBody($id, $proof['token']))->assertForbidden();
});
test('simulated delivery and unapproved policy never establish proof', function (string $case) {
    if ($case === 'simulated') {
        config(['identity.delivery_mode' => 'simulated']);
        $id = $this->postJson('/api/v1/invitations', ['full_name' => 'Synthetic', 'email' => 'employee@example.test', 'role_ids' => [$this->role->id]])->assertCreated()->assertJsonPath('data.delivery_status', 'simulated')->json('data.id');
        $token = str_repeat('b', 64);
        Mail::assertNothingSent();
        Queue::assertNothingPushed();
    } else {
        $id = lifecycleInvitation($this);
        [$proof] = lifecycleMailProof($this);
        $token = $proof['token'];
        config(['identity.email_link_proof_approved' => false]);
    }
    lifecycleGuest();
    $this->postJson('/api/v1/auth/activation', activationBody($id, $token))->assertStatus($case === 'simulated' ? 422 : 503);
    expect(User::where('email', 'employee@example.test')->firstOrFail()->identity_status)->toBe('pending_activation');
})->with(['simulated', 'policy']);
test('activation rolls back credential membership token and audit changes atomically', function () {
    $id = lifecycleInvitation($this);
    [$proof] = lifecycleMailProof($this);
    $invite = AgencyInvitation::find($id);
    $before = User::find($invite->intended_user_id)->password;
    IdentityAuditEvent::creating(function (): never {
        throw new RuntimeException('Synthetic audit failure');
    });
    try {
        lifecycleGuest();
        $this->postJson('/api/v1/auth/activation', activationBody($id, $proof['token']))->assertServiceUnavailable();
        expect(User::find($invite->intended_user_id)->password)->toBe($before);
        expect(AgencyInvitation::find($id)->status)->toBe('pending');
    } finally {
        IdentityAuditEvent::flushEventListeners();
    }
});
test('existing-user acceptance requires intended authentication preserves credentials and clears agency context', function () {
    $user = User::factory()->create(['email' => 'existing@example.test']);
    $before = $user->fresh()->getAttributes();
    $other = Agency::create(['name' => 'Other Agency', 'status' => 'active']);
    $otherMember = AgencyMembership::create(['agency_id' => $other->id, 'user_id' => $user->id, 'status' => 'active']);
    $id = lifecycleInvitation($this, $user->email);
    [$proof] = lifecycleMailProof($this);
    $this->postJson('/api/v1/auth/invitations/'.$id.'/accept', ['token' => $proof['token']])->assertUnprocessable();
    lifecycleGuest();
    $this->postJson('/api/v1/auth/invitations/'.$id.'/accept', ['token' => $proof['token']])->assertUnauthorized();
    $this->actingAs($user, 'web')->postJson('/api/v1/auth/invitations/'.$id.'/accept', ['token' => $proof['token']])->assertOk();
    expect($user->fresh()->getAttributes())->toBe($before);
    expect($otherMember->fresh()->status)->toBe('active');
    expect(AgencyMembership::where('agency_id', $this->agency)->where('user_id', $user->id)->count())->toBe(1);
    expect(app('session.store')->has(MemberSessions::CONTEXT_KEY))->toBeFalse();
    $this->postJson('/api/v1/auth/invitations/'.$id.'/accept', ['token' => $proof['token']])->assertUnprocessable();
});
test('password recovery responses do not reveal active pending or unknown account existence', function () {
    $user = User::factory()->create(['email' => 'active@example.test']);
    $pending = User::factory()->create(['email' => 'pending@example.test']);
    $pending->forceFill(['identity_status' => 'pending_activation'])->save();
    lifecycleGuest();
    $first = $this->postJson('/api/v1/auth/password/forgot', ['email' => $user->email])->assertAccepted();
    $second = $this->postJson('/api/v1/auth/password/forgot', ['email' => 'unknown@example.test'])->assertAccepted();
    $third = $this->postJson('/api/v1/auth/password/forgot', ['email' => $pending->email])->assertAccepted();
    expect($first->json())->toBe($second->json())->toBe($third->json());
    expect(DB::table('password_reset_tokens')->where('email', $pending->email)->exists())->toBeFalse();
    Queue::assertPushed(DeliverIdentityMail::class, 1);
});
test('native password reset consumes its hash rotates remember credentials and does not change memberships or verify email', function () {
    $user = User::factory()->unverified()->create(['email' => 'recover@example.test']);
    $beforeRemember = $user->remember_token;
    $member = AgencyMembership::create(['agency_id' => $this->agency, 'user_id' => $user->id, 'status' => 'active']);
    lifecycleGuest();
    $this->postJson('/api/v1/auth/password/forgot', ['email' => $user->email])->assertAccepted();
    [$proof] = lifecycleMailProof($this);
    $row = DB::table('password_reset_tokens')->where('email', $user->email)->first();
    expect($row->token)->not->toBe($proof['token']);
    expect(Hash::check($proof['token'], $row->token))->toBeTrue();
    $input = ['email' => $proof['email'], 'token' => $proof['token'], 'password' => 'synthetic-employee-chosen-password', 'password_confirmation' => 'synthetic-employee-chosen-password'];
    $this->postJson('/api/v1/auth/password/reset', $input)->assertOk();
    expect(Hash::check('synthetic-employee-chosen-password', $user->fresh()->password))->toBeTrue();
    expect($user->fresh()->remember_token)->not->toBe($beforeRemember);
    expect($user->fresh()->email_verified_at)->toBeNull();
    expect($member->fresh()->status)->toBe('active');
    expect(DB::table('password_reset_tokens')->where('email', $user->email)->exists())->toBeFalse();
    $this->assertGuest('web');
    $this->postJson('/api/v1/auth/password/reset', $input)->assertUnprocessable();
});
test('reset tokens cannot substitute for activation or expire into a successful reset', function (string $case) {
    lifecycleGuest();
    $this->postJson('/api/v1/auth/password/forgot', ['email' => $this->owner->email])->assertAccepted();
    [$proof] = lifecycleMailProof($this);
    if ($case === 'expired') {
        $this->travel(61)->minutes();
    } else {
        DB::table('password_reset_tokens')->where('email', $this->owner->email)->update(['purpose' => 'activation']);
    }
    $before = $this->owner->fresh()->password;
    $this->postJson('/api/v1/auth/password/reset', ['email' => $proof['email'], 'token' => $proof['token'], 'password' => 'synthetic-employee-chosen-password', 'password_confirmation' => 'synthetic-employee-chosen-password'])->assertUnprocessable();
    expect($this->owner->fresh()->password)->toBe($before);
})->with(['expired', 'purpose']);
test('password reset rate limits requests without emitting usable tokens', function () {
    lifecycleGuest();
    for ($i = 0; $i < 3; $i++) {
        $this->postJson('/api/v1/auth/password/forgot', ['email' => 'unknown@example.test'])->assertAccepted()->assertJsonMissingPath('token');
    }
    $this->postJson('/api/v1/auth/password/forgot', ['email' => 'unknown@example.test'])->assertTooManyRequests();
    Mail::assertNothingSent();
});
test('native session password markers are established at login and stale sessions are rejected', function () {
    lifecycleGuest();
    $this->postJson('/api/v1/auth/session', ['email' => $this->owner->email, 'password' => 'synthetic-long-password'])->assertOk();
    expect(app('session.store')->has('password_hash_web'))->toBeTrue();
    $this->owner->forceFill(['password' => 'synthetic-changed-password'])->save();
    app('auth')->forgetGuards();
    $this->getJson('/api/v1/me')->assertUnauthorized();
});
test('database session revocation deletes only the reset identity sessions', function () {
    $user = User::factory()->create(['email' => 'recover@example.test']);
    DB::table('sessions')->insert([['id' => 'synthetic-reset', 'user_id' => $user->id, 'payload' => 'synthetic', 'last_activity' => time()], ['id' => 'synthetic-other', 'user_id' => $this->owner->id, 'payload' => 'synthetic', 'last_activity' => time()]]);
    lifecycleGuest();
    app(RecoverIdentityPassword::class)->request($user->email);
    [$proof] = lifecycleMailProof($this);
    config(['session.driver' => 'database']);
    app(RecoverIdentityPassword::class)->reset(['email' => $user->email, 'token' => $proof['token'], 'password' => 'synthetic-employee-chosen-password', 'password_confirmation' => 'synthetic-employee-chosen-password']);
    expect(DB::table('sessions')->where('id', 'synthetic-reset')->exists())->toBeFalse();
    expect(DB::table('sessions')->where('id', 'synthetic-other')->exists())->toBeTrue();
});
test('signed email verification is bound to current email one use and never grants membership', function () {
    $user = User::factory()->unverified()->create(['email' => 'verify@example.test']);
    $count = AgencyMembership::count();
    lifecycleGuest();
    $this->postJson('/api/v1/auth/email/verification-notification', ['email' => $user->email])->assertAccepted();
    [$proof] = lifecycleMailProof($this);
    expect($user->fresh()->email_verified_at)->toBeNull();
    $this->postJson('/api/v1/auth/email/verify', ['verification_url' => $proof['verification']])->assertOk();
    expect($user->fresh()->email_verified_at)->not->toBeNull();
    expect(AgencyMembership::count())->toBe($count);
    $this->assertGuest('web');
    $this->postJson('/api/v1/auth/email/verify', ['verification_url' => $proof['verification']])->assertUnprocessable();
});
test('verification rejects changed email signature nonce expiry and simulated delivery', function (string $case) {
    $user = User::factory()->unverified()->create(['email' => 'verify@example.test']);
    lifecycleGuest();
    $this->postJson('/api/v1/auth/email/verification-notification', ['email' => $user->email])->assertAccepted();
    [$proof] = lifecycleMailProof($this);
    if ($case === 'email') {
        $user->forceFill(['email' => 'changed@example.test'])->save();
    } elseif ($case === 'expired') {
        $this->travel(61)->minutes();
    } elseif ($case === 'simulated') {
        DB::table('identity_email_verifications')->where('user_id', $user->id)->update(['delivery_status' => 'simulated']);
    } else {
        $proof['verification'] .= $case === 'signature' ? '&extra=forged' : 'x';
    }
    $this->postJson('/api/v1/auth/email/verify', ['verification_url' => $proof['verification']])->assertUnprocessable();
    expect($user->fresh()->email_verified_at)->toBeNull();
})->with(['email', 'expired', 'signature', 'nonce', 'simulated']);
test('queued mail protects secrets at rest and ordinary resources do not expose them', function () {
    $id = lifecycleInvitation($this);
    [$proof,$job,$mail,$url] = lifecycleMailProof($this);
    $copy = clone $job;
    $copy->afterCommit = false;
    $queuedId = $this->realQueue->connection('database')->push($copy);
    $payload = json_decode(DB::table('jobs')->where('id', $queuedId)->value('payload'), true);
    expect($payload['data']['command'])->not->toContain($proof['token']);
    expect($job)->toBeInstanceOf(ShouldBeEncrypted::class);
    expect(print_r($job, true))->not->toContain($proof['token']);
    expect(print_r($mail, true))->not->toContain($url);
    $this->getJson('/api/v1/invitations')->assertOk()->assertJsonMissingPath('data.0.token_hash')->assertJsonMissingPath('data.0.authority_hash');
    expect(IdentityAuditEvent::get()->toJson())->not->toContain($proof['token'], $url);
});
test('resend invalidates previous proof while revocation leaves reusable secrets unavailable', function () {
    $id = lifecycleInvitation($this);
    [$old] = lifecycleMailProof($this);
    $this->postJson('/api/v1/invitations/'.$id.'/resend')->assertOk()->assertJsonPath('data.delivery_status', 'pending');
    [$fresh] = lifecycleMailProof($this);
    lifecycleGuest();
    $this->postJson('/api/v1/auth/activation', activationBody($id, $old['token']))->assertUnprocessable();
    $this->postJson('/api/v1/auth/activation', activationBody($id, $fresh['token']))->assertOk();
});
test('SMTP policy restrictions are enforced even when a queued job exists', function (string $case) {
    $id = lifecycleInvitation($this);
    if ($case === 'permission') {
        config(['identity.smtp_sending_enabled' => false]);
    } else {
        config(['mail.mailers.smtp.require_tls' => false]);
    }
    $job = Queue::pushed(DeliverIdentityMail::class)->last();
    $this->app->call([$job, 'handle']);
    Mail::assertNothingSent();
    expect(AgencyInvitation::find($id)->delivery_status)->toBe('failed');
    expect(IdentityAuditEvent::where('event', 'identity.delivery_failed')->exists())->toBeTrue();
})->with(['permission', 'tls']);
test('bad password establishment and privilege fields are rejected before token consumption', function (array $change, string $field) {
    $id = lifecycleInvitation($this);
    [$proof] = lifecycleMailProof($this);
    lifecycleGuest();
    $this->postJson('/api/v1/auth/activation', array_replace(activationBody($id, $proof['token']), $change))->assertUnprocessable()->assertJsonValidationErrors($field);
    expect(AgencyInvitation::find($id)->status)->toBe('pending');
})->with([[['password' => 'short', 'password_confirmation' => 'short'], 'password'], [['password_confirmation' => 'different'], 'password'], [['agency_id' => 'forged'], 'request'], [['role_ids' => []], 'request']]);

test('an existing membership cannot be created twice by invitation acceptance', function () {
    $user = User::factory()->create(['email' => 'existing@example.test']);
    $id = lifecycleInvitation($this, $user->email);
    [$proof] = lifecycleMailProof($this);
    AgencyMembership::create(['agency_id' => $this->agency, 'user_id' => $user->id, 'status' => 'active']);
    lifecycleGuest();
    $this->actingAs($user, 'web')->postJson('/api/v1/auth/invitations/'.$id.'/accept', ['token' => $proof['token']])->assertUnprocessable();
    expect(AgencyMembership::where('agency_id', $this->agency)->where('user_id', $user->id)->count())->toBe(1);
    expect(AgencyInvitation::find($id)->status)->toBe('pending');
});
test('activation cannot restore roles removed from the pending membership or use a changed email', function (string $change) {
    $id = lifecycleInvitation($this);
    [$proof] = lifecycleMailProof($this);
    $invite = AgencyInvitation::find($id);
    if ($change === 'role') {
        AgencyMembership::find($invite->membership_id)->roles()->detach();
    } else {
        User::find($invite->intended_user_id)->forceFill(['email' => 'changed@example.test'])->save();
    }
    lifecycleGuest();
    $this->postJson('/api/v1/auth/activation', activationBody($id, $proof['token']))->assertUnprocessable();
    expect(User::find($invite->intended_user_id)->identity_status)->toBe('pending_activation');
})->with(['role', 'email']);
test('scoped invitation role constraints reject foreign-agency evidence on SQLite without claiming PostgreSQL proof', function () {
    $id = lifecycleInvitation($this);
    $other = Agency::create(['name' => 'Other', 'status' => 'active']);
    $foreign = AgencyRole::create(['agency_id' => $other->id, 'name' => 'Foreign', 'status' => 'active']);
    expect(fn () => AgencyInvitation::find($id)->roles()->attach($foreign->id, ['agency_id' => $this->agency]))->toThrow(QueryException::class);
});
test('password reset rejects substituted identity metadata and rolls back on audit failure', function (string $case) {
    lifecycleGuest();
    app(RecoverIdentityPassword::class)->request($this->owner->email);
    [$proof] = lifecycleMailProof($this);
    $before = $this->owner->fresh()->password;
    if ($case === 'identity') {
        $foreign = User::factory()->create();
        DB::table('password_reset_tokens')->where('email', $this->owner->email)->update(['user_id' => $foreign->id]);
    } else {
        IdentityAuditEvent::creating(function ($event): void {
            if ($event->event === 'password.reset_completed') {
                throw new RuntimeException('Synthetic audit failure');
            }
        });
    }
    try {
        $this->postJson('/api/v1/auth/password/reset', ['email' => $this->owner->email, 'token' => $proof['token'], 'password' => 'synthetic-employee-chosen-password', 'password_confirmation' => 'synthetic-employee-chosen-password'])->assertStatus($case === 'identity' ? 422 : 503);
        expect($this->owner->fresh()->password)->toBe($before);
        expect(DB::table('password_reset_tokens')->where('email', $this->owner->email)->exists())->toBeTrue();
    } finally {
        IdentityAuditEvent::flushEventListeners();
    }
})->with(['identity', 'audit']);
test('verification resend invalidates a previous otherwise-valid signed link', function () {
    $user = User::factory()->unverified()->create(['email' => 'verify@example.test']);
    lifecycleGuest();
    app(VerifyIdentityEmail::class)->request($user->email);
    [$old] = lifecycleMailProof($this);
    $this->travel(61)->seconds();
    app(VerifyIdentityEmail::class)->request($user->email);
    [$fresh] = lifecycleMailProof($this);
    $this->postJson('/api/v1/auth/email/verify', ['verification_url' => $old['verification']])->assertUnprocessable();
    $this->postJson('/api/v1/auth/email/verify', ['verification_url' => $fresh['verification']])->assertOk();
});
test('revoked pending onboarding can be reissued without duplicating or silently changing the global identity', function () {
    $id = lifecycleInvitation($this);
    $invite = AgencyInvitation::find($id);
    $user = User::find($invite->intended_user_id);
    $before = $user->getAttributes();
    $this->postJson('/api/v1/invitations/'.$id.'/revoke')->assertOk();
    $new = lifecycleInvitation($this);
    expect($new)->not->toBe($id);
    expect(AgencyInvitation::find($new)->membership_id)->toBe($invite->membership_id);
    expect($user->fresh()->getAttributes())->toBe($before);
    expect(AgencyMembership::where('user_id', $user->id)->count())->toBe(1);
    expect(AgencyInvitation::find($id)->status)->toBe('revoked');
});
test('superseded queued mail is discarded and accepted transport work is idempotent', function () {
    $id = lifecycleInvitation($this);
    $oldJob = Queue::pushed(DeliverIdentityMail::class)->last();
    $this->postJson('/api/v1/invitations/'.$id.'/resend')->assertOk();
    $this->app->call([$oldJob, 'handle']);
    Mail::assertNothingSent();
    [, $freshJob] = lifecycleMailProof($this);
    $this->app->call([$freshJob, 'handle']);
    Mail::assertSent(IdentityLifecycleMail::class, 1);
});
test('SMTP exceptions become safe failed status rather than delivery or proof', function () {
    $id = lifecycleInvitation($this);
    $job = Queue::pushed(DeliverIdentityMail::class)->last();
    Mail::shouldReceive('mailer')->once()->with('smtp')->andThrow(new RuntimeException('Synthetic transport failure'));
    expect(fn () => $this->app->call([$job, 'handle']))->toThrow(RuntimeException::class, 'Identity mail processing failed.');
    expect(AgencyInvitation::find($id)->delivery_status)->toBe('failed');
    expect(AgencyInvitation::find($id)->transport_accepted_at)->toBeNull();
    expect(IdentityAuditEvent::where('event', 'identity.delivery_failed')->count())->toBe(1);
    Mail::swap(new MailManager($this->app));
    Mail::fake();
    $this->app->call([$job, 'handle']);
    expect(AgencyInvitation::find($id)->delivery_status)->toBe('transport_accepted');
    $this->app->call([$job, 'handle']);
    Mail::assertSent(IdentityLifecycleMail::class, 1);
});

test('registration sends verification before login and recovery replaces the password without changing tenant authority', function () {
    lifecycleGuest();
    $input = ['full_name' => 'Synthetic New Owner', 'agency_name' => 'Synthetic New Studio', 'email' => 'new-owner@example.test', 'phone' => '+1 202 555 0144',
        'password' => 'synthetic-original-password', 'password_confirmation' => 'synthetic-original-password'];
    $this->postJson('/api/v1/auth/register', $input)->assertCreated();
    $user = User::where('email', $input['email'])->firstOrFail();
    $membership = AgencyMembership::where('user_id', $user->id)->firstOrFail();
    $this->postJson('/api/v1/auth/session', ['email' => $input['email'], 'password' => $input['password']])->assertUnauthorized();
    [$verification] = lifecycleMailProof($this);
    $this->postJson('/api/v1/auth/email/verify', ['verification_url' => $verification['verification']])->assertOk();
    $this->postJson('/api/v1/auth/session', ['email' => $input['email'], 'password' => $input['password']])->assertOk();
    $this->getJson('/api/v1/dashboard')->assertForbidden();
    $this->putJson('/api/v1/auth/agency-context', ['agency_id' => $membership->agency_id])->assertOk();
    $this->withHeaders(['X-Pixera-Agency' => $membership->agency_id])->getJson('/api/v1/dashboard')->assertOk();
    $this->deleteJson('/api/v1/auth/session')->assertOk();
    lifecycleGuest();
    $this->postJson('/api/v1/auth/password/forgot', ['email' => $user->email])->assertAccepted();
    [$reset] = lifecycleMailProof($this);
    $this->postJson('/api/v1/auth/password/reset', ['email' => $user->email, 'token' => $reset['token'],
        'password' => 'synthetic-replacement-password', 'password_confirmation' => 'synthetic-replacement-password'])->assertOk();
    $this->postJson('/api/v1/auth/session', ['email' => $user->email, 'password' => $input['password']])->assertUnauthorized();
    $this->postJson('/api/v1/auth/session', ['email' => $user->email, 'password' => 'synthetic-replacement-password'])->assertOk();
    expect(AgencyMembership::where('user_id', $user->id)->count())->toBe(1);
    expect($membership->fresh()->agency_id)->toBe($membership->agency_id);
});
test('unexpected delivery failures are sanitized and recorded without exposing transport details', function () {
    $id = lifecycleInvitation($this);
    $job = Queue::pushed(DeliverIdentityMail::class)->last();
    config(['app.url' => 'https://example.test/unapproved-path']);
    expect(fn () => $this->app->call([$job, 'handle']))->toThrow(RuntimeException::class, 'Identity mail processing failed.');
    expect(AgencyInvitation::find($id)->delivery_status)->toBe('failed');
});
test('identity mail templates render both HTML and text without claiming successful delivery', function (string $purpose) {
    $url = 'https://example.test/activate#invitation=synthetic&token=synthetic-only';
    $mail = new IdentityLifecycleMail($purpose, $url);
    $mail->assertSeeInHtml('Pixera');
    $mail->assertSeeInText('confidential link');
    $mail->assertSeeInText($url);
    $mail->assertSeeInHtml($url);
    expect(print_r($mail, true))->not->toContain('synthetic-only');
})->with(['activation', 'invitation', 'password_reset', 'email_verification']);

test('unsupported native broker targets fail closed before querying another token store', function () {
    config(['auth.passwords.users.table' => 'unapproved_token_store']);
    $queries = [];
    DB::listen(function ($query) use (&$queries): void {
        $queries[] = $query->sql;
    });
    expect(fn () => app(RecoverIdentityPassword::class)->request('synthetic@example.test'))->toThrow(LogicException::class);
    expect($queries)->toBe([]);
});
test('foreign invitation tokens cannot substitute into another agency grant', function () {
    $first = lifecycleInvitation($this);
    [$proof] = lifecycleMailProof($this);
    (new RegisterAgency)->execute(['full_name' => 'Other Synthetic Owner', 'agency_name' => 'Other Synthetic Studio', 'email' => 'other-owner@example.test', 'password' => 'synthetic-long-password']);
    $otherUser = User::where('email', 'other-owner@example.test')->firstOrFail();
    $otherUser->forceFill(['email_verified_at' => now()])->save();
    $otherMember = AgencyMembership::where('user_id', $otherUser->id)->firstOrFail();
    $otherRole = AgencyRole::where('agency_id', $otherMember->agency_id)->where('template_key', 'photographer')->firstOrFail();
    $context = new MemberContext($otherUser->id, $otherMember->agency_id, $otherMember->id);
    $foreign = app(ManageInvitations::class)->create($context, ['full_name' => 'Other Synthetic Employee', 'email' => 'other-employee@example.test', 'role_ids' => [$otherRole->id]]);
    lifecycleMailProof($this);
    lifecycleGuest();
    $this->postJson('/api/v1/auth/activation', activationBody($foreign->id, $proof['token']))->assertUnprocessable();
    expect(AgencyInvitation::find($first)->status)->toBe('pending');
    expect($foreign->fresh()->status)->toBe('pending');
});

test('email-link origins require HTTPS outside explicitly local or testing environments', function () {
    $this->app->detectEnvironment(fn () => 'staging');
    try {
        config(['app.url' => 'http://example.test']);
        expect(fn () => app(IdentityLifecycleGate::class)->origin())->toThrow(LogicException::class);
        config(['app.url' => 'https://example.test']);
        expect(app(IdentityLifecycleGate::class)->origin())->toBe('https://example.test');
    } finally {
        $this->app->detectEnvironment(fn () => 'testing');
    }
});

test('administrator deactivation of pending membership revokes outstanding activation authority', function () {
    $id = lifecycleInvitation($this);
    [$proof] = lifecycleMailProof($this);
    $invitation = AgencyInvitation::find($id);
    $this->postJson('/api/v1/employees/'.$invitation->membership_id.'/deactivate')->assertOk();
    lifecycleGuest();
    $this->postJson('/api/v1/auth/activation', activationBody($id, $proof['token']))->assertUnprocessable();
    expect($invitation->fresh()->status)->toBe('revoked');
    expect(User::find($invitation->intended_user_id)->identity_status)->toBe('pending_activation');
});

test('case-insensitive recovery and verification remain bound to the stored legacy identity', function () {
    $user = User::factory()->create(['email' => 'LegacyLifecycle@Example.Test', 'email_verified_at' => null]);
    lifecycleGuest();

    $this->postJson('/api/v1/auth/email/verification-notification', ['email' => 'LEGACYLIFECYCLE@example.test'])->assertAccepted();
    expect(DB::table('identity_email_verifications')->where('user_id', $user->id)->exists())->toBeTrue();
    $this->postJson('/api/v1/auth/password/forgot', ['email' => 'legacylifecycle@EXAMPLE.TEST'])->assertAccepted();
    expect(DB::table('password_reset_tokens')->where('email', $user->email)->value('user_id'))->toBe($user->id);
    expect($user->fresh()->email_verified_at)->toBeNull()->and($user->fresh()->email)->toBe('LegacyLifecycle@Example.Test');
    Mail::assertNothingSent();
});

test('case-insensitive invitations preserve explicit recipient identity without granting membership', function () {
    $legacy = User::factory()->create(['email' => 'LegacyRecipient@Example.Test']);
    $id = lifecycleInvitation($this, 'LEGACYRECIPIENT@example.test');
    $invitation = AgencyInvitation::findOrFail($id);

    expect($invitation->intended_user_id)->toBe($legacy->id)
        ->and($invitation->recipient_email)->toBe('LegacyRecipient@Example.Test')
        ->and($invitation->onboarding_kind)->toBe('existing_identity');
    expect(AgencyMembership::where('agency_id', $this->agency)->where('user_id', $legacy->id)->exists())->toBeFalse();
});
