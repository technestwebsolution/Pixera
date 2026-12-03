<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class AgencyRole extends Model
{
    use HasUuids;

    protected $fillable = ['agency_id', 'name', 'description', 'status', 'is_initial_admin'];

    protected function casts(): array
    {
        return ['is_initial_admin' => 'boolean'];
    }

    /** @return BelongsToMany<Permission, $this> */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'agency_role_permissions', 'role_id', 'permission_key')->withPivot('agency_id');
    }
}
