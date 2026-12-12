<?php

namespace App\Console\Commands;

use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantBusinessAudit;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantProvisioning;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PublishTenantAudit extends Command
{
    protected $signature = 'tenants:audit-publish {agency : Explicit agency UUID}';

    protected $description = 'Idempotently publish one bounded batch of committed tenant audit projections';

    public function handle(TenantProvisioning $provisioning, TenantBusinessAudit $audit): int
    {
        if (! Str::isUuid($this->argument('agency'))) {
            return self::FAILURE;
        }
        $tenant = DB::connection(config('tenancy.central_connection'))->table('tenant_databases')->where('agency_id', $this->argument('agency'))->where('status', 'ready')->firstOrFail();
        try {
            $connection = $provisioning->operationalConnection(config('tenancy.provisioning.migrator_reference'), $tenant->database_name);
            $identity = $connection->query('SELECT agency_id,tenant_id,generation FROM public.tenant_identity WHERE id=1')->fetch(\PDO::FETCH_ASSOC);
            if ($identity['agency_id'] !== $tenant->agency_id || $identity['tenant_id'] !== $tenant->id || (int) $identity['generation'] !== (int) $tenant->generation) {
                throw new \RuntimeException('Tenant identity mismatch.');
            }
            $this->info('Published '.$audit->publish($connection, $tenant->agency_id).' committed audit projections.');

            return self::SUCCESS;
        } catch (\Throwable) {
            $this->error('Audit publication failed; committed tenant evidence remains available.');

            return self::FAILURE;
        }
    }
}
