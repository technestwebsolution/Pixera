<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Services;

final class PermissionCatalog
{
    public const VIEW_DASHBOARD = 'dashboard.view';

    /** @return array<string, string> */
    public static function all(): array
    {
        return [self::VIEW_DASHBOARD => 'View the selected agency dashboard'];
    }
}
