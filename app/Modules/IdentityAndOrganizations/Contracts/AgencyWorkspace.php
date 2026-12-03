<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Contracts;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;

interface AgencyWorkspace
{
    /** @return list<array{id: string, name: string, membership: string}> */
    public function eligibleAgencies(int $principal): array;

    public function allows(MemberContext $context, string $permission): bool;

    /** @return array{agency: array{id: string, name: string}, roles: list<string>} */
    public function dashboard(MemberContext $context): array;
}
