<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Models;

use App\Modules\MediaAndGalleries\Support\UsesMediaTenantConnection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Durable, transactionally locked cumulative budget ledger for bounded sandbox recognition runs.
 */
class FaceSandboxRunBudget extends Model
{
    use HasUuids;
    use UsesMediaTenantConnection;

    protected $table = 'face_sandbox_run_budgets';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'run_id',
        'agency_id',
        'gallery_id',
        'external_collection_id',
        'indexing_calls',
        'search_calls',
        'credits_reserved',
        'max_indexing_calls',
        'max_search_calls',
        'max_credits',
        'last_reserved_at',
    ];

    protected function casts(): array
    {
        return [
            'indexing_calls' => 'integer',
            'search_calls' => 'integer',
            'credits_reserved' => 'integer',
            'max_indexing_calls' => 'integer',
            'max_search_calls' => 'integer',
            'max_credits' => 'integer',
            'last_reserved_at' => 'immutable_datetime',
        ];
    }
}
