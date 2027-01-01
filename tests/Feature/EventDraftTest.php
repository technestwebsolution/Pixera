<?php

use App\Models\User;
use App\Modules\IdentityAndOrganizations\Actions\RegisterAgency;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Models\Agency;
use App\Modules\IdentityAndOrganizations\Models\AgencyMembership;
use App\Modules\IdentityAndOrganizations\Models\IdentityAuditEvent;
use App\Modules\Workforce\Contracts\BookingSchedule;
use App\Modules\Workforce\Services\Leave;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\UsesIsolatedIdentityDatabase;

uses(UsesIsolatedIdentityDatabase::class);

beforeEach(function (): void {
    config(['identity.runtime_enabled' => true, 'identity.administration_enabled' => true, 'bookings.enabled' => true, 'quotations.enabled' => true, 'clients.enabled' => true, 'identity.settings_configuration_enabled' => true, 'workforce.enabled' => true]);
    Route::middleware(['api', 'web'])->prefix('api/v1/projects')->group(app_path('Modules/Bookings/Routes/api.php'));
    Route::middleware(['api', 'web'])->prefix('api/v1')->group(app_path('Modules/IdentityAndOrganizations/Routes/api.php'));
    (new RegisterAgency)->execute(['full_name' => 'Synthetic Events Admin', 'agency_name' => 'Synthetic Events Studio', 'email' => 'events@example.test', 'password' => 'synthetic-events-password']);
    $user = User::where('email', 'events@example.test')->firstOrFail();
    $user->forceFill(['email_verified_at' => now()])->save();
    $member = AgencyMembership::where('user_id', $user->id)->firstOrFail();
    $this->withoutVite();
    Route::middleware('web')->group(app_path('Modules/Bookings/Routes/web.php'));
    $this->eventAgency = $member->agency_id;
    $this->eventMember = $member->id;
    $this->eventUser = $user;
    $this->actingAs($user, 'web')->putJson('/api/v1/auth/agency-context', ['agency_id' => $this->eventAgency])->assertOk();
    $this->withHeader('X-Pixera-Agency', $this->eventAgency);
});

it('persists a draft once without reserving crew or creating identities', function () {
    $input = ['title' => 'Synthetic wedding event', 'location' => 'Synthetic venue', 'request_key' => (string) Str::uuid()];
    $id = $this->postJson('/api/v1/projects', $input)->assertCreated()->json('data.id');
    $this->postJson('/api/v1/projects', $input)->assertCreated()->assertJsonPath('data.id', $id);
    $this->postJson('/api/v1/projects', array_replace($input, ['title' => 'Changed']))->assertConflict();
    $this->getJson('/api/v1/projects')->assertOk()->assertJsonPath('data.total', 1)->assertJsonPath('data.data.0.title', 'Synthetic wedding event')->assertJsonPath('data.data.0.status', 'draft')->assertJsonMissingPath('data.data.0.request_hash');
    $this->assertDatabaseCount('booking_assignments', 0);
    $this->assertDatabaseCount('booking_projects', 1);
    $this->assertDatabaseCount('users', 1);
});

it('locates nested validation failures without leaving a partial Event', function (): void {
    $draft = ['title' => 'Synthetic event', 'request_key' => (string) Str::uuid()];
    $this->postJson('/api/v1/projects', $draft + ['shoots' => [bookingShoot(['ends_at' => '2026-12-10T12:00:00Z'])]])
        ->assertJsonValidationErrors('shoots.0.ends_at');
    $this->postJson('/api/v1/projects', $draft + ['deliverables' => [['title' => 'Album'], ['title' => '']]])
        ->assertJsonValidationErrors('deliverables.1.title');
    $this->assertDatabaseCount('booking_projects', 0);
});

it('rejects stale agency context and unexpected privileged fields', function () {
    $this->withHeader('X-Pixera-Agency', (string) Str::uuid())->getJson('/api/v1/projects')->assertConflict();
    $this->withHeader('X-Pixera-Agency', $this->eventAgency)->postJson('/api/v1/projects', ['title' => 'Synthetic event', 'status' => 'confirmed', 'request_key' => (string) Str::uuid()])->assertUnprocessable();
    $this->assertDatabaseCount('booking_projects', 0);
});

