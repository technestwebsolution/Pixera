<?php

declare(strict_types=1);

use App\Modules\FaceRecognition\DTOs\FaceMatchCandidate;
use App\Modules\FaceRecognition\DTOs\FaceSearchSessionContext;
use App\Modules\FaceRecognition\DTOs\IndexedAssetMapping;
use App\Modules\FaceRecognition\Exceptions\BiometricAuthorizationException;
use App\Modules\FaceRecognition\Services\MatchDeduplicator;
use App\Modules\MediaAndGalleries\DTOs\AuthorizedGalleryAsset;
use App\Modules\MediaAndGalleries\DTOs\GalleryAccessRequest;
use App\Modules\MediaAndGalleries\Enums\GalleryAccessMode;
use App\Modules\MediaAndGalleries\Enums\GalleryAuthorizationKind;
use Tests\Fakes\FaceRecognition\InMemoryConsentLifecycle;
use Tests\Fakes\MediaAndGalleries\InMemoryAuthorizedAssetSource;
use Tests\Fakes\MediaAndGalleries\InMemoryGalleryAccess;

function testSearchSession(
    string $agencyId = 'ag-1',
    string $galleryId = 'gal-1',
    string $subjectId = 'subj-1',
    string $authorizationId = 'grant-1',
    string $collectionId = 'col-1',
    int $indexGeneration = 1,
    int $lifecycleGeneration = 1,
): FaceSearchSessionContext {
    return new FaceSearchSessionContext(
        searchSessionId: 'sess-1',
        agencyId: $agencyId,
        galleryId: $galleryId,
        subjectId: $subjectId,
        authorizationId: $authorizationId,
        provider: 'sightradar',
        providerAccountNamespace: 'acct-main',
        collectionId: $collectionId,
        indexGeneration: $indexGeneration,
        lifecycleGeneration: $lifecycleGeneration,
    );
}

test('match deduplicator deduplicates faces, enforces collection/namespace/generation/version scope, and paginates first 20', function () {
    $galleryAccess = new InMemoryGalleryAccess;
    $assetSource = new InMemoryAuthorizedAssetSource;
    $consents = new InMemoryConsentLifecycle;

    $galleryAccess->allowGrant('ag-1', 'gal-1', 'subj-1', 'grant-1');
    $context = $galleryAccess->authorize(new GalleryAccessRequest('ag-1', 'gal-1', 'subj-1', GalleryAuthorizationKind::Guest, 'grant-1', GalleryAccessMode::Personalized));
    $consents->grantConsent($context);
    $session = testSearchSession();

    $candidates = [];
    $mappings = [];
    for ($i = 1; $i <= 25; $i++) {
        $assetId = sprintf('asset-%02d', $i);
        $photoId = 'ph-'.$i;
        $mappings[$photoId] = new IndexedAssetMapping('ag-1', 'gal-1', 'sightradar', 'acct-main', 'col-1', 1, $photoId, $assetId, 1);
        $assetSource->seedPublished(new AuthorizedGalleryAsset('ag-1', 'gal-1', $assetId, 1, 'image/jpeg', 1200, 800, true, false));
        $candidates[] = new FaceMatchCandidate($photoId, 0.80 + ($i * 0.005), 0);
    }

    // Duplicate face hit on same photo (higher score wins without duplicating photo).
    $candidates[] = new FaceMatchCandidate('ph-01-dup', 0.999, 1);
    $mappings['ph-01-dup'] = new IndexedAssetMapping('ag-1', 'gal-1', 'sightradar', 'acct-main', 'col-1', 1, 'ph-01-dup', 'asset-01', 1);

    // Stale asset version match (indexed at v1, published asset now v2) must be rejected.
    $candidates[] = new FaceMatchCandidate('ph-stale-ver', 0.999, 0);
    $mappings['ph-stale-ver'] = new IndexedAssetMapping('ag-1', 'gal-1', 'sightradar', 'acct-main', 'col-1', 1, 'ph-stale-ver', 'asset-stale', 1);
    $assetSource->seedPublished(new AuthorizedGalleryAsset('ag-1', 'gal-1', 'asset-stale', 2, 'image/jpeg', 1200, 800, true, false));

    // Foreign collection within the SAME gallery must be rejected.
    $candidates[] = new FaceMatchCandidate('ph-other-col', 0.999, 0);
    $mappings['ph-other-col'] = new IndexedAssetMapping('ag-1', 'gal-1', 'sightradar', 'acct-main', 'col-other-same-gal', 1, 'ph-other-col', 'asset-other-col', 1);
    $assetSource->seedPublished(new AuthorizedGalleryAsset('ag-1', 'gal-1', 'asset-other-col', 1, 'image/jpeg', 1200, 800, true, false));

    // Stale index generation within same collection must be rejected.
    $candidates[] = new FaceMatchCandidate('ph-old-gen', 0.999, 0);
    $mappings['ph-old-gen'] = new IndexedAssetMapping('ag-1', 'gal-1', 'sightradar', 'acct-main', 'col-1', 2, 'ph-old-gen', 'asset-old-gen', 1);
    $assetSource->seedPublished(new AuthorizedGalleryAsset('ag-1', 'gal-1', 'asset-old-gen', 1, 'image/jpeg', 1200, 800, true, false));

    // Foreign agency and foreign gallery assets must be rejected.
    $candidates[] = new FaceMatchCandidate('ph-foreign-agency', 0.999, 0);
    $mappings['ph-foreign-agency'] = new IndexedAssetMapping('ag-2', 'gal-1', 'sightradar', 'acct-main', 'col-1', 1, 'ph-foreign-agency', 'asset-foreign-ag', 1);
    $assetSource->seedPublished(new AuthorizedGalleryAsset('ag-2', 'gal-1', 'asset-foreign-ag', 1, 'image/jpeg', 1200, 800, true, false));

    $candidates[] = new FaceMatchCandidate('ph-other-gallery', 0.999, 0);
    $mappings['ph-other-gallery'] = new IndexedAssetMapping('ag-1', 'gal-2', 'sightradar', 'acct-main', 'col-1', 1, 'ph-other-gallery', 'asset-other-gal', 1);
    $assetSource->seedPublished(new AuthorizedGalleryAsset('ag-1', 'gal-2', 'asset-other-gal', 1, 'image/jpeg', 1200, 800, true, false));

    $deduplicator = new MatchDeduplicator($galleryAccess, $assetSource, $consents);
    $page1 = $deduplicator->buildAuthorizedPage($context, $session, $candidates, $mappings, page: 1, perPage: 20);
    $page2 = $deduplicator->buildAuthorizedPage($context, $session, $candidates, $mappings, page: 2, perPage: 20);

    expect($page1->total)->toBe(25);
    expect($page1->items)->toHaveCount(20);
    expect($page1->hasMore)->toBeTrue();
    expect($page1->items[0]['asset']->assetId)->toBe('asset-01');
    expect($page1->items[0]['similarityScore'])->toBe(0.999);

    expect($page2->items)->toHaveCount(5);
    expect($page2->hasMore)->toBeFalse();
});

