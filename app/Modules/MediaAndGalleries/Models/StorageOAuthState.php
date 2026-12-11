<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Models;

use App\Modules\MediaAndGalleries\Support\UsesMediaTenantConnection;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $agency_id
 * @property int $user_id
 * @property ?string $session_id_hash
 * @property string $provider
 * @property string $state_hash
 * @property string $encrypted_code_verifier
 * @property string $redirect_uri
 * @property ?string $return_to
 * @property CarbonImmutable $expires_at
 * @property ?CarbonImmutable $consumed_at
 */
final class StorageOAuthState extends Model
{
    use HasUuids;
    use UsesMediaTenantConnection;

    protected $table = 'storage_oauth_states';

    /** @var list<string> */
    protected $fillable = [
        'agency_id',
        'user_id',
        'session_id_hash',
        'provider',
        'state_hash',
        'encrypted_code_verifier',
        'redirect_uri',
        'return_to',
        'expires_at',
        'consumed_at',
    ];

    /** @var list<string> */
    protected $hidden = [
        'state_hash',
        'encrypted_code_verifier',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'encrypted_code_verifier' => 'encrypted',
            'expires_at' => 'immutable_datetime',
            'consumed_at' => 'immutable_datetime',
        ];
    }
}
