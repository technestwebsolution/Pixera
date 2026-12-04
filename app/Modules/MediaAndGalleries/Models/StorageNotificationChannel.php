<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class StorageNotificationChannel extends Model
{
    use HasUuids;

    protected $table = 'storage_notification_channels';

    /** @var list<string> */
    protected $fillable = [
        'agency_id',
        'storage_connection_id',
        'linked_folder_id',
        'external_channel_id',
        'external_resource_id',
        'channel_secret_hash',
        'expires_at',
        'status',
    ];

    /** @var list<string> */
    protected $hidden = [
        'channel_secret_hash',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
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
}