test('match deduplicator denies mismatched search session, withdrawn consent, cross-subject grant, revoked grant, stale generation, and full-gallery mode', function () {
    $galleryAccess = new InMemoryGalleryAccess;
    $assetSource = new InMemoryAuthorizedAssetSource;
    $consents = new InMemoryConsentLifecycle;

    $galleryAccess->allowGrant('ag-1', 'gal-1', 'subj-1', 'grant-1');
    $galleryAccess->allowGrant('ag-1', 'gal-1', 'subj-2', 'grant-2');

    $context1 = $galleryAccess->authorize(new GalleryAccessRequest('ag-1', 'gal-1', 'subj-1', GalleryAuthorizationKind::Guest, 'grant-1', GalleryAccessMode::Personalized));
    $context2 = $galleryAccess->authorize(new GalleryAccessRequest('ag-1', 'gal-1', 'subj-2', GalleryAuthorizationKind::Guest, 'grant-2', GalleryAccessMode::Personalized));
    $consents->grantConsent($context1);

    $deduplicator = new MatchDeduplicator($galleryAccess, $assetSource, $consents);

    // Subject 1 cannot read Subject 2's search session.
    expect(fn () => $deduplicator->buildAuthorizedPage($context1, testSearchSession(subjectId: 'subj-2', authorizationId: 'grant-2'), [], []))->toThrow(BiometricAuthorizationException::class);

    // Subject 2 without own consent is denied.
    expect(fn () => $deduplicator->buildAuthorizedPage($context2, testSearchSession(subjectId: 'subj-2', authorizationId: 'grant-2'), [], []))->toThrow(BiometricAuthorizationException::class);

    // Withdrawing consent denies immediately.
    $consents->withdrawConsent($context1);
    expect(fn () => $deduplicator->buildAuthorizedPage($context1, testSearchSession(), [], []))->toThrow(BiometricAuthorizationException::class);

    // Revoking grant denies even with active consent.
    $consents->grantConsent($context1);
    $galleryAccess->revokeGrant('ag-1', 'gal-1', 'subj-1', 'grant-1');
    expect(fn () => $deduplicator->buildAuthorizedPage($context1, testSearchSession(), [], []))->toThrow(BiometricAuthorizationException::class);

    // Stale lifecycle generation denies.
    $galleryAccess->allowGrant('ag-1', 'gal-1', 'subj-1', 'grant-1', 1);
    $galleryAccess->bumpGalleryGeneration('ag-1', 'gal-1');
    expect(fn () => $deduplicator->buildAuthorizedPage($context1, testSearchSession(), [], []))->toThrow(BiometricAuthorizationException::class);

    $fullContext = $galleryAccess->authorize(new GalleryAccessRequest('ag-1', 'gal-1', 'subj-1', GalleryAuthorizationKind::Guest, 'grant-1', GalleryAccessMode::Full));
    expect(fn () => $deduplicator->buildAuthorizedPage($fullContext, testSearchSession(lifecycleGeneration: 2), [], []))->toThrow(BiometricAuthorizationException::class);
});
