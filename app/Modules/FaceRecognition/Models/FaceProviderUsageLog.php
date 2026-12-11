<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Models;

use App\Modules\MediaAndGalleries\Support\UsesMediaTenantConnection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class FaceProviderUsageLog extends Model
{
    use HasUuids;
    use UsesMediaTenantConnection;

    protected $table = 'face_provider_usage_logs';

    /** @var list<string> */
    protected $fillable = [
        'agency_id',
        'gallery_id',
        'provider',
        'provider_account_namespace',
        'operation_type',
        'idempotency_key',
        'credits_used',
        'credits_reserved',
        'estimated_micro_usd',
        'http_status_band',
        'usage_state',
        'operation_phase',
        'billing_period',
        'pricing_version',
        'provider_credits_remaining',
        'attempts',
        'recorded_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'credits_used' => 'integer',
            'credits_reserved' => 'integer',
            'estimated_micro_usd' => 'integer',
            'provider_credits_remaining' => 'integer',
            'attempts' => 'integer',
            'recorded_at' => 'immutable_datetime',
        ];
    }
}
