<?php

declare(strict_types=1);

use App\Modules\FaceRecognition\DTOs\PrivateSelfieInput;
use App\Modules\FaceRecognition\DTOs\ProviderCollectionKey;
use App\Modules\FaceRecognition\DTOs\ProviderCollectionRef;
use App\Modules\FaceRecognition\DTOs\ProviderPhotoInput;
use App\Modules\FaceRecognition\Enums\DeletionMode;
use App\Modules\FaceRecognition\Enums\DeletionPhase;
use App\Modules\FaceRecognition\Enums\FaceSearchReason;
use App\Modules\FaceRecognition\Exceptions\FaceProviderException;
use App\Modules\FaceRecognition\Services\Providers\SightRadarAdapter;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;

function createTempImageFile(string $bytes = 'synthetic-jpeg-bytes'): string
{
    $path = tempnam(sys_get_temp_dir(), 'px_test_');
    file_put_contents($path, $bytes);

    return $path;
}

test('collection key builds opaque tenant-scoped ids without PII or sandbox fallback', function () {
    $keyA = new ProviderCollectionKey('agency-1', 'gallery-1', 1);
    $keyB = new ProviderCollectionKey('agency-2', 'gallery-1', 1);
    $keyGen2 = new ProviderCollectionKey('agency-1', 'gallery-1', 2);

    expect($keyA->externalCollectionId)->toStartWith('px_col_')->toEndWith('_g1');
    expect($keyA->externalCollectionId)
        ->not->toContain('agency-1')
        ->not->toContain('gallery-1')
        ->not->toBe('pixera-test-event-001');
    expect($keyA->externalCollectionId)->not->toBe($keyB->externalCollectionId);
    expect($keyA->externalCollectionId)->not->toBe($keyGen2->externalCollectionId);

    $sandbox = ProviderCollectionKey::forSandboxProbe('pixera-test-event-001');
    expect($sandbox->externalCollectionId)->toBe('pixera-test-event-001');
});

test('sightradar rejects non-https or credentialed base URLs', function (string $badUrl) {
    expect(fn () => new SightRadarAdapter(new HttpFactory, $badUrl, 'frs_synthetic'))
        ->toThrow(InvalidArgumentException::class);
})->with([
    'http://api.sightradar.com',
    implode('', ['https', '://', 'sample-id', ':', 'sample-val', '@', 'api.sightradar.com']),
    'not-a-url',
    'https://api.sightradar.com?foo=bar',
]);

test('sightradar read-only collection probe hits GET /v1/collections/{id} without redirects or leaking api key', function () {
    $http = new HttpFactory;
    $http->preventStrayRequests();
    $http->fake([
        'https://api.sightradar.com/v1/collections/pixera-test-event-001' => $http->response([
            'collection_id' => 'pixera-test-event-001',
            'status' => 'active',
            'face_count' => 12,
            'photo_count' => 5,
        ], 200),
    ]);

    $adapter = new SightRadarAdapter($http, 'https://api.sightradar.com', 'frs_test_secret_key_value');
    $ref = $adapter->getCollection(ProviderCollectionKey::forSandboxProbe('pixera-test-event-001'));

    expect($ref)->not->toBeNull();
    expect($ref?->externalCollectionId)->toBe('pixera-test-event-001');
    expect($ref?->faceCount)->toBe(12);
    expect($ref?->photoCount)->toBe(5);

    $http->assertSent(fn (Request $req): bool => $req->method() === 'GET'
        && $req->url() === 'https://api.sightradar.com/v1/collections/pixera-test-event-001'
        && $req->hasHeader('Authorization', 'Bearer frs_test_secret_key_value'));
});

