<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Models;

use App\Modules\MediaAndGalleries\Support\UsesMediaTenantConnection;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property ?CarbonImmutable $expires_at
 * @property ?CarbonImmutable $revoked_at
 * @property ?CarbonImmutable $last_used_at
 * @property ?CarbonImmutable $created_at
 */
final class GalleryGrant extends Model
{
    use HasUuids;
    use UsesMediaTenantConnection;

    protected $table = 'gallery_grants';

    /** @var list<string> */
    protected $fillable = [
        'agency_id',
        'gallery_id',
        'subject_id',
        'authorization_kind',
        'allowed_mode',
        'share_reference',
        'token_hash',
        'download_allowed',
        'watermark_required',
        'lifecycle_generation',
        'expires_at',
        'revoked_at',
        'last_used_at',
    ];

    /** @var list<string> */
    protected $hidden = [
        'token_hash',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'download_allowed' => 'boolean',
            'watermark_required' => 'boolean',
            'lifecycle_generation' => 'integer',
            'expires_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
            'last_used_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Gallery, $this> */
    public function gallery(): BelongsTo
    {
        return $this->belongsTo(Gallery::class, 'gallery_id');
    }

    /** @return BelongsTo<GallerySubject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(GallerySubject::class, 'subject_id');
    }
}
