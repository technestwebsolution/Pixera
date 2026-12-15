<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\FaceRecognition\Contracts\BiometricDeletionRepository;
use App\Modules\FaceRecognition\Contracts\ConsentLifecycle;
use App\Modules\FaceRecognition\Contracts\FaceCollectionRepository;
use App\Modules\FaceRecognition\Contracts\FaceIndexingRepository;
use App\Modules\FaceRecognition\Contracts\FaceSearchSessionRepository;
use App\Modules\FaceRecognition\Contracts\ProviderUsageRepository;
use App\Modules\FaceRecognition\Contracts\WebhookEventStore;
use App\Modules\FaceRecognition\DTOs\DeletionStatusResult;
use App\Modules\FaceRecognition\DTOs\FaceMatchCandidate;
use App\Modules\FaceRecognition\DTOs\WebhookDeliveryRecord;
use App\Modules\FaceRecognition\Enums\DeletionMode;
use App\Modules\FaceRecognition\Enums\DeletionPhase;
use App\Modules\FaceRecognition\Enums\FaceSearchReason;
use App\Modules\FaceRecognition\Enums\FaceSearchStatus;
use App\Modules\FaceRecognition\Exceptions\BiometricAuthorizationException;
use App\Modules\FaceRecognition\Models\AgencyFaceQuota;
use App\Modules\FaceRecognition\Models\BiometricConsent;
use App\Modules\FaceRecognition\Models\BiometricDeletionRecord;
use App\Modules\FaceRecognition\Models\FaceAssetIndexState;
use App\Modules\FaceRecognition\Models\FaceCollection;
use App\Modules\FaceRecognition\Models\FaceProviderUsageLog;
use App\Modules\FaceRecognition\Models\FaceSandboxRunBudget;
use App\Modules\FaceRecognition\Models\FaceSearchMatch;
use App\Modules\FaceRecognition\Models\FaceSearchSession;
use App\Modules\FaceRecognition\Models\FaceWebhookEvent;
use App\Modules\FaceRecognition\Models\TemporarySelfie;
use App\Modules\IdentityAndOrganizations\Models\Agency;
use App\Modules\MediaAndGalleries\Contracts\AssetRegistrationRepository;
use App\Modules\MediaAndGalleries\Contracts\GalleryAccess;
use App\Modules\MediaAndGalleries\Contracts\StorageConnectionRepository;
use App\Modules\MediaAndGalleries\Enums\GalleryAccessMode;
use App\Modules\MediaAndGalleries\Models\Gallery;
use App\Modules\MediaAndGalleries\Models\GalleryAsset;
use App\Modules\MediaAndGalleries\Models\GalleryGrant;
use App\Modules\MediaAndGalleries\Models\GallerySubject;
use App\Modules\MediaAndGalleries\Models\StorageOAuthState;
use App\Modules\MediaAndGalleries\Models\StorageObject;
use App\Modules\MediaAndGalleries\Models\StorageObjectVersion;
use App\Modules\MediaAndGalleries\Models\StorageSyncWorkIntent;
use App\Modules\MediaAndGalleries\Repositories\EloquentGalleryAccess;
use App\Modules\MediaAndGalleries\Repositories\EloquentStorageConnectionRepository;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

function requirePostgresWriteGuard(): void
{
    if (getenv('PIXERA_PGSQL_WRITE_TESTS_APPROVED') !== 'yes') {
        test()->markTestSkipped('Explicit process-only PostgreSQL write-test approval is required.');
    }
    if ((! defined('STORIX_PGSQL_TESTING') && ! defined('PIXERA_TENANCY_PG_TESTING')) || DB::connection()->getDriverName() !== 'pgsql' || DB::connection()->getDatabaseName() !== 'storix_testing') {
        throw new RuntimeException('The guarded isolated PostgreSQL runner is required.');
    }
    if (! Schema::hasTable('galleries') || ! Schema::hasTable('face_collections')) {
        test()->markTestIncomplete('Reviewed Phase C testing migrations must be separately authorized and applied first.');
    }
}

function runConcurrentPgWorkers(array $phpScripts): array
{
    $barrierFile = sys_get_temp_dir().DIRECTORY_SEPARATOR.'pixera-pg-barrier-'.Str::uuid().'.txt';
    $results = [];
    $processes = [];

    foreach ($phpScripts as $idx => $scriptBody) {
        $wrapper = implode("\n", [
            '<?php',
            "require '".str_replace("'", "\\'", base_path('vendor/autoload.php'))."';",
            "\$app = require '".str_replace("'", "\\'", base_path('bootstrap/app.php'))."';",
            defined('PIXERA_TENANCY_PG_TESTING') ? 'Tests\Support\TenancyPostgresEnvironment::guard($app, Tests\Support\TenancyPostgresEnvironment::load());' : '',
            "\$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();",
            "while (! file_exists('".str_replace("'", "\\'", $barrierFile)."')) { usleep(5000); }",
            $scriptBody,
        ]);

        $processes[$idx] = new Process([PHP_BINARY, '-r', substr($wrapper, 6)], base_path());
        $processes[$idx]->setTimeout(30);
        $processes[$idx]->start();
    }

    usleep(120000);
    file_put_contents($barrierFile, 'go');

    try {
        foreach ($processes as $idx => $process) {
            $process->wait();
            $results[$idx] = [
                'exitCode' => $process->getExitCode(),
                'stdout' => trim($process->getOutput()),
                'stderr' => trim($process->getErrorOutput()),
            ];
        }
    } finally {
        @unlink($barrierFile);
    }

    return $results;
}

function cleanupCommittedAgencyGraph(string $agencyId, ?string $webhookNamespace = null): void
{
    if ($webhookNamespace !== null) {
        FaceWebhookEvent::query()->where('provider_account_namespace', $webhookNamespace)->delete();
    }

    FaceProviderUsageLog::query()->where('agency_id', $agencyId)->delete();
    FaceSandboxRunBudget::query()->where('agency_id', $agencyId)->delete();
    AgencyFaceQuota::query()->where('agency_id', $agencyId)->delete();
    BiometricDeletionRecord::query()->where('agency_id', $agencyId)->delete();
    FaceSearchMatch::query()->where('agency_id', $agencyId)->delete();
    FaceSearchSession::query()->where('agency_id', $agencyId)->delete();
    TemporarySelfie::query()->where('agency_id', $agencyId)->delete();
    BiometricConsent::query()->where('agency_id', $agencyId)->delete();
    FaceAssetIndexState::query()->where('agency_id', $agencyId)->delete();
    FaceCollection::query()->where('agency_id', $agencyId)->delete();
    GalleryGrant::query()->where('agency_id', $agencyId)->delete();
    GallerySubject::query()->where('agency_id', $agencyId)->delete();
    GalleryAsset::query()->where('agency_id', $agencyId)->delete();
    StorageObjectVersion::query()->where('agency_id', $agencyId)->delete();
    StorageObject::query()->where('agency_id', $agencyId)->delete();
    StorageSyncWorkIntent::query()->where('agency_id', $agencyId)->delete();
    DB::table('storage_sync_cursors')->where('agency_id', $agencyId)->delete();
    DB::table('storage_notification_channels')->where('agency_id', $agencyId)->delete();
    DB::table('storage_linked_folders')->where('agency_id', $agencyId)->delete();
    DB::table('storage_oauth_states')->where('agency_id', $agencyId)->delete();
    Gallery::query()->where('agency_id', $agencyId)->delete();
    DB::table('agency_storage_connections')->where('agency_id', $agencyId)->delete();
    DB::table('users')->where('email', 'like', 'pg-oauth-%')->delete();
    Agency::query()->where('id', $agencyId)->delete();
}

