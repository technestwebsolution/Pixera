<?php

declare(strict_types=1);

use App\Modules\FaceRecognition\DTOs\FaceMatchCandidate;
use App\Modules\FaceRecognition\DTOs\PrivateSelfieInput;
use App\Modules\FaceRecognition\DTOs\ProviderCollectionKey;
use App\Modules\FaceRecognition\DTOs\ProviderPhotoInput;
use App\Modules\FaceRecognition\Enums\DeletionMode;
use App\Modules\FaceRecognition\Enums\DeletionPhase;
use App\Modules\FaceRecognition\Exceptions\FaceProviderException;
use App\Modules\FaceRecognition\Services\Providers\FakeFaceRecognitionAdapter;

test('fake recognition adapter enforces isolated collections, idempotent retries without double charge, and verified deletion', function () {
    $file = tempnam(sys_get_temp_dir(), 'px_fake_');
    file_put_contents($file, 'synthetic-bytes');

    try {
        $adapter = new FakeFaceRecognitionAdapter;
        $colA = $adapter->ensureCollection(new ProviderCollectionKey('agency-a', 'gal-1', 1));
        $colAGen2 = $adapter->ensureCollection(new ProviderCollectionKey('agency-a', 'gal-1', 2));
        $colB = $adapter->ensureCollection(new ProviderCollectionKey('agency-b', 'gal-1', 1));

        $photo = new ProviderPhotoInput('agency-a', 'gal-1', 'asset-1', 1, $colA->externalCollectionId, 1, $file, 'image/jpeg', filesize($file));
        $first = $adapter->indexPhoto($colA, $photo, 'idem-1');
        $retry = $adapter->indexPhoto($colA, $photo, 'idem-1');

        expect($retry->providerPhotoId)->toBe($first->providerPhotoId);
        expect($adapter->usageAndBalance()->totalCreditsUsed)->toBe(93);

        // Conflicting reuse of the same idempotency key with a different target fails closed.
        $otherPhoto = new ProviderPhotoInput('agency-a', 'gal-1', 'asset-2', 1, $colA->externalCollectionId, 1, $file, 'image/jpeg', filesize($file));
        expect(fn () => $adapter->indexPhoto($colA, $otherPhoto, 'idem-1'))->toThrow(FaceProviderException::class);

        $adapter->seedSelfieOutcome($colA->externalCollectionId, 'subj-1', [
            new FaceMatchCandidate($photo->providerPhotoId, 0.94, 0),
        ]);

        $selfie = new PrivateSelfieInput('agency-a', 'gal-1', 'subj-1', $file, 'image/jpeg', filesize($file));
        $detection = $adapter->detectFaces($selfie, 'idem-detect-1');
        $detectionRetry = $adapter->detectFaces($selfie, 'idem-detect-1');
        $foundA = $adapter->searchBySelfie($colA, $selfie, 0.80, 20, 'idem-s1');
        $foundAGen2 = $adapter->searchBySelfie($colAGen2, $selfie, 0.80, 20, 'idem-s2');
        $foundB = $adapter->searchBySelfie($colB, $selfie, 0.80, 20, 'idem-s3');

        expect($detection->detectedFaceCount)->toBe(1)
            ->and($detection->gatedFaceCount)->toBe(1)
            ->and($detectionRetry)->toBe($detection)
            ->and($foundA->matches)->toHaveCount(1);
        expect($foundAGen2->matches)->toBe([]);
        expect($foundB->matches)->toBe([]);
        expect($adapter->usageAndBalance()->totalCreditsUsed)->toBe(465);

        $adapter->deleteCollection($colA, DeletionMode::Compliance);
        $status = $adapter->collectionDeletionStatus($colA);
        expect($status->phase)->toBe(DeletionPhase::Completed)->and($status->verifiedZero)->toBeTrue();
    } finally {
        @unlink($file);
    }
});

test('fake recognition adapter fails when credits are exhausted', function () {
    $file = tempnam(sys_get_temp_dir(), 'px_fake_');
    file_put_contents($file, 'synthetic-bytes');

    try {
        $adapter = new FakeFaceRecognitionAdapter;
        $adapter->setCreditsRemaining(10);
        $col = $adapter->ensureCollection(new ProviderCollectionKey('agency-a', 'gal-1', 1));
        $photo = new ProviderPhotoInput('agency-a', 'gal-1', 'asset-1', 1, $col->externalCollectionId, 1, $file, 'image/jpeg', filesize($file));

        expect(fn () => $adapter->indexPhoto($col, $photo, 'idem-1'))->toThrow(FaceProviderException::class);
    } finally {
        @unlink($file);
    }
});
