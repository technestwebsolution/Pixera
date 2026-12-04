<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property ?CarbonImmutable $expires_at
 * @property ?CarbonImmutable $completed_at
 */
final class FaceSearchSession extends Model
{
    use HasUuids;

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
        'index_generation',
        'lifecycle_generation',
        'idempotency_key',
        'status',
        'reason',
        'match_count',
        'expires_at',
        'completed_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'index_generation' => 'integer',
            'lifecycle_generation' => 'integer',
            'match_count' => 'integer',
            'expires_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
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
