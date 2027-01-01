<?php

use App\Models\User;
use App\Modules\Bookings\Services\ProjectCreation;
use App\Modules\Bookings\Services\ProjectDocuments;
use App\Modules\Bookings\Services\ProjectLifecycle;
use App\Modules\Bookings\Services\QuotationConversion;
use App\Modules\CRM\Services\ClientWrites;
use App\Modules\CRM\Services\LeadWrites;
use App\Modules\Finance\Services\QuotationDocuments;
use App\Modules\Finance\Services\QuotationWrites;
use App\Modules\IdentityAndOrganizations\Actions\RegisterAgency;
use App\Modules\IdentityAndOrganizations\Actions\SaveBrandPreferences;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Models\AgencyMembership;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantBackupRecovery;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantContext;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantJobScope;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantLegacyImport;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantProvisioning;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantResourceRoutes;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantSecrets;
use App\Modules\MediaAndGalleries\Jobs\GenerateAssetThumbnailsJob;
use App\Modules\MediaAndGalleries\Jobs\Middleware\UseMediaTenant;
use App\Modules\MediaAndGalleries\Models\Gallery;
use App\Modules\MediaAndGalleries\Services\LocalGalleryUploads;
use App\Modules\MediaAndGalleries\Services\MediaLegacyImport;
use App\Modules\MediaAndGalleries\Services\ThumbnailCacheManager;
use App\Modules\Workforce\Services\Attendance;
use App\Modules\Workforce\Services\Holidays;
use App\Modules\Workforce\Services\Leave;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Process\Process;
use Tests\Support\TenancyPostgresEnvironment;

beforeEach(function (): void {
    if (! defined('PIXERA_TENANCY_PG_TESTING') || app()->environment() !== 'testing') {
        throw new RuntimeException('Dedicated disposable PostgreSQL architecture runner required.');
    }
});

afterEach(function (): void {
    app(TenantContext::class)->clear();
});

function tenantTestAgency(bool $provision = true): array
{
    $key = str_replace('-', '', (string) Str::uuid());
    (new RegisterAgency)->execute(['full_name' => 'Synthetic tenant administrator', 'agency_name' => 'Synthetic tenant '.$key,
        'email' => $key.'@example.test', 'password' => 'synthetic-test-only-password']);
    $user = User::where('email', $key.'@example.test')->firstOrFail();
    $user->forceFill(['email_verified_at' => now()])->save();
    $membership = AgencyMembership::where('user_id', $user->id)->firstOrFail();
    $registry = DB::table('tenant_databases')->where('agency_id', $membership->agency_id)->firstOrFail();
    if ($provision) {
        app(TenantProvisioning::class)->provision($registry->id);
    }
    $registry = DB::table('tenant_databases')->where('id', $registry->id)->firstOrFail();

    return [new MemberContext($user->id, $membership->agency_id, $membership->id), $registry];
}

