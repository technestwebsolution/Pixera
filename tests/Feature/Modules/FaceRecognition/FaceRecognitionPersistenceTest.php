<?php

declare(strict_types=1);

use App\Modules\FaceRecognition\Contracts\BiometricDeletion;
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
use App\Modules\FaceRecognition\Models\BiometricDeletionRecord;
use App\Modules\FaceRecognition\Models\FaceAssetIndexState;
use App\Modules\FaceRecognition\Models\FaceProviderUsageLog;
use App\Modules\FaceRecognition\Models\FaceWebhookEvent;
use App\Modules\FaceRecognition\Models\TemporarySelfie;
use App\Modules\FaceRecognition\Repositories\DatabaseWebhookEventStore;
use App\Modules\FaceRecognition\Repositories\EloquentConsentLifecycle;
use App\Modules\IdentityAndOrganizations\Models\Agency;
use App\Modules\MediaAndGalleries\Contracts\AssetRegistrationRepository;
use App\Modules\MediaAndGalleries\Contracts\GalleryAccess;
use App\Modules\MediaAndGalleries\Contracts\StorageConnectionRepository;
use App\Modules\MediaAndGalleries\Enums\GalleryAccessMode;
use App\Modules\MediaAndGalleries\Models\Gallery;
use App\Modules\MediaAndGalleries\Models\GallerySubject;
use App\Modules\MediaAndGalleries\Repositories\EloquentGalleryAccess;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\UsesIsolatedIdentityDatabase;

uses(UsesIsolatedIdentityDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
});

function createFaceTestSetup(): array
{
    $agency = Agency::query()->create([
        'id' => (string) Str::uuid(),
        'name' => 'Biometric Studio '.Str::random(5),
        'slug' => 'bio-'.strtolower(Str::random(8)),
        'status' => 'active',
    ]);

    $gallery = Gallery::query()->create([
        'agency_id' => $agency->id,
        'title' => 'Reception Face Gallery',
        'slug' => 'face-gal-'.strtolower(Str::random(8)),
        'status' => 'published',
        'access_policy' => 'link_only',
        'full_gallery_enabled' => true,
        'face_recognition_enabled' => true,
        'biometric_indexing_authorized' => true,
        'download_allowed_default' => true,
        'watermark_required_default' => false,
        'lifecycle_generation' => 1,
        'published_at' => now(),
    ]);

    $subject = GallerySubject::query()->create([
        'agency_id' => $agency->id,
        'gallery_id' => $gallery->id,
        'subject_type' => 'guest',
        'lifecycle_generation' => 1,
        'status' => 'active',
    ]);

    $rawCapability = 'guest-face-cap-'.Str::random(16);
    /** @var EloquentGalleryAccess $galleryAccess */
    $galleryAccess = app(GalleryAccess::class);
    $galleryAccess->issueGuestGrant($agency->id, $gallery->id, $subject->id, $rawCapability, 'both');
    $context = $galleryAccess->authorizeByCapabilityToken($agency->id, $gallery->id, $rawCapability, GalleryAccessMode::Personalized);

    return [$agency, $gallery, $subject, $context];
}

function makeSelfieJpegBytes(): string
{
    $image = imagecreatetruecolor(48, 48);
    ob_start();
    imagejpeg($image, null, 85);
    $bytes = (string) ob_get_clean();
    imagedestroy($image);

    return $bytes;
}

