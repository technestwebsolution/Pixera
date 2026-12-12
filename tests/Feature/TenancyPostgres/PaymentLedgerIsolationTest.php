<?php

use App\Modules\Bookings\Services\ProjectCreation;
use App\Modules\Bookings\Services\ProjectLifecycle;
use App\Modules\CRM\Services\ClientWrites;
use App\Modules\Finance\Repositories\CashBookRecords;
use App\Modules\Finance\Services\ExpenseDocuments;
use App\Modules\Finance\Services\ExpensePosting;
use App\Modules\Finance\Services\PaymentObligations;
use App\Modules\Finance\Services\PaymentPosting;
use App\Modules\Finance\Services\PaymentReceipts;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantBackupRecovery;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantContext;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantMigrations;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantProvisioning;
use App\Modules\Workforce\Repositories\TaskRecords;
use App\Modules\Workforce\Services\TaskDocuments;
use App\Modules\Workforce\Services\TaskWrites;
use Illuminate\Database\QueryException;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

afterEach(fn () => app(TenantContext::class)->clear());
function pgPaymentEvent(): array
{
    [$actor,$tenant] = tenantTestAgency();
    app(TenantContext::class)->select($actor);
    $client = app(ClientWrites::class)->create($actor, ['name' => 'Synthetic isolated payment client', 'request_key' => (string) Str::uuid()]);
    $definition = tenantTestQuotationDefinition();
    $definition['payments'][0]['due_date'] = now()->subDay()->toDateString();
    $event = app(ProjectCreation::class)->create($actor, ['title' => 'Synthetic financial Event', 'client_id' => $client, 'request_key' => (string) Str::uuid(), 'pricing' => $definition, 'shoots' => [['title' => 'Synthetic shoot', 'starts_at' => '2035-01-01T09:00:00Z', 'ends_at' => '2035-01-01T10:00:00Z', 'timezone' => 'UTC']]]);
    app(ProjectLifecycle::class)->transition($actor, $event, ['status' => 'confirmed', 'expected_revision' => 1]);

    return [$actor, $tenant, $client, $event];
}
function pgPaymentOperation($actor, string $client, string $event, string $amount, ?string $key = null): array
{
    return ['operation' => 'payment', 'principal' => $actor->principalReference, 'agency' => $actor->agencyReference, 'membership' => $actor->membershipReference, 'payload' => ['client_id' => $client, 'event_id' => $event, 'amount' => $amount, 'method' => 'cash', 'payment_date' => now()->toDateString(), 'request_key' => $key ?? (string) Str::uuid(), 'generate_receipt' => true]];
}
it('serializes competing real PostgreSQL collections and cannot overpay', function () {
    [$actor,$tenant,$client,$event] = pgPaymentEvent();
    $operations = [pgPaymentOperation($actor, $client, $event, '60.00'), pgPaymentOperation($actor, $client, $event, '60.00')];
    app(TenantContext::class)->clear();
    $results = tenantTestConcurrent($operations);
    $statuses = array_column($results, 'status');
    sort($statuses);
    expect($statuses)->toBe([200, 409]);
    app(TenantContext::class)->select($actor);
    expect(app(PaymentObligations::class)->event($actor, $event)['obligation']['received_minor'])->toBe(6000);
    expect(TenantDatabase::table('finance_payments')->count())->toBe(1);
});
it('deduplicates simultaneous retries and preserves immutable payment and receipt rows', function () {
    [$actor,$tenant,$client,$event] = pgPaymentEvent();
    $operation = pgPaymentOperation($actor, $client, $event, '25.00');
    app(TenantContext::class)->clear();
    $results = tenantTestConcurrent([$operation, $operation]);
    expect(array_column($results, 'status'))->toBe([200, 200])->and($results[0]['id'])->toBe($results[1]['id']);
    app(TenantContext::class)->select($actor);
    expect(TenantDatabase::table('finance_payment_receipts')->count())->toBe(1);
    expect(fn () => TenantDatabase::table('finance_payments')->where('id', $results[0]['id'])->update(['amount_minor' => 1]))->toThrow(QueryException::class);
    expect(fn () => TenantDatabase::table('finance_payment_receipts')->delete())->toThrow(QueryException::class);
});
it('prevents concurrent refunds exceeding the remaining original collection', function () {
    [$actor,$tenant,$client,$event] = pgPaymentEvent();
    $payment = app(PaymentPosting::class)->post($actor, pgPaymentOperation($actor, $client, $event, '100.00')['payload'])['payment']['id'];
    $ops = [];
    foreach ([1, 2] as $i) {
        $ops[] = ['operation' => 'payment_adjust', 'principal' => $actor->principalReference, 'agency' => $actor->agencyReference, 'membership' => $actor->membershipReference, 'payment' => $payment, 'payload' => ['kind' => 'refund', 'amount' => '60.00', 'payment_date' => now()->toDateString(), 'reason' => 'Synthetic refund already performed', 'request_key' => (string) Str::uuid()]];
    }
    app(TenantContext::class)->clear();
    $results = tenantTestConcurrent($ops);
    $statuses = array_column($results, 'status');
    sort($statuses);
    expect($statuses)->toBe([200, 409]);
    app(TenantContext::class)->select($actor);
    expect(app(PaymentObligations::class)->event($actor, $event)['obligation']['received_minor'])->toBe(4000);
});
it('denies cross-tenant financial records receipts and forged allocation parents', function () {
    [$actor,$tenant,$client,$event] = pgPaymentEvent();
    $posted = app(PaymentPosting::class)->post($actor, pgPaymentOperation($actor, $client, $event, '25.00')['payload']);
    $receipt = $posted['receipt']['id'];
    [$other,$second,$otherClient,$otherEvent] = pgPaymentEvent();
    expect(fn () => app(PaymentReceipts::class)->snapshot($other, $receipt))->toThrow(RecordNotFoundException::class);
    $input = pgPaymentOperation($other, $otherClient, $event, '10.00')['payload'];
    expect(fn () => app(PaymentPosting::class)->post($other, $input))->toThrow(RecordNotFoundException::class);
    expect(TenantDatabase::table('finance_payments')->count())->toBe(0);
    app(TenantContext::class)->clear();
    app(TenantContext::class)->select($actor);
    expect(TenantDatabase::table('finance_payments')->count())->toBe(1);
});
it('upgrades a version one tenant without editing its applied schema or existing records', function () {
    config(['tenancy.schema_version' => 1]);
    [$actor,$tenant] = tenantTestAgency();
    $owner = app(TenantProvisioning::class)->operationalConnection(config('tenancy.provisioning.migrator_reference'), $tenant->database_name);
    $hash = $owner->query('SELECT checksum FROM tenant_migrations WHERE version=1')->fetchColumn();
    $before = $owner->query('SELECT row_to_json(t)::text FROM agency_settings t')->fetchColumn();
    config(['tenancy.schema_version' => 2]);
    app(TenantMigrations::class)->migrate($owner, $tenant);
    $tenant->schema_version = 2;
    app(TenantProvisioning::class)->grantAndVerify($owner, $tenant);
    expect($owner->query('SELECT checksum FROM tenant_migrations WHERE version=1')->fetchColumn())->toBe($hash)->and($owner->query('SELECT row_to_json(t)::text FROM agency_settings t')->fetchColumn())->toBe($before)->and($owner->query('SELECT count(*) FROM tenant_migrations')->fetchColumn())->toBe(2);
    $owner->exec("UPDATE tenant_migrations SET checksum=repeat('0',64) WHERE version=2");
    expect(fn () => app(TenantMigrations::class)->migrate($owner, $tenant))->toThrow(RuntimeException::class);
});

