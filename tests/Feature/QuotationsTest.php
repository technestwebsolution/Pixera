<?php

use App\Models\User;
use App\Modules\Finance\Services\QuotationCalculator;
use App\Modules\Finance\Services\QuotationPdf;
use App\Modules\IdentityAndOrganizations\Actions\RegisterAgency;
use App\Modules\IdentityAndOrganizations\Models\AgencyMembership;
use App\Modules\IdentityAndOrganizations\Models\IdentityAuditEvent;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\Support\UsesIsolatedIdentityDatabase;

uses(UsesIsolatedIdentityDatabase::class);
beforeEach(function (): void {
    config(['identity.runtime_enabled' => true, 'identity.administration_enabled' => true, 'identity.settings_configuration_enabled' => true, 'leads.enabled' => true, 'clients.enabled' => true, 'quotations.enabled' => true]);
    $this->withoutVite();
    Storage::fake('local');
    Route::middleware(['api', 'web'])->prefix('api/v1')->group(app_path('Modules/IdentityAndOrganizations/Routes/api.php'));
    Route::middleware(['api', 'web'])->prefix('api/v1/clients')->group(app_path('Modules/CRM/Routes/clients-api.php'));
    Route::middleware(['api', 'web'])->prefix('api/v1/leads')->group(app_path('Modules/CRM/Routes/api.php'));
    Route::middleware(['api', 'web'])->prefix('api/v1/quotations')->group(app_path('Modules/Finance/Routes/api.php'));
    Route::middleware('web')->group(app_path('Modules/Finance/Routes/web.php'));
    (new RegisterAgency)->execute(['full_name' => 'Synthetic Quote Admin', 'agency_name' => 'Synthetic Quote Studio', 'email' => 'quote-admin@example.test', 'phone' => '+919876543210', 'password' => 'synthetic-quote-password']);
    $this->quoteUser = User::where('email', 'quote-admin@example.test')->firstOrFail();
    $this->quoteUser->forceFill(['email_verified_at' => now()])->save();
    $this->quoteMember = AgencyMembership::where('user_id', $this->quoteUser->id)->firstOrFail();
    $this->quoteAgency = $this->quoteMember->agency_id;
    $this->actingAs($this->quoteUser, 'web')->putJson('/api/v1/auth/agency-context', ['agency_id' => $this->quoteAgency])->assertOk();
    $this->withHeader('X-Pixera-Agency', $this->quoteAgency);
});
function quoteDefinition(array $input = []): array
{
    return array_replace(['title' => 'Synthetic quotation', 'currency' => 'INR', 'event_name' => 'Synthetic event', 'event_date' => null, 'issue_date' => '2026-12-07', 'valid_until' => '2199-12-31', 'location' => null, 'pricing_mode' => 'package', 'package_price' => '100', 'discount_mode' => 'fixed', 'discount' => '0', 'tax_mode' => 'exclusive', 'tax_rate' => '0', 'services' => [], 'deliverables' => [], 'payment_mode' => 'percent', 'payments' => [['label' => 'Synthetic instalment', 'value' => '100']], 'terms' => ['Synthetic studio-authored term.'], 'branding' => ['cover_title' => 'Synthetic quotation', 'greeting' => '', 'intro' => '', 'about' => '', 'color' => '#191919', 'font' => 'Arial'], 'pdf_mode' => 'native', 'source_document_id' => null, 'mappings' => [], 'privacy_reviewed' => false, 'financial_reviewed' => false], $input);
}
function quoteClient($test): string
{
    $lead = $test->postJson('/api/v1/leads', ['name' => 'Synthetic Quote lead', 'phone' => '+15551234567', 'request_key' => (string) Str::uuid()])->assertCreated()->json('data.lead');

    return $test->postJson('/api/v1/clients', ['lead_id' => $lead['id'], 'expected_revision' => $lead['revision'], 'name' => 'Synthetic Quote Client', 'request_key' => (string) Str::uuid()])->assertCreated()->json('data.id');
}
function newQuote($test, array $changes = []): array
{
    return $test->postJson('/api/v1/quotations', $changes + ['definition' => quoteDefinition(), 'client_id' => (array_key_exists('client_id', $changes) ? $changes['client_id'] : quoteClient($test)), 'request_key' => (string) Str::uuid()])->assertCreated()->json('data');
}
function quotePdfReady($test): void
{
    if (! app(QuotationPdf::class)->available()) {
        $test->markTestSkipped('Native quotation rendering tools unavailable.');
    }
}
function quoteImportReady($test): void
{
    if (! app(QuotationPdf::class)->importsAvailable()) {
        $test->markTestSkipped('Sandboxed PDFKit import worker unavailable.');
    }
}