it('fails closed when Bookings is disabled', function () {
    config(['bookings.enabled' => false]);
    $this->getJson('/api/v1/projects')->assertNotFound();
    $this->assertDatabaseCount('booking_projects', 0);
});

function bookingShoot(array $changes = []): array
{
    return array_replace(['title' => 'Synthetic overnight shoot', 'starts_at' => '2026-12-10T22:00:00Z', 'ends_at' => '2026-12-11T02:00:00Z', 'timezone' => 'UTC', 'venue' => 'Synthetic venue'], $changes);
}

function bookingClient($test): string
{
    $id = (string) Str::uuid();
    DB::table('crm_clients')->insert(['id' => $id, 'agency_id' => $test->eventAgency, 'name' => 'Synthetic client', 'request_key' => (string) Str::uuid(), 'request_hash' => str_repeat('a', 64), 'created_by' => $test->eventUser->id, 'updated_by' => $test->eventUser->id, 'created_at' => now(), 'updated_at' => now()]);

    return $id;
}

function bookingCreate($test, array $extra = []): string
{
    return $test->postJson('/api/v1/projects', $extra + ['title' => 'Synthetic Event', 'request_key' => (string) Str::uuid()])->assertCreated()->json('data.id');
}

it('persists multiple shoots transactionally and rejects an invalid nested shoot without partial records', function () {
    $id = bookingCreate($this, ['shoots' => [bookingShoot(), bookingShoot(['title' => 'Synthetic second shoot', 'starts_at' => '2026-12-11T03:00:00Z', 'ends_at' => '2026-12-11T04:00:00Z'])]]);
    $this->getJson('/api/v1/projects/'.$id.'/shoots')->assertOk()->assertJsonPath('data.total', 2);
    $this->postJson('/api/v1/projects', ['title' => 'Invalid Event', 'request_key' => (string) Str::uuid(), 'shoots' => [bookingShoot(['ends_at' => '2026-12-09T01:00:00Z'])]])->assertUnprocessable();
    $this->assertDatabaseCount('booking_projects', 1);
    $this->assertDatabaseCount('booking_events', 2);
});

it('enforces confirmation lifecycle revision and completion blockers', function () {
    $id = bookingCreate($this, ['client_id' => bookingClient($this), 'shoots' => [bookingShoot()]]);
    $url = '/api/v1/projects/'.$id;
    $this->postJson($url.'/lifecycle', ['status' => 'confirmed', 'expected_revision' => 1])->assertOk();
    $this->postJson($url.'/lifecycle', ['status' => 'in_progress', 'expected_revision' => 1])->assertConflict();
    $this->postJson($url.'/lifecycle', ['status' => 'in_progress', 'expected_revision' => 2])->assertOk();
    $this->postJson($url.'/lifecycle', ['status' => 'post_production', 'expected_revision' => 3])->assertOk();
    $this->postJson($url.'/lifecycle', ['status' => 'completed', 'expected_revision' => 4])->assertConflict();
    $this->getJson($url.'/overview')->assertOk()->assertJsonPath('data.review.incomplete_shoots', 1);
});

it('stores exact Finance pricing without inventing paid amounts', function () {
    $definition = ['title' => 'Synthetic package', 'currency' => 'INR', 'issue_date' => '2026-12-07', 'pricing_mode' => 'package', 'package_price' => '100.15', 'discount_mode' => 'fixed', 'discount' => '0.05', 'tax_mode' => 'exclusive', 'tax_rate' => '10', 'services' => [], 'deliverables' => [], 'payment_mode' => 'percent', 'payments' => [['label' => 'Agreed instalment', 'value' => '100']], 'terms' => [], 'branding' => ['font' => 'Arial'], 'pdf_mode' => 'native', 'mappings' => []];
    $id = bookingCreate($this, ['pricing' => $definition]);
    $this->getJson('/api/v1/projects/'.$id.'/payments')->assertOk()->assertJsonPath('data.snapshot.totals.total_minor', 11011)->assertJsonPath('data.tracking_available', false)->assertJsonPath('data.received', null);
});

