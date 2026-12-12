<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Models;

use App\Modules\IdentityAndOrganizations\Services\Tenancy\UsesTenantConnection;
use Illuminate\Database\Eloquent\Model;

class AgencyWatermarkSettings extends Model
{
    use UsesTenantConnection;

    protected $table = 'agency_watermark_settings';

    protected $primaryKey = 'agency_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['mode', 'text', 'position', 'size_percent', 'opacity_percent', 'color'];

    protected function casts(): array
    {
        return ['revision' => 'integer', 'size_percent' => 'integer', 'opacity_percent' => 'integer'];
    }
}
