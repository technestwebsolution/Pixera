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
 * @property ?string $target_id
 * @property ?int $asset_version
 * @property ?string $variant
 * @property ?int $connection_generation
 * @property ?int $gallery_lifecycle_generation
 * @property ?array<string, mixed> $payload
 * @property string $intent_type
 * @property string $dedupe_key
 * @property string $status
 * @property int $attempts
 * @property ?CarbonImmutable $available_at
 * @property ?CarbonImmutable $claimed_at
 * @property ?CarbonImmutable $lease_expires_at
 * @property ?CarbonImmutable $recheck_requested_at
 * @property ?string $claimed_by
 * @property ?string $claim_token
 * @property int $claim_generation
 * @property ?CarbonImmutable $completed_at
 * @property ?string $last_error_code
 */
final class StorageSyncWorkIntent extends Model
{
    use HasUuids;
    use UsesMediaTenantConnection;

    protected $table = 'storage_sync_work_intents';

    /** @var list<string> */
    protected $fillable = [
        'agency_id',
        'storage_connection_id',
        'linked_folder_id',
        'target_id',
        'asset_version',
        'variant',
        'connection_generation',
        'gallery_lifecycle_generation',
        'payload',
        'intent_type',
        'dedupe_key',
        'status',
        'attempts',
        'available_at',
        'claimed_at',
        'lease_expires_at',
        'recheck_requested_at',
        'claimed_by',
        'claim_token',
        'claim_generation',
        'completed_at',
        'last_error_code',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'asset_version' => 'integer',
            'connection_generation' => 'integer',
            'gallery_lifecycle_generation' => 'integer',
            'payload' => 'array',
            'claim_generation' => 'integer',
            'attempts' => 'integer',
            'available_at' => 'immutable_datetime',
            'claimed_at' => 'immutable_datetime',
            'lease_expires_at' => 'immutable_datetime',
            'recheck_requested_at' => 'immutable_datetime',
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
