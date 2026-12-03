<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Services;

final class PlatformPermissionCatalog
{
    public static function all(): array
    {
        return ['platform.dashboard.view', 'platform.agencies.view', 'platform.agencies.update',
            'platform.agencies.suspend', 'platform.agencies.reactivate', 'platform.memberships.view',
            'platform.memberships.update', 'platform.memberships.status', 'platform.memberships.roles',
            'platform.audit.view', 'platform.settings.view', 'platform.settings.update'];
    }
}
