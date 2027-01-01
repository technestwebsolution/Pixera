<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\IdentityAndOrganizations\Actions\RegisterAgency;
use App\Modules\IdentityAndOrganizations\Models\AgencyMembership;
use App\Modules\IdentityAndOrganizations\Models\IdentityAuditEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Support\UsesIsolatedIdentityDatabase;

uses(UsesIsolatedIdentityDatabase::class);

beforeEach(function (): void {
    config(['identity.runtime_enabled' => true, 'identity.administration_enabled' => true, 'identity.settings_configuration_enabled' => true, 'leads.enabled' => true]);
    $this->withoutVite();
    Route::middleware(['api', 'web'])->prefix('api/v1')->group(app_path('Modules/IdentityAndOrganizations/Routes/api.php'));
    Route::middleware(['api', 'web'])->prefix('api/v1/leads')->group(app_path('Modules/CRM/Routes/api.php'));
    Route::middleware('web')->group(app_path('Modules/CRM/Routes/web.php'));
    (new RegisterAgency)->execute(['full_name' => 'Synthetic Lead Admin', 'agency_name' => 'Synthetic Lead Agency', 'email' => 'lead-test@example.test', 'phone' => '+919876543210', 'password' => 'synthetic-password-value']);
    $this->actor = User::where('email', 'lead-test@example.test')->firstOrFail();
    $this->actor->forceFill(['email_verified_at' => now()])->save();
    $this->member = AgencyMembership::where('user_id', $this->actor->id)->firstOrFail();
    $this->agency = $this->member->agency_id;
    $this->actingAs($this->actor, 'web')->putJson('/api/v1/auth/agency-context', ['agency_id' => $this->agency])->assertOk();
    $this->withHeader('X-Pixera-Agency', $this->agency);
});

function leadInput(array $changes = []): array
{
    return $changes + ['name' => 'Synthetic Enquiry', 'phone' => '+44 (7700) 900123', 'email' => 'SYNTHETIC@example.test', 'event_name' => 'Synthetic event', 'estimated_value' => '123.45', 'currency' => 'INR', 'request_key' => (string) Str::uuid()];
}
function createTestLead($test, array $changes = []): array
{
    return $test->postJson('/api/v1/leads', leadInput($changes))->assertCreated()->json('data.lead');
}

test('lead contact and money persist with safe normalization and idempotent submission', function (): void {
    $input = leadInput();
    $lead = $this->postJson('/api/v1/leads', $input)->assertCreated()->json('data.lead');
    expect($lead['phone'])->toBe('+447700900123')->and($lead['email'])->toBe('synthetic@example.test')->and($lead['estimated_value'])->toBe('123.45');
    $this->postJson('/api/v1/leads', $input)->assertCreated()->assertJsonPath('data.lead.id', $lead['id']);
    $this->postJson('/api/v1/leads', array_replace($input, ['name' => 'Different']))->assertConflict();
    $this->getJson('/api/v1/leads/'.$lead['id'])->assertOk()->assertJsonMissingPath('data.lead.request_hash')->assertJsonMissingPath('data.lead.agency_id');
    $this->getJson('/api/v1/leads/duplicates?phone=%2B447700900123')->assertOk()->assertJsonCount(1, 'data');
    $this->assertDatabaseCount('crm_leads', 1);
});

test('invalid lead input cannot persist protected fields or malformed money', function (array $fields): void {
    $this->postJson('/api/v1/leads', array_replace(leadInput(), $fields))->assertUnprocessable();
    $this->assertDatabaseCount('crm_leads', 0);
})->with([
    [['name' => '']], [['phone' => 'mail@example.test']], [['email' => 'bad']], [['estimated_value' => '-1']],
    [['estimated_value' => '1.234']],
    [['follow_up_time' => '14:30']], [['stage' => 'won']], [['agency_id' => 'foreign']], [['assigned_membership_id' => (string) Str::uuid()]],
    [['source_id' => (string) Str::uuid()]],
]);