it('persists notes and deliverables with revision and audit history', function () {
    $id = bookingCreate($this);
    $url = '/api/v1/projects/'.$id;
    $note = $this->postJson($url.'/notes', ['content' => '<script>Synthetic plain text</script>'])->assertOk()->json('data.id');
    $this->patchJson($url.'/notes/'.$note, ['content' => 'Revised synthetic note', 'expected_revision' => 1])->assertOk();
    $this->patchJson($url.'/notes/'.$note, ['content' => 'Stale', 'expected_revision' => 1])->assertConflict();
    $this->postJson($url.'/deliverables', ['title' => 'Synthetic album'])->assertOk();
    $this->getJson($url.'/deliverables')->assertOk()->assertJsonPath('data.total', 1);
    $this->getJson($url.'/notes')->assertOk()->assertJsonPath('data.data.0.content', 'Revised synthetic note');
    $this->getJson($url.'/activity')->assertOk()->assertJsonPath('data.total', 4);
});

it('keeps document bytes private and supports authorized archival', function () {
    Storage::fake('local');
    $id = bookingCreate($this);
    $url = '/api/v1/projects/'.$id.'/documents';
    $document = $this->post($url, ['label' => 'Synthetic brief', 'file' => UploadedFile::fake()->createWithContent('brief.txt', 'Synthetic private brief')], ['Accept' => 'application/json'])->assertOk()->json('data.id');
    $this->getJson($url)->assertOk()->assertJsonMissingPath('data.data.0.path')->assertJsonPath('data.total', 1);
    $this->get($url.'/'.$document.'/download')->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->patchJson($url.'/'.$document, ['label' => 'Archived brief', 'archive' => true, 'expected_revision' => 1])->assertOk();
    $this->get($url.'/'.$document.'/download')->assertNotFound();
});

it('returns bounded authoritative calendar rows and excludes foreign project lookups', function () {
    $id = bookingCreate($this, ['shoots' => [bookingShoot()]]);
    $this->getJson('/api/v1/projects/calendar?from=2026-12-10&to=2026-12-11')->assertOk()->assertJsonPath('data.total', 1);
    $this->getJson('/api/v1/projects/calendar?from=2026-01-01&to=2026-12-31')->assertUnprocessable();
    $this->getJson('/api/v1/projects/'.Str::uuid().'/overview')->assertNotFound();
});

function bookingRole($test, string $category, string $name): string
{
    $id = (string) Str::uuid();
    DB::table('agency_master_items')->insert(['id' => $id, 'agency_id' => $test->eventAgency, 'category' => $category, 'name' => $name, 'normalized_name' => mb_strtolower($name), 'created_at' => now(), 'updated_at' => now()]);

    return $id;
}