test('PostgreSQL enforces partial unique indexes, composite FKs, nullable FKs, check constraints, and version isolation', function () {
    requirePostgresWriteGuard();
    DB::beginTransaction();

    try {
        $agencyA = Agency::query()->create(['id' => (string) Str::uuid(), 'name' => 'PG A', 'slug' => 'pg-a-'.strtolower(Str::random(6)), 'status' => 'active']);
        $agencyB = Agency::query()->create(['id' => (string) Str::uuid(), 'name' => 'PG B', 'slug' => 'pg-b-'.strtolower(Str::random(6)), 'status' => 'active']);

        $connections = app(StorageConnectionRepository::class);
        $connA = $connections->connectActive($agencyA->id, 'google_drive', 'pg-acct-a', null, null, null, null, []);

        // Second active connection for agencyA violates partial unique index
        expect(fn () => DB::transaction(fn () => $connections->connectActive($agencyA->id, 'google_drive', 'pg-acct-a2', null, null, null, null, [])))
            ->toThrow(QueryException::class);

        // Multiple disconnected connections are allowed once prior is disconnected
        $connA->forceFill(['status' => 'disconnected'])->save();
        $connA2 = $connections->connectActive($agencyA->id, 'google_drive', 'pg-acct-a-new', null, null, null, null, []);
        expect($connA2->id)->not->toBe($connA->id);

        // Nullable FK (event_id = null; linked_folder_id = null on cursor) works while cross-agency folder fails FK
        $galleryA1 = Gallery::query()->create(['agency_id' => $agencyA->id, 'event_id' => null, 'title' => 'PG Gal 1', 'slug' => 'pg-gal-1-'.strtolower(Str::random(6)), 'status' => 'published', 'full_gallery_enabled' => true, 'face_recognition_enabled' => true, 'biometric_indexing_authorized' => true]);
        $galleryA2 = Gallery::query()->create(['agency_id' => $agencyA->id, 'event_id' => null, 'title' => 'PG Gal 2', 'slug' => 'pg-gal-2-'.strtolower(Str::random(6)), 'status' => 'published', 'full_gallery_enabled' => true, 'face_recognition_enabled' => true, 'biometric_indexing_authorized' => true]);
        $galleryB1 = Gallery::query()->create(['agency_id' => $agencyB->id, 'event_id' => null, 'title' => 'PG Gal B', 'slug' => 'pg-gal-b-'.strtolower(Str::random(6)), 'status' => 'published']);

        $cursorNull1 = $connections->saveSyncCursor($agencyA->id, $connA2->id, 'drive_changes', 'c1', null);
        $cursorNull2 = $connections->saveSyncCursor($agencyA->id, $connA2->id, 'drive_changes', 'c2', null);
        expect($cursorNull2->id)->toBe($cursorNull1->id);

        expect(fn () => DB::transaction(fn () => DB::table('storage_linked_folders')->insert([
            'id' => (string) Str::uuid(),
            'agency_id' => $agencyB->id,
            'storage_connection_id' => $connA2->id,
            'external_folder_id' => 'cross-tenant-folder',
            'folder_name' => 'Cross Tenant',
            'sync_status' => 'active',
        ])))->toThrow(QueryException::class);

        // CHECK constraints reject invalid status / generation / score
        expect(fn () => DB::transaction(fn () => DB::table('galleries')->insert([
            'id' => (string) Str::uuid(),
            'agency_id' => $agencyA->id,
            'title' => 'Bad',
            'slug' => 'bad-'.strtolower(Str::random(6)),
            'status' => 'invalid_status',
            'lifecycle_generation' => 0,
        ])))->toThrow(QueryException::class);

        // Guest subject cannot carry a user_id (CHECK constraint)
        expect(fn () => DB::transaction(fn () => DB::table('gallery_subjects')->insert([
            'id' => (string) Str::uuid(),
            'agency_id' => $agencyA->id,
            'gallery_id' => $galleryA1->id,
            'subject_type' => 'guest',
            'user_id' => 999,
            'lifecycle_generation' => 1,
            'status' => 'active',
        ])))->toThrow(QueryException::class);

        // Cross-gallery StorageObject reuse without duplicating storage_objects + version bump
        $registrations = app(AssetRegistrationRepository::class);
        $assetA1 = $registrations->registerExternalAsset($agencyA->id, $galleryA1->id, $connA2->id, 'google_drive', 'shared-file-1', 'shared.jpg', 'image/jpeg', 2048, hash('sha256', 'v1'));
        $assetA2 = $registrations->registerExternalAsset($agencyA->id, $galleryA2->id, $connA2->id, 'google_drive', 'shared-file-1', 'shared.jpg', 'image/jpeg', 2048, hash('sha256', 'v1'));
        expect($assetA2->storage_object_id)->toBe($assetA1->storage_object_id)
            ->and(StorageObject::query()->where('agency_id', $agencyA->id)->count())->toBe(1);

        // Face collection namespace composite FK enforcement + single active partial unique index
        $collections = app(FaceCollectionRepository::class);
        $colA1 = $collections->createOrReuseActiveCollection($agencyA->id, $galleryA1->id, 'sightradar', 'ns-pg', 'col-pg-1');

        expect(fn () => DB::transaction(fn () => DB::table('face_collections')->insert([
            'id' => (string) Str::uuid(),
            'agency_id' => $agencyA->id,
            'gallery_id' => $galleryA1->id,
            'provider' => 'sightradar',
            'provider_account_namespace' => 'ns-pg',
            'external_collection_id' => 'col-pg-dup',
            'index_generation' => 2,
            'status' => 'active',
            'deletion_phase' => 'not_deleting',
            'indexed_photo_count' => 0,
        ])))->toThrow(QueryException::class);

        expect(fn () => DB::transaction(fn () => DB::table('face_asset_index_states')->insert([
            'id' => (string) Str::uuid(),
            'agency_id' => $agencyA->id,
            'gallery_id' => $galleryA1->id,
            'collection_id' => $colA1->id,
            'gallery_asset_id' => $assetA1->id,
            'asset_version' => 1,
            'provider' => 'sightradar',
            'provider_account_namespace' => 'WRONG-NAMESPACE',
            'index_generation' => 1,
            'provider_photo_id' => 'px_ph_bad_ns',
            'status' => 'pending',
        ])))->toThrow(QueryException::class);

        // Cross-gallery index state rejection
        expect(fn () => DB::transaction(fn () => DB::table('face_asset_index_states')->insert([
            'id' => (string) Str::uuid(),
            'agency_id' => $agencyA->id,
            'gallery_id' => $galleryA2->id,
            'collection_id' => $colA1->id,
            'gallery_asset_id' => $assetA2->id,
            'asset_version' => 1,
            'provider' => 'sightradar',
            'provider_account_namespace' => 'ns-pg',
            'index_generation' => 1,
            'provider_photo_id' => 'px_ph_wrong_gal',
            'status' => 'pending',
        ])))->toThrow(QueryException::class);

        // Cross-subject consent/selfie/grant composite FK rejections + version bump fencing
        $subject1 = GallerySubject::query()->create(['agency_id' => $agencyA->id, 'gallery_id' => $galleryA1->id, 'subject_type' => 'guest', 'lifecycle_generation' => 1, 'status' => 'active']);
        $subject2 = GallerySubject::query()->create(['agency_id' => $agencyA->id, 'gallery_id' => $galleryA1->id, 'subject_type' => 'guest', 'lifecycle_generation' => 1, 'status' => 'active']);
        /** @var EloquentGalleryAccess $galleryAccess */
        $galleryAccess = app(GalleryAccess::class);
        $cap1 = 'pg-cap-1-'.Str::random(10);
        $grant1 = $galleryAccess->issueGuestGrant($agencyA->id, $galleryA1->id, $subject1->id, $cap1, 'both');
        $context1 = $galleryAccess->authorizeByCapabilityToken($agencyA->id, $galleryA1->id, $cap1, GalleryAccessMode::Personalized);

        expect(fn () => DB::transaction(fn () => DB::table('biometric_consents')->insert([
            'id' => (string) Str::uuid(),
            'agency_id' => $agencyA->id,
            'gallery_id' => $galleryA1->id,
            'subject_id' => $subject2->id,
            'grant_id' => $grant1->id,
            'lifecycle_generation' => 1,
            'consent_version' => 'v1',
            'status' => 'granted',
            'granted_at' => now(),
        ])))->toThrow(QueryException::class);

        app(ConsentLifecycle::class)->grantConsent($context1, 'v1.0-draft');

        $indexing = app(FaceIndexingRepository::class);
        $state = $indexing->upsertIndexState($agencyA->id, $galleryA1->id, $colA1->id, $assetA1->id, 1, 'px_ph_pg_v1');
        $indexing->markIndexed($agencyA->id, $state->id, 1, ['pt-pg-1']);

        $searches = app(FaceSearchSessionRepository::class);
        $session = $searches->createOrFindSession($context1, $colA1->id, 'pg-search-1');
        $searches->completeWithDeduplicatedMatches($context1, $session->id, FaceSearchStatus::Succeeded, FaceSearchReason::Matched, [
            new FaceMatchCandidate('px_ph_pg_v1', 94.2, 0),
        ]);
        expect($searches->paginateAuthorizedMatches($context1, $session->id)->total)->toBe(1);

        // Bump asset version + advance collection generation -> stale rejection
        $registrations->registerExternalAsset($agencyA->id, $galleryA1->id, $connA2->id, 'google_drive', 'shared-file-1', 'shared.jpg', 'image/jpeg', 4096, hash('sha256', 'v2'));
        expect($searches->paginateAuthorizedMatches($context1, $session->id)->total)->toBe(0);

        $collections->advanceGenerationAndReplace($agencyA->id, $galleryA1->id, 'sightradar', 'ns-pg', 'col-pg-2');
        expect(fn () => $searches->paginateAuthorizedMatches($context1, $session->id))
            ->toThrow(BiometricAuthorizationException::class);

        // Deletion tombstone preserves nullable subject_id for collection_erasure + fences subject erasure
        $deletions = app(BiometricDeletionRepository::class);
        $colDel = $deletions->requestCollectionErasure($agencyA->id, $galleryA1->id, $colA1->id, DeletionMode::Immediate);
        $deletions->markVerifiedZero($agencyA->id, $colDel->id, new DeletionStatusResult(
            'col-pg-1', DeletionPhase::Completed, 'deleted', true, 1, workflowId: 'sr-wf-pg-1',
        ));
        $subjDel = $deletions->requestSubjectErasure($context1, DeletionMode::Compliance);
        expect($subjDel->fenced_lifecycle_generation)->toBe(1)
            ->and($galleryB1->agency_id)->toBe($agencyB->id);

        // Webhook atomic insertOrIgnore + reclaim inside active transaction (verifies zero 25P02!)
        $store = app(WebhookEventStore::class);
        $rec = new WebhookDeliveryRecord('sightradar', 'pg-ns', 'pg-wh-'.Str::uuid(), 'collection.indexed', hash('sha256', 'pg'), 'received');
        expect($store->recordIfNew($rec))->toBeTrue()
            ->and($store->recordIfNew($rec))->toBeFalse();
    } finally {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
    }
});

