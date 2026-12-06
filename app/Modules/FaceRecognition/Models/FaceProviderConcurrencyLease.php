<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $provider
 * @property string $provider_account_namespace
 * @property string $pool
 * @property int $slot_number
 * @property ?string $owner_token
 * @property ?string $agency_id
 * @property ?string $work_intent_id
 * @property ?CarbonImmutable $leased_until
 */
final class FaceProviderConcurrencyLease extends Model
{
    use HasUuids;

    protected $table = 'face_provider_concurrency_leases';

    /** @var list<string> */
    protected $fillable = [
        'provider',
        'provider_account_namespace',
        'pool',
        'slot_number',
        'owner_token',
        'agency_id',
        'work_intent_id',
        'leased_until',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'slot_number' => 'integer',
            'leased_until' => 'immutable_datetime',
        ];
    }
}