it('assigns real members and rejects overlapping confirmed commitments while allowing adjacency', function () {
    bookingRole($this, 'crew_roles', 'Photographer');
    $client = bookingClient($this);
    $shoot = bookingShoot(['requirements' => [['role' => 'Photographer', 'quantity' => 1]]]);
    $one = bookingCreate($this, ['client_id' => $client, 'shoots' => [$shoot]]);
    $two = bookingCreate($this, ['client_id' => $client, 'shoots' => [$shoot]]);
    foreach ([$one, $two] as $project) {
        $this->postJson('/api/v1/projects/'.$project.'/lifecycle', ['status' => 'confirmed', 'expected_revision' => 1])->assertOk();
    }
    $first = $this->getJson('/api/v1/projects/'.$one.'/shoots')->json('data.data.0');
    $second = $this->getJson('/api/v1/projects/'.$two.'/shoots')->json('data.data.0');
    $this->postJson('/api/v1/projects/'.$one.'/shoots/'.$first['id'].'/assign', ['membership_id' => $this->eventMember, 'role' => 'Photographer', 'expected_revision' => $first['revision']])->assertOk();
    $this->postJson('/api/v1/projects/'.$two.'/shoots/'.$second['id'].'/assign', ['membership_id' => $this->eventMember, 'role' => 'Photographer', 'expected_revision' => $second['revision']])->assertConflict();
    $this->patchJson('/api/v1/projects/'.$two.'/shoots/'.$second['id'], bookingShoot(['starts_at' => '2026-12-11T02:00:00Z', 'ends_at' => '2026-12-11T04:00:00Z', 'expected_revision' => $second['revision'], 'requirements' => [['role' => 'Photographer', 'quantity' => 1]]]))->assertOk();
    $this->postJson('/api/v1/projects/'.$two.'/shoots/'.$second['id'].'/assign', ['membership_id' => $this->eventMember, 'role' => 'Photographer', 'expected_revision' => $second['revision'] + 1])->assertOk();
    $this->assertDatabaseCount('booking_assignments', 2);
    $actor = new MemberContext($this->eventUser->id, $this->eventAgency, $this->eventMember);
    $schedule = app(BookingSchedule::class)->shoots($actor, '2026-12-10', '2026-12-11');
    expect($schedule)->toHaveCount(2);
    expect($schedule[0]['slots'][0]['remaining'])->toBe(0);
    expect($schedule[0]['assigned'][0]['membership_id'])->toBe($this->eventMember);
});

it('blocks approved leave and foreign members without storing an assignment', function () {
    bookingRole($this, 'crew_roles', 'Photographer');
    $type = bookingRole($this, 'leave_types', 'Synthetic leave');
    DB::table('workforce_leave')->insert(['id' => (string) Str::uuid(), 'agency_id' => $this->eventAgency, 'membership_id' => $this->eventMember, 'from_date' => '2026-12-10', 'to_date' => '2026-12-11', 'leave_type_id' => $type, 'leave_type' => 'Synthetic leave', 'reason' => 'Synthetic approved leave', 'status' => 'approved']);
    $id = bookingCreate($this, ['client_id' => bookingClient($this), 'shoots' => [bookingShoot(['requirements' => [['role' => 'Photographer', 'quantity' => 1]]])]]);
    $this->postJson('/api/v1/projects/'.$id.'/lifecycle', ['status' => 'confirmed', 'expected_revision' => 1])->assertOk();
    $shoot = $this->getJson('/api/v1/projects/'.$id.'/shoots')->json('data.data.0');
    $url = '/api/v1/projects/'.$id.'/shoots/'.$shoot['id'].'/assign';
    $this->postJson($url, ['membership_id' => $this->eventMember, 'role' => 'Photographer', 'expected_revision' => $shoot['revision']])->assertConflict();
    $this->postJson($url, ['membership_id' => (string) Str::uuid(), 'role' => 'Photographer', 'expected_revision' => $shoot['revision']])->assertUnprocessable();
    $this->assertDatabaseCount('booking_assignments', 0);
});

it('rechecks revoked permissions and rolls back audit failures', function () {
    $id = bookingCreate($this);
    DB::table('agency_role_permissions')->where('agency_id', $this->eventAgency)->where('permission_key', 'projects.notes.manage')->delete();
    $this->postJson('/api/v1/projects/'.$id.'/notes', ['content' => 'Denied synthetic note'])->assertForbidden();
    $this->assertDatabaseCount('booking_notes', 0);
    IdentityAuditEvent::creating(function ($event) {
        if ($event->event === 'booking.project.created') {
            throw new RuntimeException('Synthetic audit failure');
        }
    });
    try {
        $this->postJson('/api/v1/projects', ['title' => 'Rollback test', 'request_key' => (string) Str::uuid()])->assertStatus(503);
    } finally {
        IdentityAuditEvent::flushEventListeners();
    }
    $this->assertDatabaseCount('booking_projects', 1);
});

