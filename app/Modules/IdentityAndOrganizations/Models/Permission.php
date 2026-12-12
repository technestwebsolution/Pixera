<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Models;

use Illuminate\Database\Eloquent\Model;

class Permission extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'description'];

    public $timestamps = false;
}
