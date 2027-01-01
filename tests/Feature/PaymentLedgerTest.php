<?php

use App\Models\User;
use App\Modules\Bookings\Services\ProjectCreation;
use App\Modules\Bookings\Services\ProjectLifecycle;
use App\Modules\CRM\Services\ClientWrites;
use App\Modules\Finance\Services\PaymentAccess;
use App\Modules\Finance\Services\PaymentDueEvents;
use App\Modules\Finance\Services\PaymentObligations;
use App\Modules\Finance\Services\PaymentReceipts;
use App\Modules\Finance\Services\QuotationPdf;
use App\Modules\IdentityAndOrganizations\Actions\RegisterAgency;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Models\AgencyMembership;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\UsesIsolatedIdentityDatabase;

uses(UsesIsolatedIdentityDatabase::class);
beforeEach(function (): void {
    config(['identity.runtime_enabled' => true, 'identity.administration_enabled' => true, 'payments.enabled' => true, 'bookings.enabled' => true, 'clients.enabled' => true, 'quotations.enabled' => true, 'identity.settings_configuration_enabled' => true]);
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
    // Existing signed schedules remain collectible after new quotations stopped generating instalments.
    $project = DB::table('booking_projects')->where('id', $this->event);
    $snapshot = json_decode($project->value('commercial_snapshot'), true, flags: JSON_THROW_ON_ERROR);
    $snapshot['totals']['instalments'] = [5000, 5000];
    $snapshot['definition']['payments'] = $definition['payments'];
    $project->update(['commercial_snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR)]);
    $this->travelTo(CarbonImmutable::parse('2026-12-09T12:00:00Z'));
    app(ProjectLifecycle::class)->transition($this->actor, $this->event, ['status' => 'confirmed', 'expected_revision' => 1]);
});
it('lists eligible Events for the selected client and posts one payment across retries', function () {
    $url = '/api/v1/payments';
    $this->getJson($url.'?section=pending&search=PAYMENT&client_id='.$this->client)->assertOk()->assertJsonPath('data.records.data.0.event_id', $this->event);
    $this->getJson($url.'?section=pending&search=PAYMENT&client_id='.Str::uuid())->assertOk()->assertJsonPath('data.records.total', 0);
    $this->postJson($url, paymentInput($this, ['client_id' => (string) Str::uuid()]))->assertJsonValidationErrors('client_id');
    $this->postJson($url, paymentInput($this, ['payment_date' => '2030-01-01']))->assertJsonValidationErrors('payment_date');
    $input = paymentInput($this, ['generate_receipt' => false, 'allocations' => [], 'notes' => null, 'transaction_reference' => null]);
    $id = $this->postJson($url, $input)->assertCreated()->json('data.payment.id');
    $this->postJson($url, $input)->assertCreated()->assertJsonPath('data.payment.id', $id);
    $this->getJson($url.'/events/'.$this->event)->assertJsonPath('data.obligation.received_minor', 2500)
        ->assertJsonPath('data.obligation.pending_minor', 7500)->assertJsonPath('data.history.total', 1);
});

it('filters payment and receipt history by the recorded method and date together', function () {
    $url = '/api/v1/payments';
    foreach (['upi', 'bank_transfer', 'other'] as $method) {
        $this->postJson($url, paymentInput($this, ['method' => $method]))->assertCreated();
    }

    foreach (['all', 'receipts'] as $section) {
        $this->getJson($url.'?section='.$section.'&method=bank_transfer&from=2026-12-09&to=2026-12-09')
            ->assertOk()->assertJsonPath('data.records.total', 1)->assertJsonPath('data.records.data.0.method', 'bank_transfer');
        $this->getJson($url.'?section='.$section.'&method=other')->assertJsonPath('data.records.total', 1);
    }
    $this->getJson($url.'?section=receipts&method=invalid')->assertJsonValidationErrors('method');
});

function paymentInput($test, array $extra = []): array
{
    return array_replace(['client_id' => $test->client, 'event_id' => $test->event, 'amount' => '25.00', 'payment_date' => '2026-12-09', 'method' => 'upi', 'request_key' => (string) Str::uuid(), 'generate_receipt' => true], $extra);
}
it('posts advance partial and final collections with exact balances and immutable receipts', function () {
    $first = $this->postJson('/api/v1/payments', paymentInput($this))->assertCreated()->assertJsonPath('data.payment.amount_minor', 2500)->json('data');
    $this->postJson('/api/v1/payments', paymentInput($this, ['amount' => '25.00']))->assertCreated();
    $this->postJson('/api/v1/payments', paymentInput($this, ['amount' => '50.00']))->assertCreated();
    $account = app(PaymentObligations::class)->event($this->actor, $this->event);
    expect($account['obligation']['received_minor'])->toBe(10000)->and($account['obligation']['pending_minor'])->toBe(0)->and($account['obligation']['status'])->toBe('fully_paid');
    $this->postJson('/api/v1/payments', paymentInput($this, ['amount' => '0.01']))->assertConflict()->assertJsonValidationErrors('amount');
    $receipt = app(PaymentReceipts::class)->snapshot($this->actor, $first['receipt']['id']);
    expect($receipt['snapshot']['remaining_minor'])->toBe(7500);
    $this->getJson('/api/v1/payments?section=overdue')->assertOk()->assertJsonPath('data.records.total', 0);
    $this->assertDatabaseCount('finance_payments', 3);
    $this->assertDatabaseCount('finance_payment_receipts', 3);
});
it('deduplicates matching retries and rejects changed payloads without partial writes', function () {
    $input = paymentInput($this);
    $id = $this->postJson('/api/v1/payments', $input)->assertCreated()->json('data.payment.id');
    $this->postJson('/api/v1/payments', $input)->assertCreated()->assertJsonPath('data.payment.id', $id);
    $this->postJson('/api/v1/payments', array_replace($input, ['amount' => '30.00']))->assertConflict();
    $this->assertDatabaseCount('finance_payments', 1);
    $this->assertDatabaseCount('finance_payment_receipts', 1);
});
it('calculates overdue independently from settlement and preserves null undated milestones', function () {
    $this->getJson('/api/v1/payments?section=overdue')->assertOk()->assertJsonPath('data.records.data.0.overdue_minor', 5000)->assertJsonPath('data.records.data.0.pending_minor', 10000);
    $this->postJson('/api/v1/payments', paymentInput($this, ['amount' => '60.00']))->assertCreated();
    $this->getJson('/api/v1/payments?section=pending')->assertOk()->assertJsonPath('data.records.data.0.pending_minor', 4000)->assertJsonPath('data.records.data.0.overdue_minor', 0);
    $this->getJson('/api/v1/payments?section=overdue')->assertOk()->assertJsonPath('data.records.total', 0);
});
it('records partial refunds reversals and corrections without rewriting original transactions', function () {
    $id = $this->postJson('/api/v1/payments', paymentInput($this, ['amount' => '50.00']))->assertCreated()->json('data.payment.id');
    $base = ['request_key' => (string) Str::uuid(), 'kind' => 'refund', 'amount' => '10.00', 'payment_date' => '2026-12-09', 'reason' => 'Synthetic refund already made'];
    $refund = $this->postJson('/api/v1/payments/'.$id.'/adjustments', $base)->assertCreated()->json('data.payment.id');
    $this->postJson('/api/v1/payments/'.$id.'/adjustments', $base)->assertCreated()->assertJsonPath('data.payment.id', $refund);
    $this->postJson('/api/v1/payments/'.$id.'/adjustments', array_replace($base, ['request_key' => (string) Str::uuid(), 'amount' => '41.00']))->assertConflict();
    $this->postJson('/api/v1/payments/'.$id.'/adjustments', ['request_key' => (string) Str::uuid(), 'kind' => 'reversal', 'payment_date' => '2026-12-09', 'reason' => 'Reverse remaining original amount'])->assertCreated();
    expect(app(PaymentObligations::class)->event($this->actor, $this->event)['obligation']['received_minor'])->toBe(0);
    $second = $this->postJson('/api/v1/payments', paymentInput($this, ['amount' => '30.00']))->assertCreated()->json('data.payment.id');
    $this->postJson('/api/v1/payments/'.$second.'/adjustments', ['request_key' => (string) Str::uuid(), 'kind' => 'correction', 'payment_date' => '2026-12-09', 'reason' => 'Correct synthetic amount', 'replacement' => ['amount' => '20.00', 'payment_date' => '2026-12-09', 'method' => 'cash']])->assertCreated();
    expect(app(PaymentObligations::class)->event($this->actor, $this->event)['obligation']['received_minor'])->toBe(2000);
    expect(DB::table('finance_payments')->where('id', $id)->value('amount_minor'))->toBe(5000);
});
it('keeps Dashboard Event and Client balances consistent and isolates reporting cutoffs', function () {
    $this->postJson('/api/v1/payments', paymentInput($this))->assertCreated();
    $this->getJson('/api/v1/payments/dashboard?period=Monthly')->assertOk()->assertJsonPath('data.currencies.0.collected_minor', 2500)->assertJsonPath('data.currencies.0.pending_minor', 7500);
    $this->getJson('/api/v1/payments/clients/'.$this->client)->assertOk()->assertJsonPath('data.summary.0.pending_minor', 7500);
    $this->getJson('/api/v1/payments/events/'.$this->event)->assertOk()->assertJsonPath('data.obligation.pending_minor', 7500);
    $this->getJson('/api/v1/payments?cutoff=2026-12-08')->assertOk()->assertJsonCount(0, 'data.summary');
});
it('limits transaction and receipt history to the selected reporting cutoff', function () {
    $first = $this->postJson('/api/v1/payments', paymentInput($this))->assertCreated()->json('data.payment.id');
    $this->travelTo(CarbonImmutable::parse('2026-12-10T12:00:00Z'));
    $this->postJson('/api/v1/payments', paymentInput($this, ['payment_date' => '2026-12-10']))->assertCreated();
    foreach (['all', 'receipts'] as $section) {
        $this->getJson('/api/v1/payments?section='.$section.'&cutoff=2026-12-09')->assertOk()
            ->assertJsonPath('data.records.total', 1)->assertJsonPath('data.records.data.0.id', $first);
        $this->getJson('/api/v1/payments?section='.$section.'&cutoff=2026-12-08')->assertOk()->assertJsonPath('data.records.total', 0);
        $this->getJson('/api/v1/payments?section='.$section.'&cutoff=2026-12-10&to=2026-12-09')->assertOk()->assertJsonPath('data.records.total', 1);
    }
});
it('checks fresh permissions and context on every financial read and write', function () {
    $input = paymentInput($this, ['event_id' => (string) Str::uuid()]);
    $this->postJson('/api/v1/payments', $input)->assertNotFound();
    $this->withHeader('X-Pixera-Agency', (string) Str::uuid())->getJson('/api/v1/payments')->assertConflict();
    $this->withHeader('X-Pixera-Agency', $this->actor->agencyReference);
    DB::table('agency_role_permissions')->where('agency_id', $this->actor->agencyReference)->where('permission_key', 'payments.record')->delete();
    $this->postJson('/api/v1/payments', paymentInput($this))->assertForbidden();
    config(['payments.enabled' => false]);
    $this->getJson('/api/v1/payments')->assertNotFound();
    $this->get('/payments')->assertOk();
});
it('mounts all protected Payments sidebar pages directly and on refresh', function () {
    foreach (['', '/all', '/pending', '/overdue', '/receipts'] as $section) {
        $this->get('/payments'.$section)->assertOk();
        $this->get('/payments'.$section)->assertOk();
    }
    DB::table('agency_role_permissions')->where('agency_id', $this->actor->agencyReference)->where('permission_key', 'payments.view')->delete();
    $this->get('/payments')->assertForbidden();
});

it('rejects invalid allocations and backdated overpayments without changing balances', function () {
    $milestones = app(PaymentObligations::class)->event($this->actor, $this->event)['milestones'];
    $this->postJson('/api/v1/payments', paymentInput($this, ['amount' => '60.00', 'allocations' => [['milestone_id' => $milestones[0]['id'], 'amount' => '60.00']]]))->assertConflict();
    $this->postJson('/api/v1/payments', paymentInput($this, ['amount' => '25.00', 'allocations' => [['milestone_id' => (string) Str::uuid(), 'amount' => '25.00']]]))->assertNotFound();
    $id = $this->postJson('/api/v1/payments', paymentInput($this, ['amount' => '100.00', 'payment_date' => '2026-12-01']))->assertCreated()->json('data.payment.id');
    $this->postJson('/api/v1/payments/'.$id.'/adjustments', ['kind' => 'refund', 'amount' => '50.00', 'reason' => 'Synthetic refund already made', 'payment_date' => '2026-12-08', 'request_key' => (string) Str::uuid()])->assertCreated();
    $this->postJson('/api/v1/payments', paymentInput($this, ['amount' => '50.00', 'payment_date' => '2026-12-02']))->assertConflict();
    expect(app(PaymentObligations::class)->event($this->actor, $this->event)['obligation']['received_minor'])->toBe(5000);
    $this->assertDatabaseCount('finance_payments', 2);
});
it('emits durable idempotent unpaid milestone facts without contacting notification providers', function () {
    app(PaymentDueEvents::class)->refresh($this->actor);
    app(PaymentDueEvents::class)->refresh($this->actor);
    expect(DB::table('finance_payment_outbox')->where('event_name', 'payment.overdue')->count())->toBe(1);
    $this->postJson('/api/v1/payments', paymentInput($this, ['amount' => '100.00']))->assertCreated();
    app(PaymentDueEvents::class)->refresh($this->actor);
    expect(DB::table('finance_payment_outbox')->where('event_name', 'payment.overdue')->count())->toBe(1)->and(DB::table('finance_payment_outbox')->where('event_name', 'payment.full_received')->count())->toBe(1);
});
it('stores proofs privately and rejects unauthorized receipt or proof access', function () {
    Storage::fake('local');
    $data = $this->postJson('/api/v1/payments', paymentInput($this))->assertCreated()->json('data');
    $proof = UploadedFile::fake()->createWithContent('proof.pdf', "%PDF-1.4\nSynthetic payment proof\n%%EOF");
    $this->post('/api/v1/payments/'.$data['payment']['id'].'/proof', ['file' => $proof], ['Accept' => 'application/json'])->assertOk();
    $this->get('/api/v1/payments/'.$data['payment']['id'].'/proof')->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->getJson('/api/v1/payments?section=all')->assertOk()->assertJsonMissingPath('data.records.data.0.path');
    DB::table('agency_role_permissions')->where('agency_id', $this->actor->agencyReference)->whereIn('permission_key', ['payments.receipts', 'payments.proofs'])->delete();
    $this->get('/api/v1/payments/'.$data['payment']['id'].'/proof')->assertForbidden();
    $this->getJson('/api/v1/payments/receipts/'.$data['receipt']['id'])->assertForbidden();
});
it('does not manufacture financial obligations for a draft or duplicate confirmation', function () {
    $before = DB::table('finance_payment_obligations')->count();
    app(PaymentObligations::class)->capture($this->actor, (array) DB::table('booking_projects')->where('id', $this->event)->first(), ['id' => $this->client, 'name' => 'Synthetic payment client']);
    expect(DB::table('finance_payment_obligations')->count())->toBe($before);
    $draft = array_replace((array) DB::table('booking_projects')->where('id', $this->event)->first(), ['id' => (string) Str::uuid(), 'status' => 'draft']);
    expect(fn () => app(PaymentObligations::class)->capture($this->actor, $draft, ['id' => $this->client, 'name' => 'Synthetic']))->toThrow(HttpException::class);
    $this->getJson('/api/v1/payments?cutoff=2099-01-01')->assertUnprocessable();
});

it('renders a private receipt PDF from its original immutable snapshot and safely retries rendering', function () {
    if (! app(QuotationPdf::class)->available()) {
        test()->markTestSkipped('Native receipt rendering tools unavailable.');
    }

    Storage::fake('local');
    $data = $this->postJson('/api/v1/payments', paymentInput($this))->assertCreated()->json('data');
    $path = app(PaymentReceipts::class)->download($this->actor, $data['receipt']['id']);
    expect(str_starts_with(file_get_contents($path), '%PDF-'))->toBeTrue();
    $inspection = app(QuotationPdf::class)->inspectGenerated($path);
    $text = preg_replace('/\s+/', ' ', implode("\n", array_column($inspection['pages'], 'text')));
    expect($text)->toContain('Payment receipt')->toContain('RCP-000001')->toContain('not a GST tax invoice');
    expect(app(PaymentReceipts::class)->download($this->actor, $data['receipt']['id']))->toBe($path);
    $this->assertDatabaseCount('finance_payments', 1);
    $this->assertDatabaseCount('finance_payment_receipts', 1);
    $this->assertDatabaseCount('finance_payment_documents', 1);
    copy($path, sys_get_temp_dir().'/pixera-payment-receipt-verified.pdf');
});

it('reports net collections separately from outstanding obligations at the cutoff', function () {
    $id = $this->postJson('/api/v1/payments', paymentInput($this, ['amount' => '100.00', 'payment_date' => '2026-11-30']))->assertCreated()->json('data.payment.id');
    $this->postJson('/api/v1/payments/'.$id.'/adjustments', ['request_key' => (string) Str::uuid(), 'kind' => 'refund', 'amount' => '25.00', 'payment_date' => '2026-12-09', 'reason' => 'Synthetic client refund already made'])->assertCreated();
    $this->getJson('/api/v1/payments/dashboard?period=Monthly')->assertOk()->assertJsonPath('data.currencies.0.collected_minor', -2500)->assertJsonPath('data.currencies.0.pending_minor', 2500);
    $this->getJson('/api/v1/payments?section=all&status=fully_paid')->assertOk()->assertJsonPath('data.records.total', 0);
    $this->getJson('/api/v1/payments?section=all&status=partially_paid&to=2026-12-09')->assertOk()->assertJsonPath('data.records.total', 2);
});

it('keeps different currency obligations and collections separate', function () {
    $definition = json_decode(DB::table('booking_projects')->where('id', $this->event)->value('commercial_snapshot'), true)['definition'];
    $input = ['title' => 'Synthetic USD Event', 'client_id' => $this->client, 'request_key' => (string) Str::uuid(), 'pricing' => $definition, 'shoots' => [['title' => 'Synthetic USD shoot', 'starts_at' => '2031-01-01T09:00:00Z', 'ends_at' => '2031-01-01T10:00:00Z', 'timezone' => 'UTC']]];
    $input['pricing']['currency'] = 'USD';
    expect(fn () => app(ProjectCreation::class)->create($this->actor, $input))->toThrow(ValidationException::class);
    $input['pricing']['currency'] = 'INR';
    $event = app(ProjectCreation::class)->create($this->actor, $input);
    $project = DB::table('booking_projects')->where('id', $event);
    $snapshot = json_decode($project->value('commercial_snapshot'), true, flags: JSON_THROW_ON_ERROR);
    $snapshot['currency'] = $snapshot['definition']['currency'] = 'USD';
    $project->update(['currency' => 'USD', 'commercial_snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR)]);
    app(ProjectLifecycle::class)->transition($this->actor, $event, ['status' => 'confirmed', 'expected_revision' => 1]);
    $this->postJson('/api/v1/payments', paymentInput($this, ['event_id' => $event, 'amount' => '30.00']))->assertCreated()->assertJsonPath('data.payment.currency', 'USD');
    $this->postJson('/api/v1/payments', paymentInput($this))->assertCreated();
    $this->getJson('/api/v1/payments/dashboard')->assertOk()->assertJsonCount(2, 'data.currencies')->assertJsonPath('data.currencies.0.currency', 'INR')->assertJsonPath('data.currencies.0.collected_minor', 2500)->assertJsonPath('data.currencies.1.currency', 'USD')->assertJsonPath('data.currencies.1.collected_minor', 3000);
});

it('initializes existing confirmed obligations idempotently without changing Event records', function () {
    config(['payments.enabled' => false]);
    $definition = json_decode(DB::table('booking_projects')->where('id', $this->event)->value('commercial_snapshot'), true)['definition'];
    $event = app(ProjectCreation::class)->create($this->actor, ['title' => 'Synthetic pre-activation Event', 'client_id' => $this->client, 'request_key' => (string) Str::uuid(), 'pricing' => $definition, 'shoots' => [['title' => 'Synthetic existing shoot', 'starts_at' => '2032-01-01T09:00:00Z', 'ends_at' => '2032-01-01T10:00:00Z', 'timezone' => 'UTC']]]);
    app(ProjectLifecycle::class)->transition($this->actor, $event, ['status' => 'confirmed', 'expected_revision' => 1]);
    $before = (array) DB::table('booking_projects')->where('id', $event)->first();
    config(['payments.enabled' => true]);
    $this->artisan('payments:initialize-obligations', ['agency' => $this->actor->agencyReference, 'membership' => $this->actor->membershipReference])->assertSuccessful();
    $this->artisan('payments:initialize-obligations', ['agency' => $this->actor->agencyReference, 'membership' => $this->actor->membershipReference])->assertSuccessful();
    expect(DB::table('finance_payment_obligations')->where('event_id', $event)->count())->toBe(1)->and((array) DB::table('booking_projects')->where('id', $event)->first())->toBe($before);
});

it('fails closed before a financial query can fall back to shared central persistence', function () {
    $previousConnection = config('database.default');
    config(['tenancy.enabled' => false, 'database.default' => 'central']);
    try {
        app(PaymentAccess::class)->assertTenantRuntime();
        $this->fail('A shared financial runtime was accepted.');
    } catch (HttpException $error) {
        expect($error->getStatusCode())->toBe(503);
    } finally {
        config(['database.default' => $previousConnection]);
    }
});
