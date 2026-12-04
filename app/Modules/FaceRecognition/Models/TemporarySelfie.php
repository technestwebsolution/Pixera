<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class TemporarySelfie extends Model
{
    use HasUuids;

    protected $table = 'temporary_selfies';

    /** @var list<string> */
    protected $fillable = [
        'agency_id',
        'gallery_id',
        'subject_id',
        'consent_id',
        'disk',
        'storage_path',
        'mime_type',
        'byte_size',
        'width',
        'height',
        'content_checksum',
        'status',
        'expires_at',
        'purged_at',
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
            'expires_at' => 'immutable_datetime',
            'purged_at' => 'immutable_datetime',
        ];
    }

    public function consent(): BelongsTo
    {
        return $this->belongsTo(BiometricConsent::class, 'consent_id');
    }
}