test('sightradar ensureCollection posts collection_id, propagates scope, and handles 409 race', function () {
    $key = new ProviderCollectionKey('agency-1', 'gallery-1', 2);
    $http = new HttpFactory;
    $http->preventStrayRequests();
    $http->fake([
        'https://api.sightradar.com/v1/collections/'.$key->externalCollectionId => $http->sequence()
            ->push(null, 404)
            ->push([
                'collection_id' => $key->externalCollectionId,
                'status' => 'active',
                'face_count' => 0,
                'photo_count' => 0,
            ], 200),
        'https://api.sightradar.com/v1/collections' => $http->response(['error' => 'already exists'], 409),
    ]);

    $adapter = new SightRadarAdapter($http, 'https://api.sightradar.com', 'frs_secret');
    $ref = $adapter->ensureCollection($key);

    expect($ref->externalCollectionId)->toBe($key->externalCollectionId)
        ->and($ref->agencyId)->toBe('agency-1')
        ->and($ref->galleryId)->toBe('gallery-1')
        ->and($ref->indexGeneration)->toBe(2);
    $http->assertSent(fn (Request $req): bool => $req->method() === 'POST'
        && $req->url() === 'https://api.sightradar.com/v1/collections'
        && $req['collection_id'] === $key->externalCollectionId
        && ! $req->hasHeader('Idempotency-Key'));
});

test('sightradar indexes multiple faces via multipart/form-data, preserves counts and model_version', function () {
    $path = createTempImageFile();
    try {
        $http = new HttpFactory;
        $http->preventStrayRequests();
        $photo = new ProviderPhotoInput('agency-1', 'gallery-1', 'asset-1', 1, 'col_1', 1, $path, 'image/jpeg', filesize($path));

        $http->fake([
            'https://api.sightradar.com/v1/collections/col_1/index*' => $http->response([
                'collection_id' => 'col_1',
                'photo_id' => $photo->providerPhotoId,
                'indexed' => 3,
                'detected_face_count' => 4,
                'rejected_face_count' => 1,
                'faces' => [
                    ['face_index' => 0, 'point_id' => 'pt-1', 'det_score' => 0.96],
                    ['face_index' => 1, 'point_id' => 'pt-2', 'det_score' => 0.91],
                    ['face_index' => 2, 'point_id' => 'pt-3', 'det_score' => 0.89],
                ],
                'model_version' => 'sr-recog-2026',
            ], 200, ['X-Credits-Remaining' => '99907']),
        ]);

        $adapter = new SightRadarAdapter($http, 'https://api.sightradar.com', 'frs_secret');
        $result = $adapter->indexPhoto(new ProviderCollectionRef('sightradar', 'col_1', 'active'), $photo, 'idem-idx-1');

        expect($result->indexedFaceCount)->toBe(3);
        expect($result->detectedFaceCount)->toBe(4);
        expect($result->rejectedFaceCount)->toBe(1);
        expect($result->modelVersion)->toBe('sr-recog-2026');
        expect($result->creditsRemaining)->toBe(99907);
        expect($result->faces)->toHaveCount(3);

        $http->assertSent(fn (Request $req): bool => $req->method() === 'POST'
            && $req->isMultipart()
            && $req->hasHeader('Idempotency-Key', 'idem-idx-1')
            && str_contains($req->url(), 'photoId='.rawurlencode($photo->providerPhotoId)));
    } finally {
        @unlink($path);
    }
});

