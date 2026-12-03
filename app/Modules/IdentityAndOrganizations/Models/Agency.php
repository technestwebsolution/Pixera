<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Agency extends Model
{
    use HasUuids;

    protected $fillable = ['name', 'phone', 'status'];

    /** @return HasMany<AgencyMembership, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(AgencyMembership::class);
    }
}
