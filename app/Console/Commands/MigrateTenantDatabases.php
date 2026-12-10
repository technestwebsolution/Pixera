<?php

namespace App\Console\Commands;

use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantBackupRecovery;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantMigrations;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantProvisioning;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class MigrateTenantDatabases extends Command
{
    protected $signature = 'tenants:migrate {--agency= : Explicit canary/target agency UUID} {--all : A bounded batch of ready tenants} {--limit=10 : Maximum tenants, 1–50} {--after= : Continue after a tenant UUID}';

    protected $description = 'Apply checked tenant migrations with individual maintenance and failure isolation';

    public function handle(TenantProvisioning $provisioning, TenantMigrations $migrations, TenantBackupRecovery $backups): int
    {
        $agency = $this->option('agency');
        $after = $this->option('after');
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT);
        if ((! $agency && ! $this->option('all')) || ($agency && ! Str::isUuid($agency)) || ($after && ! Str::isUuid($after)) || $limit < 1 || $limit > 50) {
            $this->error('Choose an explicit agency or bounded batch with valid identifiers.');

            return self::FAILURE;
        }
        $central = DB::connection(config('tenancy.central_connection'));
        $tenants = $central->table('tenant_databases')->where('status', 'ready')->when($agency, fn ($q) => $q->where('agency_id', $agency))
            ->when($after, fn ($q) => $q->where('id', '>', $after))->orderBy('id')->limit($limit)->get();
        $failed = false;
        foreach ($tenants as $tenant) {
            try {
                $backups->backup($tenant->agency_id);
            } catch (\Throwable) {
                $failed = true;
                $this->error('Tenant '.$tenant->id.': backup failed; migration was not started.');

                continue;
            }
            $claimed = $central->transaction(function () use ($central, $tenant): int {
                $central->table('agencies')->where('id', $tenant->agency_id)->lockForUpdate()->firstOrFail();

                return $central->table('tenant_databases')->where('id', $tenant->id)->where('status', 'ready')->update(['status' => 'maintenance', 'updated_at' => now()]);
            });
            if ($claimed !== 1) {
                $failed = true;

                continue;
            }
            try {
                $connection = $provisioning->operationalConnection(config('tenancy.provisioning.migrator_reference'), $tenant->database_name);
                $migrations->migrate($connection, $tenant);
                $tenant->schema_version = config('tenancy.schema_version');
                $provisioning->grantAndVerify($connection, $tenant);
                $central->table('tenant_databases')->where('id', $tenant->id)->update(['status' => 'ready', 'schema_version' => config('tenancy.schema_version'), 'migrated_at' => now(), 'updated_at' => now()]);
                $this->info('Tenant '.$tenant->id.': migration verified.');
            } catch (\Throwable) {
                $failed = true;
                $central->table('tenant_databases')->where('id', $tenant->id)->update(['status' => 'failed', 'failure_code' => 'migration_failed', 'updated_at' => now()]);
                $this->error('Tenant '.$tenant->id.': migration failed; other tenants were not rolled back.');
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