test('sightradar validates private file references and actual disk size before uploading', function () {
    $path = createTempImageFile('real-bytes');
    try {
        $http = new HttpFactory;
        $http->preventStrayRequests();
        $adapter = new SightRadarAdapter($http, 'https://api.sightradar.com', 'frs_secret', 5, 30, 5);
        $col = new ProviderCollectionRef('sightradar', 'col_1', 'active');

        $oversizePhoto = new ProviderPhotoInput('ag-1', 'gal-1', 'a-1', 1, 'col_1', 1, $path, 'image/jpeg', filesize($path));
        try {
            $adapter->indexPhoto($col, $oversizePhoto, 'idem-big');
            expect(false)->toBeTrue();
        } catch (FaceProviderException $e) {
            expect($e->category)->toBe('payload_too_large');
        }

        $badWrapperPhoto = new ProviderPhotoInput('ag-1', 'gal-1', 'a-1', 1, 'col_1', 1, 'php://temp', 'image/jpeg', 5);
        try {
            $adapter->indexPhoto($col, $badWrapperPhoto, 'idem-wrap');
            expect(false)->toBeTrue();
        } catch (FaceProviderException $e) {
            expect($e->category)->toBe('invalid_input');
        }

        $tamperedSizePhoto = new ProviderPhotoInput('ag-1', 'gal-1', 'a-1', 1, 'col_1', 1, $path, 'image/jpeg', 2);
        try {
            $adapter->indexPhoto($col, $tamperedSizePhoto, 'idem-size');
            expect(false)->toBeTrue();
        } catch (FaceProviderException $e) {
            expect($e->category)->toBe('invalid_input');
        }

        $http->assertNothingSent();
    } finally {
        @unlink($path);
    }
});

test('sightradar search parses matches with score, handles no_face and low_quality_selfie, and redacts selfie path', function () {
    $path = createTempImageFile();
    try {
        $selfie = new PrivateSelfieInput('agency-1', 'gallery-1', 'subj-1', $path, 'image/jpeg', filesize($path));
        expect(json_encode($selfie))->not->toContain($path);
        expect(print_r($selfie, true))->not->toContain($path);

        $http = new HttpFactory;
        $http->preventStrayRequests();
        $http->fake([
            'https://api.sightradar.com/v1/collections/col_1/search' => $http->sequence()
                ->push([
                    'collection_id' => 'col_1',
                    'matches' => [['photo_id' => 'ph-1', 'score' => 0.93]],
                    'photo_ids' => ['ph-1'],
                    'model_version' => 'sr-recog-2026',
                ], 200, ['X-Credits-Remaining' => '99814'])
                ->push([
                    'collection_id' => 'col_1',
                    'matches' => [],
                    'photo_ids' => [],
                    'reason' => 'no_face',
                    'model_version' => 'sr-recog-2026',
                ], 200)
                ->push([
                    'collection_id' => 'col_1',
                    'matches' => [],
                    'photo_ids' => [],
                    'reason' => 'low_quality_selfie',
                    'model_version' => 'sr-recog-2026',
                ], 200),
        ]);

        $adapter = new SightRadarAdapter($http, 'https://api.sightradar.com', 'frs_secret');
        $col = new ProviderCollectionRef('sightradar', 'col_1', 'active');

        $matched = $adapter->searchBySelfie($col, $selfie, 0.85, 50, 'idem-s1');
        expect($matched->reason)->toBe(FaceSearchReason::Matched);
        expect($matched->matches)->toHaveCount(1);
        expect($matched->matches[0]->providerPhotoId)->toBe('ph-1');
        expect($matched->matches[0]->similarityScore)->toBe(0.93);
        expect($matched->creditsRemaining)->toBe(99814);

        $noFace = $adapter->searchBySelfie($col, $selfie, 0.85, 50, 'idem-s2');
        expect($noFace->reason)->toBe(FaceSearchReason::NoFace);

        $lowQuality = $adapter->searchBySelfie($col, $selfie, 0.85, 50, 'idem-s3');
        expect($lowQuality->reason)->toBe(FaceSearchReason::LowQualitySelfie);
    } finally {
        @unlink($path);
    }
});

