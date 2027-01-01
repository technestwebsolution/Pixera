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

    protected $fillable = ['mode', 'text', 'font_style', 'position', 'size_percent', 'opacity_percent', 'color'];

    public static function supportsFontStyle(): bool
    {
        return ! config('tenancy.enabled') || config('tenancy.schema_version') >= 7;
    }

    protected function casts(): array
    {
        return ['revision' => 'integer', 'size_percent' => 'integer', 'opacity_percent' => 'integer'];
    }
}
