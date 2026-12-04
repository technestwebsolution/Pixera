<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class StorageSyncWorkIntent extends Model
{
    use HasUuids;

    protected $table = 'storage_sync_work_intents';

    /** @var list<string> */
    protected $fillable = [
        'agency_id',
        'storage_connection_id',
        'linked_folder_id',
        'intent_type',
        'dedupe_key',
        'status',
        'attempts',
        'available_at',
        'claimed_at',
        'claimed_by',
        'completed_at',
        'last_error_code',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'available_at' => 'immutable_datetime',
            'claimed_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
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
