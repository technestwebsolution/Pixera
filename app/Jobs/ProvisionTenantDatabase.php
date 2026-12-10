<?php

namespace App\Jobs;

use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantContext;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantProvisioning;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class ProvisionTenantDatabase implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 600;

    public array $backoff = [30, 120];

    public function __construct(public readonly string $tenantId)
    {
        $this->onConnection('database');
        $this->onQueue('tenant-provisioning');
    }

    public function handle(TenantProvisioning $provisioning, TenantContext $context): void
    {
        $context->clear();
        try {
            $provisioning->provision($this->tenantId);
        } finally {
            $context->clear();
        }
    }
}
