<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class StorageSyncCursor extends Model
{
    use HasUuids;

    protected $table = 'storage_sync_cursors';

    /** @var list<string> */
    protected $fillable = [
        'agency_id',
        'storage_connection_id',
        'linked_folder_id',
        'cursor_scope',
        'cursor_value',
        'cursor_updated_at',
    ];

    /** @var list<string> */
    protected $hidden = [
        'cursor_value',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'cursor_updated_at' => 'immutable_datetime',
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
