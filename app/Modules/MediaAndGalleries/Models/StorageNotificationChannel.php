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
 * @property string $storage_connection_id
 * @property ?string $linked_folder_id
 * @property string $external_channel_id
 * @property ?string $external_resource_id
 * @property string $channel_secret_hash
 * @property int $connection_generation
 * @property CarbonImmutable $expires_at
 * @property string $status
 * @property string $registration_status
 * @property string $renewal_status
 * @property ?CarbonImmutable $last_notification_at
 * @property ?int $last_message_number
 * @property ?string $last_resource_state
 * @property ?string $renewed_from_channel_id
 * @property ?CarbonImmutable $stopped_at
 * @property ?string $last_error_code
 */
final class StorageNotificationChannel extends Model
{
    use HasUuids;
    use UsesMediaTenantConnection;

    protected $table = 'storage_notification_channels';

    /** @var list<string> */
    protected $fillable = [
        'agency_id',
        'storage_connection_id',
        'linked_folder_id',
        'external_channel_id',
        'external_resource_id',
        'channel_secret_hash',
        'connection_generation',
        'expires_at',
        'status',
        'registration_status',
        'renewal_status',
        'last_notification_at',
        'last_message_number',
        'last_resource_state',
        'renewed_from_channel_id',
        'stopped_at',
        'last_error_code',
    ];

    /** @var list<string> */
    protected $hidden = [
        'channel_secret_hash',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'connection_generation' => 'integer',
            'last_message_number' => 'integer',
            'expires_at' => 'immutable_datetime',
            'last_notification_at' => 'immutable_datetime',
            'stopped_at' => 'immutable_datetime',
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
