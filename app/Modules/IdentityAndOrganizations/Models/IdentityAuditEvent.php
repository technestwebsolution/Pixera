<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class IdentityAuditEvent extends Model
{
    use HasUuids;

    protected $fillable = ['agency_id', 'actor_user_id', 'event'];
}
