<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Models;

use App\Modules\MediaAndGalleries\Support\UsesMediaTenantConnection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class FaceSearchMatch extends Model
{
    use HasUuids;
    use UsesMediaTenantConnection;

    protected $table = 'face_search_matches';

    /** @var list<string> */
    protected $fillable = [
        'agency_id',
        'gallery_id',
        'search_session_id',
        'gallery_asset_id',
        'matched_asset_version',
        'similarity_score',
        'rank_order',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'matched_asset_version' => 'integer',
            'similarity_score' => 'float',
            'rank_order' => 'integer',
        ];
    }

    public function searchSession(): BelongsTo
    {
        return $this->belongsTo(FaceSearchSession::class, 'search_session_id');
    }
}
