<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\IdentityAndOrganizations\Actions\RegisterAgency;
use App\Modules\IdentityAndOrganizations\Models\Agency;
use App\Modules\IdentityAndOrganizations\Models\AgencyMembership;
use App\Modules\IdentityAndOrganizations\Models\AgencyRole;
use App\Modules\IdentityAndOrganizations\Models\AgencySettings;
use App\Modules\IdentityAndOrganizations\Models\IdentityAuditEvent;
use App\Modules\IdentityAndOrganizations\Models\MasterListItem;
use App\Modules\IdentityAndOrganizations\Models\PersonalNotificationPreference;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\Support\UsesIsolatedIdentityDatabase;

uses(UsesIsolatedIdentityDatabase::class);

beforeEach(function (): void {
    config(['identity.runtime_enabled' => true, 'identity.administration_enabled' => true, 'identity.settings_configuration_enabled' => true]);
    Route::middleware(['api', 'web'])->prefix('api/v1')->group(app_path('Modules/IdentityAndOrganizations/Routes/api.php'));
    (new RegisterAgency)->execute(['full_name' => 'Synthetic Settings Admin', 'agency_name' => 'Synthetic Settings Studio', 'email' => 'settings@example.test', 'password' => 'synthetic-settings-value']);
    $this->settingsUser = User::where('email', 'settings@example.test')->firstOrFail();
    $this->settingsUser->forceFill(['email_verified_at' => now()])->save();
    $this->settingsMembership = AgencyMembership::where('user_id', $this->settingsUser->id)->firstOrFail();
    $this->settingsAgency = $this->settingsMembership->agency_id;
    $this->actingAs($this->settingsUser, 'web')->putJson('/api/v1/auth/agency-context', ['agency_id' => $this->settingsAgency])->assertOk();
    $this->withHeaders(['X-Pixera-Agency' => $this->settingsAgency]);
});

function settingsPng(): UploadedFile
{
    return UploadedFile::fake()->createWithContent('synthetic.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aP1cAAAAASUVORK5CYII='));
}

test('unconfigured preferences are explicit and do not create default rows', function () {
    $this->getJson('/api/v1/settings/studio')->assertOk()->assertJsonPath('data.revision', 0)
        ->assertJsonPath('data.configured', false)->assertJsonPath('data.public_page_url', null);
    $this->getJson('/api/v1/settings/notifications')->assertOk()->assertJsonPath('data.enquiries', null)
        ->assertJsonPath('data.quiet_hours_enabled', null)->assertJsonPath('data.push_available', false);
    $this->getJson('/api/v1/settings/watermark')->assertOk()->assertJsonPath('data.configured', false)
        ->assertJsonPath('data.guest_output_size_available', false);
    expect(AgencySettings::count())->toBe(0)->and(PersonalNotificationPreference::count())->toBe(0);
});

test('brand preferences normalize explicit international input and preserve existing profile fields', function () {
    $this->patchJson('/api/v1/settings/studio', ['expected_revision' => 0, 'whatsapp_phone' => '+44 (7700) 900123',
        'instagram_username' => '@synthetic.studio', 'client_brand_color' => '#aAbBcC', 'short_description' => 'Synthetic studio',
        'show_deliverable_deadlines' => true])->assertOk()->assertJsonPath('data.whatsapp_phone', '+447700900123')
        ->assertJsonPath('data.instagram_username', 'synthetic.studio')->assertJsonPath('data.revision', 1);
    expect(Agency::findOrFail($this->settingsAgency)->name)->toBe('Synthetic Settings Studio');
    expect($this->settingsUser->fresh()->email)->toBe('settings@example.test');
    $this->getJson('/api/v1/settings/studio')->assertOk()->assertJsonPath('data.delivery_enforcement_available', null)
        ->assertJsonPath('data.deliverable_enforcement_available', false);
});

test('invalid brand input is rejected without accepting authority fields', function (array $input, string $field) {
    $this->patchJson('/api/v1/settings/studio', ['expected_revision' => 0] + $input)->assertUnprocessable()->assertJsonValidationErrors($field);
    expect(AgencySettings::count())->toBe(0);
})->with([
    [['whatsapp_phone' => '9876543210'], 'whatsapp_phone'],
    [['instagram_username' => 'https://example.test/person'], 'instagram_username'],
    [['instagram_username' => 'two..dots'], 'instagram_username'],
    [['client_brand_color' => 'red'], 'client_brand_color'],
    [['short_description' => str_repeat('x', 161)], 'short_description'],
    [['agency_id' => 'forged'], 'request'],
    [['cover_path' => 'private/path'], 'request'],
    [['shift_start' => '09:00'], 'request'],
    [['office_latitude' => 1], 'request'],
]);