test('early enquiries retain unknown amounts and allow missing contact methods', function (): void {
    $lead = createTestLead($this, ['email' => null, 'estimated_value' => null]);
    expect($lead['estimated_value'])->toBeNull();
    $inr = createTestLead($this, ['estimated_value' => '123']);
    expect($inr['estimated_value'])->toBe('123.00');
});

test('scoped sources preserve history and foreign category substitutions fail', function (): void {
    $source = $this->postJson('/api/v1/settings/lists/lead_sources', ['name' => 'Synthetic Source', 'expected_revision' => 0])->assertCreated()->json('data.id');
    $lead = createTestLead($this, ['source_id' => $source]);
    $this->patchJson('/api/v1/settings/lists/lead_sources/'.$source, ['name' => 'Changed source', 'archived' => true, 'expected_revision' => 1])->assertOk();
    $this->getJson('/api/v1/leads/'.$lead['id'])->assertOk()->assertJsonPath('data.lead.source_name', 'Synthetic Source');
    $this->patchJson('/api/v1/leads/'.$lead['id'], ['name' => 'Edited', 'source_id' => $source, 'expected_revision' => 1])->assertOk();
    $this->postJson('/api/v1/leads', leadInput(['source_id' => $source]))->assertUnprocessable();
    $wrong = $this->postJson('/api/v1/settings/lists/teams', ['name' => 'Wrong category', 'expected_revision' => 0])->assertCreated()->json('data.id');
    $this->postJson('/api/v1/leads', leadInput(['source_id' => $wrong]))->assertUnprocessable();
});

test('edits and stage outcomes reject stale revisions and allow optional reasons', function (): void {
    $lead = createTestLead($this);
    $url = '/api/v1/leads/'.$lead['id'];
    $this->patchJson($url, ['name' => 'Edited', 'expected_revision' => 1])->assertOk()->assertJsonPath('data.lead.revision', 2);
    $this->patchJson($url, ['name' => 'Stale', 'expected_revision' => 1])->assertConflict();
    $this->patchJson($url.'/stage', ['stage' => 'lost', 'expected_revision' => 2])->assertOk()->assertJsonPath('data.lead.outcome_reason', null);
    $this->patchJson($url.'/stage', ['stage' => 'quoted', 'expected_revision' => 2])->assertConflict();
    $this->patchJson($url.'/stage', ['stage' => 'won', 'expected_revision' => 3])->assertOk();
    $this->patchJson($url.'/stage', ['stage' => 'new', 'expected_revision' => 4])->assertOk();
    $this->patchJson($url.'/stage', ['stage' => 'new', 'reason' => 'New enquiry', 'expected_revision' => 4])->assertConflict();
    $this->postJson($url.'/notes', ['message' => '<script>synthetic text</script>', 'expected_revision' => 5])->assertOk()->assertJsonPath('data.lead.revision', 6);
    $this->getJson($url)->assertOk()->assertJsonFragment(['message' => '<script>synthetic text</script>']);
});

test('assignment is scoped and requires its own permission', function (): void {
    $lead = createTestLead($this);
    $url = '/api/v1/leads/'.$lead['id'].'/assignment';
    $this->patchJson($url, ['assigned_membership_id' => $this->member->id, 'expected_revision' => 1])->assertOk()->assertJsonPath('data.lead.assigned_name', 'Synthetic Lead Admin');
    DB::table('agency_role_permissions')->where('agency_id', $this->agency)->where('permission_key', 'leads.assign')->delete();
    $this->patchJson($url, ['assigned_membership_id' => null, 'expected_revision' => 2])->assertForbidden();
});

