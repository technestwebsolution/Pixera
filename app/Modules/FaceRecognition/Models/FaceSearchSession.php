<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Models;

use App\Modules\MediaAndGalleries\Support\UsesMediaTenantConnection;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property ?array<string, int|float> $timing_metrics
 * @property ?CarbonImmutable $execution_lease_expires_at
 * @property ?CarbonImmutable $expires_at
 * @property ?CarbonImmutable $completed_at
 * @property ?CarbonImmutable $cancelled_at
 */
final class FaceSearchSession extends Model
{
    use HasUuids;
    use UsesMediaTenantConnection;

    protected $table = 'face_search_sessions';

    /** @var list<string> */
    protected $fillable = [
        'agency_id',
        'gallery_id',
        'subject_id',
        'grant_id',
        'consent_id',
        'collection_id',
        'temporary_selfie_id',
        'provider',
        'provider_account_namespace',
        'model_version',
        'threshold_config_version',
        'threshold_used',
        'index_generation',
        'lifecycle_generation',
        'idempotency_key',
        'selfie_digest',
        'status',
        'execution_phase',
        'reason',
        'match_count',
        'usage_status',
        'execution_claim_token',
        'execution_claim_generation',
        'execution_claimed_by',
        'execution_lease_expires_at',
        'provider_truncated',
        'timing_metrics',
        'expires_at',
        'completed_at',
        'cancelled_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'threshold_used' => 'float',
            'index_generation' => 'integer',
            'lifecycle_generation' => 'integer',
            'match_count' => 'integer',
            'execution_claim_generation' => 'integer',
            'execution_lease_expires_at' => 'immutable_datetime',
            'provider_truncated' => 'boolean',
            'timing_metrics' => 'array',
            'expires_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
        ];
    }

    public function collection(): BelongsTo
    {
        return $this->belongsTo(FaceCollection::class, 'collection_id');
    }

    public function consent(): BelongsTo
    {
        return $this->belongsTo(BiometricConsent::class, 'consent_id');
    }

    public function matches(): HasMany
    {
        return $this->hasMany(FaceSearchMatch::class, 'search_session_id');
    }
}
