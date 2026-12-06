<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Resources;

use App\Modules\IdentityAndOrganizations\Models\Agency;
use App\Modules\IdentityAndOrganizations\Services\AgencyLogos;
use App\Modules\IdentityAndOrganizations\Services\AgencyPreferences;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Agency */
final class AgencySettingsResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, ...$this->resource->only(AgencyPreferences::FIELDS), 'logo_url' => AgencyLogos::url($this->resource)];
    }
}
