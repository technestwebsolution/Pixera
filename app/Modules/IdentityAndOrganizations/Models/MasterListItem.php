<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Models;

use App\Modules\IdentityAndOrganizations\Services\Tenancy\UsesTenantConnection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class MasterListItem extends Model
{
    use HasUuids;
    use UsesTenantConnection;

    protected $table = 'agency_master_items';

    protected $primaryKey = 'id';

    protected $fillable = ['name', 'sort_order'];

    protected function casts(): array
    {
        return ['revision' => 'integer', 'sort_order' => 'integer', 'archived_at' => 'immutable_datetime'];
    }
}