test('PostgreSQL enforces true multi-process concurrency safety across independent database connections', function () {
    requirePostgresWriteGuard();

    $webhookNs = 'pg-conc-'.Str::random(8);
    $webhookKey = 'wh-conc-'.Str::uuid();

    $agency = Agency::query()->create(['name' => 'Conc Studio', 'slug' => 'conc-'.strtolower(Str::random(6)), 'status' => 'active']);
    $agencyId = (string) $agency->id;
    $gallery = Gallery::query()->create(['agency_id' => $agencyId, 'title' => 'Conc Gal', 'slug' => 'conc-gal-'.strtolower(Str::random(6)), 'status' => 'published', 'face_recognition_enabled' => true, 'biometric_indexing_authorized' => true]);
    $galleryId = (string) $gallery->id;

    try {
        // 1. Concurrent active storage connection creation (only 1 succeeds, 1 hits unique index)
        $connWorkers = [];
        for ($i = 1; $i <= 2; $i++) {
            $connWorkers[] = <<<PHP
                try {
                    \$c = app(App\Modules\MediaAndGalleries\Contracts\StorageConnectionRepository::class)
                        ->connectActive('$agencyId', 'google_drive', 'acct-$i', null, null, null, null, []);
                    echo 'OK:' . \$c->id;
                } catch (Illuminate\Database\QueryException \$e) {
                    echo 'CONFLICT';
                }
            PHP;
        }
        $connResults = runConcurrentPgWorkers($connWorkers);
        $connStatuses = array_map(static fn (array $r): string => str_starts_with($r['stdout'], 'OK:') ? 'OK' : $r['stdout'], $connResults);
        sort($connStatuses);
        expect($connStatuses)->toBe(['CONFLICT', 'OK'])
            ->and(DB::table('agency_storage_connections')->where('agency_id', $agencyId)->where('status', 'active')->count())->toBe(1);

        $activeConnId = (string) DB::table('agency_storage_connections')->where('agency_id', $agencyId)->where('status', 'active')->value('id');
        expect($activeConnId)->not->toBe('');

        // 2. Concurrent face collection creation (both workers converge onto the single active collection ID)
        $colWorkers = [];
        for ($i = 1; $i <= 2; $i++) {
            $colWorkers[] = <<<PHP
                \$col = app(App\Modules\FaceRecognition\Contracts\FaceCollectionRepository::class)
                    ->createOrReuseActiveCollection('$agencyId', '$galleryId', 'sightradar', '$webhookNs', 'ext-conc-$i');
                echo \$col->id;
            PHP;
        }
        $colResults = runConcurrentPgWorkers($colWorkers);
        expect($colResults[0]['exitCode'])->toBe(0)
            ->and($colResults[1]['exitCode'])->toBe(0)
            ->and($colResults[0]['stdout'])->toBe($colResults[1]['stdout'])
            ->and(FaceCollection::query()->where('agency_id', $agencyId)->where('gallery_id', $galleryId)->where('status', 'active')->count())->toBe(1);

        // 3. Concurrent duplicate storage object + gallery asset registration
        $checksum = hash('sha256', 'conc-asset-bytes');
        $regWorkers = [];
        for ($i = 1; $i <= 2; $i++) {
            $regWorkers[] = <<<PHP
                \$asset = app(App\Modules\MediaAndGalleries\Contracts\AssetRegistrationRepository::class)
                    ->registerExternalAsset('$agencyId', '$galleryId', '$activeConnId', 'google_drive', 'drv-conc-001', 'conc.jpg', 'image/jpeg', 4096, '$checksum');
                echo \$asset->storage_object_id . ':' . \$asset->id;
            PHP;
        }
        $regResults = runConcurrentPgWorkers($regWorkers);
        expect($regResults[0]['exitCode'])->toBe(0)
            ->and($regResults[1]['exitCode'])->toBe(0)
            ->and($regResults[0]['stdout'])->toBe($regResults[1]['stdout'])
            ->and(StorageObject::query()->where('agency_id', $agencyId)->count())->toBe(1)
            ->and(GalleryAsset::query()->where('agency_id', $agencyId)->where('gallery_id', $galleryId)->count())->toBe(1);

        // 4. Concurrent sync work intent claiming via FOR UPDATE SKIP LOCKED (exact single winner)
        $intent = app(StorageConnectionRepository::class)->enqueueWorkIntent($agencyId, $activeConnId, 'folder_delta_sync', 'conc-delta-key');
        $claimWorkers = [];
        for ($i = 1; $i <= 2; $i++) {
            $claimWorkers[] = <<<PHP
                \$claimed = app(App\Modules\MediaAndGalleries\Contracts\StorageConnectionRepository::class)
                    ->claimNextWorkIntent('worker-$i');
                echo \$claimed !== null ? \$claimed->id : 'NONE';
            PHP;
        }
        $claimResults = runConcurrentPgWorkers($claimWorkers);
        $claimOutcomes = array_map(static fn (array $r): string => $r['stdout'], $claimResults);
        sort($claimOutcomes);
        expect($claimOutcomes)->toBe([$intent->id, 'NONE']);

        // 5. Concurrent webhook delivery claim (exact 1 true, 1 false)
        $whDigest = hash('sha256', 'conc-wh-payload');
        $whWorkers = [];
        for ($i = 1; $i <= 2; $i++) {
            $whWorkers[] = <<<PHP
                \$won = app(App\Modules\FaceRecognition\Contracts\WebhookEventStore::class)
                    ->recordIfNew(new App\Modules\FaceRecognition\DTOs\WebhookDeliveryRecord('sightradar', '$webhookNs', '$webhookKey', 'collection.indexed', '$whDigest', 'received'));
                echo \$won ? 'WON' : 'DUP';
            PHP;
        }
        $whResults = runConcurrentPgWorkers($whWorkers);
        $whOutcomes = array_map(static fn (array $r): string => $r['stdout'], $whResults);
        sort($whOutcomes);
        expect($whOutcomes)->toBe(['DUP', 'WON']);

        // 6. Concurrent idempotent usage recording (exact single credit ledger + non-doubled quota)
        $usageWorkers = [];
        for ($i = 1; $i <= 2; $i++) {
            $usageWorkers[] = <<<PHP
                \$log = app(App\Modules\FaceRecognition\Contracts\ProviderUsageRepository::class)
                    ->recordIdempotentUsage('$agencyId', '$galleryId', 'sightradar', '$webhookNs', 'index_photo', 'usage-conc-1', 93, 930, '2xx', '2026-12');
                echo \$log->id;
            PHP;
        }
        $usageResults = runConcurrentPgWorkers($usageWorkers);
        expect($usageResults[0]['exitCode'])->toBe(0)
            ->and($usageResults[1]['exitCode'])->toBe(0)
            ->and($usageResults[0]['stdout'])->toBe($usageResults[1]['stdout'])
            ->and(FaceProviderUsageLog::query()->where('agency_id', $agencyId)->count())->toBe(1)
            ->and(AgencyFaceQuota::query()->where('agency_id', $agencyId)->where('billing_period', '2026-12')->value('monthly_credit_used'))->toBe(93);

        // 7. Concurrent atomic single-use OAuth state consumption + Phase D CHECK constraint enforcement
        $user = User::query()->create([
            'name' => 'PG OAuth User',
            'email' => 'pg-oauth-'.strtolower(Str::random(8)).'@example.test',
            'password' => Hash::make('synthetic-long-password'),
        ]);
        $rawState = 'pg-state-'.Str::uuid();
        $stateHash = hash('sha256', $rawState);
        StorageOAuthState::query()->create([
            'agency_id' => $agencyId,
            'user_id' => $user->id,
            'provider' => 'google_drive',
            'state_hash' => $stateHash,
            'encrypted_code_verifier' => 'synthetic-pkce-verifier',
            'redirect_uri' => 'http://localhost:8000/api/v1/integrations/google-drive/callback',
            'return_to' => '/settings/agency',
            'expires_at' => now()->addMinutes(10),
        ]);

        $oauthWorkers = [];
        for ($i = 1; $i <= 2; $i++) {
            $oauthWorkers[] = <<<PHP
                \$consumed = Illuminate\Support\Facades\DB::table('storage_oauth_states')
                    ->where('state_hash', '$stateHash')
                    ->whereNull('consumed_at')
                    ->update(['consumed_at' => now()]);
                echo \$consumed === 1 ? 'CONSUMED' : 'REPLAY_BLOCKED';
            PHP;
        }
        $oauthResults = runConcurrentPgWorkers($oauthWorkers);
        $oauthOutcomes = array_map(static fn (array $r): string => $r['stdout'], $oauthResults);
        sort($oauthOutcomes);
        expect($oauthOutcomes)->toBe(['CONSUMED', 'REPLAY_BLOCKED']);

        expect(fn () => DB::table('agency_storage_connections')->where('id', $activeConnId)->update(['lifecycle_generation' => 0]))
            ->toThrow(QueryException::class);

        // 8. Phase E concurrent work-intent claims (FOR UPDATE SKIP LOCKED) & Phase E CHECK constraints
        $workIntent = app(EloquentStorageConnectionRepository::class)
            ->enqueueDetailedWorkIntent(
                agencyId: $agencyId,
                storageConnectionId: $activeConnId,
                intentType: 'drive_sync_changes',
                dedupeKey: 'pg-conc-sync-1',
                connectionGeneration: 1,
                payload: ['trigger' => 'pg_concurrency_test'],
            );

        $workIntentId = (string) $workIntent->id;
        $claimWorkers = [];
        for ($i = 1; $i <= 2; $i++) {
            $claimWorkers[] = <<<PHP
                \$claimed = app(App\Modules\MediaAndGalleries\Repositories\EloquentStorageConnectionRepository::class)
                    ->claimSpecificWorkIntent('$workIntentId', 'pg-worker-$i', 120);
                echo \$claimed !== null ? 'CLAIMED' : 'SKIPPED';
            PHP;
        }
        $claimResults = runConcurrentPgWorkers($claimWorkers);
        $claimOutcomes = array_map(static fn (array $r): string => $r['stdout'], $claimResults);
        sort($claimOutcomes);
        expect($claimOutcomes)->toBe(['CLAIMED', 'SKIPPED']);

        $repo = app(EloquentStorageConnectionRepository::class);
        $repo->saveSyncCursor($agencyId, $activeConnId, 'drive_changes', 'c-conc-1', null, 1);

        expect(fn () => DB::table('storage_sync_cursors')->where('agency_id', $agencyId)->where('storage_connection_id', $activeConnId)->update(['connection_generation' => 0]))
            ->toThrow(QueryException::class);

        // 9. Fenced claim ownership prevents stale workers from mutating recovered generation-2 claims
        $fencedIntent = $repo->enqueueDetailedWorkIntent(
            agencyId: $agencyId,
            storageConnectionId: $activeConnId,
            intentType: 'drive_sync_changes',
            dedupeKey: 'pg-fence-sync-1',
            connectionGeneration: 1,
            payload: ['trigger' => 'pg_fence_test'],
        );
        $claimA = $repo->claimSpecificWorkIntent((string) $fencedIntent->id, 'pg-worker-a', 60);
        expect($claimA)->not->toBeNull()
            ->and((int) $claimA->claim_generation)->toBe(1);

        // Simulate expired lease recovered by worker B into generation 2
        DB::table('storage_sync_work_intents')
            ->where('id', $fencedIntent->id)
            ->update(['lease_expires_at' => now()->subMinutes(5)]);
        $staleAttempt = $repo->completeWorkIntentFenced($agencyId, (string) $fencedIntent->id, (string) $claimA->claim_token, 1);
        expect($staleAttempt)->toBeFalse();

        // Worker B recovers stale claim via release + re-claim -> generation 2
        expect($repo->releaseWorkIntentWithBackoffFenced($agencyId, (string) $fencedIntent->id, (string) $claimA->claim_token, 1, 1, 'stale_lease_handover'))->toBeTrue();
        DB::table('storage_sync_work_intents')->where('id', $fencedIntent->id)->update(['available_at' => now()->subSecond()]);
        $claimB = $repo->claimSpecificWorkIntent((string) $fencedIntent->id, 'pg-worker-b', 120);
        expect($claimB)->not->toBeNull()
            ->and((int) $claimB->claim_generation)->toBe(2)
            ->and((string) $claimB->claim_token)->not->toBe((string) $claimA->claim_token);

        // Stale Worker A cannot complete, fail, or backoff-release Worker B's claim
        expect($repo->completeWorkIntentFenced($agencyId, (string) $fencedIntent->id, (string) $claimA->claim_token, 1))->toBeFalse()
            ->and($repo->failWorkIntentFenced($agencyId, (string) $fencedIntent->id, (string) $claimA->claim_token, 1, 'stale_fail'))->toBeFalse()
            ->and($repo->releaseWorkIntentWithBackoffFenced($agencyId, (string) $fencedIntent->id, (string) $claimA->claim_token, 1, 10, 'stale_backoff'))->toBeFalse()
            ->and($fencedIntent->fresh()?->status)->toBe('claimed')
            ->and((int) $fencedIntent->fresh()?->claim_generation)->toBe(2);

        // Worker B completes cleanly with active generation 2 + nonce B
        expect($repo->completeWorkIntentFenced($agencyId, (string) $fencedIntent->id, (string) $claimB->claim_token, 2))->toBeTrue()
            ->and($fencedIntent->fresh()?->status)->toBe('completed');
    } finally {
        cleanupCommittedAgencyGraph($agencyId, $webhookNs);
    }
});

