<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Models;

use App\Modules\MediaAndGalleries\Support\UsesMediaTenantConnection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class AssetVariant extends Model
{
    use HasUuids;
    use UsesMediaTenantConnection;

    protected $table = 'asset_variants';

    /** @var list<string> */
    protected $fillable = [
        'agency_id',
        'storage_object_id',
        'asset_version',
        'variant',
        'disk',
        'storage_path',
        'mime_type',
        'width',
        'height',
        'byte_size',
        'status',
        'access_count',
        'source_checksum',
        'last_accessed_at',
        'generated_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'asset_version' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'byte_size' => 'integer',
            'access_count' => 'integer',
            'last_accessed_at' => 'immutable_datetime',
            'generated_at' => 'immutable_datetime',
        ];
    }

    public function storageObject(): BelongsTo
    {
        return $this->belongsTo(StorageObject::class, 'storage_object_id');
    }
}
