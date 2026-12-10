<?php

namespace App\Modules\Finance\Services;

use App\Modules\IdentityAndOrganizations\Contracts\AgencyWorkspace;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\AgencyAudit;
use App\Modules\IdentityAndOrganizations\Services\LeadDirectory;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase as DB;
use Illuminate\Support\Str;

final class PaymentAccess
{
    public function __construct(private AgencyWorkspace $workspace, private LeadDirectory $directory, private AgencyAudit $audit) {}

    public function assertTenantRuntime(): void
    {
        $isolatedSqlite = app()->environment('testing') && config('database.default') === 'sqlite' && config('database.connections.sqlite.database') === ':memory:';
        abort_unless(config('tenancy.enabled') || $isolatedSqlite, 503, 'Payments requires the dedicated studio database runtime.');
    }

    public function authorize(MemberContext $actor, string $permission = 'payments.view'): void
    {
        abort_unless(config('payments.enabled') && config('identity.runtime_enabled') && config('identity.administration_enabled'), 404);
        $this->assertTenantRuntime();
        abort_unless($this->workspace->allows($actor, 'payments.view') && $this->workspace->allows($actor, $permission), 403);
    }

    public function run(MemberContext $actor, string $permission, \Closure $operation): mixed
    {
        return DB::transaction(function () use ($actor, $permission, $operation) {
            $this->directory->profile($actor, true);
            $this->authorize($actor, $permission);

            return $operation();
        });
    }

    public function record(MemberContext $actor, string $event, string $id, array $data): void
    {
        $this->audit->record($actor, 'payment.'.$event, 'payment', $id, $data);
        $this->outbox($actor->agencyReference, 'payment.'.$event, $id, $data);
    }

    public function outbox(string $agency, string $event, string $key, array $data): void
    {
        DB::table('finance_payment_outbox')->insertOrIgnore(['id' => (string) Str::uuid(), 'agency_id' => $agency, 'event_key' => $event.':'.$key, 'event_name' => $event, 'payload' => json_encode($data, JSON_THROW_ON_ERROR), 'occurred_at' => now('UTC')]);
    }
}