test('enforces biometric consent lifecycle, consent withdrawal, selfie purge, and cross-subject isolation', function () {
    Storage::fake('local');

    [$agency, $gallery, $subjectA, $contextA] = createFaceTestSetup();
    $subjectB = GallerySubject::query()->create([
        'agency_id' => $agency->id,
        'gallery_id' => $gallery->id,
        'subject_type' => 'guest',
        'lifecycle_generation' => 1,
        'status' => 'active',
    ]);
    $rawCapB = 'guest-cap-b-'.Str::random(12);
    /** @var EloquentGalleryAccess $galleryAccess */
    $galleryAccess = app(GalleryAccess::class);
    $galleryAccess->issueGuestGrant($agency->id, $gallery->id, $subjectB->id, $rawCapB, 'both');
    $contextB = $galleryAccess->authorizeByCapabilityToken($agency->id, $gallery->id, $rawCapB, GalleryAccessMode::Personalized);

    /** @var EloquentConsentLifecycle $consents */
    $consents = app(ConsentLifecycle::class);
    $collections = app(FaceCollectionRepository::class);
    $searches = app(FaceSearchSessionRepository::class);

    $collection = $collections->createOrReuseActiveCollection(
        agencyId: $agency->id,
        galleryId: $gallery->id,
        provider: 'sightradar',
        providerAccountNamespace: 'acct-ns-01',
        externalCollectionId: 'sr-col-01',
    );

    // Staging selfie or creating search without consent fails closed
    Storage::disk('local')->put('media-temp/selfie-a.jpg', makeSelfieJpegBytes());
    expect(fn () => $searches->stageTemporarySelfie($contextA, 'local', 'media-temp/selfie-a.jpg'))
        ->toThrow(BiometricAuthorizationException::class);

    $consents->grantConsent($contextA, 'v1.0-draft', hash('sha256', '127.0.0.1'), hash('sha256', 'agent'));
    expect($consents->hasActiveConsent($contextA))->toBeTrue()
        ->and($consents->hasActiveConsent($contextB))->toBeFalse();

    $selfieA = $searches->stageTemporarySelfie($contextA, 'local', 'media-temp/selfie-a.jpg');
    expect($selfieA->toArray())->not->toHaveKey('storage_path');

    // Cross-subject selfie use fails closed even when subject B has active consent
    $consents->grantConsent($contextB, 'v1.0-draft');
    expect(fn () => $searches->createOrFindSession($contextB, $collection->id, 'search-b-1', $selfieA->id))
        ->toThrow(BiometricAuthorizationException::class);

    // Search session for subject A succeeds; subject B cannot read A's session
    $sessionA = $searches->createOrFindSession($contextA, $collection->id, 'search-a-1', $selfieA->id);
    expect(fn () => $searches->paginateAuthorizedMatches($contextB, $sessionA->id))
        ->toThrow(BiometricAuthorizationException::class);

    // Consent withdrawal revokes future search pagination and purges selfie
    $consents->withdrawConsent($contextA);
    expect($consents->hasActiveConsent($contextA))->toBeFalse()
        ->and(TemporarySelfie::query()->where('id', $selfieA->id)->value('status'))->toBe('purged')
        ->and(fn () => $searches->paginateAuthorizedMatches($contextA, $sessionA->id))->toThrow(BiometricAuthorizationException::class);
});

