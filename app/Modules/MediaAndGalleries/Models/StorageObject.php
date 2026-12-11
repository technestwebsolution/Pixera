<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Models;

use App\Modules\MediaAndGalleries\Support\UsesMediaTenantConnection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class StorageObject extends Model
{
    use HasUuids;
    use UsesMediaTenantConnection;

    protected $table = 'storage_objects';

    /** @var list<string> */
    protected $fillable = [
        'agency_id',
        'storage_connection_id',
        'source_kind',
        'external_file_id',
        'external_parent_folder_id',
        'current_version',
        'original_filename',
        'mime_type',
        'byte_size',
        'width',
        'height',
        'content_checksum',
        'private_storage_path',
        'status',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'current_version' => 'integer',
            'byte_size' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
        ];
    }

    public function storageConnection(): BelongsTo
    {
        return $this->belongsTo(AgencyStorageConnection::class, 'storage_connection_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(StorageObjectVersion::class, 'storage_object_id');
    }

    public function galleryAssets(): HasMany
    {
        return $this->hasMany(GalleryAsset::class, 'storage_object_id');
    }

    public function variants(): HasMany
    {
        return $this->hasMany(AssetVariant::class, 'storage_object_id');
    }
}
