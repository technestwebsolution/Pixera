<?php

namespace App\Console\Commands;

use App\Modules\MediaAndGalleries\Services\MediaLegacyImport;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

final class ImportTenantMedia extends Command
{
    protected $signature = 'tenants:import-media {--agency= : Explicit verified agency UUID}';

    protected $description = 'Copy and fingerprint existing gallery records during controlled maintenance without deleting historical shared rows';

    public function handle(MediaLegacyImport $importer): int
    {
        $agency = $this->option('agency');
        if (! is_string($agency) || ! Str::isUuid($agency)) {
            $this->error('An explicit agency UUID is required.');

            return self::FAILURE;
        }
        try {
            $proof = $importer->import($agency);
            foreach ($proof as $table => $fingerprint) {
                $this->line($table.': '.$fingerprint['rows'].' rows; SHA-256 '.$fingerprint['sha256']);
            }
            $this->info('Media data and central resource routing verified; historical shared rows preserved.');

            return self::SUCCESS;
        } catch (\Throwable $error) {
            logger()->error('Tenant media import failed.', ['agency_id' => $agency, 'exception_type' => $error::class]);
            $this->error('Media import failed closed. Review the private operational log before retrying.');

            return self::FAILURE;
        }
    }
}
