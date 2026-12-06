<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Resources;

use App\Modules\IdentityAndOrganizations\Models\AgencyMembership;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AgencyMembership
 */
final class EmployeeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'name' => $this->display_name ?? $this->user->name, 'email' => $this->user->email, 'contact_phone' => $this->contact_phone, 'status' => $this->status, 'onboarding_status' => $this->onboarding_status,
            'roles' => $this->roles->map(fn ($role) => ['id' => $role->id, 'name' => $role->name])->values()->all(),
            'invitation_status' => $this->latestInvitation?->status === 'pending' && $this->latestInvitation->expires_at->isPast() ? 'expired' : $this->latestInvitation?->status, 'joined_at' => $this->created_at?->toIso8601String()];
    }
}
