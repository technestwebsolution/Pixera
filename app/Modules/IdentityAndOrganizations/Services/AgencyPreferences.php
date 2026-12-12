<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Services;

final class AgencyPreferences
{
    public const FIELDS = ['name', 'contact_email', 'phone', 'address_line_1', 'address_line_2', 'city', 'region', 'postal_code', 'country', 'timezone', 'currency'];

    /** India is the supported operating market. Historical records retain their stored currency. */
    public const CURRENCIES = ['INR'];
}
