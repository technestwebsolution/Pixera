<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Models;

use App\Modules\MediaAndGalleries\Support\UsesMediaTenantConnection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class FaceCollection extends Model
{
    use HasUuids;
    use UsesMediaTenantConnection;

    protected $table = 'face_collections';

    /** @var list<string> */
    protected $fillable = [
        'agency_id',
        'gallery_id',
        'provider',
        'provider_account_namespace',
        'external_collection_id',
        'index_generation',
        'status',
        'deletion_phase',
        'deletion_mode',
        'indexed_photo_count',
        'last_verified_zero_at',
        'provider_verified_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'index_generation' => 'integer',
            'indexed_photo_count' => 'integer',
            'last_verified_zero_at' => 'immutable_datetime',
            'provider_verified_at' => 'immutable_datetime',
        ];
    }

    public function indexStates(): HasMany
    {
        return $this->hasMany(FaceAssetIndexState::class, 'collection_id');
    }

    public function searchSessions(): HasMany
    {
        return $this->hasMany(FaceSearchSession::class, 'collection_id');
    }
}