test('deduplicates database matches, rejects stale asset versions and stale index generations, and fences deletions', function () {
    Storage::fake('local');

    [$agency, $gallery, $subject, $context] = createFaceTestSetup();
    /** @var EloquentConsentLifecycle $consents */
    $consents = app(ConsentLifecycle::class);
    $consents->grantConsent($context, 'v1.0-draft');

    $connections = app(StorageConnectionRepository::class);
    $registrations = app(AssetRegistrationRepository::class);
    $collections = app(FaceCollectionRepository::class);
    $indexing = app(FaceIndexingRepository::class);
    $searches = app(FaceSearchSessionRepository::class);
    $deletions = app(BiometricDeletionRepository::class);

    $conn = $connections->connectActive($agency->id, 'google_drive', 'acct-drive', null, null, null, null, []);
    $asset1 = $registrations->registerExternalAsset($agency->id, $gallery->id, $conn->id, 'google_drive', 'drv-1', 'one.jpg', 'image/jpeg', 2000, hash('sha256', 'asset1-v1'));
    $asset2 = $registrations->registerExternalAsset($agency->id, $gallery->id, $conn->id, 'google_drive', 'drv-2', 'two.jpg', 'image/jpeg', 2000, hash('sha256', 'asset2-v1'));

    $collection = $collections->createOrReuseActiveCollection($agency->id, $gallery->id, 'sightradar', 'acct-ns-02', 'sr-col-gen1');

    $state1 = $indexing->upsertIndexState($agency->id, $gallery->id, $collection->id, $asset1->id, 1, 'px_ph_asset1_g1_v1');
    $indexing->markIndexed($agency->id, $state1->id, 2, ['pt-1', 'pt-2']);

    $state2 = $indexing->upsertIndexState($agency->id, $gallery->id, $collection->id, $asset2->id, 1, 'px_ph_asset2_g1_v1');
    $indexing->markIndexed($agency->id, $state2->id, 1, ['pt-3']);

    // SightRadar account-level provider_photo_id uniqueness check
    expect(fn () => FaceAssetIndexState::query()->create([
        'agency_id' => $agency->id,
        'gallery_id' => $gallery->id,
        'collection_id' => $collection->id,
        'gallery_asset_id' => $asset2->id,
        'asset_version' => 2,
        'provider' => 'sightradar',
        'provider_account_namespace' => 'acct-ns-02',
        'index_generation' => 1,
        'provider_photo_id' => 'px_ph_asset1_g1_v1',
        'status' => 'pending',
    ]))->toThrow(QueryException::class);

    $session = $searches->createOrFindSession($context, $collection->id, 'dedupe-search-01');
    $searches->completeWithDeduplicatedMatches(
        context: $context,
        searchSessionId: $session->id,
        status: FaceSearchStatus::Succeeded,
        reason: FaceSearchReason::Matched,
        candidates: [
            new FaceMatchCandidate('px_ph_asset1_g1_v1', 88.25, 0),
            new FaceMatchCandidate('px_ph_asset1_g1_v1', 96.50, 1),
            new FaceMatchCandidate('px_ph_asset2_g1_v1', 91.00, 0),
        ],
    );

    $page = $searches->paginateAuthorizedMatches($context, $session->id, 1, 20);
    expect($page->total)->toBe(2)
        ->and($page->items[0]['asset']->assetId)->toBe($asset1->id)
        ->and($page->items[0]['similarityScore'])->toBe(96.5);

    // Updating asset1 to v2 excludes stale v1 match cleanly during SQL pagination
    $registrations->registerExternalAsset($agency->id, $gallery->id, $conn->id, 'google_drive', 'drv-1', 'one.jpg', 'image/jpeg', 2500, hash('sha256', 'asset1-v2'));
    $indexing->markVersionStale($agency->id, $gallery->id, $asset1->id, 2);

    $pageAfterUpdate = $searches->paginateAuthorizedMatches($context, $session->id, 1, 20);
    expect($pageAfterUpdate->total)->toBe(1)
        ->and($pageAfterUpdate->items[0]['asset']->assetId)->toBe($asset2->id);

    // Advancing collection generation fences older search session
    $collections->advanceGenerationAndReplace($agency->id, $gallery->id, 'sightradar', 'acct-ns-02', 'sr-col-gen2');
    expect(fn () => $searches->paginateAuthorizedMatches($context, $session->id))
        ->toThrow(BiometricAuthorizationException::class);

    // Subject erasure records immutable tombstone & transitions consent/subject
    $deletionWorkflow = app(BiometricDeletion::class);
    $deletionId = $deletionWorkflow->requestSubjectErasure($context);
    $replayedDeletionId = $deletionWorkflow->requestSubjectErasure($context);
    $deletion = BiometricDeletionRecord::query()->where('id', $deletionId)->firstOrFail();
    $deletionStatus = $deletionWorkflow->deletionStatus($context, $deletionId);
    expect($deletion->phase)->toBe(DeletionPhase::DeletionPending->value)
        ->and($deletion->fenced_lifecycle_generation)->toBe(1)
        ->and($replayedDeletionId)->toBe($deletionId)
        ->and($deletionStatus->phase)->toBe(DeletionPhase::DeletionPending)
        ->and($deletionStatus->verifiedZero)->toBeFalse()
        ->and(BiometricDeletionRecord::query()->where('scope', 'subject_erasure')->count())->toBe(1);

    $proof = new DeletionStatusResult('sr-col-gen2', DeletionPhase::Completed, 'deleted', true, 1, workflowId: 'sr-del-wf-001');
    expect(fn () => $deletions->markVerifiedZero($agency->id, $deletion->id, $proof))
        ->toThrow(BiometricAuthorizationException::class);
    expect(fn () => $deletions->transitionPhase($agency->id, $deletion->id, DeletionPhase::Completed))
        ->toThrow(BiometricAuthorizationException::class);
    expect($deletion->fresh()->verified_zero)->toBeFalse()
        ->and($deletion->fresh()->phase)->toBe(DeletionPhase::DeletionPending->value)
        ->and(BiometricDeletionRecord::query()->where('id', $deletion->id)->exists())->toBeTrue();
});

test('enforces atomic webhook deduplication, stale reclaim, and idempotent quota/usage accounting', function () {
    [$agency, $gallery] = createFaceTestSetup();

    /** @var DatabaseWebhookEventStore $webhookStore */
    $webhookStore = app(WebhookEventStore::class);
    $usageRepo = app(ProviderUsageRepository::class);

    $record = new WebhookDeliveryRecord(
        provider: 'sightradar',
        providerAccountNamespace: 'acct-ns-wh',
        idempotencyKey: 'wh-evt-100',
        eventType: 'collection.indexed',
        payloadDigest: hash('sha256', 'payload'),
        status: 'received',
    );

    expect($webhookStore->recordIfNew($record))->toBeTrue()
        ->and($webhookStore->recordIfNew($record))->toBeFalse();

    $webhookStore->markFailed('sightradar', 'acct-ns-wh', 'wh-evt-100', 'transient_timeout');
    expect($webhookStore->recordIfNew($record))->toBeTrue();

    // Stale in-flight claim recovery
    FaceWebhookEvent::query()
        ->where('idempotency_key', 'wh-evt-100')
        ->update(['status' => 'received', 'claimed_at' => now()->subMinutes(10)]);

    expect($webhookStore->claimOrRecover($record, 300))->toBeTrue();
    $webhookStore->markStatus('sightradar', 'acct-ns-wh', 'wh-evt-100', 'processed');
    expect($webhookStore->recordIfNew($record))->toBeFalse()
        ->and($webhookStore->find('sightradar', 'acct-ns-wh', 'wh-evt-100')?->status)->toBe('processed');

    // Usage & quota idempotency with exact integer credits & micro-USD
    $usageRepo->upsertMonthlyQuota($agency->id, 'sightradar', '2026-12', 1000, 500, 100000);
    $log1 = $usageRepo->recordIdempotentUsage($agency->id, $gallery->id, 'sightradar', 'acct-ns-wh', 'index_photo', 'op-idx-1', 93, 930, '2xx', '2026-12');
    $log2 = $usageRepo->recordIdempotentUsage($agency->id, $gallery->id, 'sightradar', 'acct-ns-wh', 'index_photo', 'op-idx-1', 93, 930, '2xx', '2026-12');

    expect($log2->id)->toBe($log1->id)
        ->and($log2->attempts)->toBe(2)
        ->and(FaceProviderUsageLog::query()->where('agency_id', $agency->id)->count())->toBe(1);

    $quota = AgencyFaceQuota::query()->where('agency_id', $agency->id)->where('billing_period', '2026-12')->firstOrFail();
    expect($quota->monthly_index_used)->toBe(1)
        ->and($quota->monthly_credit_used)->toBe(93);
});

