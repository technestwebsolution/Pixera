<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Models;

use App\Modules\MediaAndGalleries\Support\UsesMediaTenantConnection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class AgencyFaceQuota extends Model
{
    use HasUuids;
    use UsesMediaTenantConnection;

    protected $table = 'agency_face_quotas';

    /** @var list<string> */
    protected $fillable = [
        'agency_id',
        'provider',
        'billing_period',
        'monthly_index_limit',
        'monthly_index_used',
        'monthly_search_limit',
        'monthly_search_used',
        'monthly_credit_limit',
        'monthly_credit_used',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'monthly_index_limit' => 'integer',
            'monthly_index_used' => 'integer',
            'monthly_search_limit' => 'integer',
            'monthly_search_used' => 'integer',
            'monthly_credit_limit' => 'integer',
            'monthly_credit_used' => 'integer',
        ];
    }
}
