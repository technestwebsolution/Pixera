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
 * @property string $cursor_scope
 * @property int $connection_generation
 * @property ?string $cursor_value
 * @property ?string $pending_next_page_token
 * @property ?CarbonImmutable $cursor_updated_at
 * @property ?CarbonImmutable $last_reconciled_at
 */
final class StorageSyncCursor extends Model
{
    use HasUuids;
    use UsesMediaTenantConnection;

    protected $table = 'storage_sync_cursors';

    /** @var list<string> */
    protected $fillable = [
        'agency_id',
        'storage_connection_id',
        'linked_folder_id',
        'cursor_scope',
        'connection_generation',
        'cursor_value',
        'pending_next_page_token',
        'cursor_updated_at',
        'last_reconciled_at',
    ];

    /** @var list<string> */
    protected $hidden = [
        'cursor_value',
        'pending_next_page_token',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'connection_generation' => 'integer',
            'cursor_updated_at' => 'immutable_datetime',
            'last_reconciled_at' => 'immutable_datetime',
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
