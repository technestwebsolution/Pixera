<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Contracts;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Models\AgencySettings;
use App\Modules\IdentityAndOrganizations\Models\AgencyWatermarkSettings;
use App\Modules\IdentityAndOrganizations\Models\PersonalNotificationPreference;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface SettingsDirectory
{
    public function brand(MemberContext $context): ?AgencySettings;

    public function watermark(MemberContext $context): ?AgencyWatermarkSettings;

    public function notifications(MemberContext $context): ?PersonalNotificationPreference;

    /** @param array{search?: ?string, archived?: ?bool, per_page?: int} $filters */
    public function masterItems(MemberContext $context, string $category, array $filters): LengthAwarePaginator;
}
