<?php

use App\Models\User;
use App\Modules\CRM\Contracts\ClientCatalog;
use App\Modules\CRM\Http\ClientAccess;
use App\Modules\CRM\Http\Controllers\ClientController;
use App\Modules\IdentityAndOrganizations\Actions\RegisterAgency;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Http\Middleware\RequireAgencyContext;
use App\Modules\IdentityAndOrganizations\Models\AgencyMembership;
use App\Modules\IdentityAndOrganizations\Models\IdentityAuditEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\UsesIsolatedIdentityDatabase;

uses(UsesIsolatedIdentityDatabase::class);
beforeEach(function (): void {
    config(['identity.runtime_enabled' => true, 'identity.administration_enabled' => true, 'clients.enabled' => true, 'leads.enabled' => true]);
    $this->withoutVite();
    Route::middleware(['api', 'web'])->prefix('api/v1/clients')->group(app_path('Modules/CRM/Routes/clients-api.php'));
    Route::middleware(['api', 'web'])->prefix('api/v1/leads')->group(app_path('Modules/CRM/Routes/api.php'));
    Route::middleware('web')->group(app_path('Modules/CRM/Routes/clients-web.php'));
    Route::post('/api/v1/leads/{lead}/convert', [ClientController::class, 'write'])->defaults('operation', 'convert')->middleware(['api', 'web', 'auth:sanctum', RequireAgencyContext::class, ClientAccess::class]);
    Route::middleware(['api', 'web'])->prefix('api/v1')->group(app_path('Modules/IdentityAndOrganizations/Routes/api.php'));
    (new RegisterAgency)->execute(['full_name' => 'Synthetic Client Admin', 'agency_name' => 'Synthetic Clients Agency', 'email' => 'clients-test@example.test', 'password' => 'synthetic-client-password']);
    $this->clientUser = User::where('email', 'clients-test@example.test')->firstOrFail();
    $this->clientUser->forceFill(['email_verified_at' => now()])->save();
    $this->clientMember = AgencyMembership::where('user_id', $this->clientUser->id)->firstOrFail();
    $this->clientAgency = $this->clientMember->agency_id;
    $this->actingAs($this->clientUser, 'web')->putJson('/api/v1/auth/agency-context', ['agency_id' => $this->clientAgency])->assertOk();
    $this->withHeader('X-Pixera-Agency', $this->clientAgency);
});
function clientInput($test, array $changes = []): array
{
    $lead = conversionLead($test);

    return $changes + ['lead_id' => $lead['id'], 'expected_revision' => $lead['revision'], 'name' => 'Synthetic Client', 'phone' => '+44 (7700) 900123', 'email' => 'CLIENT@example.test', 'city' => 'Synthetic City', 'notes' => 'Synthetic note', 'request_key' => (string) Str::uuid()];
}
function saveClient($test, array $changes = []): array
{
    return $test->postJson('/api/v1/clients', clientInput($test, $changes))->assertCreated()->json('data');
}
function conversionLead($test): array
{
    return $test->postJson('/api/v1/leads', ['name' => 'Synthetic Lead', 'phone' => '+15551234567', 'request_key' => (string) Str::uuid()])->assertCreated()->json('data.lead');
}

