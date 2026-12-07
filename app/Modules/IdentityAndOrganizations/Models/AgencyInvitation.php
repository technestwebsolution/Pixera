<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property CarbonImmutable $expires_at
 * @property ?CarbonImmutable $accepted_at
 * @property ?CarbonImmutable $revoked_at
 */
class AgencyInvitation extends Model
{
    use HasUuids;

    protected $fillable = ['agency_id', 'inviter_user_id', 'inviter_membership_id', 'intended_user_id', 'membership_id', 'recipient_name', 'recipient_email', 'contact_phone', 'onboarding_kind', 'status', 'token_hash', 'permission_snapshot', 'delivery_status', 'expires_at', 'accepted_at', 'revoked_at', 'local_proof_authorized_at', 'token_purpose', 'authority_hash', 'transport_accepted_at'];

    protected $hidden = ['token_hash', 'authority_hash', 'permission_snapshot', 'local_proof_authorized_at'];

    /**
     * @return array{permission_snapshot: 'array', expires_at: 'immutable_datetime', accepted_at: 'immutable_datetime', transport_accepted_at: 'immutable_datetime', revoked_at: 'immutable_datetime', local_proof_authorized_at: 'immutable_datetime'}
     */
    protected function casts(): array
    {
        return ['permission_snapshot' => 'array', 'expires_at' => 'immutable_datetime', 'accepted_at' => 'immutable_datetime',
            'transport_accepted_at' => 'immutable_datetime', 'revoked_at' => 'immutable_datetime', 'local_proof_authorized_at' => 'immutable_datetime'];
    }

    /** @return BelongsToMany<AgencyRole, $this> */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(AgencyRole::class, 'agency_invitation_roles', 'invitation_id', 'role_id')->withPivot('agency_id');
    }
}
