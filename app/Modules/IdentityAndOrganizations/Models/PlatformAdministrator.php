<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Models;

use Illuminate\Database\Eloquent\Model;

final class PlatformAdministrator extends Model
{
    protected $guarded = ['*'];

    protected $hidden = ['id', 'user_id', 'status', 'provisioned_via', 'revoked_at', 'created_at', 'updated_at'];

    protected function casts(): array
    {
        return ['revoked_at' => 'immutable_datetime'];
    }
}