it('rehearses restoration of financial balances immutable receipt snapshots and matching private PDF bytes', function () {
    [$actor,$tenant,$client,$event] = pgPaymentEvent();
    $posted = app(PaymentPosting::class)->post($actor, pgPaymentOperation($actor, $client, $event, '25.00')['payload']);
    $file = app(PaymentReceipts::class)->download($actor, $posted['receipt']['id']);
    $sha = hash_file('sha256', $file);
    app(PaymentPosting::class)->adjust($actor, $posted['payment']['id'], ['request_key' => (string) Str::uuid(), 'kind' => 'refund', 'amount' => '10.00', 'payment_date' => now()->toDateString(), 'reason' => 'Synthetic refund already performed']);
    app(TenantContext::class)->clear();
    $service = app(TenantBackupRecovery::class);
    $backup = $service->backup($actor->agencyReference);
    $restored = $service->restore($actor->agencyReference, $backup);
    $pdo = app(TenantProvisioning::class)->operationalConnection(config('tenancy.provisioning.migrator_reference'), $restored['database']);
    expect($restored['activated'])->toBeFalse()->and((int) $pdo->query('SELECT SUM(signed_minor) FROM finance_payments')->fetchColumn())->toBe(1500)->and((int) $pdo->query('SELECT SUM(amount_minor) FROM finance_payment_allocations')->fetchColumn())->toBe(1500);
    $snapshot = json_decode($pdo->query('SELECT snapshot FROM finance_payment_receipts')->fetchColumn(), true);
    expect($snapshot['remaining_minor'])->toBe(7500)->and((int) $pdo->query('SELECT next_number FROM finance_receipt_sequences')->fetchColumn())->toBe(2)->and($pdo->query('SELECT sha256 FROM finance_payment_documents')->fetchColumn())->toBe($sha)->and(hash_file('sha256', $file))->toBe($sha);
    expect(DB::table('tenant_databases')->where('id', $tenant->id)->value('database_name'))->toBe($tenant->database_name);
});