test('shared pricing fixtures match exact backend totals', function () {
    foreach (json_decode(file_get_contents(base_path('tests/Fixtures/quotation-pricing.json')), true) as $case) {
        $result = app(QuotationCalculator::class)->calculate(quoteDefinition($case['input']));
        foreach ($case['expected'] as $key => $value) {
            expect($result[$key], $case['name'].' '.$key)->toBe($value);
        }
    }
});
test('draft pricing rejects invalid financial input', function (array $input) {
    $this->postJson('/api/v1/quotations', ['definition' => quoteDefinition($input), 'request_key' => (string) Str::uuid()])->assertUnprocessable();
    $this->assertDatabaseCount('finance_quotations', 0);
})->with([
    [['package_price' => '-1']], [['discount' => '101']], [['tax_rate' => '101']], [['discount_mode' => 'percent', 'discount' => '100.01']], [['pricing_mode' => 'lines', 'services' => [['title' => 'Bad', 'quantity' => '1.0001', 'rate' => '2']]]], [['currency' => 'USD', 'package_price' => '1.01']], [['total_minor' => 1]], [['services' => [['title' => 'Bad', 'quantity' => '1', 'rate' => '1', 'agency_id' => 'foreign']]]],
]);
test('draft creation numbering idempotency and updates use authoritative totals', function () {
    $input = ['definition' => quoteDefinition(), 'request_key' => (string) Str::uuid()];
    $one = $this->postJson('/api/v1/quotations', $input)->assertCreated()->json('data');
    $this->postJson('/api/v1/quotations', $input)->assertCreated()->assertJsonPath('data.id', $one['id']);
    $this->postJson('/api/v1/quotations', array_replace($input, ['definition' => quoteDefinition(['title' => 'Different'])]))->assertConflict();
    $second = newQuote($this);
    expect($second['number'])->not->toBe($one['number']);
    $this->patchJson('/api/v1/quotations/'.$one['id'], ['definition' => quoteDefinition(['package_price' => '125']), 'expected_revision' => 1])->assertOk()->assertJsonPath('data.total_minor', 12500);
    $this->patchJson('/api/v1/quotations/'.$one['id'], ['definition' => quoteDefinition(), 'expected_revision' => 1])->assertConflict();
});
test('editing a historical draft without a validity input retains its original date', function (): void {
    $draft = newQuote($this, ['definition' => quoteDefinition(['valid_until' => '2027-01-31'])]);
    $definition = $draft['definition'];
    unset($definition['valid_until']);
    $url = '/api/v1/quotations/'.$draft['id'];
    $definition['issue_date'] = '2027-02-01';
    $this->patchJson($url, ['definition' => $definition, 'expected_revision' => 1])->assertJsonValidationErrors('definition.issue_date');
    $definition['issue_date'] = '2027-01-30';
    $this->patchJson($url, ['definition' => $definition, 'expected_revision' => 1])->assertOk()
        ->assertJsonPath('data.definition.valid_until', '2027-01-31')->assertJsonPath('data.valid_until', '2027-01-31');
});
test('package drafts save and edit without expiry, empty deliverables or individual rates', function (): void {
    $definition = quoteDefinition([
        'package_price' => '1,25,000.25',
        'services' => [['title' => 'Wedding', 'rate' => '', 'quantity' => null]],
        'deliverables' => [['heading' => ' ', 'description' => '', 'timeline' => null], ['heading' => 'Album']],
    ]);
    unset($definition['valid_until']);
    $quote = newQuote($this, ['definition' => $definition]);
    expect($quote['total_minor'])->toBe(12500025);
    $this->getJson('/api/v1/quotations/'.$quote['id'])->assertJsonCount(1, 'data.definition.deliverables')
        ->assertJsonPath('data.definition.deliverables.0.heading', 'Album');
    $definition['pricing_mode'] = 'lines';
    $definition['deliverables'][0]['timeline'] = 'Next week';
    $url = '/api/v1/quotations/'.$quote['id'];
    $this->patchJson($url, ['expected_revision' => 1, 'definition' => $definition])
        ->assertJsonValidationErrors(['definition.services.0.rate', 'definition.services.0.quantity', 'definition.deliverables.0.heading']);
    $definition['services'][0] = ['title' => 'Wedding', 'rate' => '1,23.456', 'quantity' => '1.5'];
    $definition['deliverables'][0]['heading'] = 'Prints';
    $this->patchJson($url, ['expected_revision' => 1, 'definition' => $definition])->assertJsonValidationErrors('definition.services.0.rate');
    $definition['services'][0]['rate'] = '2,000.50';
    $this->patchJson($url, ['expected_revision' => 1, 'definition' => $definition])->assertOk()->assertJsonPath('data.total_minor', 300075);
});

