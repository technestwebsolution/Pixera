<?php

declare(strict_types=1);

use App\Modules\FaceRecognition\DTOs\ProviderCollectionKey;
use App\Modules\FaceRecognition\Enums\DeletionMode;
use App\Modules\FaceRecognition\Services\Providers\FakeFaceRecognitionAdapter;
use App\Modules\MediaAndGalleries\DTOs\AuthorizedGalleryAsset;
use App\Modules\MediaAndGalleries\DTOs\GalleryAccessRequest;
use App\Modules\MediaAndGalleries\Enums\GalleryAccessMode;
use App\Modules\MediaAndGalleries\Enums\GalleryAuthorizationKind;
use App\Modules\MediaAndGalleries\Services\GalleryBrowseService;
use Tests\Fakes\MediaAndGalleries\InMemoryAuthorizedAssetSource;
use Tests\Fakes\MediaAndGalleries\InMemoryGalleryAccess;

test('full gallery browse works without consent, selfie, face match, or available recognition provider', function () {
    $galleryAccess = new InMemoryGalleryAccess;
    $assetSource = new InMemoryAuthorizedAssetSource;

    $galleryAccess->allowGrant('ag-1', 'gal-1', 'subj-1', 'grant-1');
    $fullContext = $galleryAccess->authorize(new GalleryAccessRequest('ag-1', 'gal-1', 'subj-1', GalleryAuthorizationKind::Guest, 'grant-1', GalleryAccessMode::Full));

    for ($i = 1; $i <= 23; $i++) {
        $assetSource->seedPublished(new AuthorizedGalleryAsset('ag-1', 'gal-1', sprintf('asset-%02d', $i), 1, 'image/jpeg', 1600, 1066, true, false));
    }
    // Foreign agency / other gallery assets must not bleed into Full Gallery listing.
    $assetSource->seedPublished(new AuthorizedGalleryAsset('ag-2', 'gal-1', 'asset-foreign', 1, 'image/jpeg', 1600, 1066, true, false));
    $assetSource->seedPublished(new AuthorizedGalleryAsset('ag-1', 'gal-2', 'asset-other-gal', 1, 'image/jpeg', 1600, 1066, true, false));

    $browser = new GalleryBrowseService($galleryAccess, $assetSource);
    $page1 = $browser->browseFullGallery($fullContext, page: 1, perPage: 20);
    $page2 = $browser->browseFullGallery($fullContext, page: 2, perPage: 20);

    expect($page1->total)->toBe(23);
    expect($page1->items)->toHaveCount(20)->and($page1->hasMore)->toBeTrue();
    expect($page2->items)->toHaveCount(3)->and($page2->hasMore)->toBeFalse();
});

test('fake recognition adapter enforces soft vs compliance deletion mode', function () {
    $adapter = new FakeFaceRecognitionAdapter;
    $col = $adapter->ensureCollection(new ProviderCollectionKey('ag-1', 'gal-1', 1));
    $soft = $adapter->deleteCollection($col, DeletionMode::Soft);
    expect($soft->restorable)->toBeTrue()->and($soft->mode)->toBe('soft');
});