test('sightradar detection uses documented multipart endpoint and validates count fields', function () {
    $path = createTempImageFile();
    try {
        $selfie = new PrivateSelfieInput('agency-1', 'gallery-1', 'subj-1', $path, 'image/jpeg', filesize($path));
        $http = new HttpFactory;
        $http->preventStrayRequests();
        $http->fake([
            'https://api.sightradar.com/v1/detect' => $http->sequence()
                ->push([
                    'detected_face_count' => 1,
                    'gated_face_count' => 1,
                    'faces' => [['face_index' => 0]],
                ], 200, ['X-Credits-Remaining' => '99814'])
                ->push([
                    'detected_face_count' => 2,
                    'gated_face_count' => 2,
                    'faces' => [['face_index' => 0], ['face_index' => 1]],
                ], 200)
                ->push([
                    'detected_face_count' => 1,
                    'gated_face_count' => 0,
                    'faces' => [['face_index' => 0]],
                ], 200)
                ->push([
                    'detected_face_count' => 2,
                    'gated_face_count' => 3,
                    'faces' => [],
                ], 200),
        ]);
        $adapter = new SightRadarAdapter($http, 'https://api.sightradar.com', 'frs_secret');

        $oneFace = $adapter->detectFaces($selfie, 'idem-detect-1');
        $multiFace = $adapter->detectFaces($selfie, 'idem-detect-2');
        $lowQuality = $adapter->detectFaces($selfie, 'idem-detect-3');

        expect($oneFace->detectedFaceCount)->toBe(1)
            ->and($oneFace->gatedFaceCount)->toBe(1)
            ->and($oneFace->creditsRemaining)->toBe(99814)
            ->and($multiFace->detectedFaceCount)->toBe(2)
            ->and($lowQuality->gatedFaceCount)->toBe(0);

        try {
            $adapter->detectFaces($selfie, 'idem-detect-invalid');
            expect(false)->toBeTrue();
        } catch (FaceProviderException $exception) {
            expect($exception->category)->toBe('malformed_response');
        }

        $http->assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && $request->url() === 'https://api.sightradar.com/v1/detect'
            && $request->isMultipart()
            && $request->hasHeader('Idempotency-Key', 'idem-detect-1'));
    } finally {
        @unlink($path);
    }
});

test('sightradar search does not interpret undocumented multi-face reason as validated detection', function () {
    $path = createTempImageFile();
    try {
        $selfie = new PrivateSelfieInput('agency-1', 'gallery-1', 'subj-1', $path, 'image/jpeg', filesize($path));
        $http = new HttpFactory;
        $http->preventStrayRequests();
        $http->fake([
            'https://api.sightradar.com/v1/collections/col_1/search' => $http->response([
                'collection_id' => 'col_1',
                'matches' => [],
                'reason' => 'multi_face',
            ], 200),
        ]);
        $adapter = new SightRadarAdapter($http, 'https://api.sightradar.com', 'frs_secret');
        $result = $adapter->searchBySelfie(new ProviderCollectionRef('sightradar', 'col_1', 'active'), $selfie, 0.45, 20, 'idem-search-unknown-reason');

        expect($result->reason)->toBe(FaceSearchReason::NoMatch);
    } finally {
        @unlink($path);
    }
});

test('photo removal rejects ambiguous and reversible compliance acknowledgements', function (array $reply) {
    $http = new HttpFactory;
    $http->preventStrayRequests();
    $http->fake(['*' => $http->response($reply + ['collection_id' => 'col_1', 'photo_id' => 'ph_1'])]);
    $adapter = new SightRadarAdapter($http, 'https://api.sightradar.com', 'frs_secret');

    expect(fn () => $adapter->deletePhoto(new ProviderCollectionRef('sightradar', 'col_1', 'active'), 'ph_1'))
        ->toThrow(FaceProviderException::class);
})->with([
    [['deleted' => 'false']],
    [['deleted' => false, 'found' => true]],
    [['deleted' => true, 'restorable' => true]],
]);