test('revision conflicts reject lost updates and preserve unsaved server data', function () {
    $this->patchJson('/api/v1/settings/studio', ['expected_revision' => 0, 'short_description' => 'First'])->assertOk();
    $this->patchJson('/api/v1/settings/studio', ['expected_revision' => 0, 'short_description' => 'Stale'])->assertConflict();
    expect(AgencySettings::findOrFail($this->settingsAgency)->short_description)->toBe('First');
    expect(IdentityAuditEvent::where('event', 'agency.brand_preferences_updated')->count())->toBe(1);
});

test('all configuration reads and writes require the captured current agency', function () {
    $this->withHeaders(['X-Pixera-Agency' => 'foreign']);
    foreach (['studio', 'notifications', 'watermark', 'lists/teams'] as $path) {
        $this->getJson('/api/v1/settings/'.$path)->assertConflict();
    }
    $this->patchJson('/api/v1/settings/studio', ['expected_revision' => 0, 'short_description' => 'Foreign'])->assertConflict();
    expect(AgencySettings::count())->toBe(0);
});

test('configuration gate fails closed without querying new tables', function () {
    config(['identity.settings_configuration_enabled' => false]);
    DB::enableQueryLog();
    $this->getJson('/api/v1/settings/studio')->assertNotFound();
    $queries = DB::getQueryLog();
    DB::disableQueryLog();
    expect(collect($queries)->filter(fn ($q) => str_contains($q['query'], '"agency_settings"')))->toHaveCount(0);
});

test('personal preferences do not grant access to studio administration or another user', function () {
    $user = User::factory()->create();
    $member = AgencyMembership::create(['agency_id' => $this->settingsAgency, 'user_id' => $user->id, 'status' => 'active', 'onboarding_status' => 'ready']);
    $role = AgencyRole::create(['agency_id' => $this->settingsAgency, 'name' => 'Synthetic restricted role', 'status' => 'active']);
    $role->permissions()->attach(['dashboard.view' => ['agency_id' => $this->settingsAgency]]);
    $member->roles()->attach($role->id, ['agency_id' => $this->settingsAgency]);
    $this->deleteJson('/api/v1/auth/session')->assertOk();
    $this->actingAs($user, 'web')->putJson('/api/v1/auth/agency-context', ['agency_id' => $this->settingsAgency])->assertOk();
    $this->getJson('/api/v1/settings/studio')->assertForbidden();
    $this->patchJson('/api/v1/settings/notifications', ['expected_revision' => 0, 'quiet_hours_enabled' => false, 'tasks' => true])
        ->assertOk()->assertJsonPath('data.tasks', true)->assertJsonMissingPath('data.user_id');
    expect(PersonalNotificationPreference::find($this->settingsUser->id))->toBeNull();
    expect(PersonalNotificationPreference::find($user->id)->tasks)->toBeTrue();
    $this->patchJson('/api/v1/settings/notifications', ['expected_revision' => 1, 'quiet_hours_enabled' => false, 'user_id' => $this->settingsUser->id])
        ->assertUnprocessable()->assertJsonValidationErrors('request');
});

test('quiet hours require explicit valid times and timezone without suppressing security notices', function () {
    $this->patchJson('/api/v1/settings/notifications', ['expected_revision' => 0, 'quiet_hours_enabled' => true])
        ->assertUnprocessable()->assertJsonValidationErrors(['quiet_start', 'quiet_end', 'timezone']);
    $this->patchJson('/api/v1/settings/notifications', ['expected_revision' => 0, 'quiet_hours_enabled' => true,
        'quiet_start' => '21:00', 'quiet_end' => '08:00', 'timezone' => 'Europe/London'])
        ->assertOk()->assertJsonPath('data.quiet_start', '21:00')->assertJsonPath('data.delivery_available', false);
    $this->patchJson('/api/v1/settings/notifications', ['expected_revision' => 1, 'quiet_hours_enabled' => false, 'security_notices' => false])
        ->assertUnprocessable()->assertJsonValidationErrors('request');
});

