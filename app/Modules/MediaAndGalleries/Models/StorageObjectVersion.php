<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Models;

use App\Modules\MediaAndGalleries\Support\UsesMediaTenantConnection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class StorageObjectVersion extends Model
{
    use HasUuids;
    use UsesMediaTenantConnection;

    protected $table = 'storage_object_versions';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'agency_id',
        'storage_object_id',
        'version_number',
        'content_checksum',
        'mime_type',
        'byte_size',
        'width',
        'height',
        'external_revision_id',
        'private_storage_path',
        'created_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'version_number' => 'integer',
            'byte_size' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function storageObject(): BelongsTo
    {
        return $this->belongsTo(StorageObject::class, 'storage_object_id');
    }
}