test('quotation documents show totals and terms without a payment schedule', function () {
    $definition = quoteDefinition();
    $this->view('quotations.document', ['q' => [
        'number' => 'Q-123', 'definition' => $definition,
        'totals' => app(QuotationCalculator::class)->calculate($definition),
    ]])->assertSee('Grand total')->assertSee('Terms and conditions')->assertDontSee('Deliverables')->assertDontSee('·  ·')
        ->assertDontSee('payment schedule')->assertDontSee('Synthetic instalment');
});
test('payment schedules are not required for issuance', function () {
    quotePdfReady($this);
    $q = newQuote($this, ['definition' => quoteDefinition(['payments' => []])]);
    $this->postJson('/api/v1/quotations/'.$q['id'].'/transition', ['action' => 'send', 'expected_revision' => 1])->assertOk();
});
test('issued revisions are immutable with client snapshots and exact manual decisions', function () {
    quotePdfReady($this);
    $q = newQuote($this);
    $url = '/api/v1/quotations/'.$q['id'];
    $this->postJson($url.'/transition', ['action' => 'send', 'expected_revision' => 1])->assertOk()->assertJsonPath('data.status', 'sent');
    $snapshot = DB::table('finance_quote_revisions')->value('snapshot');
    $this->patchJson('/api/v1/clients/'.$q['client_id'], ['name' => 'Changed contact', 'expected_revision' => 1])->assertOk();
    $this->getJson($url)->assertOk()->assertJsonPath('data.snapshot.client.name', 'Synthetic Quote Client');
    $this->patchJson($url, ['definition' => quoteDefinition(), 'client_id' => $q['client_id'], 'expected_revision' => 2])->assertConflict();
    $this->postJson($url.'/transition', ['action' => 'accept', 'expected_revision' => 2, 'issued_version' => 2])->assertConflict();
    $this->postJson($url.'/transition', ['action' => 'accept', 'expected_revision' => 2, 'issued_version' => 1])->assertOk();
    $this->postJson($url.'/transition', ['action' => 'revise', 'expected_revision' => 3])->assertOk()->assertJsonPath('data.status', 'draft');
    expect(DB::table('finance_quote_revisions')->value('snapshot'))->toBe($snapshot);
});
test('PDF generation returns a real selectable Unicode document behind authorization', function () {
    quotePdfReady($this);
    $definition = quoteDefinition(['package_price' => '1,80,000', 'discount' => '5000']);
    unset($definition['valid_until']);
    $q = newQuote($this, ['definition' => $definition]);
    $this->getJson('/api/v1/quotations/options')->assertOk()->assertJsonPath('data.pdf_available', true);
    $r = $this->get('/api/v1/quotations/'.$q['id'].'/pdf', ['Accept' => 'application/pdf'])->assertOk()->assertHeader('content-type', 'application/pdf');
    $row = DB::table('finance_quote_documents')->where('kind', 'generated')->firstOrFail();
    $inspection = json_decode($row->inspection, true);
    $text = implode("\n", array_column($inspection['pages'], 'text'));
    expect($text)->toContain('₹1,75,000.00')->toContain('DRAFT')->toContain('Synthetic Quote Client')->not->toContain('Valid until');
    expect($inspection['page_count'])->toBeGreaterThanOrEqual(2)->and($inspection['text_available'])->toBeTrue();
    $this->assertDatabaseCount('finance_quote_revisions', 0);
});
test('quotation browsing cannot exhaust the separate twenty request PDF limit', function (): void {
    $this->freezeTime();
    $missing = '/api/v1/quotations/'.Str::uuid().'/pdf';
    for ($i = 0; $i < 20; $i++) {
        $this->getJson('/api/v1/quotations/summary')->assertOk();
    }
    for ($i = 0; $i < 20; $i++) {
        $this->getJson($missing)->assertNotFound();
    }
    $this->getJson($missing)->assertTooManyRequests();
    $this->getJson('/api/v1/quotations/summary')->assertOk();
});
test('unavailable PDF workers refuse upload and generation without writing documents', function (): void {
    config(['quotations.pdf_tool' => '', 'quotations.chrome' => '']);
    $q = newQuote($this);
    $this->getJson('/api/v1/quotations/options')->assertOk()
        ->assertJsonPath('data.pdf_available', false)->assertJsonPath('data.pdf_import_available', false);
    $this->getJson('/api/v1/quotations/'.$q['id'].'/pdf')->assertServiceUnavailable();
    $file = UploadedFile::fake()->createWithContent('source.pdf', file_get_contents(base_path('tests/Fixtures/quotations/text-multipage.pdf')));
    $this->post('/api/v1/quotations/imports', ['file' => $file], ['Accept' => 'application/json'])->assertServiceUnavailable();
    $this->assertDatabaseCount('finance_quote_documents', 0);
    expect(Storage::disk('local')->allFiles('quotations'))->toBe([]);
});
test('quotation listing is scoped searchable paginated and keeps currencies separate', function () {
    newQuote($this, ['definition' => quoteDefinition(['title' => 'Find Synthetic', 'currency' => 'INR'])]);
    newQuote($this, ['definition' => quoteDefinition(['package_price' => '200'])]);
    $this->getJson('/api/v1/quotations?search=Find')->assertJsonPath('data.total', 1);
    $this->getJson('/api/v1/quotations/summary')->assertJsonCount(1, 'data.open');
    $this->getJson('/api/v1/quotations?sort=unsafe')->assertUnprocessable();
});
test('templates sanitize client fields preserve versions and support default lifecycle', function () {
    $input = ['name' => 'Synthetic template', 'kind' => 'native', 'definition' => quoteDefinition(), 'privacy_reviewed' => true];
    $template = $this->postJson('/api/v1/quotations/templates', $input)->assertOk()->json('data');
    expect($template['definition']['event_name'])->toBeNull();
    $this->postJson('/api/v1/quotations/templates/'.$template['id'].'/action', ['action' => 'default', 'expected_revision' => 1])->assertOk();
    $second = $this->postJson('/api/v1/quotations/templates', $input + ['expected_revision' => 1])->assertOk()->json('data');
    $this->postJson('/api/v1/quotations/templates/'.$second['id'].'/action', ['action' => 'default', 'expected_revision' => 1])->assertOk();
    expect(DB::table('finance_quote_templates')->where('is_default', true)->count())->toBe(1);
    $this->patchJson('/api/v1/quotations/templates/'.$template['id'], array_replace($input, ['expected_revision' => 2, 'name' => 'Renamed']))->assertOk();
    expect(DB::table('finance_quote_template_versions')->where('template_id', $template['id'])->count())->toBe(2);
});
test('foreign IDs and stale agency headers cannot expose quotations or sources', function () {
    $q = newQuote($this);
    $this->withHeader('X-Pixera-Agency', 'stale')->getJson('/api/v1/quotations/'.$q['id'])->assertConflict();
    $this->withHeader('X-Pixera-Agency', $this->quoteAgency);
    $this->getJson('/api/v1/quotations/'.Str::uuid())->assertNotFound();
    $this->getJson('/api/v1/quotations/documents/'.Str::uuid())->assertNotFound();
    (new RegisterAgency)->execute(['full_name' => 'Foreign Quote Owner', 'agency_name' => 'Foreign Studio', 'email' => 'foreign-quote@example.test', 'password' => 'synthetic-quote-password']);
    $u = User::where('email', 'foreign-quote@example.test')->firstOrFail();
    $u->forceFill(['email_verified_at' => now()])->save();
    $m = AgencyMembership::where('user_id', $u->id)->firstOrFail();
    $this->deleteJson('/api/v1/auth/session')->assertOk();
    $this->actingAs($u, 'web')->putJson('/api/v1/auth/agency-context', ['agency_id' => $m->agency_id])->assertOk();
    $this->withHeader('X-Pixera-Agency', $m->agency_id);
    $this->getJson('/api/v1/quotations/'.$q['id'])->assertNotFound();
    $this->postJson('/api/v1/quotations', ['definition' => quoteDefinition(), 'client_id' => $q['client_id'], 'request_key' => (string) Str::uuid()])->assertNotFound();
});
test('quotation mutations and file access require their exact permission', function (string $permission, string $method, string $path, array $body) {
    $q = newQuote($this);
    DB::table('agency_role_permissions')->where('agency_id', $this->quoteAgency)->where('permission_key', $permission)->delete();
    $this->{$method}('/api/v1/quotations/'.str_replace('{id}', $q['id'], $path), $body)->assertForbidden();
})->with([
    ['quotations.create', 'postJson', '', ['definition' => quoteDefinition(), 'request_key' => '11111111-1111-4111-8111-111111111111']], ['quotations.update', 'patchJson', '{id}', ['definition' => quoteDefinition(), 'expected_revision' => 1]], ['quotations.lifecycle', 'postJson', '{id}/transition', ['action' => 'send', 'expected_revision' => 1]], ['quotations.pdf', 'getJson', '{id}/pdf', []], ['quotations.archive', 'postJson', '{id}/transition', ['action' => 'archive', 'expected_revision' => 1]],
]);
test('draft archive and duplication preserve originals and history', function () {
    $q = newQuote($this);
    $url = '/api/v1/quotations/'.$q['id'];
    $copy = $this->postJson($url.'/duplicate', ['expected_revision' => 1, 'request_key' => (string) Str::uuid()])->assertOk()->json('data');
    expect($copy['number'])->not->toBe($q['number']);
    $this->postJson($url.'/transition', ['action' => 'archive', 'expected_revision' => 1])->assertOk();
    $this->getJson('/api/v1/quotations?archived=1')->assertJsonPath('data.total', 1);
    $this->postJson($url.'/transition', ['action' => 'restore', 'expected_revision' => 2])->assertOk();
});
test('audit failure rolls draft writes and numbering back', function () {
    IdentityAuditEvent::creating(static function ($event): void {
        if ($event->event === 'quotation.created') {
            throw new RuntimeException('Synthetic audit failure');
        }
    });
    try {
        $this->postJson('/api/v1/quotations', ['definition' => quoteDefinition(), 'request_key' => (string) Str::uuid()])->assertServerError();
        $this->assertDatabaseCount('finance_quotations', 0);
        $this->assertDatabaseCount('finance_quote_sequences', 0);
    } finally {
        IdentityAuditEvent::flushEventListeners();
    }
});
test('disabled runtime denied browser shells and APIs without reading quotation tables', function () {
    config(['quotations.enabled' => false]);
    DB::enableQueryLog();
    DB::flushQueryLog();
    $this->getJson('/api/v1/quotations')->assertNotFound();
    $this->get('/quotations')->assertOk();
    expect(collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'finance_quotations')))->toHaveCount(0);
    DB::disableQueryLog();
});
test('all eight protected browser routes mount their application shell', function () {
    foreach (['/quotations', '/quotations/new', '/quotations/import', '/quotations/templates', '/quotations/templates/new', '/quotations/templates/'.Str::uuid().'/edit', '/quotations/'.Str::uuid(), '/quotations/'.Str::uuid().'/edit'] as $path) {
        $this->get($path)->assertOk()->assertSee('id="app"', false);
    }
});

