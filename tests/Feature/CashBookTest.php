<?php

use App\Models\User;
use App\Modules\Bookings\Services\ProjectCreation;
use App\Modules\Bookings\Services\ProjectLifecycle;
use App\Modules\CRM\Services\ClientWrites;
use App\Modules\IdentityAndOrganizations\Actions\RegisterAgency;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Models\AgencyMembership;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\UsesIsolatedIdentityDatabase;

uses(UsesIsolatedIdentityDatabase::class);
beforeEach(function (): void {
    config(['identity.runtime_enabled' => true, 'identity.administration_enabled' => true, 'payments.enabled' => true, 'cashbook.enabled' => true, 'bookings.enabled' => true, 'clients.enabled' => true, 'quotations.enabled' => true, 'identity.settings_configuration_enabled' => true]);
    Route::middleware('web')->group(app_path('Modules/Finance/Routes/cashbook-web.php'));
    Route::middleware(['api', 'web'])->prefix('api/v1/cashbook')->group(app_path('Modules/Finance/Routes/cashbook-api.php'));
    Route::middleware(['api', 'web'])->prefix('api/v1/payments')->group(app_path('Modules/Finance/Routes/payments-api.php'));
    Route::middleware(['api', 'web'])->prefix('api/v1')->group(app_path('Modules/IdentityAndOrganizations/Routes/api.php'));
    Route::middleware('web')->group(app_path('Modules/Finance/Routes/payments-web.php'));
    (new RegisterAgency)->execute(['full_name' => 'Synthetic payment administrator', 'agency_name' => 'Synthetic finance studio', 'email' => 'payments@example.test', 'password' => 'synthetic-only-password']);
    $user = User::where('email', 'payments@example.test')->firstOrFail();
    $user->forceFill(['email_verified_at' => now()])->save();
    $member = AgencyMembership::where('user_id', $user->id)->firstOrFail();
    $this->actor = new MemberContext($user->id, $member->agency_id, $member->id);
    $this->withoutVite();
    $this->actingAs($user, 'web')->putJson('/api/v1/auth/agency-context', ['agency_id' => $member->agency_id])->assertOk();
    $this->withHeader('X-Pixera-Agency', $member->agency_id);
    $this->client = app(ClientWrites::class)->create($this->actor, ['name' => 'Synthetic payment client', 'request_key' => (string) Str::uuid()]);
    $definition = ['title' => 'Synthetic agreed package', 'currency' => 'INR', 'issue_date' => '2026-12-01', 'pricing_mode' => 'package', 'package_price' => '100.00', 'discount_mode' => 'fixed', 'discount' => '0', 'tax_mode' => 'exclusive', 'tax_rate' => '0', 'services' => [], 'deliverables' => [], 'payment_mode' => 'percent', 'payments' => [['label' => 'Advance', 'value' => '50', 'due_date' => '2026-12-01'], ['label' => 'Balance', 'value' => '50', 'due_date' => '2026-12-31']], 'terms' => [], 'branding' => ['font' => 'Arial'], 'pdf_mode' => 'native', 'mappings' => []];
    $this->event = app(ProjectCreation::class)->create($this->actor, ['title' => 'Synthetic payment Event', 'client_id' => $this->client, 'request_key' => (string) Str::uuid(), 'pricing' => $definition, 'shoots' => [['title' => 'Synthetic shoot', 'starts_at' => '2030-01-01T09:00:00Z', 'ends_at' => '2030-01-01T10:00:00Z', 'timezone' => 'UTC']]]);
    $this->travelTo(CarbonImmutable::parse('2026-12-09T12:00:00Z'));
    app(ProjectLifecycle::class)->transition($this->actor, $this->event, ['status' => 'confirmed', 'expected_revision' => 1]);
});
it('records and reverses expenses without rewriting history or duplicating retries', function () {
    $input = ['request_key' => (string) Str::uuid(), 'amount' => '10.50', 'method' => 'cash', 'category' => 'travel', 'payee' => 'Synthetic transport', 'event_id' => $this->event, 'notes' => null, 'expense_date' => '2026-12-09'];
    $id = $this->postJson('/api/v1/cashbook/expenses', $input)->assertCreated()->assertJsonPath('data.event_id', $this->event)->assertJsonPath('data.signed_minor', -1050)->json('data.id');
    $this->postJson('/api/v1/cashbook/expenses', $input)->assertCreated()->assertJsonPath('data.id', $id);
    $this->postJson('/api/v1/cashbook/expenses', array_replace($input, ['amount' => '11.00']))->assertConflict();
    $this->getJson('/api/v1/cashbook')->assertOk()->assertJsonPath('data.records.total', 1);
    $this->postJson('/api/v1/cashbook/expenses/'.$id.'/reverse', ['request_key' => (string) Str::uuid(), 'expense_date' => '2026-12-09', 'reason' => 'Synthetic expense correction'])->assertCreated()->assertJsonPath('data.signed_minor', 1050);
    expect(DB::table('finance_expenses')->where('id', $id)->value('signed_minor'))->toBe(-1050);
    $this->getJson('/api/v1/cashbook')->assertOk()->assertJsonPath('data.records.total', 2);
});

