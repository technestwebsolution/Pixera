<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class GalleryAsset extends Model
{
    use HasUuids;

    protected $table = 'gallery_assets';

    /** @var list<string> */
    protected $fillable = [
        'agency_id',
        'gallery_id',
        'storage_object_id',
        'current_version',
        'source_kind',
        'publication_status',
        'sort_order',
        'captured_at',
        'published_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'current_version' => 'integer',
            'sort_order' => 'integer',
            'captured_at' => 'immutable_datetime',
            'published_at' => 'immutable_datetime',
        ];
    }

    public function gallery(): BelongsTo
    {
        return $this->belongsTo(Gallery::class, 'gallery_id');
    }

    public function storageObject(): BelongsTo
    {
        return $this->belongsTo(StorageObject::class, 'storage_object_id');
    }
}
