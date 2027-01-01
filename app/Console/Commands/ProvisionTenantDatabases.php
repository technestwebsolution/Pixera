<?php

namespace App\Console\Commands;

use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantProvisioning;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ProvisionTenantDatabases extends Command
{
    protected $signature = 'tenants:provision {--agency= : Explicit existing agency UUID} {--pending : Process durable pending/failed operations} {--limit=10 : Maximum operations, 1–50}';

    protected $description = 'Provision explicitly selected tenant databases using the restricted provisioning worker identity';

    public function handle(TenantProvisioning $provisioning): int
    {
        $agency = $this->option('agency');
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT);
        if ((! $agency && ! $this->option('pending')) || ($agency && ! Str::isUuid($agency)) || $limit < 1 || $limit > 50) {
            $this->error('Select an agency UUID or pending operations and a limit between 1 and 50.');

            return self::FAILURE;
        }
        if ($agency) {
            $ids = [$provisioning->reserve($agency)];
        } else {
            $ids = DB::connection(config('tenancy.central_connection'))->table('tenant_provisioning_operations')
                ->where('attempts', '<', 3)->where(function ($query): void {
                    $query->whereIn('status', ['pending', 'failed'])->orWhere(fn ($expired) => $expired->where('status', 'provisioning')->where('lease_expires_at', '<=', now()));
                })->orderBy('created_at')->orderBy('id')->limit($limit)->pluck('tenant_id');
        }
        $failed = false;
        foreach ($ids as $id) {
            try {
                $provisioning->provision($id, validatePending: app()->environment('production') && (bool) $this->option('pending') && ! $agency);
                $this->info('Tenant '.$id.': verified ready.');
            } catch (\Throwable) {
                $failed = true;
                $this->error('Tenant '.$id.': provisioning failed; inspect sanitized operation status.');
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
