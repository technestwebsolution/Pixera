<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Contracts;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;

interface AgencyWorkspace
{
    /** @return list<array{id: string, name: string, membership: string}> */
    public function eligibleAgencies(int $principal): array;

    public function allows(MemberContext $context, string $permission): bool;

    public function isAdministrator(MemberContext $context): bool;

    /** @return list<string> Fresh, scoped presentation capabilities; not cached authority. */
    public function capabilities(MemberContext $context): array;

    /** @return array{workforce_enabled: bool, agency: array{id: string, name: string, timezone: string, logo_url: ?string}, roles: list<string>, capabilities: list<string>, onboarding: array{studio_created: bool}} */
    public function dashboard(MemberContext $context): array;
}
