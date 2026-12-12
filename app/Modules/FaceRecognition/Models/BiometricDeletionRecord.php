<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Models;

use App\Modules\MediaAndGalleries\Support\UsesMediaTenantConnection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class BiometricDeletionRecord extends Model
{
    use HasUuids;
    use UsesMediaTenantConnection;

    protected $table = 'biometric_deletions';

    /** @var list<string> */
    protected $fillable = [
        'agency_id',
        'gallery_id',
        'subject_id',
        'grant_id',
        'collection_id',
        'scope',
        'deletion_mode',
        'phase',
        'fenced_lifecycle_generation',
        'fenced_index_generation',
        'external_workflow_id',
        'attempts',
        'verified_zero',
        'failure_code',
        'requested_at',
        'completed_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'fenced_lifecycle_generation' => 'integer',
            'fenced_index_generation' => 'integer',
            'attempts' => 'integer',
            'verified_zero' => 'boolean',
            'requested_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
        ];
    }
}
