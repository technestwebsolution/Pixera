<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Agency extends Model
{
    use HasUuids;

    protected $fillable = ['name', 'phone', 'status', 'contact_email', 'address_line_1', 'address_line_2', 'city', 'region', 'postal_code', 'country', 'timezone', 'currency'];

    /** @return HasMany<AgencyMembership, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(AgencyMembership::class);
    }
}
