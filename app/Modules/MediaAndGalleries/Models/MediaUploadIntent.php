<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class MediaUploadIntent extends Model
{
    use HasUuids;

    protected $table = 'media_upload_intents';

    /** @var list<string> */
    protected $fillable = [
        'agency_id',
        'gallery_id',
        'idempotency_key',
        'original_filename',
        'mime_type',
        'expected_byte_size',
        'expected_checksum',
        'status',
        'storage_object_id',
        'gallery_asset_id',
        'initiated_by_user_id',
        'expires_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'expected_byte_size' => 'integer',
            'initiated_by_user_id' => 'integer',
            'expires_at' => 'immutable_datetime',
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

    public function galleryAsset(): BelongsTo
    {
        return $this->belongsTo(GalleryAsset::class, 'gallery_asset_id');
    }
}
