<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Models;

use App\Modules\MediaAndGalleries\Support\UsesMediaTenantConnection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class FaceProviderReference extends Model
{
    use HasUuids;
    use UsesMediaTenantConnection;

    protected $table = 'face_provider_references';

    /** @var list<string> */
    protected $fillable = [
        'agency_id',
        'index_state_id',
        'face_index',
        'provider_face_id',
        'status',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'face_index' => 'integer',
        ];
    }

    public function indexState(): BelongsTo
    {
        return $this->belongsTo(FaceAssetIndexState::class, 'index_state_id');
    }
}