test('watermark preferences persist without touching originals or claiming delivery enforcement', function () {
    $this->patchJson('/api/v1/settings/watermark', ['expected_revision' => 0, 'mode' => 'text', 'text' => 'Synthetic Studio',
        'position' => 'repeated-diagonal', 'size_percent' => 25, 'opacity_percent' => 40, 'color' => 'white'])
        ->assertOk()->assertJsonPath('data.revision', 1)->assertJsonPath('data.font_style', 'sans')
        ->assertJsonPath('data.delivery_enforcement_available', false);
    $this->getJson('/api/v1/settings/watermark')->assertOk()->assertJsonPath('data.text', 'Synthetic Studio')
        ->assertJsonPath('data.font_style', 'sans');

    foreach (['sans', 'serif', 'bold', 'script', 'mono'] as $index => $fontStyle) {
        $this->patchJson('/api/v1/settings/watermark', [
            'expected_revision' => $index + 1,
            'mode' => 'text',
            'text' => 'Synthetic Studio',
            'font_style' => $fontStyle,
            'position' => 'center',
            'size_percent' => 30,
            'opacity_percent' => 60,
            'color' => 'dark',
        ])->assertOk()->assertJsonPath('data.font_style', $fontStyle);
    }

    $this->patchJson('/api/v1/settings/watermark', [
        'expected_revision' => 6,
        'mode' => 'text',
        'text' => 'Synthetic Studio',
        'font_style' => 'unsupported-font',
        'position' => 'center',
        'size_percent' => 30,
        'opacity_percent' => 60,
        'color' => 'dark',
    ])->assertUnprocessable()->assertJsonValidationErrors('font_style');
});

test('logo watermark requires a current authorized private logo', function () {
    Storage::fake('local');
    $input = ['expected_revision' => 0, 'mode' => 'logo', 'position' => 'center', 'size_percent' => 25, 'opacity_percent' => 40, 'color' => 'dark'];
    $this->patchJson('/api/v1/settings/watermark', $input)->assertUnprocessable()->assertJsonValidationErrors('mode');
    $this->postJson('/api/v1/agency/logo', ['logo' => settingsPng()])->assertNoContent();
    $this->patchJson('/api/v1/settings/watermark', $input)->assertOk();
});

test('master lists use stable scoped identifiers and preserve archived names', function () {
    $response = $this->postJson('/api/v1/settings/lists/teams', ['expected_revision' => 0, 'name' => 'Photo   Team', 'sort_order' => 10])
        ->assertCreated()->assertJsonPath('data.name', 'Photo Team');
    $id = $response->json('data.id');
    $this->postJson('/api/v1/settings/lists/teams', ['expected_revision' => 0, 'name' => 'PHOTO TEAM'])->assertUnprocessable();
    $this->postJson('/api/v1/settings/lists/crew_roles', ['expected_revision' => 0, 'name' => 'Photo Team'])->assertCreated();
    $this->patchJson('/api/v1/settings/lists/teams/'.$id, ['expected_revision' => 1, 'archived' => true])
        ->assertOk()->assertJsonPath('data.id', $id)->assertJsonPath('data.archived', true);
    $this->getJson('/api/v1/settings/lists/teams')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/settings/lists/teams?archived=1')->assertOk()->assertJsonPath('data.0.id', $id);
    $this->postJson('/api/v1/settings/lists/teams', ['expected_revision' => 0, 'name' => 'photo team'])->assertUnprocessable();
    $this->deleteJson('/api/v1/settings/lists/teams/'.$id)->assertMethodNotAllowed();
    expect(MasterListItem::findOrFail($id)->agency_id)->toBe($this->settingsAgency);
});

test('master item substitution cannot cross agency or category boundaries', function () {
    $foreign = Agency::create(['name' => 'Synthetic foreign agency', 'status' => 'active']);
    $item = new MasterListItem;
    $item->forceFill(['agency_id' => $foreign->id, 'category' => 'teams', 'name' => 'Foreign', 'normalized_name' => 'foreign', 'sort_order' => 0, 'revision' => 1])->save();
    $this->patchJson('/api/v1/settings/lists/teams/'.$item->id, ['expected_revision' => 1, 'name' => 'Substituted'])->assertNotFound();
    $this->getJson('/api/v1/settings/lists/teams')->assertOk()->assertJsonCount(0, 'data');
    $this->postJson('/api/v1/settings/lists/authorization_roles', ['expected_revision' => 0, 'name' => 'Invalid'])->assertNotFound();
    expect($item->fresh()->name)->toBe('Foreign');
});