test('upcoming follow-ups respect the studio day and keep overdue history', function (): void {
    DB::table('agencies')->where('id', $this->agency)->update(['timezone' => 'Asia/Kolkata']);
    $this->travelTo(now('UTC')->setDate(2026, 12, 7)->setTime(20, 0));
    $this->postJson('/api/v1/leads', leadInput(['follow_up_date' => '2026-12-09']))->assertJsonValidationErrors('request');
    $this->assertDatabaseCount('crm_lead_follow_ups', 0);
    $this->assertDatabaseCount('crm_leads', 0);
    $lead = createTestLead($this);
    $url = '/api/v1/leads/'.$lead['id'].'/follow-ups';
    $this->postJson($url, ['due_date' => '2026-12-07', 'expected_revision' => 1])->assertJsonValidationErrors('due_date');
    $this->postJson($url, ['due_date' => '2026-12-08', 'expected_revision' => 1])->assertOk();
    $url .= '/'.DB::table('crm_lead_follow_ups')->value('id');
    $this->travel(1)->day();
    $this->patchJson($url, ['due_date' => '2026-12-08', 'expected_revision' => 2])->assertJsonValidationErrors('due_date');
    $this->getJson('/api/v1/leads/follow-ups?follow_status=overdue')->assertJsonPath('data.total', 1);
    $this->patchJson($url, ['due_date' => '2026-12-10', 'expected_revision' => 2])->assertOk();
    $this->assertDatabaseHas('crm_lead_follow_ups', ['due_date' => '2026-12-10']);
});

test('follow-up history preserves completed cancelled and rescheduled records', function (): void {
    $this->travelTo(now('UTC')->setDate(2026, 12, 6)->setTime(12, 0));
    $lead = createTestLead($this);
    $url = '/api/v1/leads/'.$lead['id'];
    $this->postJson($url.'/follow-ups', ['due_date' => '2026-12-07', 'expected_revision' => 1])->assertOk();
    $follow = DB::table('crm_lead_follow_ups')->value('id');
    $this->postJson($url.'/follow-ups', ['due_date' => '2026-12-08', 'expected_revision' => 2])->assertConflict();
    $this->patchJson($url.'/follow-ups/'.Str::uuid(), ['due_date' => '2026-12-08', 'expected_revision' => 2])->assertNotFound();
    $this->patchJson($url.'/follow-ups/'.$follow, ['due_date' => '2026-12-08', 'expected_revision' => 2])->assertOk();
    $this->postJson($url.'/follow-ups/'.$follow.'/complete', ['completion_note' => 'Spoke with enquiry', 'expected_revision' => 3])->assertOk();
    $this->postJson($url.'/follow-ups', ['due_date' => '2026-12-09', 'expected_revision' => 4])->assertOk();
    $second = DB::table('crm_lead_follow_ups')->where('status', 'active')->value('id');
    $this->postJson($url.'/follow-ups/'.$second.'/cancel', ['expected_revision' => 5])->assertOk();
    $this->getJson('/api/v1/leads/follow-ups?follow_status=completed')->assertOk()->assertJsonPath('data.total', 1);
    $this->getJson('/api/v1/leads/follow-ups?follow_status=cancelled')->assertOk()->assertJsonPath('data.total', 1);
});

test('archive excludes pipeline and follow-ups and restore retains history', function (): void {
    $lead = createTestLead($this);
    $url = '/api/v1/leads/'.$lead['id'];
    $today = $this->getJson('/api/v1/leads/summary')->json('data.today');
    $this->postJson($url.'/follow-ups', ['due_date' => $today, 'expected_revision' => 1])->assertOk();
    $this->postJson($url.'/archive', ['expected_revision' => 2])->assertOk();
    $this->getJson('/api/v1/leads')->assertOk()->assertJsonPath('data.total', 0);
    $this->getJson('/api/v1/leads/follow-ups?follow_status=today')->assertOk()->assertJsonPath('data.total', 0);
    $this->getJson('/api/v1/leads/summary')->assertOk()->assertJsonPath('data.open_count', 0);
    $this->patchJson($url, ['name' => 'Blocked', 'expected_revision' => 3])->assertConflict();
    $this->postJson($url.'/restore', ['expected_revision' => 3])->assertOk();
    $this->getJson('/api/v1/leads/follow-ups?follow_status=today')->assertJsonPath('data.total', 1);
    $this->getJson('/api/v1/leads')->assertOk()->assertJsonPath('data.total', 1);
});

