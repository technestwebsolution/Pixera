<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Models;

use App\Modules\MediaAndGalleries\Support\UsesMediaTenantConnection;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $agency_id
 * @property string $gallery_id
 * @property ?string $storage_connection_id
 * @property ?int $connection_generation
 * @property ?string $target_folder_id
 * @property string $idempotency_key
 * @property string $original_filename
 * @property string $mime_type
 * @property int $expected_byte_size
 * @property string $expected_checksum
 * @property ?string $encrypted_upload_session_uri
 * @property string $status
 * @property int $uploaded_bytes
 * @property ?string $external_file_id
 * @property ?string $temp_disk
 * @property ?string $temp_storage_path
 * @property string $cleanup_status
 * @property int $cleanup_attempts
 * @property ?string $last_error_code
 * @property ?string $storage_object_id
 * @property ?string $gallery_asset_id
 * @property ?int $initiated_by_user_id
 * @property ?CarbonImmutable $expires_at
 */
final class MediaUploadIntent extends Model
{
    use HasUuids;
    use UsesMediaTenantConnection;

    protected $table = 'media_upload_intents';

    /** @var list<string> */
    protected $fillable = [
        'agency_id',
        'gallery_id',
        'storage_connection_id',
        'connection_generation',
        'target_folder_id',
        'idempotency_key',
        'original_filename',
        'mime_type',
        'expected_byte_size',
        'expected_checksum',
        'encrypted_upload_session_uri',
        'status',
        'uploaded_bytes',
        'external_file_id',
        'temp_disk',
        'temp_storage_path',
        'cleanup_status',
        'cleanup_attempts',
        'last_error_code',
        'storage_object_id',
        'gallery_asset_id',
        'initiated_by_user_id',
        'expires_at',
    ];

    /** @var list<string> */
    protected $hidden = [
        'encrypted_upload_session_uri',
        'temp_storage_path',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'expected_byte_size' => 'integer',
            'connection_generation' => 'integer',
            'encrypted_upload_session_uri' => 'encrypted',
            'uploaded_bytes' => 'integer',
            'cleanup_attempts' => 'integer',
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
