<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class AgencyMembership extends Model
{
    use HasUuids;

    protected $fillable = ['agency_id', 'user_id', 'status', 'display_name', 'contact_phone', 'onboarding_status'];

    /** @return HasOne<AgencyInvitation, $this> */
    public function latestInvitation(): HasOne
    {
        return $this->hasOne(AgencyInvitation::class, 'membership_id')->latest('created_at');
    }

    /** @return BelongsTo<Agency, $this> */
    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsToMany<AgencyRole, $this> */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(AgencyRole::class, 'agency_membership_roles', 'membership_id', 'role_id')->withPivot('agency_id');
    }
}
