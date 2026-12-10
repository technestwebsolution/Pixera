<?php

namespace App\Console\Commands;

use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantBackupRecovery;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

final class RestoreTenantDatabase extends Command
{
    protected $signature = 'tenants:restore {agency : Explicit agency UUID} {backup : Private backup UUID} {--activate : Switch only if no newer business writes exist} {--expected-generation= : Required current generation for activation}';

    protected $description = 'Restore into a new isolated database and verify data/media before an optional fenced cutover';

    public function handle(TenantBackupRecovery $backups): int
    {
        if (! Str::isUuid($this->argument('agency')) || ! Str::isUuid($this->argument('backup'))) {
            return self::FAILURE;
        }
        $generation = $this->option('expected-generation');
        if ($this->option('activate') && (! ctype_digit((string) $generation) || (int) $generation < 1)) {
            return self::FAILURE;
        }
        try {
            $result = $backups->restore($this->argument('agency'), $this->argument('backup'), (bool) $this->option('activate'), $generation === null ? null : (int) $generation);
            $this->info($result['activated'] ? 'Verified restoration activated with a new recovery generation.' : 'Verified isolated restoration completed; current tenant mapping unchanged.');

            return self::SUCCESS;
        } catch (\Throwable) {
            $this->error('Tenant recovery failed closed; inspect tenant availability and private evidence.');

            return self::FAILURE;
        }
    }
}