test('clients persist normalized contacts without creating identities and repeated requests are safe', function () {
    $input = clientInput($this);
    $client = $this->postJson('/api/v1/clients', $input)->assertCreated()->json('data');
    expect($client['phone'])->toBe('+447700900123')->and($client['email'])->toBe('client@example.test');
    $this->postJson('/api/v1/clients', $input)->assertCreated()->assertJsonPath('data.id', $client['id']);
    $this->postJson('/api/v1/clients', array_replace($input, ['name' => 'Different']))->assertConflict();
    $this->getJson('/api/v1/clients/'.$client['id'])->assertOk()->assertJsonMissingPath('data.agency_id')->assertJsonMissingPath('data.request_hash');
    $this->assertDatabaseCount('users', 1);
    $this->assertDatabaseCount('agency_memberships', 1);
    $this->assertDatabaseCount('crm_clients', 1);
    $this->assertDatabaseHas('crm_leads', ['id' => $input['lead_id'], 'stage' => 'won', 'client_id' => $client['id']]);
    $this->assertDatabaseCount('crm_client_activities', 2);
    $this->getJson('/api/v1/clients/lead-options')->assertOk()->assertJsonCount(0, 'data.data');
    $this->postJson('/api/v1/clients', array_replace($input, ['request_key' => (string) Str::uuid()]))->assertConflict();
});
test('new clients require an available lead and its current revision', function () {
    $this->postJson('/api/v1/clients', ['name' => 'No lead', 'request_key' => (string) Str::uuid()])
        ->assertUnprocessable()->assertJsonValidationErrors(['lead_id', 'expected_revision']);
    $input = clientInput($this);
    $this->getJson('/api/v1/clients/lead-options?search=synthetic')->assertOk()
        ->assertJsonPath('data.data.0.id', $input['lead_id'])->assertJsonMissingPath('data.data.0.agency_id');
    $this->getJson('/api/v1/clients/lead-options?search=unmatched')->assertJsonCount(0, 'data.data');
    $this->postJson('/api/v1/clients', array_replace($input, ['expected_revision' => 2]))->assertConflict();
    $this->postJson('/api/v1/leads/'.$input['lead_id'].'/archive', ['expected_revision' => 1])->assertOk();
    $this->getJson('/api/v1/clients/lead-options?lead_id='.$input['lead_id'])->assertJsonCount(0, 'data.data');
    $this->postJson('/api/v1/clients', array_replace($input, ['expected_revision' => 2]))->assertConflict();
    $this->assertDatabaseCount('crm_clients', 0);
});
test('client conversion and options return 403 after permission revocation', function (string $permission) {
    $input = clientInput($this);
    DB::table('agency_role_permissions')->where('agency_id', $this->clientAgency)->where('permission_key', $permission)->delete();
    $this->getJson('/api/v1/clients/lead-options')->assertForbidden();
    $this->postJson('/api/v1/clients', $input)->assertForbidden();
    $this->assertDatabaseCount('crm_clients', 0);
})->with(['leads.view', 'leads.change-stage', 'clients.create']);
test('optional fields remain null', function () {
    $client = saveClient($this, ['phone' => null, 'email' => null, 'city' => null, 'notes' => null]);
    expect($client['phone'])->toBeNull()->and($client['notes'])->toBeNull();
});
test('invalid clients cannot persist protected or malformed fields', function (array $input) {
    $this->postJson('/api/v1/clients', array_replace(clientInput($this), $input))->assertUnprocessable();
    $this->assertDatabaseCount('crm_clients', 0);
})->with([
    [['name' => '']], [['name' => str_repeat('x', 151)]], [['phone' => 'mail@example.test']], [['email' => 'bad']], [['city' => str_repeat('x', 121)]], [['notes' => str_repeat('x', 5001)]], [['agency_id' => 'foreign']], [['archived_at' => '2026-01-01']], [['revision' => 99]], [['created_by' => 1]],
]);
test('listing searches each contact field with pagination and lifecycle filtering', function (string $term) {
    saveClient($this);
    $this->getJson('/api/v1/clients?search='.urlencode($term))->assertOk()->assertJsonPath('data.total', 1);
    $this->getJson('/api/v1/clients?search=unmatched')->assertJsonPath('data.total', 0);
})->with(['Synthetic Client', '447700900123', 'client@example.test', 'Synthetic City']);
test('directory pagination sorting and aggregates use actual records', function () {
    for ($i = 0; $i < 23; $i++) {
        saveClient($this, ['name' => sprintf('Client %02d', $i), 'phone' => null, 'email' => null]);
    }$this->getJson('/api/v1/clients?sort=name')->assertJsonCount(20, 'data.data')->assertJsonPath('data.data.0.name', 'Client 00')->assertJsonPath('data.total', 23);
    $this->getJson('/api/v1/clients?page=2')->assertJsonCount(3, 'data.data');
    $this->getJson('/api/v1/clients/summary')->assertJsonPath('data.total', 23)->assertJsonPath('data.active', 23)->assertJsonPath('data.archived', 0);
});
test('duplicates require review and contacts matching different clients cannot be combined', function () {
    $one = saveClient($this);
    $this->postJson('/api/v1/clients', clientInput($this))->assertUnprocessable()->assertJsonValidationErrors('duplicate_reviewed');
    $this->getJson('/api/v1/clients/duplicates?email=client@example.test')->assertJsonCount(1, 'data');
    saveClient($this, ['phone' => '+15551234567', 'email' => 'another@example.test']);
    $this->postJson('/api/v1/clients', clientInput($this, ['phone' => '+15551234567', 'duplicate_reviewed' => true]))->assertUnprocessable();
    saveClient($this, ['duplicate_reviewed' => true]);
    $this->assertDatabaseCount('crm_clients', 3);
});
test('revision checks lifecycle and private activity preserve history', function () {
    $c = saveClient($this);
    $url = '/api/v1/clients/'.$c['id'];
    $this->patchJson($url, ['expected_revision' => 1, 'city' => 'Edited'])->assertOk()->assertJsonPath('data.city', 'Edited');
    $this->patchJson($url, ['expected_revision' => 1, 'city' => 'Stale'])->assertConflict();
    $this->postJson($url.'/archive', ['expected_revision' => 2])->assertOk();
    $this->getJson('/api/v1/clients')->assertJsonPath('data.total', 0);
    $this->getJson('/api/v1/clients?status=archived')->assertJsonPath('data.total', 1);
    $this->patchJson($url, ['expected_revision' => 3, 'city' => 'Bad'])->assertConflict();
    $this->postJson($url.'/restore', ['expected_revision' => 3])->assertOk();
    $this->getJson($url.'/activity')->assertOk()->assertJsonPath('data.total', 5);
    expect(DB::table('identity_audit_events')->where('event', 'like', 'client.%')->count())->toBe(5);
});
test('client reads and writes reject stale selected agency context', function () {
    $c = saveClient($this);
    $this->withHeader('X-Pixera-Agency', 'foreign');
    $this->getJson('/api/v1/clients')->assertConflict();
    $this->patchJson('/api/v1/clients/'.$c['id'], ['expected_revision' => 1, 'name' => 'Bad'])->assertConflict();
});
test('foreign client ids and duplicate contacts never cross agency boundaries', function () {
    $foreign = clientInput($this);
    $c = saveClient($this);
    (new RegisterAgency)->execute(['full_name' => 'Other', 'agency_name' => 'Other', 'email' => 'other-client@example.test', 'password' => 'synthetic-client-password']);
    $other = User::where('email', 'other-client@example.test')->firstOrFail();
    $other->forceFill(['email_verified_at' => now()])->save();
    $m = AgencyMembership::where('user_id', $other->id)->firstOrFail();
    $this->deleteJson('/api/v1/auth/session')->assertOk();
    $this->actingAs($other, 'web')->putJson('/api/v1/auth/agency-context', ['agency_id' => $m->agency_id])->assertOk();
    $this->withHeader('X-Pixera-Agency', $m->agency_id);
    $this->getJson('/api/v1/clients/lead-options')->assertOk()->assertJsonCount(0, 'data.data');
    $this->postJson('/api/v1/clients', $foreign)->assertNotFound();
    $this->getJson('/api/v1/clients/'.$c['id'])->assertNotFound();
    $this->patchJson('/api/v1/clients/'.$c['id'], ['expected_revision' => 1, 'city' => 'Bad'])->assertNotFound();
    $this->getJson('/api/v1/clients/duplicates?email=client@example.test')->assertJsonCount(0, 'data');
    saveClient($this);
});
test('permissions are enforced for each client operation', function (string $permission, string $method, string $suffix, array $body) {
    $c = saveClient($this);
    DB::table('agency_role_permissions')->where('agency_id', $this->clientAgency)->where('permission_key', $permission)->delete();
    $this->{$method}('/api/v1/clients/'.$c['id'].$suffix, $body)->assertForbidden();
})->with([
    ['clients.update', 'patchJson', '', ['expected_revision' => 1, 'name' => 'Bad']], ['clients.archive', 'postJson', '/archive', ['expected_revision' => 1]], ['clients.restore', 'postJson', '/restore', ['expected_revision' => 1]], ['clients.activity.view', 'getJson', '/activity', []],
]);
test('disabled runtime and revoked membership fail closed', function () {
    config(['clients.enabled' => false]);
    $this->getJson('/api/v1/clients')->assertNotFound();
    config(['clients.enabled' => true]);
    $this->clientMember->update(['status' => 'removed']);
    $this->getJson('/api/v1/clients')->assertForbidden();
});
test('suspended agencies and missing view capability deny browser access', function () {
    DB::table('agency_role_permissions')->where('agency_id', $this->clientAgency)->where('permission_key', 'clients.view')->delete();
    $this->get('/clients')->assertForbidden();
    DB::table('agencies')->where('id', $this->clientAgency)->update(['status' => 'suspended']);
    $this->getJson('/api/v1/clients')->assertForbidden();
});
test('client browser shells mount with their real protected routes', function () {
    $c = saveClient($this);
    $this->get('/clients')->assertOk()->assertSee('id="app"', false);
    $this->get('/clients/'.$c['id'])->assertOk();
});
test('lead conversion creates one client transactionally and links history', function () {
    $l = conversionLead($this);
    $url = '/api/v1/leads/'.$l['id'].'/convert';
    $this->patchJson('/api/v1/leads/'.$l['id'].'/stage', ['stage' => 'won', 'expected_revision' => 1])->assertConflict()->assertJsonValidationErrors('stage');
    $this->postJson($url, ['expected_revision' => 1])->assertJsonValidationErrors('client_id');
    $client = $this->postJson($url, ['expected_revision' => 1, 'create_new' => true])->assertOk()->json('data');
    $this->postJson($url, ['expected_revision' => 1, 'create_new' => true])->assertOk()->assertJsonPath('data.id', $client['id']);
    $this->getJson('/api/v1/leads/'.$l['id'])->assertJsonPath('data.lead.client_id', $client['id'])->assertJsonPath('data.lead.stage', 'won');
    $this->getJson('/api/v1/clients/'.$client['id'].'/leads')->assertJsonPath('data.total', 1);
    $this->assertDatabaseCount('crm_clients', 1);
});
test('existing client conversion preserves contacts and rejects archived selections', function () {
    $c = saveClient($this);
    $l = conversionLead($this);
    $this->postJson('/api/v1/clients/'.$c['id'].'/archive', ['expected_revision' => 1])->assertOk();
    $this->postJson('/api/v1/leads/'.$l['id'].'/convert', ['expected_revision' => 1, 'client_id' => $c['id']])->assertUnprocessable()
        ->assertJsonPath('errors.client_id.0', 'This client is archived. Select an active client.');
    $this->postJson('/api/v1/clients/'.$c['id'].'/restore', ['expected_revision' => 2])->assertOk();
    $this->postJson('/api/v1/leads/'.$l['id'].'/convert', ['expected_revision' => 1, 'client_id' => $c['id']])->assertOk()->assertJsonPath('data.phone', $c['phone']);
    $this->assertDatabaseCount('crm_clients', 1);
});
test('conversion failures preserve original stage and do not leave a client', function () {
    $l = conversionLead($this);
    DB::table('agency_role_permissions')->where('agency_id', $this->clientAgency)->where('permission_key', 'clients.create')->delete();
    $this->postJson('/api/v1/leads/'.$l['id'].'/convert', ['expected_revision' => 1, 'create_new' => true])->assertForbidden();
    $this->assertDatabaseCount('crm_clients', 0);
    $this->assertDatabaseHas('crm_leads', ['id' => $l['id'], 'stage' => 'new', 'client_id' => null]);
});
test('audit failure rolls client persistence back', function () {
    IdentityAuditEvent::creating(static function ($event): void {
        if (str_starts_with($event->event, 'client.')) {
            throw new RuntimeException('Synthetic audit failure');
        }
    });
    try {
        $this->postJson('/api/v1/clients', clientInput($this))->assertServerError();
        $this->assertDatabaseCount('crm_clients', 0);
        $this->assertDatabaseCount('crm_client_activities', 0);
    } finally {
        IdentityAuditEvent::flushEventListeners();
    }

});

