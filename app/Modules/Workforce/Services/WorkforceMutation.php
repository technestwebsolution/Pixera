<?php

declare(strict_types=1);

namespace App\Modules\Workforce\Services;

use App\Modules\IdentityAndOrganizations\Contracts\AgencyWorkspace;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\AgencyAudit;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase as DB;
use App\Modules\IdentityAndOrganizations\Services\WorkforceDirectory;
use Closure;

final class WorkforceMutation
{
    public function __construct(
        private readonly WorkforceDirectory $directory,
        private readonly AgencyWorkspace $workspace,
        private readonly AgencyAudit $audit,
    ) {}

    public function run(MemberContext $actor, string $permission, Closure $operation): mixed
    {
        return DB::transaction(function () use ($actor, $permission, $operation) {
            $agency = $this->directory->lockAgency($actor);
            abort_unless($this->workspace->allows($actor, $permission), 403);

            return $operation($agency->timezone ?? 'UTC');
        });
    }

    public function audit(MemberContext $actor, string $event, string $type, string $id): void
    {
        $this->audit->record($actor, 'workforce.'.$event, $type, $id);
    }
}