test('summary uses India-only amounts and agency-local follow-up boundaries', function (): void {
    DB::table('agencies')->where('id', $this->agency)->update(['timezone' => 'Asia/Kolkata']);
    $this->travelTo(now('UTC')->setDate(2026, 12, 7)->setTime(20, 0));
    $lead = createTestLead($this);
    $this->postJson('/api/v1/leads/'.$lead['id'].'/follow-ups', ['due_date' => '2026-12-08', 'expected_revision' => 1])->assertOk();
    createTestLead($this, ['estimated_value' => '2.00']);
    $this->getJson('/api/v1/leads/summary')->assertOk()->assertJsonPath('data.open_count', 2)->assertJsonPath('data.due_today', 1)
        ->assertJsonPath('data.today', '2026-12-08')->assertJsonCount(1, 'data.pipeline');
});

test('list filters sorting and board pagination stay bounded', function (): void {
    createTestLead($this, ['name' => 'Zeta', 'event_date' => '2027-01-01']);
    createTestLead($this, ['name' => 'Alpha', 'email' => null]);
    $this->getJson('/api/v1/leads?search=alpha')->assertOk()->assertJsonPath('data.total', 1);
    $this->getJson('/api/v1/leads?stage=lost')->assertOk()->assertJsonPath('data.total', 0);
    $this->getJson('/api/v1/leads?event_from=2027-01-01')->assertOk()->assertJsonPath('data.total', 1);
    $this->getJson('/api/v1/leads?sort=password')->assertUnprocessable();
    $this->getJson('/api/v1/leads/board')->assertOk()->assertJsonPath('data.columns.new.total', 2)->assertJsonCount(5, 'data.columns');
    $this->getJson('/api/v1/leads/board?stage=new&page=2')->assertOk()->assertJsonCount(0, 'data.columns.new.data');
});

test('every browser entry is protected and enabled routes mount the app', function (): void {
    $lead = createTestLead($this);
    foreach (['/leads', '/leads/follow-ups', '/leads/'.$lead['id']] as $url) {
        $this->get($url)->assertOk()->assertSee('id="app"', false);
    }
    $this->withHeader('X-Pixera-Agency', 'stale')->getJson('/api/v1/leads')->assertConflict();
    $this->withHeader('X-Pixera-Agency', $this->agency);
    DB::table('agency_role_permissions')->where('agency_id', $this->agency)->where('permission_key', 'leads.view')->delete();
    $this->getJson('/api/v1/leads')->assertForbidden();
    $this->getJson('/leads')->assertForbidden();
    $this->deleteJson('/api/v1/auth/session')->assertOk();
    $this->getJson('/api/v1/leads')->assertUnauthorized();
});

test('cross-agency IDs and stale requests cannot reveal or edit a lead', function (): void {
    $lead = createTestLead($this);
    $this->deleteJson('/api/v1/auth/session')->assertOk();
    (new RegisterAgency)->execute(['full_name' => 'Foreign', 'agency_name' => 'Foreign Studio', 'email' => 'foreign-lead@example.test', 'password' => 'synthetic-password-value']);
    $user = User::where('email', 'foreign-lead@example.test')->firstOrFail();
    $user->forceFill(['email_verified_at' => now()])->save();
    $agency = AgencyMembership::where('user_id', $user->id)->value('agency_id');
    $this->actingAs($user, 'web')->putJson('/api/v1/auth/agency-context', ['agency_id' => $agency])->assertOk();
    $this->withHeader('X-Pixera-Agency', $agency);
    $this->getJson('/api/v1/leads/'.$lead['id'])->assertNotFound();
    $this->patchJson('/api/v1/leads/'.$lead['id'], ['name' => 'Foreign edit', 'expected_revision' => 1])->assertNotFound();
    $this->getJson('/api/v1/leads/duplicates?email=synthetic@example.test')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/leads')->assertOk()->assertJsonPath('data.total', 0);
});

