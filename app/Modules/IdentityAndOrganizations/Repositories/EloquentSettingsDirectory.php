<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Repositories;

use App\Modules\IdentityAndOrganizations\Contracts\SettingsDirectory;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Models\AgencySettings;
use App\Modules\IdentityAndOrganizations\Models\AgencyWatermarkSettings;
use App\Modules\IdentityAndOrganizations\Models\MasterListItem;
use App\Modules\IdentityAndOrganizations\Models\PersonalNotificationPreference;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final class EloquentSettingsDirectory implements SettingsDirectory
{
    public function brand(MemberContext $context): ?AgencySettings
    {
        return AgencySettings::where('agency_id', $context->agencyReference)->first();
    }

    public function watermark(MemberContext $context): ?AgencyWatermarkSettings
    {
        return AgencyWatermarkSettings::where('agency_id', $context->agencyReference)->first();
    }

    public function notifications(MemberContext $context): ?PersonalNotificationPreference
    {
        return PersonalNotificationPreference::where('user_id', $context->principalReference)->first();
    }

    public function masterItems(MemberContext $context, string $category, array $filters): LengthAwarePaginator
    {
        $query = MasterListItem::where('agency_id', $context->agencyReference)->where('category', $category);
        $query->when($filters['archived'] ?? false, fn ($q) => $q->whereNotNull('archived_at'), fn ($q) => $q->whereNull('archived_at'));
        if (! empty($filters['search'])) {
            $term = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower(trim($filters['search']))).'%';
            $query->where('normalized_name', 'like', $term);
        }

        return $query->orderBy('sort_order')->orderBy('id')->paginate($filters['per_page'] ?? 20);
    }
}
