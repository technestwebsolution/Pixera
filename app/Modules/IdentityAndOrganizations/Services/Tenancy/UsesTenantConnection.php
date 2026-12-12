<?php

namespace App\Modules\IdentityAndOrganizations\Services\Tenancy;

trait UsesTenantConnection
{
    public function getConnectionName(): ?string
    {
        if (! config('tenancy.enabled')) {
            return parent::getConnectionName();
        }

        return app(TenantContext::class)->connection()->getName();
    }
}