test('sightradar deletion modes use exact photo and collection endpoints without combining flags', function () {
    $http = new HttpFactory;
    $http->preventStrayRequests();
    $http->fake([
        'https://api.sightradar.com/v1/collections/col_1/photos/ph_1?compliance=true' => $http->response([
            'deleted' => true,
            'collection_id' => 'col_1',
            'photo_id' => 'ph_1',
            'mode' => 'immediate',
            'restorable' => false,
            'found' => true,
        ], 200),
        'https://api.sightradar.com/v1/collections/col_1?compliance=true' => $http->response([
            'status' => 'deleting',
            'mode' => 'immediate',
            'workflow_id' => 'wf-comp',
            'restorable' => false,
        ], 202),
        'https://api.sightradar.com/v1/collections/col_1?immediate=true' => $http->response([
            'status' => 'deleting',
            'mode' => 'immediate',
            'workflow_id' => 'wf-imm',
            'restorable' => false,
        ], 202),
        'https://api.sightradar.com/v1/collections/col_1' => $http->response([
            'status' => 'deletion_pending',
            'mode' => 'soft',
            'workflow_id' => 'wf-soft',
            'restorable' => true,
        ], 202),
        'https://api.sightradar.com/v1/collections/col_1/deletion' => $http->response([
            'collection_id' => 'col_1',
            'phase' => 'completed',
            'collection_status' => 'deleted',
            'verified_zero' => true,
            'attempts' => 1,
            'deletion_class' => 'compliance',
            'workflow_id' => 'wf-comp',
            'workflow_status' => 'completed',
        ], 200),
    ]);

    $adapter = new SightRadarAdapter($http, 'https://api.sightradar.com', 'frs_secret');
    $collection = new ProviderCollectionRef('sightradar', 'col_1', 'active');

    $photoAck = $adapter->deletePhoto($collection, 'ph_1', DeletionMode::Compliance);
    expect($photoAck->deleted)->toBeTrue()->and($photoAck->restorable)->toBeFalse();

    $comp = $adapter->deleteCollection($collection, DeletionMode::Compliance);
    expect($comp->restorable)->toBeFalse()->and($comp->workflowId)->toBe('wf-comp');

    $imm = $adapter->deleteCollection($collection, DeletionMode::Immediate);
    expect($imm->restorable)->toBeFalse()->and($imm->workflowId)->toBe('wf-imm');

    $soft = $adapter->deleteCollection($collection, DeletionMode::Soft);
    expect($soft->restorable)->toBeTrue()->and($soft->mode)->toBe('soft');

    $status = $adapter->collectionDeletionStatus($collection);
    expect($status->phase)->toBe(DeletionPhase::Completed)->and($status->verifiedZero)->toBeTrue();
});

test('sightradar parses wallet balance_credits', function () {
    $http = new HttpFactory;
    $http->preventStrayRequests();
    $http->fake([
        'https://api.sightradar.com/v1/wallet' => $http->response(['balance_credits' => 5000000], 200),
    ]);

    $adapter = new SightRadarAdapter($http, 'https://api.sightradar.com', 'frs_secret');
    $usage = $adapter->usageAndBalance();

    expect($usage->provider)->toBe('sightradar')->and($usage->creditsRemaining)->toBe(5000000);
});

