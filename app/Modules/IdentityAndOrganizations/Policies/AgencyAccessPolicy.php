<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Policies;

use App\Models\User;
use App\Modules\IdentityAndOrganizations\Contracts\AgencyWorkspace;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\PermissionCatalog;

final class AgencyAccessPolicy
{
    public function __construct(private readonly AgencyWorkspace $workspace) {}

    public function viewDashboard(User $user, MemberContext $context): bool
    {
        return $user->getAuthIdentifier() === $context->principalReference && $this->workspace->allows($context, PermissionCatalog::VIEW_DASHBOARD);
    }
}
