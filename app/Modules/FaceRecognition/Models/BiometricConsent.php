<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Models;

use App\Modules\MediaAndGalleries\Support\UsesMediaTenantConnection;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property ?CarbonImmutable $granted_at
 * @property ?CarbonImmutable $withdrawn_at
 * @property ?CarbonImmutable $expires_at
 */
final class BiometricConsent extends Model
{
    use HasUuids;
    use UsesMediaTenantConnection;

    protected $table = 'biometric_consents';

    /** @var list<string> */
    protected $fillable = [
        'agency_id',
        'gallery_id',
        'subject_id',
        'grant_id',
        'lifecycle_generation',
        'consent_version',
        'status',
        'ip_hash',
        'user_agent_digest',
        'granted_at',
        'withdrawn_at',
        'expires_at',
    ];

    /** @var list<string> */
    protected $hidden = [
        'ip_hash',
        'user_agent_digest',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'lifecycle_generation' => 'integer',
            'granted_at' => 'immutable_datetime',
            'withdrawn_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
        ];
    }
}