function tenantTestConnect(#[SensitiveParameter] array $secret, string $database): PDO
{
    $placement = config('tenancy.placement.local');

    return new PDO('pgsql:host=127.0.0.1;port='.$placement['port'].';dbname='.$database.';sslmode=disable', $secret['username'], $secret['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
}

it('automatically reserves and provisions independent databases with restricted real credentials', function () {
    [$a, $one] = tenantTestAgency();
    [$b, $two] = tenantTestAgency();
    expect($one->database_name)->not->toBe($two->database_name);
    expect($one->status)->toBe('ready');
    expect($two->status)->toBe('ready');
    expect(DB::table('jobs')->where('queue', 'tenant-provisioning')->count())->toBeGreaterThanOrEqual(2);
    $secretA = app(TenantSecrets::class)->read($one->secret_reference);
    $secretB = app(TenantSecrets::class)->read($two->secret_reference);
    $first = tenantTestConnect($secretA, $one->database_name);
    $second = tenantTestConnect($secretB, $two->database_name);
    $wrongPassword = $secretA;
    $wrongPassword['password'] = 'synthetic-incorrect-password';
    expect(fn () => tenantTestConnect($wrongPassword, $one->database_name))->toThrow(PDOException::class);

    expect($first->query('SELECT current_database()')->fetchColumn())->toBe($one->database_name);
    expect($second->query('SELECT agency_id FROM tenant_identity WHERE id=1')->fetchColumn())->toBe($b->agencyReference);
    expect($first->query('SELECT count(*) FROM tenant_migrations')->fetchColumn())->toBe(config('tenancy.schema_version'));
    expect(fn () => tenantTestConnect($secretA, $two->database_name))->toThrow(PDOException::class);
    expect(fn () => tenantTestConnect($secretB, $one->database_name))->toThrow(PDOException::class);
    $manifest = TenancyPostgresEnvironment::load();
    $bootstrap = new PDO('pgsql:host=127.0.0.1;port='.$manifest['port'].';dbname=postgres', 'pixera_test_bootstrap', file_get_contents($manifest['root'].'/bootstrap-password'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $bootstrap->exec('GRANT CONNECT ON DATABASE postgres TO "'.$secretA['username'].'",pixera_central_runtime');
    expect(fn () => tenantTestConnect($secretA, 'postgres'))->toThrow(PDOException::class);
    expect(fn () => tenantTestConnect(['username' => $manifest['username'], 'password' => $manifest['password']], 'postgres'))->toThrow(PDOException::class);

    foreach (['CREATE DATABASE pixera_forbidden_test', 'CREATE ROLE pixera_forbidden_test', 'CREATE TABLE public.forbidden_test (id integer)', 'CREATE TEMP TABLE forbidden_test (id integer)'] as $sql) {
        expect(fn () => $first->exec($sql))->toThrow(PDOException::class);
    }
    expect(fn () => DB::statement('CREATE DATABASE pixera_forbidden_central'))->toThrow(QueryException::class);
    expect(fn () => DB::table('crm_clients')->count())->toThrow(QueryException::class);
    app(TenantProvisioning::class)->provision($one->id);
    expect(DB::table('tenant_databases')->where('agency_id', $a->agencyReference)->count())->toBe(1);
});

it('switches one global identity between agencies without sharing clients or audit facts', function () {
    [$a, $one] = tenantTestAgency();
    [$b, $two] = tenantTestAgency();
    $membership = AgencyMembership::create(['agency_id' => $b->agencyReference, 'user_id' => $a->principalReference, 'status' => 'active', 'onboarding_status' => 'ready']);
    $role = DB::table('agency_roles')->where('agency_id', $b->agencyReference)->where('is_initial_admin', true)->value('id');
    $membership->roles()->attach($role, ['agency_id' => $b->agencyReference]);
    $both = new MemberContext($a->principalReference, $b->agencyReference, $membership->id);
    $context = app(TenantContext::class);
    $context->select($a);
    $idA = app(ClientWrites::class)->create($a, ['name' => 'Same synthetic client label', 'request_key' => (string) Str::uuid()]);
    expect(TenantDatabase::table('crm_clients')->count())->toBe(1);
    expect(TenantDatabase::table('tenant_business_audit_events')->where('event', 'client.created')->count())->toBe(1);
    $keyA = $context->namespace('summary');
    $context->select($both);
    expect(TenantDatabase::table('crm_clients')->count())->toBe(0);
    expect(TenantDatabase::table('crm_clients')->where('id', $idA)->exists())->toBeFalse();
    $idB = app(ClientWrites::class)->create($both, ['name' => 'Same synthetic client label', 'request_key' => (string) Str::uuid()]);
    expect($context->namespace('summary'))->not->toBe($keyA);
    $context->clear();
    $context->select($a);
    expect(TenantDatabase::table('crm_clients')->where('id', $idA)->exists())->toBeTrue();
    expect(TenantDatabase::table('crm_clients')->where('id', $idB)->exists())->toBeFalse();
    expect(DB::table('identity_audit_events')->where('agency_id', $a->agencyReference)->where('event', 'client.created')->count())->toBe(1);
    $context->clear();
    expect(fn () => TenantDatabase::table('crm_clients')->count())->toThrow(HttpException::class);
});

it('fails closed for provisioning status schema mismatch and suspended membership', function () {
    [$actor, $tenant] = tenantTestAgency();
    $context = app(TenantContext::class);
    foreach (['pending', 'failed', 'maintenance', 'suspended'] as $status) {
        DB::table('tenant_databases')->where('id', $tenant->id)->update(['status' => $status]);
        $context->clear();
        $context->select($actor);
        expect(fn () => $context->connection())->toThrow(HttpException::class);
    }
    DB::table('tenant_databases')->where('id', $tenant->id)->update(['status' => 'ready', 'schema_version' => 999]);
    $context->clear();
    $context->select($actor);
    expect(fn () => $context->connection())->toThrow(HttpException::class);
    DB::table('tenant_databases')->where('id', $tenant->id)->update(['schema_version' => config('tenancy.schema_version')]);
    DB::table('agency_memberships')->where('id', $actor->membershipReference)->update(['status' => 'suspended']);
    $context->clear();
    expect(fn () => $context->select($actor))->toThrow(HttpException::class);
});

it('restores one agency into a new verified database without changing another agency', function () {
    [$a, $one] = tenantTestAgency();
    [$b, $two] = tenantTestAgency();
    $context = app(TenantContext::class);
    $context->select($a);
    $idA = app(ClientWrites::class)->create($a, ['name' => 'Synthetic recovery client', 'request_key' => (string) Str::uuid()]);
    $context->clear();
    $context->select($b);
    $idB = app(ClientWrites::class)->create($b, ['name' => 'Synthetic independent client', 'request_key' => (string) Str::uuid()]);
    $context->clear();
    $backup = app(TenantBackupRecovery::class)->backup($a->agencyReference);
    $result = app(TenantBackupRecovery::class)->restore($a->agencyReference, $backup, true, 1);
    expect($result['activated'])->toBeTrue();
    expect($result['generation'])->toBe(2);
    expect($result['database'])->not->toBe($one->database_name);
    $context->select($a);
    expect(TenantDatabase::table('crm_clients')->where('id', $idA)->exists())->toBeTrue();
    $context->clear();
    $context->select($b);
    expect(TenantDatabase::table('crm_clients')->where('id', $idB)->exists())->toBeTrue();
    expect(DB::table('tenant_databases')->where('id', $two->id)->value('database_name'))->toBe($two->database_name);
    $context->clear();
    $scope = new TenantJobScope($a, 1);
    expect(fn () => $scope->handle(new stdClass, fn () => null))->toThrow(HttpException::class);
    expect(fn () => $context->agency())->toThrow(HttpException::class);
});

it('cleans worker context after exceptions and rejects restored identity mismatches', function () {
    [$actor, $tenant] = tenantTestAgency();
    $scope = new TenantJobScope($actor, 1);
    expect(fn () => $scope->handle(new stdClass, fn () => throw new RuntimeException('Synthetic job failure')))->toThrow(RuntimeException::class);
    expect(fn () => app(TenantContext::class)->agency())->toThrow(HttpException::class);
    $owner = app(TenantProvisioning::class)->operationalConnection(config('tenancy.provisioning.migrator_reference'), $tenant->database_name);
    $owner->exec('UPDATE public.tenant_identity SET agency_id=\''.(string) Str::uuid().'\' WHERE id=1');
    app(TenantContext::class)->select($actor);
    expect(fn () => app(TenantContext::class)->connection())->toThrow(HttpException::class);
});

function tenantTestConcurrent(array $operations): array
{
    $manifest = TenancyPostgresEnvironment::load();
    $processes = [];
    foreach ($operations as $operation) {
        $file = $manifest['root'].'/worker-'.Str::uuid().'.json';
        file_put_contents($file, json_encode($operation));
        chmod($file, 0600);
        $process = new Process([PHP_BINARY, 'tests/Support/tenancy-concurrent-worker.php', $file], base_path(), [
            'PIXERA_TENANT_SCHEMA_VERSION' => (string) config('tenancy.schema_version'),
            'PIXERA_PAYMENTS_ENABLED' => config('payments.enabled') ? 'true' : 'false',
            'PIXERA_CASHBOOK_ENABLED' => config('cashbook.enabled') ? 'true' : 'false',
            'PIXERA_TASKS_ENABLED' => config('tasks.enabled') ? 'true' : 'false',
        ]);
        $process->setTimeout(30);
        $process->start();
        $processes[] = $process;
    }
    $results = [];
    foreach ($processes as $process) {
        $process->wait();
        if (! $process->isSuccessful()) {
            throw new RuntimeException('Isolated worker failed to execute.');
        }
        $results[] = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
    }

    return $results;
}

it('serializes duplicate provisioning and concurrent business numbering in real PostgreSQL workers', function () {
    [$actor, $tenant] = tenantTestAgency(false);
    $results = tenantTestConcurrent([['operation' => 'provision', 'tenant' => $tenant->id], ['operation' => 'provision', 'tenant' => $tenant->id]]);
    expect(array_column($results, 'status'))->each->toBeIn([200, 409]);
    app(TenantProvisioning::class)->provision($tenant->id);
    expect(DB::table('tenant_databases')->where('id', $tenant->id)->value('status'))->toBe('ready');
    $base = ['operation' => 'create', 'principal' => $actor->principalReference, 'agency' => $actor->agencyReference, 'membership' => $actor->membershipReference];
    $results = tenantTestConcurrent([
        $base + ['payload' => ['title' => 'Synthetic concurrent Event', 'request_key' => (string) Str::uuid()]],
        $base + ['payload' => ['title' => 'Synthetic concurrent Event', 'request_key' => (string) Str::uuid()]],
    ]);
    expect(array_column($results, 'status'))->toBe([200, 200]);
    app(TenantContext::class)->select($actor);
    expect(TenantDatabase::table('booking_projects')->distinct()->count('number'))->toBe(2);
    expect(TenantDatabase::table('booking_sequences')->value('last_number'))->toBe(2);
});

it('rejects automatic rollback when newer agency business writes exist', function () {
    [$actor, $tenant] = tenantTestAgency();
    $context = app(TenantContext::class);
    $context->select($actor);
    app(ClientWrites::class)->create($actor, ['name' => 'Synthetic original record', 'request_key' => (string) Str::uuid()]);
    $context->clear();
    $backups = app(TenantBackupRecovery::class);
    $backup = $backups->backup($actor->agencyReference);
    $context->select($actor);
    $new = app(ClientWrites::class)->create($actor, ['name' => 'Synthetic newer record', 'request_key' => (string) Str::uuid()]);
    $context->clear();
    expect(fn () => $backups->restore($actor->agencyReference, $backup, true, 1))->toThrow(RuntimeException::class);
    expect(DB::table('tenant_databases')->where('id', $tenant->id)->value('database_name'))->toBe($tenant->database_name);
    $context->select($actor);
    expect(TenantDatabase::table('crm_clients')->where('id', $new)->exists())->toBeTrue();
});

it('imports legacy rows with unchanged identifiers relationships and source records', function () {
    [$actor, $tenant] = tenantTestAgency();
    $owner = app(TenantProvisioning::class)->operationalConnection(config('tenancy.provisioning.migrator_reference'), 'storix_testing');
    $id = (string) Str::uuid();
    $activity = (string) Str::uuid();
    $insert = $owner->prepare('INSERT INTO public.crm_clients(id,agency_id,name,request_key,request_hash,created_by,updated_by,created_at,updated_at) VALUES (?,?,?,?,?,?,?,now(),now())');
    $insert->execute([$id, $actor->agencyReference, 'Synthetic legacy client', (string) Str::uuid(), str_repeat('a', 64), $actor->principalReference, $actor->principalReference]);
    $insert = $owner->prepare("INSERT INTO public.crm_client_activities(id,agency_id,client_id,actor_id,event,created_at) VALUES (?,?,?,?,'created',now())");
    $insert->execute([$activity, $actor->agencyReference, $id, $actor->principalReference]);
    $proof = app(TenantLegacyImport::class)->import($actor->agencyReference);
    expect($proof['crm_clients']['rows'])->toBe(1);
    app(TenantContext::class)->select($actor);
    expect(TenantDatabase::table('crm_clients')->where('id', $id)->value('name'))->toBe('Synthetic legacy client');
    expect(TenantDatabase::table('crm_client_activities')->where('id', $activity)->value('client_id'))->toBe($id);
    $check = $owner->prepare('SELECT count(*) FROM public.crm_clients WHERE id=?');
    $check->execute([$id]);
    expect($check->fetchColumn())->toBe(1);
    expect(DB::table('tenant_databases')->where('id', $tenant->id)->value('legacy_imported_at'))->not->toBeNull();
});

it('serves tenant API data without leaking registry secrets and denies stale-generation writes', function () {
    config(['tenancy.schema_version' => 4]);
    [$actor] = tenantTestAgency();
    [$other] = tenantTestAgency();
    $context = app(TenantContext::class);
    $context->select($other);
    $foreign = app(LeadWrites::class)->create($other, ['name' => 'Other studio lead', 'phone' => '+15551234568', 'request_key' => (string) Str::uuid()]);
    $context->clear();
    $this->withoutVite();
    $this->actingAs(User::findOrFail($actor->principalReference), 'web');
    $this->putJson('/api/v1/auth/agency-context', ['agency_id' => $actor->agencyReference])->assertOk();
    $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.workspace.tenant.status', 'ready')
        ->assertJsonMissingPath('data.workspace.tenant.database_name')->assertJsonMissingPath('data.workspace.tenant.secret_reference');
    $this->withHeaders(['X-Pixera-Agency' => $actor->agencyReference, 'X-Pixera-Tenant-Generation' => '0']);
    $this->postJson('/api/v1/clients', ['lead_id' => (string) Str::uuid(), 'expected_revision' => 1, 'name' => 'Synthetic stale request', 'request_key' => (string) Str::uuid()])->assertConflict();
    $this->withHeader('X-Pixera-Tenant-Generation', '1');
    $this->getJson('/api/v1/clients/lead-options')->assertOk()->assertJsonCount(0, 'data.data');
    $this->postJson('/api/v1/clients', ['lead_id' => $foreign, 'expected_revision' => 1, 'name' => 'Foreign lead', 'request_key' => (string) Str::uuid()])->assertNotFound();
    $input = ['name' => 'Synthetic API lead', 'phone' => '+15551234567', 'request_key' => (string) Str::uuid()];
    $lead = $this->postJson('/api/v1/leads', $input)->assertCreated()->assertJsonPath('data.lead.follow_date', null)->json('data.lead');
    $schedule = '/api/v1/leads/'.$lead['id'].'/follow-ups';
    $date = ['due_date' => '2030-01-01', 'expected_revision' => $lead['revision']];
    $this->postJson($schedule, $date + ['due_time' => '09:30'])->assertUnprocessable()->assertJsonValidationErrors('due_time');
    $lead = $this->postJson($schedule, $date)->assertOk()->assertJsonPath('data.lead.follow_date', '2030-01-01')->json('data.lead');
    $this->getJson('/api/v1/leads/board')->assertOk();
    $this->getJson('/api/v1/clients/lead-options')->assertOk()->assertJsonPath('data.data.0.id', $lead['id']);
    $id = $this->postJson('/api/v1/clients', ['lead_id' => $lead['id'], 'expected_revision' => $lead['revision'], 'name' => 'Synthetic API client', 'request_key' => (string) Str::uuid()])->assertCreated()->json('data.id');
    $this->getJson('/api/v1/clients/'.$id)->assertOk()->assertJsonPath('data.name', 'Synthetic API client');
    $this->getJson('/api/v1/clients/lead-options')->assertOk()->assertJsonCount(0, 'data.data');
    $this->postJson('/api/v1/clients', ['lead_id' => $lead['id'], 'expected_revision' => $lead['revision'], 'name' => 'Synthetic forged connection', 'request_key' => (string) Str::uuid(), 'database_name' => 'pixera'])->assertUnprocessable();
});

it('prevents simultaneous confirmed crew assignments from bypassing overlap checks', function () {
    [$actor,$tenant] = tenantTestAgency();
    $context = app(TenantContext::class);
    $context->select($actor);
    $client = app(ClientWrites::class)->create($actor, ['name' => 'Synthetic scheduling client', 'request_key' => (string) Str::uuid()]);
    TenantDatabase::table('agency_master_items')->insert(['id' => (string) Str::uuid(), 'agency_id' => $actor->agencyReference, 'category' => 'crew_roles', 'name' => 'Synthetic photographer', 'normalized_name' => 'synthetic photographer', 'created_at' => now(), 'updated_at' => now()]);
    $events = [];
    foreach ([1, 2] as $index) {
        $project = app(ProjectCreation::class)->create($actor, ['title' => 'Synthetic concurrent shoot '.$index, 'client_id' => $client, 'request_key' => (string) Str::uuid(), 'shoots' => [['title' => 'Synthetic shoot', 'starts_at' => '2030-01-10T09:00:00Z', 'ends_at' => '2030-01-10T12:00:00Z', 'timezone' => 'UTC', 'requirements' => [['role' => 'Synthetic photographer', 'quantity' => 1]]]]]);
        app(ProjectLifecycle::class)->transition($actor, $project, ['status' => 'confirmed', 'expected_revision' => 1]);
        $event = TenantDatabase::table('booking_events')->where('project_id', $project)->first();
        $events[] = ['operation' => 'assign', 'principal' => $actor->principalReference, 'agency' => $actor->agencyReference, 'membership' => $actor->membershipReference, 'project' => $project, 'event' => $event->id, 'payload' => ['membership_id' => $actor->membershipReference, 'role' => 'Synthetic photographer', 'expected_revision' => (int) $event->revision]];
    }
    $context->clear();
    $results = tenantTestConcurrent($events);
    $statuses = array_column($results, 'status');
    sort($statuses);
    expect($statuses)->toBe([200, 409]);
    $context->select($actor);
    expect(TenantDatabase::table('booking_assignments')->whereNull('removed_at')->count())->toBe(1);
});

function tenantTestQuotationDefinition(): array
{
    return ['title' => 'Synthetic quotation', 'currency' => 'INR', 'event_name' => 'Synthetic Event', 'event_date' => null, 'issue_date' => '2026-12-08', 'valid_until' => '2199-12-31', 'location' => null, 'pricing_mode' => 'package', 'package_price' => '100', 'discount_mode' => 'fixed', 'discount' => '0', 'tax_mode' => 'exclusive', 'tax_rate' => '0', 'services' => [], 'deliverables' => [], 'payment_mode' => 'percent', 'payments' => [['label' => 'Synthetic instalment', 'value' => '100']], 'terms' => ['Synthetic studio term.'], 'branding' => ['cover_title' => 'Synthetic quotation', 'greeting' => '', 'intro' => '', 'about' => '', 'color' => '#191919', 'font' => 'Arial'], 'pdf_mode' => 'native', 'source_document_id' => null, 'mappings' => [], 'privacy_reviewed' => false, 'financial_reviewed' => false];
}

it('persists each existing business module on the selected tenant and keeps private documents scoped', function () {
    [$actor,$tenant] = tenantTestAgency();
    [$other,$second] = tenantTestAgency();
    $context = app(TenantContext::class);
    $context->select($actor);
    app(SaveBrandPreferences::class)->execute($actor, ['expected_revision' => 1, 'office_location' => 'Synthetic office', 'shift_start' => '09:00', 'shift_end' => '19:00']);
    $client = app(ClientWrites::class)->create($actor, ['name' => 'Synthetic full-stack client', 'request_key' => (string) Str::uuid()]);
    $lead = app(LeadWrites::class)->create($actor, ['name' => 'Synthetic Lead', 'request_key' => (string) Str::uuid()]);
    $quote = app(QuotationWrites::class)->create($actor, ['client_id' => $client, 'definition' => tenantTestQuotationDefinition(), 'request_key' => (string) Str::uuid()]);
    expect(json_decode(TenantDatabase::table('finance_quotations')->where('id', $quote)->value('totals'), true)['total_minor'])->toBe(10000);
    $project = app(ProjectCreation::class)->create($actor, ['client_id' => $client, 'lead_id' => $lead, 'title' => 'Synthetic complete Event', 'request_key' => (string) Str::uuid()]);
    $document = app(ProjectDocuments::class)->upload($actor, $project, UploadedFile::fake()->createWithContent('brief.txt', 'Synthetic private brief'), 'Synthetic brief');
    $attendance = (string) Str::uuid();
    app(Attendance::class)->checkIn($actor, $attendance);
    app(Attendance::class)->checkOut($actor, $attendance);
    expect(app(Attendance::class)->today($actor)['recorded_count'])->toBe(1);
    $type = (string) Str::uuid();
    TenantDatabase::table('agency_master_items')->insert(['id' => $type, 'agency_id' => $actor->agencyReference, 'category' => 'leave_types', 'name' => 'Synthetic leave', 'normalized_name' => 'synthetic leave', 'created_at' => now(), 'updated_at' => now()]);
    app(Leave::class)->request($actor, ['leave_type_id' => $type, 'from_date' => '2030-02-01', 'to_date' => '2030-02-01', 'reason' => 'Synthetic leave reason']);
    app(Holidays::class)->change($actor, null, ['name' => 'Synthetic holiday', 'date' => '2030-03-01']);
    expect(app(Leave::class)->listing($actor)['requests']->total())->toBe(1);
    $context->clear();
    $context->select($other);
    foreach (['crm_clients', 'crm_leads', 'finance_quotations', 'booking_projects', 'workforce_attendance', 'workforce_leave', 'workforce_holidays'] as $table) {
        expect(TenantDatabase::table($table)->count())->toBe(0);
    }
    expect(fn () => app(ProjectDocuments::class)->download($other, $project, $document))->toThrow(RecordNotFoundException::class);
    $context->clear();
    $backup = app(TenantBackupRecovery::class)->backup($actor->agencyReference);
    $restored = app(TenantBackupRecovery::class)->restore($actor->agencyReference, $backup);
    expect($restored['activated'])->toBeFalse();
    expect(DB::table('tenant_databases')->where('id', $tenant->id)->value('database_name'))->toBe($tenant->database_name);
});

it('isolates a real migration failure and permits retry after repairing only disposable test objects', function () {
    [$actor,$tenant] = tenantTestAgency(false);
    [$other,$healthy] = tenantTestAgency();
    app(TenantContext::class)->select($other);
    $client = app(ClientWrites::class)->create($other, ['name' => 'Synthetic unaffected client', 'request_key' => (string) Str::uuid()]);
    app(TenantContext::class)->clear();
    $provisioning = app(TenantProvisioning::class);
    $provisioning->createResources($tenant);
    $owner = $provisioning->operationalConnection(config('tenancy.provisioning.migrator_reference'), $tenant->database_name);
    $owner->exec('CREATE TABLE public.crm_clients (synthetic_collision integer)');
    expect(fn () => $provisioning->provision($tenant->id))->toThrow(RuntimeException::class);
    expect(DB::table('tenant_databases')->where('id', $tenant->id)->value('status'))->toBe('failed');
    expect($owner->query("SELECT to_regclass('public.tenant_identity')")->fetchColumn())->toBeNull();
    $owner->exec('DROP TABLE public.crm_clients');
    $provisioning->provision($tenant->id);
    expect(DB::table('tenant_databases')->where('id', $tenant->id)->value('status'))->toBe('ready');
    app(TenantContext::class)->select($other);
    expect(TenantDatabase::table('crm_clients')->where('id', $client)->exists())->toBeTrue();
    expect(DB::table('tenant_databases')->where('id', $healthy->id)->value('status'))->toBe('ready');
});

it('isolates central database cache keys by agency and recovery generation without flushing other keys', function () {
    [$a,$one] = tenantTestAgency();
    [$b,$two] = tenantTestAgency();
    config(['cache.stores.database.connection' => 'central']);
    $cache = Cache::store('database');
    $context = app(TenantContext::class);
    $cache->put('synthetic-control-plane', 'preserved', 60);
    $context->select($a);
    $keyA = $context->namespace('summary');
    $cache->put($keyA, 'synthetic-a', 60);
    $context->select($b);
    $keyB = $context->namespace('summary');
    expect($cache->get($keyB))->toBeNull();
    $cache->put($keyB, 'synthetic-b', 60);
    $context->select($a);
    expect($cache->get($context->namespace('summary')))->toBe('synthetic-a');
    $context->clear();
    $backups = app(TenantBackupRecovery::class);
    $backup = $backups->backup($a->agencyReference);
    $backups->restore($a->agencyReference, $backup, true, 1);
    $context->select($a);
    expect($cache->get($context->namespace('summary')))->toBeNull();
    $context->select($b);
    expect($cache->get($context->namespace('summary')))->toBe('synthetic-b');
    expect($cache->get('synthetic-control-plane'))->toBe('preserved');
});

it('measures bounded central and tenant work on an actual selected-tenant API request', function () {
    $started = hrtime(true);
    [$actor,$tenant] = tenantTestAgency();
    $provisionMilliseconds = (hrtime(true) - $started) / 1e6;
    $context = app(TenantContext::class);
    $context->select($actor);
    $context->connection();
    $connectMilliseconds = $context->connectionMilliseconds;
    $started = hrtime(true);
    $context->connection();
    $reuseMilliseconds = (hrtime(true) - $started) / 1e6;
    $context->clear();
    $this->actingAs(User::findOrFail($actor->principalReference), 'web')->putJson('/api/v1/auth/agency-context', ['agency_id' => $actor->agencyReference])->assertOk();
    $counts = ['central' => 0, 'tenant' => 0];
    $queryMilliseconds = 0.0;
    DB::listen(function (QueryExecuted $query) use (&$counts, &$queryMilliseconds): void {
        if (isset($counts[$query->connectionName])) {
            $counts[$query->connectionName]++;
        }$queryMilliseconds += $query->time;
    });
    $started = hrtime(true);
    $response = $this->withHeaders(['X-Pixera-Agency' => $actor->agencyReference, 'X-Pixera-Tenant-Generation' => '1'])->getJson('/api/v1/clients')->assertOk();
    $elapsed = (hrtime(true) - $started) / 1e6;
    expect($counts['tenant'])->toBeGreaterThan(0);
    expect($counts['central'])->toBeLessThan(50);
    $manifest = TenancyPostgresEnvironment::load();
    file_put_contents($manifest['root'].'/performance.json', json_encode(['registration_and_provision_ms' => $provisionMilliseconds, 'tenant_connect_ms' => $connectMilliseconds, 'within_scope_reuse_ms' => $reuseMilliseconds, 'client_listing_queries' => $counts, 'query_ms' => $queryMilliseconds, 'api_ms' => $elapsed, 'response_bytes' => strlen($response->getContent()), 'peak_memory_bytes' => memory_get_peak_usage(true)], JSON_PRETTY_PRINT));
});

it('executes automatic provisioning through the durable worker and measures dashboard calendar and queue work', function () {
    [$actor, $tenant] = tenantTestAgency(false);
    $started = hrtime(true);
    $this->artisan('tenants:work', ['--once' => true])->assertExitCode(0);
    $queueMilliseconds = (hrtime(true) - $started) / 1e6;
    expect(DB::table('tenant_databases')->where('id', $tenant->id)->value('status'))->toBe('ready');
    expect(DB::table('jobs')->where('queue', 'tenant-provisioning')->count())->toBe(0);
    $this->actingAs(User::findOrFail($actor->principalReference), 'web')->putJson('/api/v1/auth/agency-context', ['agency_id' => $actor->agencyReference])->assertOk();
    $counts = ['central' => 0, 'tenant' => 0];
    DB::listen(function (QueryExecuted $query) use (&$counts): void {
        if (isset($counts[$query->connectionName])) {
            $counts[$query->connectionName]++;
        }
    });
    $measurements = [];
    foreach (['dashboard' => '/api/v1/dashboard', 'calendar' => '/api/v1/projects/calendar?from=2030-01-01&to=2030-01-14'] as $name => $url) {
        $counts = ['central' => 0, 'tenant' => 0];
        $started = hrtime(true);
        $response = $this->withHeaders(['X-Pixera-Agency' => $actor->agencyReference, 'X-Pixera-Tenant-Generation' => '1'])->getJson($url)->assertOk();
        $measurements[$name] = ['ms' => (hrtime(true) - $started) / 1e6, 'queries' => $counts, 'response_bytes' => strlen($response->getContent())];
    }
    $manifest = TenancyPostgresEnvironment::load();
    file_put_contents($manifest['root'].'/performance-workspaces.json', json_encode(['queue_batch_ms' => $queueMilliseconds, 'requests' => $measurements], JSON_PRETTY_PRINT));
});

it('preserves issued financial snapshots and accepted quotation conversion inside the dedicated database', function () {
    [$actor, $tenant] = tenantTestAgency();
    [$other, $second] = tenantTestAgency();
    $context = app(TenantContext::class);
    $context->select($actor);
    $client = app(ClientWrites::class)->create($actor, ['name' => 'Synthetic quotation client', 'request_key' => (string) Str::uuid()]);
    $quotes = app(QuotationWrites::class);
    $id = $quotes->create($actor, ['client_id' => $client, 'definition' => tenantTestQuotationDefinition(), 'request_key' => (string) Str::uuid()]);
    $quotes->transition($actor, $id, ['action' => 'send', 'expected_revision' => 1]);
    $quotes->transition($actor, $id, ['action' => 'accept', 'expected_revision' => 2, 'issued_version' => 1]);
    $snapshot = TenantDatabase::table('finance_quote_revisions')->where('quotation_id', $id)->value('snapshot');
    $document = $quotes->pdf($actor, $id, 1);
    $path = app(QuotationDocuments::class)->path($document);
    expect(file_get_contents($path, false, null, 0, 5))->toBe('%PDF-');
    $conversion = app(QuotationConversion::class);
    $input = ['title' => 'Synthetic accepted Event', 'request_key' => (string) Str::uuid()];
    $project = $conversion->convert($actor, $id, 1, $input);
    expect($conversion->convert($actor, $id, 1, $input))->toBe($project);
    expect(TenantDatabase::table('finance_quote_revisions')->where('quotation_id', $id)->value('snapshot'))->toBe($snapshot);
    expect(json_decode(TenantDatabase::table('booking_projects')->where('id', $project)->value('commercial_snapshot'), true)['totals']['total_minor'])->toBe(10000);
    $context->clear();
    $this->actingAs(User::findOrFail($other->principalReference), 'web')->putJson('/api/v1/auth/agency-context', ['agency_id' => $other->agencyReference])->assertOk();
    $this->withHeaders(['X-Pixera-Agency' => $other->agencyReference, 'X-Pixera-Tenant-Generation' => '1'])->getJson('/api/v1/quotations/'.$id)->assertNotFound();
});

it('retains a retryable durable provisioning operation when queue publication fails after registration', function () {
    Bus::shouldReceive('dispatch')->once()->andThrow(new RuntimeException('Synthetic unavailable queue'));
    [$actor, $tenant] = tenantTestAgency(false);
    expect($tenant->status)->toBe('pending');
    expect(DB::table('tenant_provisioning_operations')->where('tenant_id', $tenant->id)->value('status'))->toBe('pending');
    $this->artisan('tenants:provision', ['--pending' => true, '--limit' => 50])->assertExitCode(0);
    expect(DB::table('tenant_databases')->where('agency_id', $actor->agencyReference)->value('status'))->toBe('ready');
});

it('mounts canonical Events and serves real tenant Dashboard counts with the compatible API', function () {
    config(['tenancy.schema_version' => 6]);
    [$actor] = tenantTestAgency();
    $this->withoutVite();
    $this->actingAs(User::findOrFail($actor->principalReference), 'web');
    $this->putJson('/api/v1/auth/agency-context', ['agency_id' => $actor->agencyReference])->assertOk();
    $this->withHeaders(['X-Pixera-Agency' => $actor->agencyReference, 'X-Pixera-Tenant-Generation' => '1']);
    $this->getJson('/api/v1/me')->assertOk()
        ->assertJsonPath('data.workspace.bookings_enabled', true)
        ->assertJsonPath('data.workspace.clients_enabled', true);
    $this->get('/events')->assertOk();
    $this->get('/events/calendar')->assertOk();
    $this->get('/projects/calendar?view=calendar')->assertRedirect('/events/calendar?view=calendar');
    $this->getJson('/api/v1/projects/dashboard?period=Monthly')->assertOk()
        ->assertJsonPath('data.shoots', 0)->assertJsonCount(0, 'data.today')
        ->assertJsonPath('data.revenue', null)->assertJsonPath('data.pending', null);
    $this->getJson('/api/v1/clients/summary')->assertOk()->assertJsonPath('data.total', 0);

    $lead = $this->postJson('/api/v1/leads', ['name' => 'Synthetic Dashboard lead', 'phone' => '+15551234567', 'request_key' => (string) Str::uuid()])
        ->assertCreated()->json('data.lead');
    $lead = $this->postJson('/api/v1/leads/'.$lead['id'].'/follow-ups', ['due_date' => '2030-01-01', 'due_time' => '09:30', 'expected_revision' => $lead['revision']])
        ->assertOk()->assertJsonPath('data.lead.follow_time', '09:30:00')->json('data.lead');
    $client = $this->postJson('/api/v1/clients', ['lead_id' => $lead['id'], 'expected_revision' => $lead['revision'], 'name' => 'Synthetic Dashboard client', 'request_key' => (string) Str::uuid()])->assertCreated()->json('data.id');
    $this->travelTo(CarbonImmutable::parse('2030-01-15T12:00:00Z'));
    $event = $this->postJson('/api/v1/projects', ['title' => 'Synthetic Dashboard Event', 'client_id' => $client, 'request_key' => (string) Str::uuid(), 'shoots' => [
        ['title' => 'Synthetic morning shoot', 'starts_at' => '2030-01-15T09:00:00Z', 'ends_at' => '2030-01-15T10:00:00Z', 'timezone' => 'UTC'],
        ['title' => 'Synthetic afternoon shoot', 'starts_at' => '2030-01-15T14:00:00Z', 'ends_at' => '2030-01-15T15:00:00Z', 'timezone' => 'UTC'],
    ]])->assertCreated()->json('data.id');
    $this->postJson('/api/v1/projects/'.$event.'/lifecycle', ['status' => 'confirmed', 'expected_revision' => 1])->assertOk();
    $queries = [];
    DB::listen(function (QueryExecuted $query) use (&$queries): void {
        if ($query->connectionName === 'tenant' && str_contains($query->sql, 'booking_events')) {
            $queries[] = $query->sql;
        }
    });
    $this->getJson('/api/v1/projects/dashboard?period=Monthly')->assertOk()
        ->assertJsonPath('data.shoots', 2)->assertJsonCount(2, 'data.today');
    expect($queries)->toHaveCount(2);
    $this->getJson('/api/v1/clients/summary')->assertOk()->assertJsonPath('data.total', 1);
    $this->getJson('/api/v1/projects/'.$event.'/shoots')->assertOk()->assertJsonPath('data.total', 2);
    $this->get('/events/'.$event.'/shoots')->assertOk();
    DB::table('agency_role_permissions')->where('agency_id', $actor->agencyReference)->where('permission_key', 'projects.view')->delete();
    $this->getJson('/api/v1/projects/dashboard')->assertForbidden();
    $this->get('/events')->assertForbidden();
    $this->travelBack();
});

it('isolates gallery uploads and resource routing on real tenant databases and rejects stale media jobs', function () {
    config(['tenancy.schema_version' => 5, 'media.tenant_runtime_enabled' => true, 'media.local_uploads.enabled' => true]);
    Http::preventStrayRequests();
    [$actor, $tenant] = tenantTestAgency();
    [$other, $second] = tenantTestAgency();
    $context = app(TenantContext::class);
    $context->select($actor);
    $gallery = Gallery::query()->create([
        'agency_id' => $actor->agencyReference, 'title' => 'Synthetic tenant gallery', 'slug' => 'synthetic-'.Str::uuid(), 'status' => 'draft',
    ]);
    $route = app(TenantResourceRoutes::class)->resolve('gallery', $gallery->id);
    expect($route->agency_id)->toBe($actor->agencyReference);
    $file = UploadedFile::fake()->image('synthetic.jpg', 20, 20);
    $uploads = app(LocalGalleryUploads::class);
    $key = (string) Str::uuid();
    $asset = $uploads->upload($actor, $gallery->id, $file, $key);
    expect($uploads->upload($actor, $gallery->id, $file, $key)->id)->toBe($asset->id);
    expect(fn () => DB::table('galleries')->where('id', $gallery->id)->exists())->toThrow(QueryException::class);
    $centralOwner = app(TenantProvisioning::class)->operationalConnection(config('tenancy.provisioning.migrator_reference'), 'storix_testing');
    expect((int) $centralOwner->query('SELECT count(*) FROM galleries')->fetchColumn())->toBe(0);
    $job = new GenerateAssetThumbnailsJob($actor->agencyReference, $gallery->id, $asset->id, 1);
    $context->clear();
    $context->select($other);
    expect(Gallery::query()->count())->toBe(0);
    expect(fn () => $uploads->upload($other, $gallery->id, $file, (string) Str::uuid()))->toThrow(ModelNotFoundException::class);
    $context->clear();
    $scope = $job->middleware()[0];
    expect($scope->handle($job, fn () => $context->agency()))->toBe($actor->agencyReference);
    expect(fn () => $context->agency())->toThrow(HttpException::class);
    $stale = new UseMediaTenant($actor->agencyReference, 0);
    expect(fn () => $stale->handle($job, fn () => throw new RuntimeException('Stale work must not run.')))->toThrow(HttpException::class);
    $backup = app(TenantBackupRecovery::class)->backup($actor->agencyReference);
    $restored = app(TenantBackupRecovery::class)->restore($actor->agencyReference, $backup);
    expect($restored['activated'])->toBeFalse();
});

/** These import fixtures represent legacy installations that already stored gallery locks and themes. */
function tenantTestLegacyGallerySource(): PDO
{
    $owner = app(TenantProvisioning::class)->operationalConnection(config('tenancy.provisioning.migrator_reference'), 'storix_testing');
    $owner->exec('ALTER TABLE public.galleries ADD COLUMN IF NOT EXISTS is_locked boolean NOT NULL DEFAULT false, ADD COLUMN IF NOT EXISTS theme json');

    return $owner;
}

it('copies legacy gallery metadata exactly without changing existing tenant business records and safely resumes routing', function () {
    config(['tenancy.schema_version' => 5, 'media.tenant_runtime_enabled' => false]);
    [$actor, $tenant] = tenantTestAgency();
    [$other] = tenantTestAgency();
    $context = app(TenantContext::class);
    $context->select($actor);
    $client = app(ClientWrites::class)->create($actor, ['name' => 'Synthetic preserved client', 'request_key' => (string) Str::uuid()]);
    $context->clear();
    $owner = tenantTestLegacyGallerySource();
    $ids = [];
    foreach ([$actor, $other] as $member) {
        $id = (string) Str::uuid();
        $insert = $owner->prepare('INSERT INTO galleries(id,agency_id,title,slug,status) VALUES(?,?,?,?,?)');
        $insert->execute([$id, $member->agencyReference, 'Synthetic preserved legacy collection', 'synthetic-'.$id, 'published']);
        $ids[] = $id;
    }
    $importer = app(MediaLegacyImport::class);
    $change = $owner->prepare('UPDATE galleries SET is_locked=?, theme=? WHERE id=?');
    $change->execute(['true', null, $ids[0]]);
    expect(fn () => $importer->import($actor->agencyReference))->toThrow(RuntimeException::class, 'Upgrade the tenant to schema seven');
    $change->execute(['false', '{"font":"georgia"}', $ids[0]]);
    expect(fn () => $importer->import($actor->agencyReference))->toThrow(RuntimeException::class, 'Upgrade the tenant to schema seven');
    $change->execute(['false', null, $ids[0]]);
    $change->execute(['true', null, $ids[1]]);
    $first = $importer->import($actor->agencyReference);
    expect($first['galleries']['rows'])->toBe(1);
    expect($importer->import($actor->agencyReference))->toBe($first);
    config(['media.tenant_runtime_enabled' => true]);
    $context->select($actor);
    expect(Gallery::query()->pluck('id')->all())->toBe([$ids[0]]);
    expect(TenantDatabase::table('crm_clients')->where('id', $client)->exists())->toBeTrue();
    $routes = app(TenantResourceRoutes::class);
    expect($routes->resolve('gallery', $ids[0])->agency_id)->toBe($actor->agencyReference)
        ->and($routes->resolve('gallery', $ids[1]))->toBeNull();
    expect((int) $owner->query('SELECT count(*) FROM galleries')->fetchColumn())->toBeGreaterThanOrEqual(2);
    $context->clear();
});

it('preserves lock, theme and expiry when importing legacy galleries into schema seven', function (): void {
    config(['tenancy.schema_version' => 7, 'media.tenant_runtime_enabled' => false]);
    [$actor] = tenantTestAgency();
    $owner = tenantTestLegacyGallerySource();
    $id = (string) Str::uuid();
    $insert = $owner->prepare('INSERT INTO galleries(id,agency_id,title,slug,status,is_locked,theme,expires_at) VALUES(?,?,?,?,?,true,?,?)');
    $insert->execute([$id, $actor->agencyReference, 'Legacy gallery', 'legacy-'.$id, 'published', '{"font":"georgia","padding":"large"}', '2030-01-01 12:00:00']);
    $importer = app(MediaLegacyImport::class);
    $first = $importer->import($actor->agencyReference);
    expect($importer->import($actor->agencyReference))->toBe($first);
    $owner->prepare('UPDATE galleries SET is_locked=false WHERE id=?')->execute([$id]);
    expect(fn () => $importer->import($actor->agencyReference))->toThrow(RuntimeException::class, 'refuses changed');
    app(TenantContext::class)->select($actor);
    $row = TenantDatabase::table('galleries')->where('id', $id)->firstOrFail();
    expect($row->is_locked)->toBeTrue()
        ->and(json_decode($row->theme, true))->toMatchArray(['font' => 'georgia', 'padding' => 'large'])
        ->and($row->expires_at)->toBe('2030-01-01 12:00:00');
});

it('keeps tenant cache cleanup inside the selected agency directory', function () {
    config(['tenancy.schema_version' => 5, 'media.tenant_runtime_enabled' => true]);
    [$actor] = tenantTestAgency();
    [$other] = tenantTestAgency();
    $root = trim(config('media.storage.thumbnail_directory', 'media-cache'), '/');
    $first = $root.'/'.$actor->agencyReference.'/synthetic-orphan.jpg';
    $second = $root.'/'.$other->agencyReference.'/synthetic-orphan.jpg';
    Storage::disk('local')->put($first, 'synthetic first');
    Storage::disk('local')->put($second, 'synthetic second');
    app(TenantContext::class)->select($actor);
    $cache = app(ThumbnailCacheManager::class);
    $cache->recordCacheMiss();
    expect($cache->cacheMetrics()['misses'])->toBe(1);
    $cache->reconcileOrphanCacheFiles(0);
    app(TenantContext::class)->select($other);
    expect($cache->cacheMetrics()['misses'])->toBe(0);
    Storage::disk('local')->assertMissing($first);
    Storage::disk('local')->assertExists($second);
});

it('routes authenticated gallery writes and public capabilities to the same tenant without exposing another studio', function () {
    config(['tenancy.schema_version' => 5, 'media.tenant_runtime_enabled' => true, 'media.local_uploads.enabled' => true]);
    Http::preventStrayRequests();
    Route::middleware(['api', 'web'])->prefix('api/v1')->group(app_path('Modules/MediaAndGalleries/Routes/api.php'));
    [$actor] = tenantTestAgency();
    [$other] = tenantTestAgency();
    $this->actingAs(User::findOrFail($actor->principalReference), 'web');
    $this->putJson('/api/v1/auth/agency-context', ['agency_id' => $actor->agencyReference])->assertOk();
    $this->withHeaders(['X-Pixera-Agency' => $actor->agencyReference, 'X-Pixera-Tenant-Generation' => '0']);
    $this->postJson('/api/v1/galleries', ['title' => 'Synthetic stale gallery'])->assertConflict();
    $this->withHeader('X-Pixera-Tenant-Generation', '1');
    $id = $this->postJson('/api/v1/galleries', ['title' => 'Synthetic mounted gallery'])->assertCreated()->json('data.id');
    $this->postJson('/api/v1/galleries/'.$id.'/local-uploads', ['request_key' => (string) Str::uuid(), 'file' => UploadedFile::fake()->image('synthetic.jpg', 20, 20)])->assertCreated();
    $this->postJson('/api/v1/galleries/'.$id.'/publish')->assertOk();
    $url = $this->postJson('/api/v1/galleries/'.$id.'/grants', ['allowed_mode' => 'full', 'download_allowed' => false])->assertCreated()->json('data.share_url');
    $reference = basename(parse_url($url, PHP_URL_PATH));
    parse_str(parse_url($url, PHP_URL_FRAGMENT), $credential);
    $this->flushSession();
    $this->app['auth']->forgetGuards();
    $this->actingAs(User::findOrFail($other->principalReference), 'web');
    $this->withHeader('X-Pixera-Agency', $other->agencyReference);
    $this->putJson('/api/v1/auth/agency-context', ['agency_id' => $other->agencyReference])->assertOk();
    $this->withHeader('X-Pixera-Agency', $other->agencyReference)->getJson('/api/v1/galleries/'.$id)->assertNotFound();
    $this->flushSession();
    $this->app['auth']->forgetGuards();
    $this->withHeader('X-Pixera-Gallery-Token', 'synthetic-wrong')->postJson('/api/v1/guest-shares/'.$reference.'/session')->assertForbidden();
    $this->withHeader('X-Pixera-Gallery-Token', $credential['c'])->postJson('/api/v1/guest-shares/'.$reference.'/session')->assertOk()->assertJsonPath('data.gallery_title', 'Synthetic mounted gallery')->assertJsonPath('data.download_allowed', false);
    $this->getJson('/api/v1/guest-shares/'.$reference.'/full')->assertOk();
    $this->postJson('/api/v1/guest-shares/'.$reference.'/consent')->assertStatus(503);
});