test('database uniqueness prevents duplicate list names independently of validation', function () {
    $input = ['agency_id' => $this->settingsAgency, 'category' => 'teams', 'name' => 'Synthetic Team', 'normalized_name' => 'synthetic team', 'sort_order' => 0, 'revision' => 1];
    (new MasterListItem)->forceFill($input)->save();
    expect(fn () => (new MasterListItem)->forceFill($input)->save())->toThrow(QueryException::class);
});

test('master list pagination and search remain bounded and deterministic', function () {
    foreach (['Alpha', 'Beta', 'Gamma'] as $index => $name) {
        $this->postJson('/api/v1/settings/lists/teams', ['expected_revision' => 0, 'name' => $name, 'sort_order' => $index])->assertCreated();
    }
    $this->getJson('/api/v1/settings/lists/teams?per_page=1&page=2')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Beta')->assertJsonPath('meta.total', 3);
    $this->getJson('/api/v1/settings/lists/teams?search=gamma')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Gamma');
    $this->getJson('/api/v1/settings/lists/teams?per_page=101')->assertUnprocessable();
});

test('covers remain private scoped and revision protected', function () {
    Storage::fake('local');
    $first = $this->postJson('/api/v1/settings/studio/cover', ['expected_revision' => 0, 'cover' => settingsPng()])
        ->assertOk()->assertJsonPath('data.revision', 1)->assertJsonMissingPath('data.cover_path');
    $old = AgencySettings::findOrFail($this->settingsAgency)->cover_path;
    Storage::disk('local')->assertExists($old);
    $this->get('/api/v1/settings/studio/cover?agency='.$this->settingsAgency)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Cache-Control', 'no-store, private');
    $this->get('/api/v1/settings/studio/cover?agency=foreign')->assertNotFound();
    $this->postJson('/api/v1/settings/studio/cover', ['expected_revision' => 0, 'cover' => settingsPng()])->assertConflict();
    expect(AgencySettings::findOrFail($this->settingsAgency)->cover_path)->toBe($old);
    $this->deleteJson('/api/v1/settings/studio/cover', ['expected_revision' => 1])->assertOk()->assertJsonPath('data.cover_url', null);
    Storage::disk('local')->assertMissing($old);
    expect($first->json('data.cover_url'))->toContain('/api/v1/settings/studio/cover?agency=');
});

test('failed cover audit rolls back reference and cleans only the new private file', function () {
    Storage::fake('local');
    $this->postJson('/api/v1/settings/studio/cover', ['expected_revision' => 0, 'cover' => settingsPng()])->assertOk();
    $old = AgencySettings::findOrFail($this->settingsAgency)->cover_path;
    IdentityAuditEvent::creating(function (): never {
        throw new RuntimeException('Synthetic audit failure');
    });
    try {
        $this->postJson('/api/v1/settings/studio/cover', ['expected_revision' => 1, 'cover' => settingsPng()])->assertServiceUnavailable();
        expect(AgencySettings::findOrFail($this->settingsAgency)->cover_path)->toBe($old);
        expect(Storage::disk('local')->allFiles())->toBe([$old]);
    } finally {
        IdentityAuditEvent::flushEventListeners();
    }
});

test('unsupported cover formats cannot enter private storage', function () {
    Storage::fake('local');
    $this->postJson('/api/v1/settings/studio/cover', ['expected_revision' => 0, 'cover' => UploadedFile::fake()->createWithContent('unsafe.svg', '<svg/>')])
        ->assertUnprocessable()->assertJsonValidationErrors('cover');
    expect(Storage::disk('local')->allFiles())->toBe([]);
});