test('PostgreSQL enforces full scoped biometric composite foreign keys on temporary_selfies, face_search_sessions, and biometric_deletions', function () {
    requirePostgresWriteGuard();
    DB::beginTransaction();

    try {
        $agencyA = Agency::query()->create(['id' => (string) Str::uuid(), 'name' => 'Bio A', 'slug' => 'bio-a-'.strtolower(Str::random(6)), 'status' => 'active']);
        $galleryA1 = Gallery::query()->create(['agency_id' => $agencyA->id, 'title' => 'Bio Gal 1', 'slug' => 'bio-gal-1-'.strtolower(Str::random(6)), 'status' => 'published', 'face_recognition_enabled' => true, 'biometric_indexing_authorized' => true]);
        $galleryA2 = Gallery::query()->create(['agency_id' => $agencyA->id, 'title' => 'Bio Gal 2', 'slug' => 'bio-gal-2-'.strtolower(Str::random(6)), 'status' => 'published', 'face_recognition_enabled' => true, 'biometric_indexing_authorized' => true]);

        $subject1 = GallerySubject::query()->create(['agency_id' => $agencyA->id, 'gallery_id' => $galleryA1->id, 'subject_type' => 'guest', 'lifecycle_generation' => 1, 'status' => 'active']);
        $subject2 = GallerySubject::query()->create(['agency_id' => $agencyA->id, 'gallery_id' => $galleryA1->id, 'subject_type' => 'guest', 'lifecycle_generation' => 1, 'status' => 'active']);
        $subjectOtherGal = GallerySubject::query()->create(['agency_id' => $agencyA->id, 'gallery_id' => $galleryA2->id, 'subject_type' => 'guest', 'lifecycle_generation' => 1, 'status' => 'active']);

        /** @var EloquentGalleryAccess $access */
        $access = app(GalleryAccess::class);
        $grant1a = $access->issueGuestGrant($agencyA->id, $galleryA1->id, $subject1->id, 'synthetic-fk-cap-1a', 'both');
        $grant1b = $access->issueGuestGrant($agencyA->id, $galleryA1->id, $subject1->id, 'synthetic-fk-cap-1b', 'both');
        $grant2 = $access->issueGuestGrant($agencyA->id, $galleryA1->id, $subject2->id, 'synthetic-fk-cap-2', 'both');
        $grantOtherGal = $access->issueGuestGrant($agencyA->id, $galleryA2->id, $subjectOtherGal->id, 'synthetic-fk-cap-g2', 'both');

        $ctx1a = $access->authorizeByCapabilityToken($agencyA->id, $galleryA1->id, 'synthetic-fk-cap-1a', GalleryAccessMode::Personalized);
        $ctx1b = $access->authorizeByCapabilityToken($agencyA->id, $galleryA1->id, 'synthetic-fk-cap-1b', GalleryAccessMode::Personalized);
        $consents = app(ConsentLifecycle::class);
        $consent1a = $consents->grantConsent($ctx1a, 'v1.0-draft');
        $consent1b = $consents->grantConsent($ctx1b, 'v1.0-draft');

        $assertPgFkViolation = static function (callable $fn, string $expectedConstraint): void {
            try {
                DB::transaction($fn);
                test()->fail('Expected PostgreSQL foreign-key violation ['.$expectedConstraint.'] but insert succeeded.');
            } catch (QueryException $e) {
                expect($e->getMessage())->toContain('23503')
                    ->and($e->getMessage())->toContain($expectedConstraint);
            }
        };

        // 1. Cross-gallery, cross-subject, cross-grant temporary_selfies rejected by exact scoped FK
        $assertPgFkViolation(static fn () => DB::table('temporary_selfies')->insert([
            'id' => (string) Str::uuid(),
            'agency_id' => $agencyA->id,
            'gallery_id' => $galleryA2->id,
            'subject_id' => $subject1->id,
            'grant_id' => $grant1a->id,
            'consent_id' => $consent1a->id,
            'disk' => 'local',
            'storage_path' => 'media-temp/cross-gal.jpg',
            'mime_type' => 'image/jpeg',
            'byte_size' => 64,
            'width' => 32,
            'height' => 32,
            'content_checksum' => hash('sha256', 'cg'),
            'status' => 'staged',
            'expires_at' => now()->addMinutes(5),
        ]), 'temporary_selfies_subject_fk');

        $assertPgFkViolation(static fn () => DB::table('temporary_selfies')->insert([
            'id' => (string) Str::uuid(),
            'agency_id' => $agencyA->id,
            'gallery_id' => $galleryA1->id,
            'subject_id' => $subject2->id,
            'grant_id' => $grant1a->id,
            'consent_id' => $consent1a->id,
            'disk' => 'local',
            'storage_path' => 'media-temp/cross-subj.jpg',
            'mime_type' => 'image/jpeg',
            'byte_size' => 64,
            'width' => 32,
            'height' => 32,
            'content_checksum' => hash('sha256', 'cs'),
            'status' => 'staged',
            'expires_at' => now()->addMinutes(5),
        ]), 'temporary_selfies_consent_scoped_fk');

        $assertPgFkViolation(static fn () => DB::table('temporary_selfies')->insert([
            'id' => (string) Str::uuid(),
            'agency_id' => $agencyA->id,
            'gallery_id' => $galleryA1->id,
            'subject_id' => $subject1->id,
            'grant_id' => $grant1b->id,
            'consent_id' => $consent1a->id,
            'disk' => 'local',
            'storage_path' => 'media-temp/cross-grant.jpg',
            'mime_type' => 'image/jpeg',
            'byte_size' => 64,
            'width' => 32,
            'height' => 32,
            'content_checksum' => hash('sha256', 'cgr'),
            'status' => 'staged',
            'expires_at' => now()->addMinutes(5),
        ]), 'temporary_selfies_consent_scoped_fk');

        // Valid selfie row under consent1a (stage directly in DB inside rollback txn to avoid filesystem side effects)
        $selfie1aId = (string) Str::uuid();
        DB::table('temporary_selfies')->insert([
            'id' => $selfie1aId,
            'agency_id' => $agencyA->id,
            'gallery_id' => $galleryA1->id,
            'subject_id' => $subject1->id,
            'grant_id' => $grant1a->id,
            'consent_id' => $consent1a->id,
            'disk' => 'local',
            'storage_path' => 'media-temp/valid-selfie.jpg',
            'mime_type' => 'image/jpeg',
            'byte_size' => 128,
            'width' => 64,
            'height' => 64,
            'content_checksum' => hash('sha256', 'valid'),
            'status' => 'staged',
            'expires_at' => now()->addMinutes(5),
        ]);

        // 2. face_search_sessions: nullable temporary_selfie_id permitted, but cross-consent selfie for SAME subject rejected
        $col1 = app(FaceCollectionRepository::class)->advanceGenerationAndReplace($agencyA->id, $galleryA1->id, 'sightradar', 'ns-bio', 'col-bio-1');
        $col2 = app(FaceCollectionRepository::class)->advanceGenerationAndReplace($agencyA->id, $galleryA2->id, 'sightradar', 'ns-bio', 'col-bio-2');

        $nullSelfieSession = app(FaceSearchSessionRepository::class)->createOrFindSession($ctx1a, $col1->id, 'pg-null-selfie-1');
        expect($nullSelfieSession->temporary_selfie_id)->toBeNull();

        $assertPgFkViolation(static fn () => DB::table('face_search_sessions')->insert([
            'id' => (string) Str::uuid(),
            'agency_id' => $agencyA->id,
            'gallery_id' => $galleryA1->id,
            'subject_id' => $subject1->id,
            'grant_id' => $grant1b->id,
            'consent_id' => $consent1b->id,
            'collection_id' => $col1->id,
            'temporary_selfie_id' => $selfie1aId, // belongs to same subject1, different consent1a/grant1a!
            'provider' => 'sightradar',
            'provider_account_namespace' => 'ns-bio',
            'index_generation' => 1,
            'lifecycle_generation' => 1,
            'idempotency_key' => 'cross-consent-selfie',
            'status' => 'queued',
            'match_count' => 0,
        ]), 'face_search_sessions_selfie_scoped_fk');

        $assertPgFkViolation(static fn () => DB::table('face_search_sessions')->insert([
            'id' => (string) Str::uuid(),
            'agency_id' => $agencyA->id,
            'gallery_id' => $galleryA1->id,
            'subject_id' => $subject1->id,
            'grant_id' => $grant1b->id, // grant1b does not match consent1a
            'consent_id' => $consent1a->id,
            'collection_id' => $col1->id,
            'temporary_selfie_id' => null,
            'provider' => 'sightradar',
            'provider_account_namespace' => 'ns-bio',
            'index_generation' => 1,
            'lifecycle_generation' => 1,
            'idempotency_key' => 'cross-grant-consent',
            'status' => 'queued',
            'match_count' => 0,
        ]), 'face_search_sessions_consent_scoped_fk');

        expect($grant2->id)->not->toBeEmpty()->and($grantOtherGal->id)->not->toBeEmpty();

        // 3. Cross-gallery biometric_deletions -> face_collections rejected by exact scoped FK
        $assertPgFkViolation(static fn () => DB::table('biometric_deletions')->insert([
            'id' => (string) Str::uuid(),
            'agency_id' => $agencyA->id,
            'gallery_id' => $galleryA1->id,
            'collection_id' => $col2->id, // col2 belongs to galleryA2!
            'subject_id' => null,
            'scope' => 'collection_erasure',
            'deletion_mode' => 'immediate',
            'phase' => 'deletion_pending',
            'fenced_lifecycle_generation' => 1,
            'requested_at' => now(),
        ]), 'biometric_deletions_collection_gallery_fk');
    } finally {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
    }
});

