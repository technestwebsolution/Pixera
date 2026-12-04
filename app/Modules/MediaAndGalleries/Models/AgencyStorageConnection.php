<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class AgencyStorageConnection extends Model
{
    use HasUuids;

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
        'granted_scopes',
        'status',
        'connected_by_user_id',
        'last_verified_at',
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
            'granted_scopes' => 'array',
            'connected_by_user_id' => 'integer',
            'last_verified_at' => 'immutable_datetime',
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