test('sightradar rejects malformed JSON, negative face counts, invalid scores, redirects, and mismatched context', function () {
    $path = createTempImageFile();
    try {
        $http = new HttpFactory;
        $http->preventStrayRequests();
        $photo = new ProviderPhotoInput('agency-1', 'gallery-1', 'asset-1', 1, 'col_expected', 1, $path, 'image/jpeg', filesize($path));
        $selfie = new PrivateSelfieInput('agency-1', 'gallery-1', 'subj-1', $path, 'image/jpeg', filesize($path));
        $col = new ProviderCollectionRef('sightradar', 'col_expected', 'active');

        $http->fake([
            'https://api.sightradar.com/v1/collections/col_expected/index*' => $http->sequence()
                ->push('<html>bad gateway</html>', 200, ['Content-Type' => 'text/html'])
                ->push([
                    'collection_id' => 'col_other_tenant',
                    'photo_id' => $photo->providerPhotoId,
                    'indexed' => 1,
                    'detected_face_count' => 1,
                    'rejected_face_count' => 0,
                    'faces' => [['face_index' => 0, 'point_id' => 'p1']],
                ], 200)
                ->push([
                    'collection_id' => 'col_expected',
                    'photo_id' => $photo->providerPhotoId,
                    'indexed' => -1,
                    'detected_face_count' => 1,
                    'rejected_face_count' => 0,
                    'faces' => [],
                ], 200)
                ->push('', 302, ['Location' => 'https://evil.example/steal']),
            'https://api.sightradar.com/v1/collections/col_expected/search' => $http->response([
                'collection_id' => 'col_expected',
                'matches' => [['photo_id' => 'ph-1', 'score' => 1.75]],
            ], 200),
        ]);

        $adapter = new SightRadarAdapter($http, 'https://api.sightradar.com', 'frs_secret');

        foreach (['malformed_response', 'context_mismatch', 'malformed_response', 'upstream_error'] as $i => $expectedCategory) {
            try {
                $adapter->indexPhoto($col, $photo, 'idem-'.$i);
                expect(false)->toBeTrue();
            } catch (FaceProviderException $e) {
                expect($e->category)->toBe($expectedCategory);
            }
        }

        try {
            $adapter->searchBySelfie($col, $selfie, 0.85, 20, 'idem-bad-score');
            expect(false)->toBeTrue();
        } catch (FaceProviderException $e) {
            expect($e->category)->toBe('malformed_response');
        }
    } finally {
        @unlink($path);
    }
});

test('sightradar marks network timeouts as ambiguous so callers do not blindly retry billable calls', function () {
    $path = createTempImageFile();
    try {
        $http = new HttpFactory;
        $http->preventStrayRequests();
        $photo = new ProviderPhotoInput('agency-1', 'gallery-1', 'asset-1', 1, 'col_expected', 1, $path, 'image/jpeg', filesize($path));
        $col = new ProviderCollectionRef('sightradar', 'col_expected', 'active');

        $http->fake([
            '*' => static fn () => throw new ConnectionException('cURL error 28: Operation timed out'),
        ]);

        $adapter = new SightRadarAdapter($http, 'https://api.sightradar.com', 'frs_secret');

        try {
            $adapter->indexPhoto($col, $photo, 'idem-timeout');
            expect(false)->toBeTrue();
        } catch (FaceProviderException $e) {
            expect($e->category)->toBe('ambiguous_timeout');
            expect($e->isAmbiguous)->toBeTrue();
        }
    } finally {
        @unlink($path);
    }
});

test('sightradar maps 401, 402, 409 idempotency/collection conflicts, 413, 429 without leaking API key', function (int $status, string $errorCode, string $expectedCategory) {
    $http = new HttpFactory;
    $http->preventStrayRequests();
    $http->fake([
        '*' => $http->response(['error_code' => $errorCode], $status),
    ]);

    $syntheticCred = 'frs_synthetic_value_never_leak_12345';
    $adapter = new SightRadarAdapter($http, 'https://api.sightradar.com', $syntheticCred);

    try {
        $adapter->ensureCollection(new ProviderCollectionKey('a', 'g', 1));
        expect(false)->toBeTrue();
    } catch (FaceProviderException $exception) {
        expect($exception->category)->toBe($expectedCategory);
        expect($exception->providerErrorCode)->toBe($errorCode);
        expect($exception->getMessage())->not->toContain($syntheticCred);
    }
})->with([
    [401, 'unauthorized', 'unauthorized'],
    [402, 'insufficient_credits', 'insufficient_credits'],
    [409, 'duplicate_request_in_flight', 'conflict'],
    [409, 'photo_id_in_other_collection', 'conflict'],
    [413, 'payload_too_large', 'payload_too_large'],
    [429, 'rate_limited', 'rate_limited'],
]);