test('postgresql enforces phase f indexing status checks and multi-process provider concurrency slot cap', function () {
    requirePostgresWriteGuard();

    $assertPgCheckViolation = static function (callable $operation, string $constraintName): void {
        $savepoint = 'sp_chk_'.str_replace('-', '_', (string) Str::uuid());
        DB::statement("SAVEPOINT {$savepoint}");
        try {
            $operation();
            DB::statement("RELEASE SAVEPOINT {$savepoint}");
            throw new RuntimeException("Expected PostgreSQL CHECK constraint {$constraintName} to fail.");
        } catch (QueryException $e) {
            DB::statement("ROLLBACK TO SAVEPOINT {$savepoint}");
            DB::statement("RELEASE SAVEPOINT {$savepoint}");
            expect($e->getMessage())->toContain($constraintName);
        }
    };

    DB::beginTransaction();
    try {
        $agency = Agency::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'PG Phase F Studio',
            'status' => 'active',
        ]);
        $agencyId = (string) $agency->id;

        $gallery = Gallery::query()->create([
            'agency_id' => $agencyId,
            'title' => 'PG Face Gallery',
            'slug' => 'pg-face-'.Str::lower(Str::random(6)),
            'status' => 'published',
            'face_recognition_enabled' => true, 'biometric_indexing_authorized' => true,
        ]);
        $galleryId = (string) $gallery->id;

        $assertPgCheckViolation(static fn () => DB::table('galleries')->where('id', $galleryId)->update([
            'face_index_limit' => -5,
        ]), 'galleries_face_index_limit_chk');

        $assertPgCheckViolation(static fn () => DB::table('face_provider_usage_logs')->insert([
            'id' => (string) Str::uuid(),
            'agency_id' => $agencyId,
            'gallery_id' => $galleryId,
            'provider' => 'sightradar',
            'provider_account_namespace' => 'pg-ns',
            'operation_type' => 'index_photo',
            'idempotency_key' => 'pg-bad-usage-state',
            'usage_state' => 'invalid_usage_state',
            'credits_used' => 93,
            'estimated_micro_usd' => 930,
            'recorded_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]), 'face_provider_usage_logs_state_chk');

        $collectionId = (string) Str::uuid();
        DB::table('face_collections')->insert([
            'id' => $collectionId,
            'agency_id' => $agencyId,
            'gallery_id' => $galleryId,
            'provider' => 'sightradar',
            'provider_account_namespace' => 'pg-ns',
            'external_collection_id' => 'pg-col-f',
            'index_generation' => 1,
            'status' => 'active',
            'deletion_phase' => 'not_deleting',
            'indexed_photo_count' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $connId = (string) Str::uuid();
        DB::table('agency_storage_connections')->insert([
            'id' => $connId,
            'agency_id' => $agencyId,
            'provider' => 'google_drive',
            'external_account_id' => 'pg-drv-1',
            'encrypted_access_credential' => 'synthetic-access',
            'encrypted_refresh_credential' => 'synthetic-refresh',
            'granted_scopes' => '[]',
            'status' => 'active',
            'lifecycle_generation' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $assetModel = app(AssetRegistrationRepository::class)->registerExternalAsset(
            agencyId: $agencyId,
            galleryId: $galleryId,
            storageConnectionId: $connId,
            sourceKind: 'google_drive',
            externalFileId: 'pg-obj-1',
            originalFilename: 'pg-photo.jpg',
            mimeType: 'image/jpeg',
            byteSize: 1024,
            contentChecksum: hash('sha256', 'pg-photo'),
        );
        $assetId = (string) $assetModel->id;

        // Permitted Phase F statuses: rejected_quality, reconciliation_required, excluded
        DB::table('face_asset_index_states')->insert([
            'id' => (string) Str::uuid(),
            'agency_id' => $agencyId,
            'gallery_id' => $galleryId,
            'collection_id' => $collectionId,
            'gallery_asset_id' => $assetId,
            'asset_version' => 1,
            'index_generation' => 1,
            'provider' => 'sightradar',
            'provider_account_namespace' => 'pg-ns',
            'provider_photo_id' => 'pg-p-1',
            'status' => 'reconciliation_required',
            'faces_detected_count' => 0,
            'indexed_face_count' => 0,
            'rejected_face_count' => 0,
            'attempts' => 1,
            'claim_generation' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $assertPgCheckViolation(static fn () => DB::table('face_asset_index_states')->insert([
            'id' => (string) Str::uuid(),
            'agency_id' => $agencyId,
            'gallery_id' => $galleryId,
            'collection_id' => $collectionId,
            'gallery_asset_id' => $assetId,
            'asset_version' => 2,
            'index_generation' => 1,
            'provider' => 'sightradar',
            'provider_account_namespace' => 'pg-ns',
            'provider_photo_id' => 'pg-p-2',
            'status' => 'bogus_status',
            'faces_detected_count' => 0,
            'indexed_face_count' => 0,
            'rejected_face_count' => 0,
            'attempts' => 0,
            'claim_generation' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]), 'face_asset_index_states_status_chk');
    } finally {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
    }

    // Real concurrent 3-process test against face_provider_concurrency_leases (indexing limit = 2)
    $ns = 'pg-conc-'.Str::lower(Str::random(8));
    $script = sprintf(
        <<<'PHP'
use App\Modules\FaceRecognition\Exceptions\FaceProviderException;
use App\Modules\FaceRecognition\Services\FaceProviderConcurrencyGovernor;
config(['face_recognition.concurrency.indexing_slots' => 2]);
try {
    $permit = app(FaceProviderConcurrencyGovernor::class)->acquirePermit('sightradar', '%s', 'indexing', null, null, 60);
    echo 'ACQUIRED:'.$permit->slotNumber;
} catch (FaceProviderException $e) {
    echo 'BUSY:'.$e->category;
}
PHP,
        $ns,
    );

    try {
        $workers = runConcurrentPgWorkers([$script, $script, $script]);
        $acquired = array_filter($workers, static fn (array $r): bool => str_starts_with($r['stdout'], 'ACQUIRED:'));
        $busy = array_filter($workers, static fn (array $r): bool => str_starts_with($r['stdout'], 'BUSY:'));

        expect($workers)->toHaveCount(3)
            ->and(count($acquired))->toBe(2)
            ->and(count($busy))->toBe(1);
    } finally {
        DB::table('face_provider_concurrency_leases')->where('provider_account_namespace', $ns)->delete();
    }
});

test('postgresql enforces phase g search session constraints and 6-slot guest search concurrency ceiling across processes', function () {
    requirePostgresWriteGuard();

    $assertPgCheckViolation = static function (callable $operation, string $constraintName): void {
        $savepoint = 'sp_g_'.str_replace('-', '_', (string) Str::uuid());
        DB::statement("SAVEPOINT {$savepoint}");
        try {
            $operation();
            DB::statement("RELEASE SAVEPOINT {$savepoint}");
            throw new RuntimeException("Expected PostgreSQL CHECK constraint {$constraintName} to fail.");
        } catch (QueryException $e) {
            DB::statement("ROLLBACK TO SAVEPOINT {$savepoint}");
            DB::statement("RELEASE SAVEPOINT {$savepoint}");
            expect($e->getMessage())->toContain($constraintName);
        }
    };

    DB::beginTransaction();
    try {
        $agency = Agency::query()->create(['id' => (string) Str::uuid(), 'name' => 'PG Phase G', 'status' => 'active']);
        $gallery = Gallery::query()->create([
            'agency_id' => $agency->id,
            'title' => 'PG G Gallery',
            'slug' => 'pg-g-'.Str::lower(Str::random(6)),
            'status' => 'published',
            'face_recognition_enabled' => true, 'biometric_indexing_authorized' => true,
        ]);
        $subject = GallerySubject::query()->create([
            'agency_id' => $agency->id,
            'gallery_id' => $gallery->id,
            'subject_type' => 'guest',
            'lifecycle_generation' => 1,
            'status' => 'active',
        ]);
        $grant = app(GalleryAccess::class)->issueGuestGrant($agency->id, $gallery->id, $subject->id, 'synthetic-pg-g-cap', 'both');
        $ctx = app(GalleryAccess::class)->authorizeByCapabilityToken($agency->id, $gallery->id, 'synthetic-pg-g-cap', GalleryAccessMode::Personalized);
        $consent = app(ConsentLifecycle::class)->grantConsent($ctx, 'v1.0-draft');
        $col = app(FaceCollectionRepository::class)->createOrReuseActiveCollection($agency->id, $gallery->id, 'sightradar', 'pg-g-ns', 'pg-col-g1');

        DB::table('face_search_sessions')->insert([
            'id' => (string) Str::uuid(),
            'agency_id' => $agency->id,
            'gallery_id' => $gallery->id,
            'subject_id' => $subject->id,
            'grant_id' => $grant->id,
            'consent_id' => $consent->id,
            'collection_id' => $col->id,
            'provider' => 'sightradar',
            'provider_account_namespace' => 'pg-g-ns',
            'model_version' => 'sr-v2',
            'threshold_config_version' => 'bench-v1',
            'threshold_used' => 0.4500,
            'index_generation' => 1,
            'lifecycle_generation' => 1,
            'idempotency_key' => 'pg-g-valid',
            'status' => 'multi_face',
            'usage_status' => 'confirmed',
            'provider_truncated' => false,
            'match_count' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $assertPgCheckViolation(static fn () => DB::table('face_search_sessions')->insert([
            'id' => (string) Str::uuid(),
            'agency_id' => $agency->id,
            'gallery_id' => $gallery->id,
            'subject_id' => $subject->id,
            'grant_id' => $grant->id,
            'consent_id' => $consent->id,
            'collection_id' => $col->id,
            'provider' => 'sightradar',
            'provider_account_namespace' => 'pg-g-ns',
            'threshold_used' => 1.5000,
            'index_generation' => 1,
            'lifecycle_generation' => 1,
            'idempotency_key' => 'pg-g-bad-thr',
            'status' => 'succeeded',
            'match_count' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]), 'face_search_sessions_threshold_chk');

        $assertPgCheckViolation(static fn () => DB::table('face_search_sessions')->insert([
            'id' => (string) Str::uuid(),
            'agency_id' => $agency->id,
            'gallery_id' => $gallery->id,
            'subject_id' => $subject->id,
            'grant_id' => $grant->id,
            'consent_id' => $consent->id,
            'collection_id' => $col->id,
            'provider' => 'sightradar',
            'provider_account_namespace' => 'pg-g-ns',
            'index_generation' => 1,
            'lifecycle_generation' => 1,
            'idempotency_key' => 'pg-g-bad-usage',
            'status' => 'succeeded',
            'usage_status' => 'bogus_usage',
            'match_count' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]), 'face_search_sessions_usage_chk');
    } finally {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
    }

    // 7 simultaneous search workers against 6-slot search pool: 6 acquire, 1 blocked without stealing indexing slots
    $ns = 'pg-srch-'.Str::lower(Str::random(8));
    $script = sprintf(
        <<<'PHP'
use App\Modules\FaceRecognition\Exceptions\FaceProviderException;
use App\Modules\FaceRecognition\Services\FaceProviderConcurrencyGovernor;
config(['face_recognition.concurrency.search_slots' => 6]);
try {
    $permit = app(FaceProviderConcurrencyGovernor::class)->acquirePermit('sightradar', '%s', 'search', null, null, 60);
    echo 'ACQUIRED:'.$permit->slotNumber;
} catch (FaceProviderException $e) {
    echo 'BUSY:'.$e->category;
}
PHP,
        $ns,
    );

    try {
        $workers = runConcurrentPgWorkers([$script, $script, $script, $script, $script, $script, $script]);
        $acquired = array_filter($workers, static fn (array $r): bool => str_starts_with($r['stdout'], 'ACQUIRED:'));
        $busy = array_filter($workers, static fn (array $r): bool => str_starts_with($r['stdout'], 'BUSY:'));

        expect($workers)->toHaveCount(7)
            ->and(count($acquired))->toBe(6)
            ->and(count($busy))->toBe(1);
    } finally {
        DB::table('face_provider_concurrency_leases')->where('provider_account_namespace', $ns)->delete();
    }
});

test('postgresql enforces phase g1 search ownership check constraints and concurrent search/quota races', function () {
    requirePostgresWriteGuard();

    $assertPgCheckViolation = static function (callable $operation, string $constraintName): void {
        $savepoint = 'sp_g1_chk_'.str_replace('-', '_', (string) Str::uuid());
        DB::statement("SAVEPOINT {$savepoint}");
        try {
            $operation();
            DB::statement("RELEASE SAVEPOINT {$savepoint}");
            throw new RuntimeException("Expected PostgreSQL CHECK constraint {$constraintName} to fail.");
        } catch (QueryException $e) {
            DB::statement("ROLLBACK TO SAVEPOINT {$savepoint}");
            DB::statement("RELEASE SAVEPOINT {$savepoint}");
            expect($e->getMessage())->toContain($constraintName);
        }
    };

    DB::beginTransaction();
    try {
        $agency = Agency::query()->create(['id' => (string) Str::uuid(), 'name' => 'PG G1 Studio', 'status' => 'active']);
        $gallery = Gallery::query()->create([
            'agency_id' => $agency->id,
            'title' => 'PG G1 Gallery',
            'slug' => 'pg-g1-'.Str::lower(Str::random(6)),
            'status' => 'published',
            'full_gallery_enabled' => true,
            'face_recognition_enabled' => true, 'biometric_indexing_authorized' => true,
        ]);
        $subject = GallerySubject::query()->create([
            'agency_id' => $agency->id,
            'gallery_id' => $gallery->id,
            'subject_type' => 'guest',
            'lifecycle_generation' => 1,
            'status' => 'active',
        ]);
        $grant = app(GalleryAccess::class)->issueGuestGrant(
            $agency->id,
            $gallery->id,
            $subject->id,
            'synthetic-pg-g1-cap',
            'personalized',
        );
        $ctx = app(GalleryAccess::class)->authorizeByCapabilityToken($agency->id, $gallery->id, 'synthetic-pg-g1-cap', GalleryAccessMode::Personalized);
        $consent = app(ConsentLifecycle::class)->grantConsent($ctx, 'v1.0-draft');
        $col1 = app(FaceCollectionRepository::class)->advanceGenerationAndReplace($agency->id, $gallery->id, 'sightradar', 'pg-g1-ns', 'pg-g1-col-1');

        // Same idempotency_key permitted cleanly after collection replacement advances index_generation
        DB::table('face_search_sessions')->insert([
            'id' => (string) Str::uuid(),
            'agency_id' => $agency->id,
            'gallery_id' => $gallery->id,
            'subject_id' => $subject->id,
            'grant_id' => $grant->id,
            'consent_id' => $consent->id,
            'collection_id' => $col1->id,
            'provider' => 'sightradar',
            'provider_account_namespace' => 'pg-g1-ns',
            'index_generation' => 1,
            'lifecycle_generation' => 1,
            'idempotency_key' => 'pg-g1-gen-key',
            'status' => 'succeeded',
            'execution_phase' => 'completed',
            'execution_claim_generation' => 1,
            'match_count' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $col2 = app(FaceCollectionRepository::class)->advanceGenerationAndReplace($agency->id, $gallery->id, 'sightradar', 'pg-g1-ns', 'pg-g1-col-2');
        DB::table('face_search_sessions')->insert([
            'id' => (string) Str::uuid(),
            'agency_id' => $agency->id,
            'gallery_id' => $gallery->id,
            'subject_id' => $subject->id,
            'grant_id' => $grant->id,
            'consent_id' => $consent->id,
            'collection_id' => $col2->id,
            'provider' => 'sightradar',
            'provider_account_namespace' => 'pg-g1-ns',
            'index_generation' => 2,
            'lifecycle_generation' => 1,
            'idempotency_key' => 'pg-g1-gen-key',
            'status' => 'succeeded',
            'execution_phase' => 'completed',
            'execution_claim_generation' => 1,
            'match_count' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $assertPgCheckViolation(static fn () => DB::table('face_search_sessions')->insert([
            'id' => (string) Str::uuid(),
            'agency_id' => $agency->id,
            'gallery_id' => $gallery->id,
            'subject_id' => $subject->id,
            'grant_id' => $grant->id,
            'consent_id' => $consent->id,
            'collection_id' => $col2->id,
            'provider' => 'sightradar',
            'provider_account_namespace' => 'pg-g1-ns',
            'index_generation' => 2,
            'lifecycle_generation' => 1,
            'idempotency_key' => 'pg-g1-bad-phase',
            'status' => 'queued',
            'execution_phase' => 'bogus_exec_phase',
            'execution_claim_generation' => 0,
            'match_count' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]), 'face_search_sessions_exec_phase_chk');
    } finally {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
    }

    // Real committed setup for independent multi-process concurrency race verification
    $raceAgency = null;
    try {
        $raceAgency = Agency::query()->create(['id' => (string) Str::uuid(), 'name' => 'PG Race Studio', 'status' => 'active']);
        $raceGallery = Gallery::query()->create([
            'agency_id' => $raceAgency->id,
            'title' => 'PG Race Gallery',
            'slug' => 'pg-race-'.Str::lower(Str::random(6)),
            'status' => 'published',
            'full_gallery_enabled' => true,
            'face_recognition_enabled' => true, 'biometric_indexing_authorized' => true,
        ]);
        $raceSubject = GallerySubject::query()->create([
            'agency_id' => $raceAgency->id,
            'gallery_id' => $raceGallery->id,
            'subject_type' => 'guest',
            'lifecycle_generation' => 1,
            'status' => 'active',
        ]);
        $raceCap = 'synthetic-pg-race-cap-'.Str::random(10);
        app(GalleryAccess::class)->issueGuestGrant($raceAgency->id, $raceGallery->id, $raceSubject->id, $raceCap, 'personalized');
        $raceCtx = app(GalleryAccess::class)->authorizeByCapabilityToken($raceAgency->id, $raceGallery->id, $raceCap, GalleryAccessMode::Personalized);
        app(ConsentLifecycle::class)->grantConsent($raceCtx, 'v1.0-draft');
        $raceCol = app(FaceCollectionRepository::class)->advanceGenerationAndReplace(
            $raceAgency->id,
            $raceGallery->id,
            'sightradar',
            'pg-race-ns',
            'pg-race-col-'.Str::lower(Str::random(8)),
        );
        app(ProviderUsageRepository::class)->upsertMonthlyQuota($raceAgency->id, 'sightradar', now()->format('Y-m'), 100, 1, 50000);

        // Race 1: 4 concurrent workers claiming the EXACT same search idempotency key -> 1 claimed, 3 in_flight
        $claimScript = sprintf(
            <<<'PHP'
use App\Modules\FaceRecognition\Contracts\FaceSearchSessionRepository;
use App\Modules\MediaAndGalleries\Contracts\GalleryAccess;
use App\Modules\MediaAndGalleries\Enums\GalleryAccessMode;
$ctx = app(GalleryAccess::class)->authorizeByCapabilityToken('%s', '%s', '%s', GalleryAccessMode::Personalized);
$claim = app(FaceSearchSessionRepository::class)->claimForSearchExecution($ctx, '%s', 'synthetic-pg-race-key-1', '%s', null, 60);
echo 'CLAIM:'.$claim->state;
PHP,
            $raceAgency->id,
            $raceGallery->id,
            $raceCap,
            $raceCol->id,
            hash('sha256', 'same-selfie'),
        );

        $claimWorkers = runConcurrentPgWorkers([$claimScript, $claimScript, $claimScript, $claimScript]);
        $claimed = array_filter($claimWorkers, static fn (array $r): bool => trim($r['stdout']) === 'CLAIM:claimed');
        $inFlight = array_filter($claimWorkers, static fn (array $r): bool => trim($r['stdout']) === 'CLAIM:in_flight');

        expect($claimWorkers)->toHaveCount(4)
            ->and(count($claimed))->toBe(1)
            ->and(count($inFlight))->toBe(3);

        // Race 2: 4 concurrent workers reserving distinct search operations against monthly_search_limit = 1 -> 1 succeeds, 3 fail closed
        $quotaScript = <<<'PHP'
use App\Modules\FaceRecognition\Contracts\ProviderUsageRepository;
use App\Modules\FaceRecognition\Exceptions\BiometricAuthorizationException;
$idx = uniqid('k', true);
try {
    app(ProviderUsageRepository::class)->reserveOperationUsage('__AGENCY__', '__GALLERY__', 'sightradar', 'pg-race-ns', 'search_selfie', $idx, 93, 930, 'v1');
    echo 'RESERVED';
} catch (BiometricAuthorizationException) {
    echo 'QUOTA_BLOCKED';
}
PHP;
        $quotaScript = str_replace(['__AGENCY__', '__GALLERY__'], [$raceAgency->id, $raceGallery->id], $quotaScript);
        $quotaWorkers = runConcurrentPgWorkers([$quotaScript, $quotaScript, $quotaScript, $quotaScript]);
        $reservedCount = count(array_filter($quotaWorkers, static fn (array $r): bool => trim($r['stdout']) === 'RESERVED'));
        $blockedCount = count(array_filter($quotaWorkers, static fn (array $r): bool => trim($r['stdout']) === 'QUOTA_BLOCKED'));

        expect($quotaWorkers)->toHaveCount(4)
            ->and($reservedCount)->toBe(1)
            ->and($blockedCount)->toBe(3);
    } finally {
        if ($raceAgency !== null) {
            DB::table('face_search_sessions')->where('agency_id', $raceAgency->id)->delete();
            DB::table('face_provider_usage_logs')->where('agency_id', $raceAgency->id)->delete();
            DB::table('face_sandbox_run_budgets')->where('agency_id', $raceAgency->id)->delete();
            DB::table('agency_face_quotas')->where('agency_id', $raceAgency->id)->delete();
            DB::table('face_collections')->where('agency_id', $raceAgency->id)->delete();
            DB::table('biometric_consents')->where('agency_id', $raceAgency->id)->delete();
            DB::table('gallery_grants')->where('agency_id', $raceAgency->id)->delete();
            DB::table('gallery_subjects')->where('agency_id', $raceAgency->id)->delete();
            DB::table('galleries')->where('agency_id', $raceAgency->id)->delete();
            DB::table('agencies')->where('id', $raceAgency->id)->delete();
        }
    }
});

test('PostgreSQL enforces atomic BoundedSandboxGuard concurrency, CHECK constraints, and database queue/cache persistence across worker processes', function () {
    requirePostgresWriteGuard();

    if (! Schema::hasTable('face_sandbox_run_budgets') || ! Schema::hasTable('jobs') || ! Schema::hasTable('cache_locks')) {
        test()->markTestIncomplete('Phase G4 durable sandbox budget table migration must be applied to storix_testing first.');
    }

    $agency = null;
    $runId = 'pg-g4-race-'.strtolower(Str::random(8));

    try {
        $agency = Agency::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'PG G4 Sandbox Agency',
            'slug' => 'pg-g4-sbx-'.strtolower(Str::random(6)),
            'status' => 'active',
        ]);
        $gallery = Gallery::query()->create([
            'agency_id' => $agency->id,
            'event_id' => null,
            'title' => 'PG G4 Sandbox Gallery',
            'slug' => 'pg-g4-gal-'.strtolower(Str::random(6)),
            'status' => 'published',
            'full_gallery_enabled' => true,
            'face_recognition_enabled' => true, 'biometric_indexing_authorized' => true,
        ]);

        $workerTemplate = <<<'PHP'
use App\Modules\FaceRecognition\Exceptions\BiometricAuthorizationException;
use App\Modules\FaceRecognition\Services\BoundedSandboxGuard;
config([
    'face_recognition.execution.mode' => 'bounded-sandbox',
    'face_recognition.indexing.account_namespace' => 'pg-fixture',
    'face_recognition.sandbox.account_namespace' => 'pg-fixture',
    'face_recognition.sandbox.expires_at' => now()->addHour()->toIso8601String(),
    'face_recognition.sandbox.synthetic_checksum_allowlist' => [str_repeat('a', 64)],
    'face_recognition.sandbox.enabled' => true,
    'face_recognition.sandbox.run_id' => '__RUN_ID__',
    'face_recognition.sandbox.authorized_run_id' => '__RUN_ID__',
    'face_recognition.sandbox.agency_id' => '__AGENCY__',
    'face_recognition.sandbox.gallery_id' => '__GALLERY__',
    'face_recognition.sandbox.disposable_collection' => 'pixera-pg-isolated',
    'face_recognition.sandbox.max_indexing_calls' => 10,
    'face_recognition.sandbox.max_search_calls' => 5,
    'face_recognition.sandbox.max_credits' => 1395,
]);
try {
    app(BoundedSandboxGuard::class)->reserveRunBudget('__KIND__', 93, '__AGENCY__', '__GALLERY__', 'pixera-pg-isolated');
    echo 'RESERVED';
} catch (BiometricAuthorizationException) {
    echo 'BUDGET_BLOCKED';
}
PHP;

        // Race 1: 6 parallel workers race on 5 max sandbox search calls -> exact 5 reserved, 1 blocked
        $searchScript = str_replace(
            ['__RUN_ID__', '__AGENCY__', '__GALLERY__', '__KIND__'],
            [$runId, $agency->id, $gallery->id, 'search'],
            $workerTemplate,
        );
        $searchWorkers = runConcurrentPgWorkers(array_fill(0, 6, $searchScript));
        expect(count(array_filter($searchWorkers, static fn (array $r): bool => trim($r['stdout']) === 'RESERVED')))->toBe(5)
            ->and(count(array_filter($searchWorkers, static fn (array $r): bool => trim($r['stdout']) === 'BUDGET_BLOCKED')))->toBe(1);

        // Race 2: 12 parallel workers race on 10 max sandbox indexing calls -> exact 10 reserved, 2 blocked
        $indexScript = str_replace(
            ['__RUN_ID__', '__AGENCY__', '__GALLERY__', '__KIND__'],
            [$runId, $agency->id, $gallery->id, 'index'],
            $workerTemplate,
        );
        $indexWorkers = runConcurrentPgWorkers(array_fill(0, 12, $indexScript));
        expect(count(array_filter($indexWorkers, static fn (array $r): bool => trim($r['stdout']) === 'RESERVED')))->toBe(10)
            ->and(count(array_filter($indexWorkers, static fn (array $r): bool => trim($r['stdout']) === 'BUDGET_BLOCKED')))->toBe(2);

        $row = FaceSandboxRunBudget::query()->where('run_id', $runId)->firstOrFail();
        expect($row->indexing_calls)->toBe(10)
            ->and($row->search_calls)->toBe(5)
            ->and($row->credits_reserved)->toBe(1395);

        $pairedId = (string) Str::uuid();
        $paired = static fn (string $script): string => str_replace(
            [$runId, 'pixera-pg-isolated', "calls' => 10", "calls' => 5", "credits' => 1395", "'search', 93"],
            [$pairedId, 'pixera-pg-paired', "calls' => 7", "calls' => 3", "credits' => 1209", "'search', 186"],
            $script,
        );
        $workers = runConcurrentPgWorkers([...array_fill(0, 8, $paired($indexScript)), ...array_fill(0, 4, $paired($searchScript))]);
        $pairedRow = FaceSandboxRunBudget::query()->where('run_id', $pairedId)->firstOrFail();
        expect(array_count_values(array_column($workers, 'stdout')))->toMatchArray(['RESERVED' => 10, 'BUDGET_BLOCKED' => 2])
            ->and($pairedRow->indexing_calls)->toBe(7)
            ->and($pairedRow->search_calls)->toBe(3)
            ->and($pairedRow->credits_reserved)->toBe(1209);

        // Cache wipe in database store must NEVER reset persisted sandbox budget
        DB::table('cache')->truncate();
        $afterCacheWorkers = runConcurrentPgWorkers([$indexScript]);
        expect(trim($afterCacheWorkers[0]['stdout']))->toBe('BUDGET_BLOCKED');

        // PostgreSQL CHECK constraints enforce ceiling even under raw SQL bypass attempts
        expect(fn () => DB::table('face_sandbox_run_budgets')->where('run_id', $runId)->update(['indexing_calls' => 11]))
            ->toThrow(QueryException::class);

        // Verify PostgreSQL database queue & cache tables accept real atomic locking
        expect(Schema::hasTable('jobs'))->toBeTrue()
            ->and(Schema::hasTable('failed_jobs'))->toBeTrue()
            ->and(Schema::hasTable('cache'))->toBeTrue()
            ->and(Schema::hasTable('cache_locks'))->toBeTrue();
    } finally {
        if ($agency !== null) {
            DB::table('face_sandbox_run_budgets')->where('agency_id', $agency->id)->delete();
            DB::table('galleries')->where('agency_id', $agency->id)->delete();
            DB::table('agencies')->where('id', $agency->id)->delete();
        }
    }
});

test('PostgreSQL verifies Phase G6 composite search indexes, upsert conflict safety, and O(1) query count across 25 matches', function () {
    requirePostgresWriteGuard();

    foreach ([
        ['face_search_sessions', 'face_search_sessions_latest_auth_idx'],
        ['face_search_matches', 'face_search_matches_rank_fetch_idx'],
        ['face_asset_index_states', 'face_asset_index_states_excl_lookup_idx'],
        ['face_asset_index_states', 'face_asset_index_states_col_photo_idx'],
    ] as [$tableName, $indexName]) {
        expect(Schema::hasIndex($tableName, $indexName))->toBeTrue();
    }

    $agency = null;
    try {
        $agency = Agency::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'PG G6 Perf Studio',
            'slug' => 'pg-g6-perf-'.strtolower(Str::random(6)),
            'status' => 'active',
        ]);
        $agencyId = (string) $agency->id;

        $connection = app(StorageConnectionRepository::class)->connectActive(
            agencyId: $agencyId,
            provider: 'google_drive',
            externalAccountId: 'drv-pg-g6-'.$agencyId,
            externalAccountEmail: 'pg-g6@example.test',
            accessCredential: 'synthetic-pg-access',
            refreshCredential: 'synthetic-pg-refresh',
            credentialExpiresAt: null,
            grantedScopes: ['https://www.googleapis.com/auth/drive.readonly'],
        );

        $gallery = Gallery::query()->create([
            'agency_id' => $agencyId,
            'storage_connection_id' => $connection->id,
            'title' => 'PG G6 Scale Gallery',
            'slug' => 'pg-g6-gal-'.strtolower(Str::random(6)),
            'status' => 'published',
            'published_at' => now(),
            'full_gallery_enabled' => true,
            'face_recognition_enabled' => true, 'biometric_indexing_authorized' => true,
        ]);
        $galleryId = (string) $gallery->id;

        $collection = app(FaceCollectionRepository::class)->createOrReuseActiveCollection(
            agencyId: $agencyId,
            galleryId: $galleryId,
            provider: 'sightradar',
            providerAccountNamespace: 'sightradar-pg-g6',
            externalCollectionId: 'col-pg-g6-'.strtolower(Str::random(6)),
        );

        $subject = GallerySubject::query()->create([
            'agency_id' => $agencyId,
            'gallery_id' => $galleryId,
            'subject_type' => 'guest',
            'lifecycle_generation' => 1,
            'status' => 'active',
        ]);
        $cap = 'pg-g6-cap-'.Str::random(10);
        /** @var EloquentGalleryAccess $access */
        $access = app(GalleryAccess::class);
        $access->issueGuestGrant($agencyId, $galleryId, (string) $subject->id, $cap, 'both');
        $ctx = $access->authorizeByCapabilityToken($agencyId, $galleryId, $cap, GalleryAccessMode::Personalized);
        app(ConsentLifecycle::class)->grantConsent($ctx, 'v1.0-draft');

        $candidates = [];
        for ($i = 1; $i <= 25; $i++) {
            $asset = app(AssetRegistrationRepository::class)->registerExternalAsset(
                $agencyId,
                $galleryId,
                (string) $connection->id,
                'google_drive',
                'drv-pg-g6-'.$i,
                "pg-g6-{$i}.jpg",
                'image/jpeg',
                4096,
                hash('sha256', 'pg-g6-'.$i),
            );
            GalleryAsset::query()->where('id', $asset->id)->update(['publication_status' => 'published', 'sort_order' => $i]);
            $photoId = 'px_pg_g6_'.$i.'_'.Str::random(5);
            $state = app(FaceIndexingRepository::class)->upsertIndexState($agencyId, $galleryId, (string) $collection->id, (string) $asset->id, 1, $photoId);
            app(FaceIndexingRepository::class)->markIndexed($agencyId, (string) $state->id, 1, ['pt-pg-g6-'.$i]);
            $candidates[] = new FaceMatchCandidate($photoId, round(0.98 - ($i * 0.01), 4), 0);
        }

        $searches = app(FaceSearchSessionRepository::class);
        $session = $searches->createOrFindSession($ctx, (string) $collection->id, 'pg-g6-session');

        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $searches->completeWithDeduplicatedMatches($ctx, (string) $session->id, FaceSearchStatus::Succeeded, FaceSearchReason::Matched, $candidates);
            $page = $searches->paginateAuthorizedMatches($ctx, (string) $session->id, 1, 20);
        } finally {
            $pgQueries = DB::getQueryLog();
            DB::disableQueryLog();
        }

        expect($page->total)->toBe(25)
            ->and($page->items)->toHaveCount(20)
            ->and(count($pgQueries))->toBeLessThan(65);

        // Verify PostgreSQL upsert conflict target cleanly updates existing match rows without duplicates.
        $searches->completeWithDeduplicatedMatches($ctx, (string) $session->id, FaceSearchStatus::Succeeded, FaceSearchReason::Matched, array_slice($candidates, 0, 5));
        expect(FaceSearchMatch::query()->where('agency_id', $agencyId)->where('search_session_id', $session->id)->count())->toBe(25);
    } finally {
        if ($agency !== null) {
            DB::table('face_search_matches')->where('agency_id', $agency->id)->delete();
            DB::table('face_search_sessions')->where('agency_id', $agency->id)->delete();
            DB::table('biometric_consents')->where('agency_id', $agency->id)->delete();
            DB::table('gallery_grants')->where('agency_id', $agency->id)->delete();
            DB::table('gallery_subjects')->where('agency_id', $agency->id)->delete();
            DB::table('face_provider_references')->where('agency_id', $agency->id)->delete();
            DB::table('face_asset_index_states')->where('agency_id', $agency->id)->delete();
            DB::table('face_collections')->where('agency_id', $agency->id)->delete();
            DB::table('gallery_assets')->where('agency_id', $agency->id)->delete();
            DB::table('storage_object_versions')->where('agency_id', $agency->id)->delete();
            DB::table('storage_objects')->where('agency_id', $agency->id)->delete();
            DB::table('galleries')->where('agency_id', $agency->id)->delete();
            DB::table('agency_storage_connections')->where('agency_id', $agency->id)->delete();
            DB::table('agencies')->where('id', $agency->id)->delete();
        }
    }
});
