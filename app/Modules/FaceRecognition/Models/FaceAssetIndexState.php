<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Models;

use App\Modules\MediaAndGalleries\Support\UsesMediaTenantConnection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class FaceAssetIndexState extends Model
{
    use HasUuids;
    use UsesMediaTenantConnection;

    protected $table = 'face_asset_index_states';

    /** @var list<string> */
    protected $fillable = [
        'agency_id',
        'gallery_id',
        'collection_id',
        'gallery_asset_id',
        'asset_version',
        'provider',
        'provider_account_namespace',
        'index_generation',
        'provider_photo_id',
        'operation_id',
        'idempotency_key',
        'status',
        'faces_detected_count',
        'indexed_face_count',
        'rejected_face_count',
        'model_version',
        'last_error_code',
        'attempts',
        'claimed_by',
        'claim_token',
        'claim_generation',
        'lease_expires_at',
        'last_attempted_at',
        'indexed_at',
        'reconciled_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'asset_version' => 'integer',
            'index_generation' => 'integer',
            'faces_detected_count' => 'integer',
            'indexed_face_count' => 'integer',
            'rejected_face_count' => 'integer',
            'attempts' => 'integer',
            'claim_generation' => 'integer',
            'lease_expires_at' => 'immutable_datetime',
            'last_attempted_at' => 'immutable_datetime',
            'indexed_at' => 'immutable_datetime',
            'reconciled_at' => 'immutable_datetime',
        ];
    }

    public function collection(): BelongsTo
    {
        return $this->belongsTo(FaceCollection::class, 'collection_id');
    }

    public function providerReferences(): HasMany
    {
        return $this->hasMany(FaceProviderReference::class, 'index_state_id');
    }
}
