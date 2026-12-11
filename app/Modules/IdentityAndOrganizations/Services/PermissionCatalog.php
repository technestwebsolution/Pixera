<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Services;

use App\Modules\Bookings\Services\BookingPermissions;
use App\Modules\CRM\Services\ClientPermissions;
use App\Modules\CRM\Services\LeadPermissions;
use App\Modules\Finance\Services\CashBookPermissions;
use App\Modules\Finance\Services\PaymentPermissions;
use App\Modules\Finance\Services\QuotationPermissions;
use App\Modules\Workforce\Services\TaskAccess;
use App\Modules\Workforce\Services\WorkforcePermissions;

final class PermissionCatalog
{
    public const VIEW_DASHBOARD = 'dashboard.view';

    /** Agency capabilities only; no platform capability belongs in this catalog. @return array<string, string> */
    public static function all(): array
    {
        return [...self::core(), ...(config('tasks.enabled') ? TaskAccess::PERMISSIONS : []), ...(config('cashbook.enabled') ? CashBookPermissions::ALL : []), ...(config('payments.enabled') ? PaymentPermissions::ALL : []), ...(config('bookings.enabled') ? BookingPermissions::ALL : []), ...(config('quotations.enabled') ? QuotationPermissions::ALL : []), ...(config('clients.enabled') ? ClientPermissions::ALL : []), ...(config('workforce.enabled') ? WorkforcePermissions::ALL : []), ...(config('leads.enabled') ? LeadPermissions::ALL : [])];
    }

    private static function core(): array
    {
        return [self::VIEW_DASHBOARD => 'View dashboard',
            'agency.settings.view' => 'View agency settings', 'agency.settings.update' => 'Update agency settings and logo',
            'employees.view' => 'View employees', 'employees.create' => 'Create pending employee accounts',
            'employees.invite' => 'Manage employee invitations', 'employees.update' => 'Update and activate memberships',
            'employees.deactivate' => 'Deactivate memberships', 'roles.view' => 'View roles and permission catalog',
            'roles.create' => 'Create roles', 'roles.update' => 'Update roles and permissions',
            'roles.delete' => 'Delete unused roles', 'roles.assign' => 'Assign membership roles', 'audit.view' => 'View agency audit events'];
    }

    /** The continuity administrator must be able to preserve/delegate every implemented agency capability. @return list<string> */
    public static function critical(): array
    {
        return array_keys(self::core());
    }
}