function importQuoteFixture($test, string $name): array
{
    quoteImportReady($test);
    $file = UploadedFile::fake()->createWithContent($name, file_get_contents(base_path('tests/Fixtures/quotations/'.$name)));

    return $test->post('/api/v1/quotations/imports', ['file' => $file], ['Accept' => 'application/json'])->assertCreated()->json('data');
}
function quoteMapping(int $page = 1, string $property = 'client.name'): array
{
    return ['page' => $page, 'x' => 0.01, 'y' => 0.01, 'width' => 0.98, 'height' => 0.98, 'property' => $property, 'font' => 'Helvetica', 'font_size' => 12, 'color' => '#000000', 'align' => 'left', 'fit' => true, 'multiline' => true, 'custom_text' => ''];
}

test('local PDF import extracts text and form fields with private immutable sources', function () {
    $doc = importQuoteFixture($this, 'text-multipage.pdf');
    expect($doc['page_count'])->toBe(2)->and($doc['inspection']['text_available'])->toBeTrue()->and($doc['inspection']['suggestions'])->not->toBeEmpty();
    expect($doc)->not->toHaveKey('path');
    $this->get('/api/v1/quotations/documents/'.$doc['id'].'/original')->assertOk()->assertHeader('content-type', 'application/octet-stream');
    $this->get('/api/v1/quotations/documents/'.$doc['id'].'/preview?page=1')->assertOk()->assertHeader('content-type', 'image/png');
    $form = importQuoteFixture($this, 'fillable.pdf');
    expect($form['inspection']['fields'][0]['name'])->toBe('client_name')->and($form['inspection']['fields'][0]['value'])->toBe('OLD_FORM_CLIENT');
});
test('unsupported PDF imports reject safely without retained document records', function (string $file) {
    quoteImportReady($this);
    $upload = UploadedFile::fake()->createWithContent($file, file_get_contents(base_path('tests/Fixtures/quotations/'.$file)));
    $this->post('/api/v1/quotations/imports', ['file' => $upload], ['Accept' => 'application/json'])->assertUnprocessable();
    $this->assertDatabaseCount('finance_quote_documents', 0);
})->with(['malformed.pdf', 'encrypted.pdf', 'active.pdf', 'signature.pdf']);
test('safe static replacement removes recoverable old text and keeps the source unchanged', function () {
    $source = importQuoteFixture($this, 'text-multipage.pdf');
    $hash = $source['sha256'];
    $d = quoteDefinition(['pdf_mode' => 'mapped', 'source_document_id' => $source['id'], 'mappings' => [quoteMapping(1)], 'privacy_reviewed' => true, 'financial_reviewed' => true]);
    $q = newQuote($this, ['definition' => $d]);
    $this->get('/api/v1/quotations/'.$q['id'].'/pdf')->assertOk();
    $row = DB::table('finance_quote_documents')->where('kind', 'generated')->firstOrFail();
    $inspection = json_decode($row->inspection, true);
    $text = implode("\n", array_column($inspection['pages'], 'text'));
    expect($text)->not->toContain('PRIOR_PRIVATE_CLIENT_TOKEN')->toContain('Synthetic Quote Client');
    expect(file_get_contents(Storage::disk('local')->path($row->path)))->not->toContain('PRIOR_PRIVATE_CLIENT_TOKEN');
    $this->getJson('/api/v1/quotations/documents/'.$source['id'])->assertJsonPath('data.sha256', $hash);
});
test('fillable and rotated documents support normalized safe mapped copies', function (string $fixture) {
    $source = importQuoteFixture($this, $fixture);
    $q = newQuote($this, ['definition' => quoteDefinition(['pdf_mode' => 'mapped', 'source_document_id' => $source['id'], 'mappings' => [quoteMapping()]])]);
    $this->get('/api/v1/quotations/'.$q['id'].'/pdf')->assertOk();
    $row = DB::table('finance_quote_documents')->where('kind', 'generated')->firstOrFail();
    $text = implode("\n", array_column(json_decode($row->inspection, true)['pages'], 'text'));
    expect($text)->toContain('Synthetic Quote Client')->not->toContain('OLD_FORM_CLIENT')->not->toContain('ROTATED_PRIVATE_TOKEN');
})->with(['fillable.pdf', 'rotated.pdf']);
test('scanned sources use manual entry and immutable original attachment mode', function () {
    $source = importQuoteFixture($this, 'scanned.pdf');
    expect($source['inspection']['text_available'])->toBeFalse();
    $q = newQuote($this, ['definition' => quoteDefinition(['pdf_mode' => 'attachment', 'source_document_id' => $source['id'], 'privacy_reviewed' => true, 'financial_reviewed' => true])]);
    $this->get('/api/v1/quotations/'.$q['id'].'/pdf')->assertOk();
    $row = DB::table('finance_quote_documents')->where('kind', 'generated')->firstOrFail();
    expect($row->sha256)->toBe($source['sha256']);
});
test('mapped overflow and missing final review block document issuance', function () {
    $source = importQuoteFixture($this, 'text-multipage.pdf');
    $mapping = quoteMapping();
    $mapping['width'] = 0.01;
    $mapping['height'] = 0.01;
    $mapping['fit'] = false;
    $mapping['font_size'] = 48;
    $q = newQuote($this, ['definition' => quoteDefinition(['pdf_mode' => 'mapped', 'source_document_id' => $source['id'], 'mappings' => [$mapping]])]);
    $this->get('/api/v1/quotations/'.$q['id'].'/pdf')->assertUnprocessable();
    $this->postJson('/api/v1/quotations/'.$q['id'].'/transition', ['action' => 'send', 'expected_revision' => 1])->assertUnprocessable();
    $this->assertDatabaseCount('finance_quote_revisions', 0);
});
test('PDF templates create clean blank mapped backgrounds and immutable template versions', function () {
    $source = importQuoteFixture($this, 'text-multipage.pdf');
    $template = $this->postJson('/api/v1/quotations/templates', ['name' => 'Synthetic mapped template', 'kind' => 'pdf', 'privacy_reviewed' => true, 'definition' => quoteDefinition(['pdf_mode' => 'mapped', 'source_document_id' => $source['id'], 'mappings' => [quoteMapping()]])])->assertOk()->json('data');
    expect($template['definition']['source_document_id'])->not->toBe($source['id']);
    $row = DB::table('finance_quote_documents')->where('id', $template['definition']['source_document_id'])->firstOrFail();
    expect($row->kind)->toBe('template');
    $text = implode("\n", array_column(json_decode($row->inspection, true)['pages'], 'text'));
    expect($text)->not->toContain('PRIOR_PRIVATE_CLIENT_TOKEN');
});
test('bounded sandbox root listing does not permit unrelated file contents', function () {
    quoteImportReady($this);
    $base = sys_get_temp_dir().'/quote-sandbox-'.Str::uuid();
    mkdir($base, 0700);
    mkdir($base.'/allowed', 0700);
    file_put_contents($base.'/blocked.txt', 'SYNTHETIC_BLOCKED_CONTENT');
    try {
        $p = new Process(['/usr/bin/sandbox-exec', '-p', app(QuotationPdf::class)->sandboxProfile($base.'/allowed'), '/usr/bin/head', '-c', '100', $base.'/blocked.txt'], $base.'/allowed');
        $p->setTimeout(5);
        $p->run();
        expect($p->isSuccessful())->toBeFalse()->and($p->getOutput())->not->toContain('SYNTHETIC_BLOCKED_CONTENT');
    } finally {
        unlink($base.'/blocked.txt');
        rmdir($base.'/allowed');
        rmdir($base);
    }
});

