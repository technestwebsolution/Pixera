<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Resources;

use App\Modules\IdentityAndOrganizations\Models\Agency;
use App\Modules\IdentityAndOrganizations\Services\AgencyPreferences;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Agency */
final class PlatformAgencyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return (config('tenancy.enabled') ? ['tenant' => ($this->resource->getAttribute('tenant_status') ?? app(TenantStatus::class)->one($this->id))] : []) + ['id' => $this->id, 'status' => $this->status, 'created_at' => $this->created_at?->toIso8601String(), 'memberships_count' => $this->memberships_count, 'roles' => $this->resource->getAttribute('platform_roles'), 'agency_activity' => $this->resource->getAttribute('agency_activity'), 'recent_activity' => $this->resource->getAttribute('platform_activity')]
            + array_intersect_key($this->resource->getAttributes(), array_flip(AgencyPreferences::FIELDS));
    }
}
