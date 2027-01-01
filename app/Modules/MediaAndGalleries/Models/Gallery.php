<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Models;

use App\Modules\MediaAndGalleries\Support\UsesMediaTenantConnection;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property ?CarbonImmutable $event_date
 * @property bool $is_locked
 * @property ?array<string, string> $theme
 * @property ?CarbonImmutable $face_indexing_paused_at
 * @property ?CarbonImmutable $published_at
 * @property ?CarbonImmutable $expires_at
 * @property ?CarbonImmutable $created_at
 */
final class Gallery extends Model
{
    use HasUuids;
    use UsesMediaTenantConnection;

    protected $table = 'galleries';

    /** @var list<string> */
    protected $fillable = [
        'agency_id',
        'event_id',
        'storage_connection_id',
        'linked_folder_id',
        'title',
        'event_date',
        'slug',
        'status',
        'is_locked',
        'theme',
        'access_policy',
        'full_gallery_enabled',
        'face_recognition_enabled',
        'biometric_indexing_authorized',
        'face_indexing_paused',
        'face_indexing_paused_reason',
        'face_indexing_paused_at',
        'face_index_limit',
        'download_allowed_default',
        'watermark_required_default',
        'lifecycle_generation',
        'published_at',
        'expires_at',
    ];

    public static function supportsLockAndTheme(): bool
    {
        return ! config('tenancy.enabled') || config('tenancy.schema_version') >= 7;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'event_date' => 'immutable_date',
            'is_locked' => 'boolean',
            'theme' => 'array',
            'full_gallery_enabled' => 'boolean',
            'face_recognition_enabled' => 'boolean',
            'biometric_indexing_authorized' => 'boolean',
            'face_indexing_paused' => 'boolean',
            'face_indexing_paused_at' => 'immutable_datetime',
            'face_index_limit' => 'integer',
            'download_allowed_default' => 'boolean',
            'watermark_required_default' => 'boolean',
            'lifecycle_generation' => 'integer',
            'published_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
        ];
    }

    public function storageConnection(): BelongsTo
    {
        return $this->belongsTo(AgencyStorageConnection::class, 'storage_connection_id');
    }

    public function linkedFolder(): BelongsTo
    {
        return $this->belongsTo(StorageLinkedFolder::class, 'linked_folder_id');
    }

    public function assets(): HasMany
    {
        return $this->hasMany(GalleryAsset::class, 'gallery_id');
    }

    public function subjects(): HasMany
    {
        return $this->hasMany(GallerySubject::class, 'gallery_id');
    }

    public function grants(): HasMany
    {
        return $this->hasMany(GalleryGrant::class, 'gallery_id');
    }
}
