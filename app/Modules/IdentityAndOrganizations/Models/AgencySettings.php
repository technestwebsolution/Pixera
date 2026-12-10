<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Models;

use App\Modules\IdentityAndOrganizations\Services\Tenancy\UsesTenantConnection;
use Illuminate\Database\Eloquent\Model;

class AgencySettings extends Model
{
    use UsesTenantConnection;

    protected $table = 'agency_settings';

    protected $primaryKey = 'agency_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['whatsapp_phone', 'instagram_username', 'client_brand_color', 'short_description', 'about_us', 'show_deliverable_deadlines', 'shift_start', 'shift_end', 'office_location'];

    protected $hidden = ['cover_path'];

    protected function casts(): array
    {
        return ['revision' => 'integer', 'show_deliverable_deadlines' => 'boolean'];
    }
}
