<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class FaceWebhookEvent extends Model
{
    use HasUuids;

    protected $table = 'face_webhook_events';

    /** @var list<string> */
    protected $fillable = [
        'provider',
        'provider_account_namespace',
        'idempotency_key',
        'event_type',
        'payload_digest',
        'status',
        'attempts',
        'claimed_at',
        'processed_at',
        'last_error_code',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'claimed_at' => 'immutable_datetime',
            'processed_at' => 'immutable_datetime',
        ];
    }
}
