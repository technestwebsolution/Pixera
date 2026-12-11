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
 * @property string $id
 * @property string $agency_id
 * @property string $storage_connection_id
 * @property string $external_folder_id
 * @property string $folder_name
 * @property string $sync_status
 * @property string $sync_phase
 * @property ?string $inventory_next_page_token
 * @property ?CarbonImmutable $inventory_completed_at
 * @property ?CarbonImmutable $sync_started_at
 * @property ?CarbonImmutable $recovery_started_at
 * @property ?CarbonImmutable $last_synced_at
 * @property int $discovered_count
 * @property int $registered_count
 * @property int $updated_count
 * @property int $unavailable_count
 * @property int $failed_count
 * @property ?string $last_error_code
 * @property ?string $last_error_message
 */
final class StorageLinkedFolder extends Model
{
    use HasUuids;
    use UsesMediaTenantConnection;

    protected $table = 'storage_linked_folders';

    /** @var list<string> */
    protected $fillable = [
        'agency_id',
        'storage_connection_id',
        'external_folder_id',
        'folder_name',
        'sync_status',
        'sync_phase',
        'inventory_next_page_token',
        'inventory_completed_at',
        'sync_started_at',
        'recovery_started_at',
        'last_synced_at',
        'discovered_count',
        'registered_count',
        'updated_count',
        'unavailable_count',
        'failed_count',
        'last_error_code',
        'last_error_message',
    ];

    /** @var list<string> */
    protected $hidden = [
        'inventory_next_page_token',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'inventory_completed_at' => 'immutable_datetime',
            'sync_started_at' => 'immutable_datetime',
            'recovery_started_at' => 'immutable_datetime',
            'last_synced_at' => 'immutable_datetime',
            'discovered_count' => 'integer',
            'registered_count' => 'integer',
            'updated_count' => 'integer',
            'unavailable_count' => 'integer',
            'failed_count' => 'integer',
        ];
    }

    public function storageConnection(): BelongsTo
    {
        return $this->belongsTo(AgencyStorageConnection::class, 'storage_connection_id');
    }

    public function galleries(): HasMany
    {
        return $this->hasMany(Gallery::class, 'linked_folder_id');
    }
}