test('enforces cross-gallery isolation, collection erasure generation fencing, and composite FKs on face tables', function () {
    [$agency, $galleryOne, $subjectOne, $contextOne] = createFaceTestSetup();
    $galleryTwo = Gallery::query()->create([
        'agency_id' => $agency->id,
        'title' => 'Second Gallery',
        'slug' => 'face-gal-two-'.strtolower(Str::random(6)),
        'status' => 'published',
        'access_policy' => 'link_only',
        'full_gallery_enabled' => true,
        'face_recognition_enabled' => true,
        'lifecycle_generation' => 1,
        'published_at' => now(),
    ]);

    $collections = app(FaceCollectionRepository::class);
    $deletions = app(BiometricDeletionRepository::class);
    $consents = app(ConsentLifecycle::class);
    $consents->grantConsent($contextOne, 'v1.0-draft');

    $colOne = $collections->createOrReuseActiveCollection($agency->id, $galleryOne->id, 'sightradar', 'acct-ns-erase', 'sr-col-erase');
    $colTwo = $collections->createOrReuseActiveCollection($agency->id, $galleryTwo->id, 'sightradar', 'acct-ns-erase', 'sr-col-other');

    // Search session creation rejects foreign gallery collection
    $searches = app(FaceSearchSessionRepository::class);
    expect(fn () => $searches->createOrFindSession($contextOne, $colTwo->id, 'cross-gallery-search'))
        ->toThrow(BiometricAuthorizationException::class);

    // Collection erasure marks collection deleted on verified zero and preserves immutable deletion record
    $collectionDeletion = $deletions->requestCollectionErasure($agency->id, $galleryOne->id, $colOne->id, DeletionMode::Immediate);
    expect($collectionDeletion->phase)->toBe(DeletionPhase::Deleting->value)
        ->and($collectionDeletion->fenced_index_generation)->toBe(1);

    $collectionDeletion->forceFill(['external_workflow_id' => 'sr-col-del-wf'])->save();
    foreach ([
        new DeletionStatusResult('sr-col-other', DeletionPhase::Completed, 'deleted', true, 1, workflowId: 'sr-col-del-wf'),
        new DeletionStatusResult('sr-col-erase', DeletionPhase::Completed, 'deleted', false, 1, workflowId: 'sr-col-del-wf'),
        new DeletionStatusResult('sr-col-erase', DeletionPhase::Deleting, 'deleting', true, 1, workflowId: 'sr-col-del-wf'),
        new DeletionStatusResult('sr-col-erase', DeletionPhase::Completed, 'deleted', true, 1, workflowId: 'foreign'),
    ] as $invalid) {
        expect(fn () => $deletions->markVerifiedZero($agency->id, $collectionDeletion->id, $invalid))
            ->toThrow(BiometricAuthorizationException::class);
    }
    expect($collectionDeletion->fresh()->verified_zero)->toBeFalse()
        ->and($colOne->fresh()->status)->toBe('deleting')
        ->and($colTwo->fresh()->status)->toBe('active');

    $proof = new DeletionStatusResult('sr-col-erase', DeletionPhase::Completed, 'deleted', true, 1, workflowId: 'sr-col-del-wf');
    $verifiedColDeletion = $deletions->markVerifiedZero($agency->id, $collectionDeletion->id, $proof);
    expect(fn () => $deletions->transitionPhase($agency->id, $collectionDeletion->id, DeletionPhase::Deleting))
        ->toThrow(BiometricAuthorizationException::class);
    expect($verifiedColDeletion->verified_zero)->toBeTrue()
        ->and($colOne->fresh()?->status)->toBe('deleted')
        ->and($colOne->fresh()?->indexed_photo_count)->toBe(0);
});