test('linked Lead remains unchanged for drafts and moves through the authorized transition only on issue', function () {
    quotePdfReady($this);
    $lead = $this->postJson('/api/v1/leads', ['name' => 'Synthetic Quote Lead', 'phone' => '+15551234567', 'event_name' => 'Synthetic Event', 'currency' => 'INR', 'estimated_value' => '123.45', 'request_key' => (string) Str::uuid()])->assertCreated()->json('data.lead');
    $q = newQuote($this, ['lead_id' => $lead['id'], 'client_id' => null]);
    $this->assertDatabaseHas('crm_leads', ['id' => $lead['id'], 'stage' => 'new']);
    $this->getJson('/api/v1/quotations/prefill?lead_id='.$lead['id'])->assertOk()->assertJsonPath('data.lead.currency', 'INR');
    $this->postJson('/api/v1/quotations/'.$q['id'].'/transition', ['action' => 'send', 'expected_revision' => 1, 'update_lead' => true])->assertOk();
    $this->assertDatabaseHas('crm_leads', ['id' => $lead['id'], 'stage' => 'quoted']);
    $this->assertDatabaseCount('crm_clients', 0);
});
test('failed issuance audit rolls back frozen revisions and generated output', function () {
    quotePdfReady($this);
    $q = newQuote($this);
    IdentityAuditEvent::creating(static function ($event): void {
        if ($event->event === 'quotation.send') {
            throw new RuntimeException('Synthetic issue audit failure');
        }
    });
    try {
        $this->postJson('/api/v1/quotations/'.$q['id'].'/transition', ['action' => 'send', 'expected_revision' => 1])->assertServerError();
        $this->assertDatabaseCount('finance_quote_revisions', 0);
        $this->assertDatabaseCount('finance_quote_documents', 0);
        $this->assertDatabaseHas('finance_quotations', ['id' => $q['id'], 'status' => 'draft']);
        expect(Storage::disk('local')->allFiles('quotations'))->toBe([]);
    } finally {
        IdentityAuditEvent::flushEventListeners();
    }
});
test('expiry uses the agency-local date and refuses acceptance of an expired issued revision', function () {
    quotePdfReady($this);
    $this->travelTo(now()->setDate(2026, 12, 7)->startOfDay());
    $q = newQuote($this, ['definition' => quoteDefinition(['valid_until' => '2026-12-07'])]);
    $this->postJson('/api/v1/quotations/'.$q['id'].'/transition', ['action' => 'send', 'expected_revision' => 1])->assertOk();
    $this->travel(2)->days();
    $this->getJson('/api/v1/quotations/'.$q['id'])->assertJsonPath('data.effective_status', 'expired');
    $this->postJson('/api/v1/quotations/'.$q['id'].'/transition', ['action' => 'accept', 'expected_revision' => 2, 'issued_version' => 1])->assertConflict();
    $this->getJson('/api/v1/quotations?status=expired')->assertJsonPath('data.total', 1);
    $this->travelBack();
});
test('large quotation listing and summaries have bounded query counts and response sizes', function () {
    $q = newQuote($this);
    $metrics = [];
    foreach ([1, 201] as $size) {
        if ($size === 201) {
            $template = (array) DB::table('finance_quotations')->where('id', $q['id'])->first();
            $rows = [];
            for ($i = 0; $i < 200; $i++) {
                $rows[] = array_replace($template, ['id' => (string) Str::uuid(), 'request_key' => (string) Str::uuid(), 'number' => 'QT-SYNTHETIC-'.$i]);
            }DB::table('finance_quotations')->insert($rows);
        }
        DB::enableQueryLog();
        DB::flushQueryLog();
        $response = $this->getJson('/api/v1/quotations')->assertOk()->assertJsonPath('data.total', $size);
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();
        $metrics[$size] = ['queries' => $queries, 'bytes' => strlen($response->getContent())];
        expect(count($response->json('data.data')))->toBeLessThanOrEqual(20);
    }expect($metrics[201]['queries'])->toBe($metrics[1]['queries']);
    file_put_contents(sys_get_temp_dir().'/pixera-quotations-query-metrics.json', json_encode($metrics));
});
test('revoked membership and suspended agencies cannot read quotation or document endpoints', function () {
    newQuote($this);
    $this->quoteMember->update(['status' => 'removed']);
    $this->getJson('/api/v1/quotations')->assertForbidden();
    $this->getJson('/api/v1/quotations/documents/'.Str::uuid())->assertForbidden();
});

