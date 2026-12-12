<?php

namespace App\Console\Commands;

use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantBackupRecovery;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

final class BackupTenantDatabase extends Command
{
    protected $signature = 'tenants:backup {agency : Explicit agency UUID}';

    protected $description = 'Create one private verified tenant database backup and matching media manifest';

    public function handle(TenantBackupRecovery $backups): int
    {
        if (! Str::isUuid($this->argument('agency'))) {
            return self::FAILURE;
        }
        try {
            $this->info('Private tenant backup: '.$backups->backup($this->argument('agency')));

            return self::SUCCESS;
        } catch (\Throwable) {
            $this->error('Tenant backup failed; no recovery point was accepted.');

            return self::FAILURE;
        }
    }
}