test('audit failure rolls back lead and business history together', function (): void {
    IdentityAuditEvent::creating(static function ($event): void {
        if ($event->event === 'lead.created') {
            throw new RuntimeException('Synthetic audit failure');
        }
    });
    $this->postJson('/api/v1/leads', leadInput())->assertServiceUnavailable();
    $this->assertDatabaseCount('crm_leads', 0);
    $this->assertDatabaseCount('crm_lead_activities', 0);
});

test('disabled runtime denies previously registered API handlers', function (): void {
    config(['leads.enabled' => false]);
    $this->getJson('/api/v1/leads')->assertNotFound();
    $this->postJson('/api/v1/leads', leadInput())->assertNotFound();
});

test('retired Contacted leads appear under New and cannot be assigned the retired stage', function (): void {
    $lead = createTestLead($this);
    $url = '/api/v1/leads/'.$lead['id'];
    $this->patchJson($url.'/stage', ['stage' => 'contacted', 'expected_revision' => 1])->assertJsonValidationErrors('stage');
    $this->patchJson($url.'/stage', ['stage' => 'new', 'expected_revision' => 1])->assertConflict()->assertJsonValidationErrors('stage');
    DB::table('crm_leads')->where('id', $lead['id'])->update(['stage' => 'contacted']);

    $this->getJson('/api/v1/leads/board')->assertJsonMissingPath('data.columns.contacted')
        ->assertJsonPath('data.columns.new.data.0.id', $lead['id'])->assertJsonPath('data.columns.new.total', 1);
    $this->getJson('/api/v1/leads?stage=new')->assertJsonPath('data.data.0.stage', 'new');
    $this->getJson('/api/v1/leads/summary')->assertJsonPath('data.stages.0.stage', 'new')->assertJsonPath('data.open_count', 1);
    $this->getJson($url)->assertJsonPath('data.lead.stage', 'new');
    $this->assertDatabaseHas('crm_leads', ['id' => $lead['id'], 'stage' => 'contacted']);
});

test('large boards have bounded stage pages and complete currency-specific aggregates', function (): void {
    $this->withoutExceptionHandling();
    $stamp = now('UTC');
    $rows = [];
    foreach (range(1, 125) as $index) {
        $rows[] = ['id' => (string) Str::uuid(), 'agency_id' => $this->agency, 'request_key' => (string) Str::uuid(),
            'request_hash' => str_repeat('a', 64), 'name' => 'Synthetic '.$index, 'stage' => $index % 2 ? 'new' : 'contacted',
            'value_minor' => 101, 'currency' => 'GBP', 'created_by' => $this->actor->id, 'updated_by' => $this->actor->id,
            'created_at' => $stamp, 'updated_at' => $stamp];
    }
    DB::table('crm_leads')->insert($rows);
    DB::enableQueryLog();
    DB::flushQueryLog();
    $this->getJson('/api/v1/leads/board')->assertOk()->assertJsonCount(20, 'data.columns.new.data')
        ->assertJsonPath('data.columns.new.total', 125)->assertJsonPath('data.columns.new.last_page', 7)
        ->assertJsonPath('data.columns.new.values.0.total_minor', 12625);
    $reads = collect(DB::getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], 'crm_leads'));
    DB::disableQueryLog();
    expect($reads)->toHaveCount(2);
    $this->getJson('/api/v1/leads?stage=new&page=7')->assertOk()->assertJsonCount(5, 'data.data');
    $this->getJson('/api/v1/leads/summary')->assertOk()->assertJsonPath('data.open_count', 125);
});