test('saved native templates generate an actual authorized PDF preview', function () {
    quotePdfReady($this);
    $template = $this->postJson('/api/v1/quotations/templates', ['name' => 'Synthetic preview template', 'kind' => 'native', 'privacy_reviewed' => true, 'definition' => quoteDefinition()])->assertOk()->json('data');
    $this->get('/api/v1/quotations/templates/'.$template['id'].'/pdf')->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->assertDatabaseCount('finance_quotations', 0);
});
test('configured list selectors are bounded and scoped and unavailable configuration stays explicit', function () {
    config(['identity.settings_configuration_enabled' => false]);
    $this->getJson('/api/v1/quotations/catalog?category=crew_roles')->assertOk()->assertJsonPath('data.available', false);
    $this->getJson('/api/v1/quotations/catalog?category=unsafe')->assertUnprocessable();
});

test('PDF review corrections persist independently with stale-review protection and unchanged original checksum', function () {
    $source = importQuoteFixture($this, 'text-multipage.pdf');
    $url = '/api/v1/quotations/documents/'.$source['id'].'/review';
    $body = ['expected_revision' => 0, 'review_values' => ['title' => 'Corrected synthetic proposal', 'currency' => 'INR', 'package_price' => '123.45', 'client_name' => 'Reviewed synthetic contact']];
    $this->postJson($url, $body)->assertOk()->assertJsonPath('data.inspection.reviewed_values.title', 'Corrected synthetic proposal')->assertJsonPath('data.status', 'reviewed')->assertJsonPath('data.sha256', $source['sha256']);
    $this->postJson($url, $body)->assertConflict();
    $this->getJson('/api/v1/quotations/documents/'.$source['id'])->assertJsonPath('data.inspection.review_revision', 1);
    $this->assertDatabaseCount('finance_quotations', 0);
    $this->assertDatabaseCount('crm_clients', 0);
});

test('package pricing does not require individual service quantities or rates', function () {
    $d = quoteDefinition(['services' => [['title' => 'Narrative package day', 'description' => 'Crew proposal only']]]);
    $q = newQuote($this, ['definition' => $d]);
    expect($q['total_minor'])->toBe(10000);
    $d['pricing_mode'] = 'lines';
    $this->patchJson('/api/v1/quotations/'.$q['id'], ['definition' => $d, 'client_id' => $q['client_id'], 'expected_revision' => 1])->assertUnprocessable()->assertJsonValidationErrors(['definition.services.0.quantity', 'definition.services.0.rate']);
});
