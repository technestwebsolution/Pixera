<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class StorageLinkedFolder extends Model
{
    use HasUuids;

    protected $table = 'storage_linked_folders';

    /** @var list<string> */
    protected $fillable = [
        'agency_id',
        'storage_connection_id',
        'external_folder_id',
        'folder_name',
        'sync_status',
        'last_synced_at',
        'last_error_code',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'last_synced_at' => 'immutable_datetime',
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