it('uses the payment ledger once and separates currencies and method filters', function () {
    $this->postJson('/api/v1/payments', ['client_id' => $this->client, 'event_id' => $this->event, 'amount' => '25.00', 'payment_date' => '2026-12-09', 'method' => 'cash', 'request_key' => (string) Str::uuid()])->assertCreated();
    $this->postJson('/api/v1/cashbook/expenses', ['request_key' => (string) Str::uuid(), 'amount' => '10.00', 'currency' => 'USD', 'method' => 'card', 'category' => 'office', 'payee' => 'Synthetic vendor', 'expense_date' => '2026-12-09'])->assertUnprocessable();
    $legacy = $this->postJson('/api/v1/cashbook/expenses', ['request_key' => (string) Str::uuid(), 'amount' => '10.00', 'method' => 'card', 'category' => 'office', 'payee' => 'Synthetic vendor', 'expense_date' => '2026-12-09'])->assertCreated()->json('data.id');
    DB::table('finance_expenses')->where('id', $legacy)->update(['currency' => 'USD']);
    $data = $this->getJson('/api/v1/cashbook')->assertOk()->assertJsonPath('data.records.total', 2)->json('data');
    expect(array_column($data['summary'], 'currency'))->toBe(['INR', 'USD']);
    $this->getJson('/api/v1/cashbook?method=cash')->assertOk()->assertJsonPath('data.records.total', 1)->assertJsonPath('data.records.data.0.source', 'payment');
    $this->getJson('/api/v1/cashbook?from=2026-12-10')->assertOk()->assertJsonPath('data.records.total', 0);
});
it('rejects foreign Events invalid amounts future dates and stale agency context', function () {
    $input = ['request_key' => (string) Str::uuid(), 'amount' => '10.00', 'method' => 'cash', 'category' => 'travel', 'payee' => 'Synthetic vendor', 'expense_date' => '2026-12-09'];
    $this->postJson('/api/v1/cashbook/expenses', $input + ['event_id' => (string) Str::uuid()])->assertNotFound();
    $this->postJson('/api/v1/cashbook/expenses', array_replace($input, ['amount' => '0']))->assertJsonValidationErrors('amount');
    $this->postJson('/api/v1/cashbook/expenses', array_replace($input, ['expense_date' => '2030-01-01']))->assertJsonValidationErrors('expense_date');
    $this->withHeader('X-Pixera-Agency', (string) Str::uuid())->getJson('/api/v1/cashbook')->assertConflict();
    expect(DB::table('finance_expenses')->count())->toBe(0);
});
it('requires fresh recording permission and gates disabled Cash Book reads', function () {
    DB::table('agency_role_permissions')->where('agency_id', $this->actor->agencyReference)->where('permission_key', 'cashbook.record')->delete();
    $this->postJson('/api/v1/cashbook/expenses', ['request_key' => (string) Str::uuid(), 'amount' => '10.00', 'method' => 'cash', 'category' => 'travel', 'payee' => 'Synthetic vendor', 'expense_date' => '2026-12-09'])->assertForbidden();
    config(['cashbook.enabled' => false]);
    $this->getJson('/api/v1/cashbook')->assertNotFound();
});
it('stores private receipt evidence idempotently and denies changed evidence', function () {
    Storage::fake('local');
    $id = $this->postJson('/api/v1/cashbook/expenses', ['request_key' => (string) Str::uuid(), 'amount' => '10.00', 'method' => 'cash', 'category' => 'travel', 'payee' => 'Synthetic vendor', 'expense_date' => '2026-12-09'])->assertCreated()->json('data.id');
    $file = UploadedFile::fake()->image('synthetic.png');
    $this->postJson('/api/v1/cashbook/expenses/'.$id.'/document', ['file' => $file])->assertOk();
    $this->postJson('/api/v1/cashbook/expenses/'.$id.'/document', ['file' => $file])->assertOk();
    $this->get('/api/v1/cashbook/expenses/'.$id.'/document')->assertOk();
    expect(DB::table('finance_expense_documents')->count())->toBe(1);
    $this->withHeader('X-Pixera-Agency', (string) Str::uuid())->get('/api/v1/cashbook/expenses/'.$id.'/document')->assertConflict();
});

it('mounts the protected Cash Book page on direct access refresh and disabled runtime', function () {
    $this->get('/cashbook')->assertOk();
    $this->get('/cashbook')->assertOk();
    config(['cashbook.enabled' => false]);
    $this->get('/cashbook')->assertOk();
    DB::table('agency_role_permissions')->where('agency_id', $this->actor->agencyReference)->where('permission_key', 'cashbook.view')->delete();
    $this->get('/cashbook')->assertForbidden();
});
