<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Models;

use App\Modules\MediaAndGalleries\Support\UsesMediaTenantConnection;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $agency_id
 * @property string $gallery_id
 * @property string $subject_id
 * @property string $grant_id
 * @property string $consent_id
 * @property string $disk
 * @property string $storage_path
 * @property string $mime_type
 * @property int $byte_size
 * @property int $width
 * @property int $height
 * @property string $content_checksum
 * @property string $status
 * @property string $physical_cleanup_status
 * @property int $cleanup_attempts
 * @property ?string $cleanup_last_error
 * @property CarbonImmutable $expires_at
 * @property ?CarbonImmutable $purged_at
 * @property ?CarbonImmutable $cleanup_verified_at
 */
final class TemporarySelfie extends Model
{
    use HasUuids;
    use UsesMediaTenantConnection;

    protected $table = 'temporary_selfies';

    /** @var list<string> */
    protected $fillable = [
        'agency_id',
        'gallery_id',
        'subject_id',
        'grant_id',
        'consent_id',
        'disk',
        'storage_path',
        'mime_type',
        'byte_size',
        'width',
        'height',
        'content_checksum',
        'status',
        'physical_cleanup_status',
        'cleanup_attempts',
        'cleanup_last_error',
        'expires_at',
        'purged_at',
        'cleanup_verified_at',
    ];

    /** @var list<string> */
    protected $hidden = [
        'storage_path',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'byte_size' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'cleanup_attempts' => 'integer',
            'expires_at' => 'immutable_datetime',
            'purged_at' => 'immutable_datetime',
            'cleanup_verified_at' => 'immutable_datetime',
        ];
    }

    public function consent(): BelongsTo
    {
        return $this->belongsTo(BiometricConsent::class, 'consent_id');
    }
}