test('activity log filters actual agency records and exposes no raw sensitive changes', function () {
    $event = IdentityAuditEvent::create(['agency_id' => $this->settingsAgency, 'actor_user_id' => $this->settingsUser->id,
        'actor_kind' => 'user', 'event' => 'agency.settings_updated', 'target_type' => 'agency', 'target_reference' => $this->settingsAgency,
        'changes' => ['fields' => ['name', 'password'], 'password' => 'synthetic-never-expose', 'nested' => ['token' => 'synthetic-hidden']]]);
    $response = $this->getJson('/api/v1/agency/audit?event=agency.settings_updated&actor_user_id='.$this->settingsUser->id)->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $event->id)->assertJsonPath('data.0.description', 'Studio settings updated')
        ->assertJsonPath('data.0.changes.fields', ['name'])->assertJsonPath('data.0.actor_name', 'Synthetic Settings Admin');
    expect($response->getContent())->not->toContain('synthetic-never-expose', 'synthetic-hidden', '"password"');
    $foreign = Agency::create(['name' => 'Synthetic other', 'status' => 'active']);
    IdentityAuditEvent::create(['agency_id' => $foreign->id, 'actor_user_id' => $this->settingsUser->id, 'actor_kind' => 'user', 'event' => 'agency.settings_updated']);
    $this->getJson('/api/v1/agency/audit?event=agency.settings_updated')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/agency/audit?date_from=2026-12-31&date_to=2026-01-01')->assertUnprocessable();
});

test('activity date boundaries use the agency timezone and pagination is bounded', function () {
    Agency::whereKey($this->settingsAgency)->update(['timezone' => 'Asia/Kolkata']);
    IdentityAuditEvent::create(['agency_id' => $this->settingsAgency, 'actor_user_id' => $this->settingsUser->id,
        'actor_kind' => 'user', 'event' => 'agency.cover_updated', 'created_at' => '2026-12-03 20:00:00']);
    DB::table('identity_audit_events')->where('event', 'agency.cover_updated')->update(['created_at' => '2026-12-03 20:00:00']);
    $this->getJson('/api/v1/agency/audit?event=agency.cover_updated&date_from=2026-12-04&date_to=2026-12-04&per_page=1')
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.timezone', 'Asia/Kolkata');
    $this->getJson('/api/v1/agency/audit?per_page=101')->assertUnprocessable();
});

test('people summary counts joining eligibility without treating a sent invitation as joining', function () {
    $pending = User::factory()->create(['identity_status' => 'pending_activation', 'email_verified_at' => null]);
    AgencyMembership::create(['agency_id' => $this->settingsAgency, 'user_id' => $pending->id, 'status' => 'active', 'onboarding_status' => 'pending_activation']);
    $response = $this->getJson('/api/v1/employees?per_page=1')->assertOk()->assertJsonPath('summary.total', 2)
        ->assertJsonPath('summary.applicable', 2)->assertJsonPath('summary.joined', 1)->assertJsonPath('availability.day_rates', false);
    expect(strlen($response->getContent()))->toBeLessThan(8192);
    $this->getJson('/api/v1/employees?search=Synthetic%20Settings')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('summary.total', 2);
});

test('every Settings tab and both Studio aliases resolve through the authenticated Vue shell', function (): void {
    $this->withoutVite();
    Route::middleware('web')->group(app_path('Modules/IdentityAndOrganizations/Routes/settings-web.php'));
    foreach (['', '/agency', '/studio', '/plan', '/referrals', '/people', '/notifications', '/watermark',
        '/lists', '/google-drive', '/import', '/ai-assistant', '/activity-log'] as $path) {
        $this->get('/settings'.$path)->assertOk()->assertSee('id="app"', false);
    }
    $this->withHeader('X-Pixera-Agency', 'stale')->getJson('/api/v1/agency/settings')->assertConflict();
    $this->withHeader('X-Pixera-Agency', 'stale')->getJson('/api/v1/agency/audit')->assertConflict();
});

test('a legacy email-like phone can be corrected without a silent profile rewrite', function (): void {
    Agency::whereKey($this->settingsAgency)->update(['phone' => 'legacy@example.test']);
    $this->getJson('/api/v1/agency/settings')->assertOk()->assertJsonPath('data.phone', 'legacy@example.test');
    $this->patchJson('/api/v1/agency/settings', ['name' => 'Updated Synthetic Studio'])->assertOk();
    $this->patchJson('/api/v1/agency/settings', ['phone' => 'other@example.test'])->assertUnprocessable()->assertJsonValidationErrors('phone');
    expect(Agency::findOrFail($this->settingsAgency)->phone)->toBe('legacy@example.test');
    $this->patchJson('/api/v1/agency/settings', ['phone' => '+91 12345 67890'])->assertOk();
    $this->getJson('/api/v1/agency/settings')->assertOk()->assertJsonPath('data.phone', '+91 12345 67890');
});
