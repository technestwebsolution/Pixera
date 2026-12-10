<?php

namespace App\Console\Commands;

use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantLegacyImport;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

final class ImportLegacyTenantData extends Command
{
    protected $signature = 'tenants:import-legacy {agency : Explicit agency UUID}';

    protected $description = 'Copy and fingerprint legacy business records into a verified unused tenant during maintenance';

    public function handle(TenantLegacyImport $import): int
    {
        if (! Str::isUuid($this->argument('agency'))) {
            return self::FAILURE;
        }
        try {
            $proof = $import->import($this->argument('agency'));
            $this->info('Verified '.count($proof).' business/audit tables; original central records were preserved.');

            return self::SUCCESS;
        } catch (\Throwable) {
            $this->error('Legacy import failed closed. Original data remains; review the tenant before retrying.');

            return self::FAILURE;
        }
    }
}
