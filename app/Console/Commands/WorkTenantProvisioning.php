<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

final class WorkTenantProvisioning extends Command
{
    protected $signature = 'tenants:work {--once : Process one bounded batch and exit}';

    protected $description = 'Restricted provisioning worker with durable pending-operation recovery';

    public function handle(): int
    {
        if (! config('tenancy.provisioning.enabled')) {
            $this->error('Use the private tenant operator entry point.');

            return self::FAILURE;
        }
        do {
            $this->call('tenants:provision', ['--pending' => true, '--limit' => 10]);
            if (! app()->environment('production')) {
                $this->call('queue:work', ['connection' => 'database', '--queue' => 'tenant-provisioning', '--stop-when-empty' => true, '--tries' => 3, '--timeout' => 600]);
            }
            if ($this->option('once')) {
                break;
            }
            sleep(2);
        } while (true);

        return self::SUCCESS;
    }
}
