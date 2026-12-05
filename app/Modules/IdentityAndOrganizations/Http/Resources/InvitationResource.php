<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Resources;

use App\Modules\IdentityAndOrganizations\Models\AgencyInvitation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AgencyInvitation */
final class InvitationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'recipient_name' => $this->recipient_name, 'recipient_email' => $this->recipient_email, 'onboarding_kind' => $this->onboarding_kind,
            'status' => $this->status === 'pending' && $this->expires_at->isPast() ? 'expired' : $this->status, 'delivery_status' => $this->delivery_status, 'acceptance_available' => config('identity.lifecycle_enabled') === true && config('identity.email_link_proof_approved') === true && $this->status === 'pending' && ! $this->expires_at->isPast() && $this->delivery_status === 'transport_accepted',
            'roles' => $this->roles->map(fn ($role) => ['id' => $role->id, 'name' => $role->name])->values()->all(),
            'created_at' => $this->created_at?->toIso8601String(), 'expires_at' => $this->expires_at->toIso8601String(), 'accepted_at' => $this->accepted_at?->toIso8601String(), 'revoked_at' => $this->revoked_at?->toIso8601String()];
    }
}
