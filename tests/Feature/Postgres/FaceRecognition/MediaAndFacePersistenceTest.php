<?php

declare(strict_types=1);

use App\Modules\FaceRecognition\Contracts\FaceCollectionRepository;
use App\Modules\FaceRecognition\Contracts\WebhookEventStore;
use App\Modules\FaceRecognition\DTOs\WebhookDeliveryRecord;
use App\Modules\IdentityAndOrganizations\Models\Agency;
use App\Modules\MediaAndGalleries\Contracts\StorageConnectionRepository;
use App\Modules\MediaAndGalleries\Models\Gallery;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

beforeEach(function (): void {
    if (getenv('PIXERA_PGSQL_WRITE_TESTS_APPROVED') !== 'yes') {
        $this->markTestSkipped('Explicit process-only PostgreSQL write-test approval is required.');
    }
    if (! defined('STORIX_PGSQL_TESTING') || DB::connection()->getDriverName() !== 'pgsql' || DB::connection()->getDatabaseName() !== 'storix_testing') {
        throw new RuntimeException('The guarded isolated PostgreSQL runner is required.');
    }
    if (! Schema::hasTable('galleries') || ! Schema::hasTable('face_collections')) {
        $this->markTestIncomplete('Reviewed Phase C testing migrations must be separately authorized and applied first.');
    }
    DB::beginTransaction();
});

afterEach(function (): void {
    if (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
});

test('PostgreSQL enforces single active storage connection and single active face collection partial unique indexes', function () {
    $agency = Agency::query()->create([
        'id' => (string) Str::uuid(),
        'name' => 'PG Test Studio',
        'slug' => 'pg-studio-'.strtolower(Str::random(6)),
        'status' => 'active',
    ]);

    $connections = app(StorageConnectionRepository::class);
    $connections->connectActive($agency->id, 'google_drive', 'pg-acct-1', null, null, null, null, []);

    expect(fn () => DB::transaction(fn () => $connections->connectActive(
        $agency->id,
        'google_drive',
        'pg-acct-2',
        null,
        null,
        null,
        null,
        [],
    )))->toThrow(QueryException::class);

    $gallery = Gallery::query()->create([
        'agency_id' => $agency->id,
        'title' => 'PG Gallery',
        'slug' => 'pg-gallery-'.strtolower(Str::random(6)),
        'status' => 'published',
    ]);

    $collections = app(FaceCollectionRepository::class);
    $collections->createOrReuseActiveCollection($agency->id, $gallery->id, 'sightradar', 'pg-ns', 'pg-ext-1');

    expect(fn () => DB::transaction(fn () => DB::table('face_collections')->insert([
        'id' => (string) Str::uuid(),
        'agency_id' => $agency->id,
        'gallery_id' => $gallery->id,
        'provider' => 'sightradar',
        'provider_account_namespace' => 'pg-ns',
        'external_collection_id' => 'pg-ext-2',
        'index_generation' => 2,
        'status' => 'active',
        'deletion_phase' => 'not_deleting',
        'indexed_photo_count' => 0,
    ])))->toThrow(QueryException::class);
});

test('PostgreSQL enforces composite foreign keys and check constraints on media and biometric tables', function () {
    $agencyA = Agency::query()->create([
        'id' => (string) Str::uuid(),
        'name' => 'PG Agency A',
        'slug' => 'pg-a-'.strtolower(Str::random(6)),
        'status' => 'active',
    ]);
    $agencyB = Agency::query()->create([
        'id' => (string) Str::uuid(),
        'name' => 'PG Agency B',
        'slug' => 'pg-b-'.strtolower(Str::random(6)),
        'status' => 'active',
    ]);

    $galleryA = Gallery::query()->create([
        'agency_id' => $agencyA->id,
        'title' => 'PG Gal A',
        'slug' => 'pg-gal-a-'.strtolower(Str::random(6)),
        'status' => 'published',
    ]);
    $galleryB = Gallery::query()->create([
        'agency_id' => $agencyB->id,
        'title' => 'PG Gal B',
        'slug' => 'pg-gal-b-'.strtolower(Str::random(6)),
        'status' => 'published',
    ]);

    $connA = app(StorageConnectionRepository::class)->connectActive($agencyA->id, 'google_drive', 'acct-a', null, null, null, null, []);

    expect(fn () => DB::transaction(fn () => DB::table('storage_linked_folders')->insert([
        'id' => (string) Str::uuid(),
        'agency_id' => $agencyB->id,
        'storage_connection_id' => $connA->id,
        'external_folder_id' => 'cross-tenant-folder',
        'folder_name' => 'Cross Tenant',
        'sync_status' => 'active',
    ])))->toThrow(QueryException::class);

    expect(fn () => DB::transaction(fn () => DB::table('galleries')->insert([
        'id' => (string) Str::uuid(),
        'agency_id' => $agencyA->id,
        'title' => 'Invalid Gen',
        'slug' => 'invalid-gen-'.strtolower(Str::random(6)),
        'status' => 'invalid_status',
        'lifecycle_generation' => 0,
    ])))->toThrow(QueryException::class);

    expect($galleryB->agency_id)->toBe($agencyB->id);

    $store = app(WebhookEventStore::class);
    $record = new WebhookDeliveryRecord(
        provider: 'sightradar',
        providerAccountNamespace: 'pg-ns',
        idempotencyKey: 'pg-wh-'.Str::uuid(),
        eventType: 'collection.indexed',
        payloadDigest: hash('sha256', 'pg-payload'),
        status: 'received',
    );
    expect($store->recordIfNew($record))->toBeTrue()
        ->and($store->recordIfNew($record))->toBeFalse();
});
