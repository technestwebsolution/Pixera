<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Resources;

use App\Modules\IdentityAndOrganizations\Models\AgencyRole;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AgencyRole
 *
 * @property-read int|null $members_count
 */
final class AgencyRoleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'description' => $this->description, 'status' => $this->status, 'permission_keys' => $this->permissions->pluck('key')->values()->all(), 'members_count' => $this->members_count ?? 0];
    }
}