it('keeps schema three Cash Book expenses immutable and isolated between real tenant databases', function () {
    config(['tenancy.schema_version' => 3, 'cashbook.enabled' => true]);
    [$a, $one] = tenantTestAgency();
    [$b, $two] = tenantTestAgency();
    app(TenantContext::class)->select($a);
    $row = app(ExpensePosting::class)->post($a, ['request_key' => (string) Str::uuid(), 'amount' => '12.50', 'currency' => 'INR', 'expense_date' => now()->toDateString(), 'method' => 'cash', 'category' => 'travel', 'payee' => 'Synthetic PostgreSQL expense']);
    app(ExpenseDocuments::class)->upload($a, $row['id'], UploadedFile::fake()->image('synthetic-expense.png'));
    expect($one->schema_version)->toBe(3);
    expect(fn () => TenantDatabase::table('finance_expenses')->where('id', $row['id'])->update(['amount_minor' => 1]))->toThrow(QueryException::class);
    expect(fn () => TenantDatabase::table('finance_expenses')->delete())->toThrow(QueryException::class);
    $backup = app(TenantBackupRecovery::class)->backup($a->agencyReference);
    $restored = app(TenantBackupRecovery::class)->restore($a->agencyReference, $backup);
    expect($restored['activated'])->toBeFalse();
    app(TenantContext::class)->clear();
    app(TenantContext::class)->select($b);
    expect(TenantDatabase::table('finance_expenses')->count())->toBe(0);
    expect(fn () => app(CashBookRecords::class)->expense($b, $row['id']))->toThrow(RecordNotFoundException::class);
    app(TenantContext::class)->clear();
});

it('isolates schema four Tasks and restores completed private photographs and immutable history', function () {
    config(['tenancy.schema_version' => 4, 'tasks.enabled' => true]);
    [$a, $one] = tenantTestAgency();
    [$b, $two] = tenantTestAgency();
    app(TenantContext::class)->select($a);
    $writes = app(TaskWrites::class);
    $task = $writes->create($a, ['request_key' => (string) Str::uuid(), 'title' => 'Synthetic PostgreSQL task', 'description' => 'Synthetic completed photographs', 'deadline' => now()->toDateString(), 'priority' => 'normal', 'assigned_membership_id' => $a->membershipReference]);
    app(TenantContext::class)->clear();
    $operation = ['operation' => 'task_transition', 'principal' => $a->principalReference, 'agency' => $a->agencyReference, 'membership' => $a->membershipReference, 'task' => $task->id, 'payload' => ['action' => 'start', 'expected_revision' => 1]];
    $statuses = array_column(tenantTestConcurrent([$operation, $operation]), 'status');
    sort($statuses);
    expect($statuses)->toBe([200, 409]);
    app(TenantContext::class)->select($a);
    app(TaskDocuments::class)->upload($a, $task->id, UploadedFile::fake()->image('synthetic-task.png'), 2);
    $writes->transition($a, $task->id, ['action' => 'submit', 'expected_revision' => 3]);
    $writes->transition($a, $task->id, ['action' => 'approve', 'expected_revision' => 4]);
    expect($one->schema_version)->toBe(4);
    expect(fn () => TenantDatabase::table('workforce_task_history')->delete())->toThrow(QueryException::class);
    expect(fn () => TenantDatabase::table('workforce_task_documents')->update(['mime' => 'text/html']))->toThrow(QueryException::class);
    expect(fn () => TenantDatabase::table('workforce_tasks')->delete())->toThrow(QueryException::class);
    $service = app(TenantBackupRecovery::class);
    $backup = $service->backup($a->agencyReference);
    $restored = $service->restore($a->agencyReference, $backup);
    expect($restored['activated'])->toBeFalse();
    $pdo = app(TenantProvisioning::class)->operationalConnection(config('tenancy.provisioning.migrator_reference'), $restored['database']);
    expect($pdo->query('SELECT status FROM workforce_tasks')->fetchColumn())->toBe('approved');
    expect((int) $pdo->query('SELECT count(*) FROM workforce_task_documents')->fetchColumn())->toBe(1);
    app(TenantContext::class)->clear();
    app(TenantContext::class)->select($b);
    expect(TenantDatabase::table('workforce_tasks')->count())->toBe(0);
    expect(fn () => app(TaskRecords::class)->find($b, $task->id))->toThrow(RecordNotFoundException::class);
});
