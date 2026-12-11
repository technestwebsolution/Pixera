<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Models;

use App\Modules\MediaAndGalleries\Support\UsesMediaTenantConnection;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $agency_id
 * @property string $provider
 * @property string $external_account_id
 * @property ?string $external_account_email
 * @property ?string $encrypted_access_credential
 * @property ?string $encrypted_refresh_credential
 * @property ?CarbonImmutable $credential_expires_at
 * @property ?CarbonImmutable $refresh_token_issued_at
 * @property ?array<int, string> $granted_scopes
 * @property string $status
 * @property int $lifecycle_generation
 * @property ?int $connected_by_user_id
 * @property ?CarbonImmutable $last_verified_at
 * @property ?CarbonImmutable $revoked_at
 * @property ?string $last_error_code
 */
final class AgencyStorageConnection extends Model
{
    use HasUuids;
    use UsesMediaTenantConnection;

    protected $table = 'agency_storage_connections';

    /** @var list<string> */
    protected $fillable = [
        'agency_id',
        'provider',
        'external_account_id',
        'external_account_email',
        'encrypted_access_credential',
        'encrypted_refresh_credential',
        'credential_expires_at',
        'refresh_token_issued_at',
        'granted_scopes',
        'status',
        'lifecycle_generation',
        'connected_by_user_id',
        'last_verified_at',
        'revoked_at',
        'last_error_code',
    ];

    /** @var list<string> */
    protected $hidden = [
        'encrypted_access_credential',
        'encrypted_refresh_credential',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'encrypted_access_credential' => 'encrypted',
            'encrypted_refresh_credential' => 'encrypted',
            'credential_expires_at' => 'immutable_datetime',
            'refresh_token_issued_at' => 'immutable_datetime',
            'granted_scopes' => 'array',
            'lifecycle_generation' => 'integer',
            'connected_by_user_id' => 'integer',
            'last_verified_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
        ];
    }

    public function linkedFolders(): HasMany
    {
        return $this->hasMany(StorageLinkedFolder::class, 'storage_connection_id');
    }

    public function syncCursors(): HasMany
    {
        return $this->hasMany(StorageSyncCursor::class, 'storage_connection_id');
    }

    public function notificationChannels(): HasMany
    {
        return $this->hasMany(StorageNotificationChannel::class, 'storage_connection_id');
    }

    public function workIntents(): HasMany
    {
        return $this->hasMany(StorageSyncWorkIntent::class, 'storage_connection_id');
    }
}