it('uses actual bounded shoot counts on the Dashboard and releases cancelled shoots', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-10T23:00:00Z'));
    $id = bookingCreate($this, ['client_id' => bookingClient($this), 'shoots' => [bookingShoot()]]);
    $this->postJson('/api/v1/projects/'.$id.'/lifecycle', ['status' => 'confirmed', 'expected_revision' => 1])->assertOk();
    $this->getJson('/api/v1/projects/dashboard?period=Monthly')->assertOk()->assertJsonPath('data.shoots', 1)->assertJsonCount(1, 'data.today')->assertJsonPath('data.revenue', null);
    $this->postJson('/api/v1/projects/'.$id.'/lifecycle', ['status' => 'cancelled', 'expected_revision' => 2, 'reason' => 'Synthetic cancellation review'])->assertOk();
    $this->getJson('/api/v1/projects/dashboard?period=Monthly')->assertOk()->assertJsonPath('data.shoots', 0)->assertJsonCount(0, 'data.today');
});

it('converts only the accepted immutable quotation revision and prevents duplicate engagement creation', function () {
    config(['quotations.enabled' => true]);

    $quote = (string) Str::uuid();
    $document = (string) Str::uuid();
    $client = bookingClient($this);
    DB::table('finance_quote_documents')->insert(['id' => $document, 'agency_id' => $this->eventAgency, 'kind' => 'generated', 'path' => 'synthetic.pdf', 'filename' => 'synthetic.pdf', 'bytes' => 1, 'pages' => 1, 'sha256' => str_repeat('a', 64), 'created_by' => $this->eventUser->id, 'created_at' => now()]);
    $definition = ['services' => [['title' => 'Synthetic day', 'date' => null]], 'payments' => [['label' => 'Agreed instalment', 'value' => '100']], 'deliverables' => [['heading' => 'Synthetic album', 'description' => 'Agreed album']]];
    $totals = ['total_minor' => 12345, 'instalments' => [12345]];
    DB::table('finance_quotations')->insert(['id' => $quote, 'agency_id' => $this->eventAgency, 'client_id' => $client, 'number' => 'Q-SYNTHETIC', 'title' => 'Synthetic accepted quotation', 'currency' => 'INR', 'status' => 'accepted', 'definition' => json_encode($definition), 'totals' => json_encode($totals), 'total_minor' => 12345, 'issued_version' => 1, 'request_key' => (string) Str::uuid(), 'request_hash' => str_repeat('a', 64), 'created_by' => $this->eventUser->id, 'updated_by' => $this->eventUser->id, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('finance_quote_revisions')->insert(['id' => (string) Str::uuid(), 'agency_id' => $this->eventAgency, 'quotation_id' => $quote, 'version' => 1, 'snapshot' => json_encode(['definition' => $definition, 'totals' => $totals]), 'document_id' => $document, 'actor_id' => $this->eventUser->id, 'issued_at' => now()]);
    $url = '/api/v1/projects/quotations/'.$quote.'/conversion';
    $this->getJson($url.'?revision=2')->assertConflict();
    $this->getJson($url.'?revision=1')->assertOk()->assertJsonPath('data.snapshot.totals.total_minor', 12345);
    $input = ['revision' => 1, 'title' => 'Synthetic converted Event', 'request_key' => (string) Str::uuid()];
    $id = $this->postJson($url, $input)->assertCreated()->json('data.id');
    $this->postJson($url, array_replace($input, ['request_key' => (string) Str::uuid()]))->assertCreated()->assertJsonPath('data.id', $id);
    $this->assertDatabaseCount('booking_projects', 1);
    $this->assertDatabaseCount('booking_deliverables', 1);
    $this->assertDatabaseCount('booking_events', 0);
    $this->assertDatabaseHas('finance_quotations', ['id' => $quote, 'status' => 'accepted', 'issued_version' => 1, 'total_minor' => 12345]);
});

it('revalidates existing assignments when rescheduling and preserves the original times after a conflict', function () {
    bookingRole($this, 'crew_roles', 'Photographer');
    $client = bookingClient($this);
    $projects = [];
    foreach ([bookingShoot(), bookingShoot(['starts_at' => '2026-12-11T03:00:00Z', 'ends_at' => '2026-12-11T05:00:00Z'])] as $shoot) {
        $id = bookingCreate($this, ['client_id' => $client, 'shoots' => [$shoot + ['requirements' => [['role' => 'Photographer', 'quantity' => 1]]]]]);
        $this->postJson('/api/v1/projects/'.$id.'/lifecycle', ['status' => 'confirmed', 'expected_revision' => 1])->assertOk();
        $row = $this->getJson('/api/v1/projects/'.$id.'/shoots')->json('data.data.0');
        $this->postJson('/api/v1/projects/'.$id.'/shoots/'.$row['id'].'/assign', ['membership_id' => $this->eventMember, 'role' => 'Photographer', 'expected_revision' => $row['revision']])->assertOk();
        $projects[] = [$id, $row];
    }
    [$id,$shoot] = $projects[0];
    $this->patchJson('/api/v1/projects/'.$id.'/shoots/'.$shoot['id'], bookingShoot(['starts_at' => '2026-12-11T03:00:00Z', 'ends_at' => '2026-12-11T04:00:00Z', 'confirm_reschedule' => true, 'expected_revision' => $shoot['revision'] + 1]))->assertConflict();
    $this->assertDatabaseHas('booking_events', ['id' => $shoot['id'], 'starts_at' => '2026-12-10T22:00:00+00:00', 'revision' => $shoot['revision'] + 1]);
});

it('keeps cross-agency clients projects and documents inaccessible', function () {
    $foreign = Agency::create(['name' => 'Synthetic foreign studio', 'status' => 'active', 'timezone' => 'UTC', 'currency' => 'INR']);
    $client = (string) Str::uuid();
    DB::table('crm_clients')->insert(['id' => $client, 'agency_id' => $foreign->id, 'name' => 'Foreign synthetic client', 'request_key' => (string) Str::uuid(), 'request_hash' => str_repeat('b', 64), 'created_by' => $this->eventUser->id, 'updated_by' => $this->eventUser->id]);
    $this->postJson('/api/v1/projects', ['title' => 'Denied relationship', 'client_id' => $client, 'request_key' => (string) Str::uuid()])->assertNotFound();
    $this->assertDatabaseCount('booking_projects', 0);
    $id = bookingCreate($this);
    $this->getJson('/api/v1/projects/'.$id.'/documents/'.Str::uuid().'/download')->assertNotFound();
});

it('keeps listing query work bounded as the Event directory grows', function () {
    $id = bookingCreate($this);
    DB::enableQueryLog();
    DB::flushQueryLog();
    $this->getJson('/api/v1/projects')->assertOk();
    $small = count(DB::getQueryLog());
    DB::disableQueryLog();
    for ($i = 0; $i < 23; $i++) {
        bookingCreate($this, ['title' => 'Synthetic directory Event '.$i]);
    }
    DB::enableQueryLog();
    DB::flushQueryLog();
    $this->getJson('/api/v1/projects')->assertOk()->assertJsonCount(20, 'data.data')->assertJsonPath('data.total', 24);
    $large = count(DB::getQueryLog());
    DB::disableQueryLog();
    expect($large)->toBeLessThanOrEqual($small + 2);
    file_put_contents(sys_get_temp_dir().'/pixera-events-query-budget.json', json_encode(['single_event' => $small, 'twenty_four_events' => $large]));
});

it('filters Event types while summarizing actual agency-wide operational shoots', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-01T12:00:00Z'));
    $client = bookingClient($this);
    $id = bookingCreate($this, ['client_id' => $client, 'event_type' => 'Wedding', 'shoots' => [bookingShoot()]]);
    bookingCreate($this, ['event_type' => 'Portrait', 'shoots' => [bookingShoot()]]);
    $this->postJson('/api/v1/projects/'.$id.'/lifecycle', ['status' => 'confirmed', 'expected_revision' => 1])->assertOk();

    $this->getJson('/api/v1/projects?event_type=Wedding')->assertOk()
        ->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.id', $id)
        ->assertJsonPath('data.summary.total', 2)->assertJsonPath('data.summary.upcoming_shoots', 1)
        ->assertJsonPath('data.summary.in_progress', 0)->assertJsonPath('data.summary.completed', 0);
    $this->getJson('/api/v1/projects?event_type=Unknown')->assertOk()->assertJsonCount(0, 'data.data');
    $this->travelBack();
});

it('mounts the Events sidebar destination and every direct detail section through the protected browser shell', function () {
    $id = bookingCreate($this);
    foreach (['/events', '/events/calendar', '/events/'.$id, ...array_map(fn ($section) => '/events/'.$id.'/'.$section, ['overview', 'shoots', 'crew', 'deliverables', 'payments', 'documents', 'notes', 'activity'])] as $url) {
        $this->get($url)->assertOk()->assertSee('id="app"', false);
        $this->get($url)->assertOk();
    }
    DB::table('agency_role_permissions')->where('agency_id', $this->eventAgency)->where('permission_key', 'projects.view')->delete();
    $this->getJson('/projects')->assertForbidden();
});

it('rejects leave approval after an active shoot commitment without changing leave or assignment records', function () {
    bookingRole($this, 'crew_roles', 'Photographer');
    $type = bookingRole($this, 'leave_types', 'Synthetic leave');
    $other = User::factory()->create(['identity_status' => 'active']);
    $member = AgencyMembership::create(['agency_id' => $this->eventAgency, 'user_id' => $other->id, 'status' => 'active', 'onboarding_status' => 'ready']);
    $id = bookingCreate($this, ['client_id' => bookingClient($this), 'shoots' => [bookingShoot(['requirements' => [['role' => 'Photographer', 'quantity' => 1]]])]]);
    $this->postJson('/api/v1/projects/'.$id.'/lifecycle', ['status' => 'confirmed', 'expected_revision' => 1])->assertOk();
    $shoot = $this->getJson('/api/v1/projects/'.$id.'/shoots')->json('data.data.0');
    $this->postJson('/api/v1/projects/'.$id.'/shoots/'.$shoot['id'].'/assign', ['membership_id' => $member->id, 'role' => 'Photographer', 'expected_revision' => $shoot['revision']])->assertOk();
    $leave = (string) Str::uuid();
    DB::table('workforce_leave')->insert(['id' => $leave, 'agency_id' => $this->eventAgency, 'membership_id' => $member->id, 'from_date' => '2026-12-10', 'to_date' => '2026-12-11', 'leave_type_id' => $type, 'leave_type' => 'Synthetic leave', 'reason' => 'Synthetic leave request', 'status' => 'pending']);
    $actor = new MemberContext($this->eventUser->id, $this->eventAgency, $this->eventMember);
    expect(fn () => app(Leave::class)->decide($actor, $leave, 'approved', 1))->toThrow(HttpException::class);
    $this->assertDatabaseHas('workforce_leave', ['id' => $leave, 'status' => 'pending', 'revision' => 1]);
    $this->assertDatabaseCount('booking_assignments', 1);
});

it('redirects legacy Event links without changing the existing API contract', function () {
    $id = bookingCreate($this);
    foreach (['/projects', '/projects/calendar', '/projects/'.$id.'/notes'] as $path) {
        $this->get($path.'?search=Synthetic&view=list')->assertRedirect(str_replace('/projects', '/events', $path).'?search=Synthetic&view=list');
    }
    $this->getJson('/api/v1/projects/'.$id.'/overview')->assertOk();
});

it('mounts the unavailable Events page while disabled without exposing its business API', function () {
    config(['bookings.enabled' => false]);
    $this->get('/events')->assertOk();
    $this->get('/events/calendar')->assertOk();
    $this->getJson('/api/v1/projects')->assertNotFound();
});

it('enforces fresh Event view permission on canonical pages and legacy redirects', function () {
    DB::table('agency_role_permissions')->where('agency_id', $this->eventAgency)->where('permission_key', 'projects.view')->delete();
    $this->get('/events')->assertForbidden();
    $this->get('/events/calendar')->assertForbidden();
    $this->get('/projects')->assertForbidden();
    $this->getJson('/api/v1/projects')->assertForbidden();
});
