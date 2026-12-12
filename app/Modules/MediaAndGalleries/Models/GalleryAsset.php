<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Models;

use App\Modules\MediaAndGalleries\Support\UsesMediaTenantConnection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class GalleryAsset extends Model
{
    use HasUuids;
    use UsesMediaTenantConnection;

    protected $table = 'gallery_assets';

    /** @var list<string> */
    protected $fillable = [
        'agency_id',
        'gallery_id',
        'storage_object_id',
        'current_version',
        'source_kind',
        'publication_status',
        'last_intentional_publication_status',
        'biometric_excluded',
        'biometric_excluded_at',
        'sort_order',
        'captured_at',
        'published_at',
        'last_synced_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'current_version' => 'integer',
            'biometric_excluded' => 'boolean',
            'biometric_excluded_at' => 'immutable_datetime',
            'sort_order' => 'integer',
            'captured_at' => 'immutable_datetime',
            'published_at' => 'immutable_datetime',
            'last_synced_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Gallery, $this> */
    public function gallery(): BelongsTo
    {
        return $this->belongsTo(Gallery::class, 'gallery_id');
    }

    /** @return BelongsTo<StorageObject, $this> */
    public function storageObject(): BelongsTo
    {
        return $this->belongsTo(StorageObject::class, 'storage_object_id');
    }
}