test('outcomes exclude closed leads from pipeline and retain amount history', function (): void {
    $lead = createTestLead($this);
    $this->patchJson('/api/v1/leads/'.$lead['id'].'/stage', ['stage' => 'lost', 'reason' => 'Enquiry cancelled', 'expected_revision' => 1])->assertOk();
    $this->getJson('/api/v1/leads/summary')->assertOk()->assertJsonPath('data.open_count', 0)->assertJsonCount(0, 'data.pipeline');
    $this->getJson('/api/v1/leads/'.$lead['id'])->assertOk()->assertJsonPath('data.lead.estimated_value', '123.45');
});

test('foreign members and sources cannot be assigned across agencies', function (): void {
    (new RegisterAgency)->execute(['full_name' => 'Foreign Source Owner', 'agency_name' => 'Foreign Source Agency',
        'email' => 'source-owner@example.test', 'password' => 'synthetic-password-value']);
    $foreign = AgencyMembership::where('agency_id', '<>', $this->agency)->firstOrFail();
    $item = (string) Str::uuid();
    DB::table('agency_master_items')->insert(['id' => $item, 'agency_id' => $foreign->agency_id, 'category' => 'lead_sources',
        'name' => 'Private Source', 'normalized_name' => 'private source', 'sort_order' => 0, 'revision' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $this->postJson('/api/v1/leads', leadInput(['source_id' => $item]))->assertUnprocessable();
    $this->postJson('/api/v1/leads', leadInput(['assigned_membership_id' => $foreign->id]))->assertUnprocessable();
});

test('filter ranges and public browser access fail closed', function (): void {
    $this->getJson('/api/v1/leads?event_from=2026-12-10&event_to=2026-12-01')->assertUnprocessable();
    $this->getJson('/api/v1/leads?follow_from=2026-12-10&follow_to=2026-12-01')->assertUnprocessable();
    $this->deleteJson('/api/v1/auth/session')->assertOk();
    $this->getJson('/leads')->assertUnauthorized();
    $this->getJson('/leads/follow-ups')->assertUnauthorized();
});

test('updating a lead cannot overwrite outcome, agency, creator or revision fields', function (): void {
    $lead = createTestLead($this);
    foreach (['agency_id', 'created_by', 'stage', 'revision', 'archived_at'] as $field) {
        $this->patchJson('/api/v1/leads/'.$lead['id'], [$field => 'forged', 'expected_revision' => 1])->assertUnprocessable();
    }
    $this->getJson('/api/v1/leads/'.$lead['id'])->assertOk()->assertJsonPath('data.lead.revision', 1);
});

test('mutation permissions remain independent from lead viewing', function (string $permission, string $method, string $suffix, array $body): void {
    $lead = createTestLead($this);
    DB::table('agency_role_permissions')->where('agency_id', $this->agency)->where('permission_key', $permission)->delete();
    $this->json($method, '/api/v1/leads/'.$lead['id'].$suffix, $body + ['expected_revision' => 1])->assertForbidden();
    $this->getJson('/api/v1/leads/'.$lead['id'])->assertOk()->assertJsonPath('data.lead.revision', 1);
})->with([
    ['leads.update', 'PATCH', '', ['name' => 'Forbidden edit']],
    ['leads.assign', 'PATCH', '/assignment', ['assigned_membership_id' => null]],
    ['leads.change-stage', 'PATCH', '/stage', ['stage' => 'meeting']],
    ['leads.notes.create', 'POST', '/notes', ['message' => 'Forbidden note']],
    ['leads.archive', 'POST', '/archive', []],
    ['leads.restore', 'POST', '/restore', []],
    ['leads.follow-ups.manage', 'POST', '/follow-ups', ['due_date' => '2026-12-10']],
]);

test('lead create permission cannot be inferred from view permission', function (): void {
    DB::table('agency_role_permissions')->where('agency_id', $this->agency)->where('permission_key', 'leads.create')->delete();
    $this->postJson('/api/v1/leads', leadInput())->assertForbidden();
    $this->assertDatabaseCount('crm_leads', 0);
});