test('client listing queries stay constant as directory grows and responses stay bounded', function () {
    $first = saveClient($this, ['phone' => null, 'email' => null]);
    $metrics = [];
    foreach ([1, 201] as $size) {
        if ($size === 201) {
            $template = (array) DB::table('crm_clients')->where('id', $first['id'])->first();
            $rows = [];
            for ($i = 0; $i < 200; $i++) {
                $rows[] = array_replace($template, ['id' => (string) Str::uuid(), 'request_key' => (string) Str::uuid(), 'name' => 'Synthetic '.$i]);
            }DB::table('crm_clients')->insert($rows);
        }
        DB::enableQueryLog();
        DB::flushQueryLog();
        $response = $this->getJson('/api/v1/clients')->assertOk()->assertJsonPath('data.total', $size);
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();
        $metrics[$size] = ['queries' => $queries, 'bytes' => strlen($response->getContent())];
        expect(count($response->json('data.data')))->toBeLessThanOrEqual(20);
    }expect($metrics[201]['queries'])->toBe($metrics[1]['queries']);
    file_put_contents(sys_get_temp_dir().'/pixera-clients-query-metrics.json', json_encode($metrics));
});
test('conversion audit failure rolls back the won transition and client relationship', function () {
    $l = conversionLead($this);
    IdentityAuditEvent::creating(static function ($event): void {
        if ($event->event === 'lead.converted') {
            throw new RuntimeException('Synthetic conversion audit failure');
        }
    });
    try {
        $this->postJson('/api/v1/leads/'.$l['id'].'/convert', ['expected_revision' => 1, 'create_new' => true])->assertServerError();
        $this->assertDatabaseCount('crm_clients', 0);
        $this->assertDatabaseHas('crm_leads', ['id' => $l['id'], 'stage' => 'new', 'client_id' => null]);
    } finally {
        IdentityAuditEvent::flushEventListeners();
    }
});
test('canonical client catalog rejects inactive selection and supplies bounded scoped lookup', function () {
    $c = saveClient($this);
    $actor = new MemberContext($this->clientUser->id, $this->clientAgency, $this->clientMember->id);
    $catalog = app(ClientCatalog::class);
    expect($catalog->lookup($actor, 'Synthetic')['total'])->toBe(1);
    $this->postJson('/api/v1/clients/'.$c['id'].'/archive', ['expected_revision' => 1])->assertOk();
    expect($catalog->lookup($actor, 'Synthetic')['total'])->toBe(0);
    expect(fn () => $catalog->resolve($actor, $c['id']))->toThrow(HttpException::class);
});
