<?php

namespace App\Modules\Finance\Services;

use App\Modules\IdentityAndOrganizations\Contracts\AgencyWorkspace;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\LeadDirectory;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase;

final class CashBookAccess
{
    public function __construct(private AgencyWorkspace $workspace, private LeadDirectory $directory, private PaymentAccess $payments) {}

    public function authorize(MemberContext $actor, string $permission = 'cashbook.view'): void
    {
        abort_unless(config('cashbook.enabled') && config('identity.runtime_enabled') && config('identity.administration_enabled'), 404);
        $this->payments->assertTenantRuntime();
        abort_unless($this->workspace->allows($actor, 'cashbook.view') && $this->workspace->allows($actor, $permission), 403);
    }

    public function run(MemberContext $actor, string $permission, \Closure $operation): mixed
    {
        return TenantDatabase::transaction(function () use ($actor, $permission, $operation) {
            $this->directory->profile($actor, true);
            $this->authorize($actor, $permission);

            return $operation();
        });
    }
}
