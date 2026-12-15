<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Services\Providers;

use App\Modules\FaceRecognition\Contracts\FaceRecognitionProvider;
use App\Modules\FaceRecognition\DTOs\DeletionAck;
use App\Modules\FaceRecognition\DTOs\DeletionStatusResult;
use App\Modules\FaceRecognition\DTOs\DeletionWorkflowAck;
use App\Modules\FaceRecognition\DTOs\FaceDetectionResult;
use App\Modules\FaceRecognition\DTOs\FaceMatchCandidate;
use App\Modules\FaceRecognition\DTOs\FaceSearchProviderResult;
use App\Modules\FaceRecognition\DTOs\IndexPhotoResult;
use App\Modules\FaceRecognition\DTOs\PrivateSelfieInput;
use App\Modules\FaceRecognition\DTOs\ProviderCollectionKey;
use App\Modules\FaceRecognition\DTOs\ProviderCollectionRef;
use App\Modules\FaceRecognition\DTOs\ProviderPhotoInput;
use App\Modules\FaceRecognition\DTOs\ProviderUsageSnapshot;
use App\Modules\FaceRecognition\Enums\DeletionMode;
use App\Modules\FaceRecognition\Enums\DeletionPhase;
use App\Modules\FaceRecognition\Enums\FaceSearchReason;
use App\Modules\FaceRecognition\Exceptions\BiometricAuthorizationException;
use App\Modules\FaceRecognition\Exceptions\FaceProviderException;
use App\Modules\FaceRecognition\Models\BiometricDeletionRecord;
use App\Modules\FaceRecognition\Models\FaceAssetIndexState;
use App\Modules\FaceRecognition\Models\FaceCollection;
use App\Modules\FaceRecognition\Models\FaceProviderUsageLog;
use App\Modules\FaceRecognition\Services\BiometricApprovalPolicy;
use App\Modules\FaceRecognition\Services\BoundedSandboxGuard;
use App\Modules\FaceRecognition\Services\FaceProviderConcurrencyGovernor;
use GuzzleHttp\Handler\CurlHandler;
use GuzzleHttp\TransferStats;
use GuzzleHttp\TransportSharing;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use ReflectionProperty;
use SensitiveParameter;
use SensitiveParameterValue;

/**
 * SightRadar API v1 adapter aligned with https://api.sightradar.com/openapi.json.
 * Never logs or exposes API keys; disables redirects; sends private image bytes via multipart/form-data.
 *
 * Deletion granularity note (verified from SightRadar /trust & OpenAPI):
 * - Photo deletion (`DELETE /v1/collections/{id}/photos/{photoId}`) removes ALL faces indexed from that photo.
 *   SightRadar does NOT support deleting a single faceprint from a multi-face group photo individually.
 * - Collection deletion (`DELETE /v1/collections/{id}`) is asynchronous (202); confirm completion by polling
 *   `GET /v1/collections/{id}/deletion` until `phase === "completed"` and `verified_zero === true`.
 */
final class SightRadarAdapter implements FaceRecognitionProvider
{
    private readonly SensitiveParameterValue $protectedCredential;

    private readonly string $validatedBaseUrl;

    private ?CurlHandler $persistentHandler = null;

    /** @var array<string, mixed> */
    private array $lastHttpTelemetry = [];

    public function __construct(
        private readonly HttpFactory $http,
        string $baseUrl,
        #[SensitiveParameter] ?string $credential,
        private readonly int $connectTimeout = 5,
        private readonly int $timeout = 30,
        private readonly int $maxImageBytes = 31457280,
        private readonly ?FaceProviderConcurrencyGovernor $governor = null,
        private readonly string $accountNamespace = 'sightradar-default',
        private readonly bool $enforceAuthorization = false,
        private readonly bool $cleanupOnly = false,
    ) {
        $this->validatedBaseUrl = $this->validateBaseUrl($baseUrl);
        $this->protectedCredential = new SensitiveParameterValue($credential ?? '');
    }

    public function providerName(): string
    {
        return 'sightradar';
    }

    public function healthCheck(): bool
    {
        $this->governor?->consumeRequestRateSlot($this->providerName(), $this->accountNamespace);

        try {
            $response = $this->http
                ->baseUrl($this->validatedBaseUrl)
                ->withOptions(['allow_redirects' => false])
                ->connectTimeout($this->connectTimeout)
                ->timeout($this->timeout)
                ->acceptJson()
                ->get('/readyz');

            return $response->successful();
        } catch (ConnectionException) {
            return false;
        }
    }

    public function ensureCollection(ProviderCollectionKey $key): ProviderCollectionRef
    {
        $existing = $this->getCollection($key);
        if ($existing !== null) {
            if ($this->bounded()) {
                throw new BiometricAuthorizationException('Disposable collection already exists at the provider.');
            }

            return $existing;
        }

        $this->authorizeProcessing($key->agencyId, $key->galleryId, $key->externalCollectionId);
        $response = $this->execute(
            fn (): Response => $this->client()->post('/v1/collections', [
                'collection_id' => $key->externalCollectionId,
            ]),
        );

        if ($response->status() === 409 && ! $this->bounded()) {
            $raced = $this->getCollection($key);
            if ($raced !== null) {
                return $raced;
            }
        }

        $this->throwIfUnsuccessful($response);
        $data = $this->requireJsonArray($response, 'ensureCollection');
        $returnedId = $this->requireString($data, 'collection_id', 'ensureCollection');
        $this->assertCollectionMatches($key->externalCollectionId, $returnedId);

        return new ProviderCollectionRef(
            provider: $this->providerName(),
            externalCollectionId: $returnedId,
            status: (string) ($data['status'] ?? 'active'),
            faceCount: isset($data['face_count']) ? max(0, (int) $data['face_count']) : null,
            photoCount: isset($data['photo_count']) ? max(0, (int) $data['photo_count']) : null,
            agencyId: $key->agencyId,
            galleryId: $key->galleryId,
            indexGeneration: $key->indexGeneration,
        );
    }

    public function getCollection(ProviderCollectionKey $key): ?ProviderCollectionRef
    {
        $this->authorizeProcessing($key->agencyId, $key->galleryId, $key->externalCollectionId);
        $path = '/v1/collections/'.rawurlencode($key->externalCollectionId);
        $response = $this->execute(fn (): Response => $this->client()->get($path));

        if ($response->status() === 404) {
            return null;
        }

        $this->throwIfUnsuccessful($response);
        $data = $this->requireJsonArray($response, 'getCollection');
        $returnedId = $this->requireString($data, 'collection_id', 'getCollection');
        $this->assertCollectionMatches($key->externalCollectionId, $returnedId);

        return new ProviderCollectionRef(
            provider: $this->providerName(),
            externalCollectionId: $returnedId,
            status: (string) ($data['status'] ?? 'active'),
            faceCount: isset($data['face_count']) ? max(0, (int) $data['face_count']) : null,
            photoCount: isset($data['photo_count']) ? max(0, (int) $data['photo_count']) : null,
            agencyId: $key->agencyId,
            galleryId: $key->galleryId,
            indexGeneration: $key->indexGeneration,
        );
    }

    public function indexPhoto(ProviderCollectionRef $collection, ProviderPhotoInput $photo, string $idempotencyKey): IndexPhotoResult
    {
        $this->authorizeProcessing($photo->agencyId, $photo->galleryId, $collection->externalCollectionId, $idempotencyKey);
        if (trim($idempotencyKey) === '') {
            throw new InvalidArgumentException('Idempotency key cannot be empty.');
        }
        if ($photo->externalCollectionId !== $collection->externalCollectionId) {
            throw FaceProviderException::contextMismatch('Photo input collection scope does not match target collection.');
        }

        $path = sprintf(
            '/v1/collections/%s/index?photoId=%s',
            rawurlencode($collection->externalCollectionId),
            rawurlencode($photo->providerPhotoId),
        );

        $response = $this->sendMultipartWithFile(
            path: $path,
            filePath: $photo->localFilePath,
            filename: basename($photo->localFilePath),
            fields: [],
            idempotencyKey: $idempotencyKey,
            expectedByteSize: $photo->byteSize,
        );

        $this->throwIfUnsuccessful($response);
        $tJsonStart = hrtime(true);
        $data = $this->requireJsonArray($response, 'indexPhoto');
        $jsonParseMs = round((hrtime(true) - $tJsonStart) / 1_000_000, 2);
        $telemetry = $this->finalizeTelemetry($response, $jsonParseMs);

        $returnedCollectionId = $this->requireString($data, 'collection_id', 'indexPhoto');
        $this->assertCollectionMatches($collection->externalCollectionId, $returnedCollectionId);

        $returnedPhotoId = $this->requireString($data, 'photo_id', 'indexPhoto');
        if ($returnedPhotoId !== $photo->providerPhotoId) {
            throw FaceProviderException::contextMismatch('Provider returned an unexpected photo identifier.');
        }

        if (! isset($data['indexed']) || ! is_int($data['indexed']) || $data['indexed'] < 0
            || ! isset($data['detected_face_count']) || ! is_int($data['detected_face_count']) || $data['detected_face_count'] < 0
            || ! isset($data['rejected_face_count']) || ! is_int($data['rejected_face_count']) || $data['rejected_face_count'] < 0
            || ! isset($data['faces']) || ! is_array($data['faces'])) {
            throw FaceProviderException::malformedResponse('SightRadar index response has missing or negative face counts.');
        }

        $faces = [];
        foreach ($data['faces'] as $face) {
            if (! is_array($face)
                || ! isset($face['face_index'], $face['point_id'])
                || ! is_int($face['face_index']) || $face['face_index'] < 0
                || ! is_string($face['point_id']) || $face['point_id'] === '') {
                throw FaceProviderException::malformedResponse('SightRadar index response contains an invalid face item.');
            }

            $detScore = null;
            if (array_key_exists('det_score', $face) && $face['det_score'] !== null) {
                $detScore = $this->requireFiniteUnitScore($face['det_score'], 'det_score');
            }

            $faces[] = [
                'faceIndex' => $face['face_index'],
                'pointId' => $face['point_id'],
                'detScore' => $detScore,
            ];
        }

        return new IndexPhotoResult(
            providerCollectionId: $returnedCollectionId,
            providerPhotoId: $returnedPhotoId,
            detectedFaceCount: $data['detected_face_count'],
            indexedFaceCount: $data['indexed'],
            rejectedFaceCount: $data['rejected_face_count'],
            faces: $faces,
            modelVersion: isset($data['model_version']) && is_string($data['model_version']) ? $data['model_version'] : null,
            creditsRemaining: $this->extractCreditsRemaining($response),
            httpTelemetry: $telemetry,
        );
    }

    public function searchBySelfie(
        ProviderCollectionRef $collection,
        PrivateSelfieInput $selfie,
        float $threshold,
        int $limit,
        string $idempotencyKey,
    ): FaceSearchProviderResult {
        $this->authorizeProcessing($selfie->agencyId, $selfie->galleryId, $collection->externalCollectionId, $idempotencyKey, true);
        if (! is_finite($threshold) || $threshold < 0.0 || $threshold > 1.0 || $limit <= 0 || trim($idempotencyKey) === '') {
            throw new InvalidArgumentException('Invalid search threshold, limit, or idempotency key.');
        }

        $path = sprintf('/v1/collections/%s/search', rawurlencode($collection->externalCollectionId));

        $response = $this->sendMultipartWithFile(
            path: $path,
            filePath: $selfie->localFilePath(),
            filename: 'selfie',
            fields: [
                'threshold' => (string) $threshold,
                'limit' => (string) $limit,
            ],
            idempotencyKey: $idempotencyKey,
            expectedByteSize: $selfie->byteSize,
        );

        $this->throwIfUnsuccessful($response);
        $tJsonStart = hrtime(true);
        $data = $this->requireJsonArray($response, 'searchBySelfie');
        $jsonParseMs = round((hrtime(true) - $tJsonStart) / 1_000_000, 2);
        $telemetry = $this->finalizeTelemetry($response, $jsonParseMs);

        $returnedCollectionId = $this->requireString($data, 'collection_id', 'searchBySelfie');
        $this->assertCollectionMatches($collection->externalCollectionId, $returnedCollectionId);

        if (! isset($data['matches']) || ! is_array($data['matches'])) {
            throw FaceProviderException::malformedResponse('SightRadar search response is missing matches array.');
        }

        $matches = [];
        foreach ($data['matches'] as $match) {
            if (! is_array($match)
                || ! isset($match['photo_id']) || ! is_string($match['photo_id']) || trim($match['photo_id']) === ''
                || preg_match('/\p{Cc}/u', $match['photo_id']) === 1
                || ! array_key_exists('score', $match)) {
                throw FaceProviderException::malformedResponse('SightRadar search response contains a malformed match item.');
            }

            $score = $this->requireFiniteUnitScore($match['score'], 'score');

            $faceIndex = null;
            if (array_key_exists('face_index', $match) && $match['face_index'] !== null) {
                if (! is_int($match['face_index']) || $match['face_index'] < 0) {
                    throw FaceProviderException::malformedResponse('SightRadar match contains an invalid face_index.');
                }
                $faceIndex = $match['face_index'];
            }

            $matches[] = new FaceMatchCandidate(
                providerPhotoId: $match['photo_id'],
                similarityScore: $score,
                faceIndex: $faceIndex,
            );
        }

        $rawReason = isset($data['reason']) && is_string($data['reason']) ? $data['reason'] : null;
        $reason = match ($rawReason) {
            'no_face' => FaceSearchReason::NoFace,
            'low_quality_selfie' => FaceSearchReason::LowQualitySelfie,
            'point_not_found' => FaceSearchReason::PointNotFound,
            default => $matches === [] ? FaceSearchReason::NoMatch : FaceSearchReason::Matched,
        };

        return new FaceSearchProviderResult(
            providerCollectionId: $returnedCollectionId,
            matches: $matches,
            reason: $reason,
            modelVersion: isset($data['model_version']) && is_string($data['model_version']) ? $data['model_version'] : null,
            creditsRemaining: $this->extractCreditsRemaining($response),
            truncated: isset($data['truncated']) ? (bool) $data['truncated'] : (count($matches) >= $limit),
            httpTelemetry: $telemetry,
        );
    }

    public function detectFaces(PrivateSelfieInput $selfie, string $idempotencyKey): FaceDetectionResult
    {
        $this->authorizeProcessing($selfie->agencyId, $selfie->galleryId, null, $idempotencyKey, true);
        if (trim($idempotencyKey) === '') {
            throw new InvalidArgumentException('Detection idempotency key cannot be empty.');
        }

        $response = $this->sendMultipartWithFile(
            path: '/v1/detect',
            filePath: $selfie->localFilePath(),
            filename: 'selfie',
            fields: [],
            idempotencyKey: $idempotencyKey,
            expectedByteSize: $selfie->byteSize,
        );
        $this->throwIfUnsuccessful($response);
        $tJsonStart = hrtime(true);
        $data = $this->requireJsonArray($response, 'detectFaces');
        $jsonParseMs = round((hrtime(true) - $tJsonStart) / 1_000_000, 2);

        if (! isset($data['detected_face_count'], $data['gated_face_count'], $data['faces'])
            || ! is_int($data['detected_face_count']) || $data['detected_face_count'] < 0
            || ! is_int($data['gated_face_count']) || $data['gated_face_count'] < 0
            || $data['gated_face_count'] > $data['detected_face_count']
            || ! is_array($data['faces']) || ! array_is_list($data['faces'])
            || ($data['detected_face_count'] === 1 && $data['gated_face_count'] === 1
                && (count($data['faces']) !== 1 || ! is_array($data['faces'][0])))) {
            throw FaceProviderException::malformedResponse('SightRadar face-detection response is malformed.');
        }

        return new FaceDetectionResult(
            detectedFaceCount: $data['detected_face_count'],
            gatedFaceCount: $data['gated_face_count'],
            creditsRemaining: $this->extractCreditsRemaining($response),
            httpTelemetry: $this->finalizeTelemetry($response, $jsonParseMs),
        );
    }

    public function deletePhoto(ProviderCollectionRef $collection, string $providerPhotoId, DeletionMode $mode = DeletionMode::Compliance): DeletionAck
    {
        $this->authorizeCleanup($collection, $mode, $providerPhotoId);
        $query = $this->deletionQuery($mode);
        $path = sprintf(
            '/v1/collections/%s/photos/%s%s',
            rawurlencode($collection->externalCollectionId),
            rawurlencode($providerPhotoId),
            $query,
        );

        $response = $this->execute(fn (): Response => $this->client()->delete($path));
        $this->throwIfUnsuccessful($response);
        $data = $this->requireJsonArray($response, 'deletePhoto');

        $returnedCollectionId = $this->requireString($data, 'collection_id', 'deletePhoto');
        $this->assertCollectionMatches($collection->externalCollectionId, $returnedCollectionId);

        $returnedPhotoId = $this->requireString($data, 'photo_id', 'deletePhoto');
        if ($returnedPhotoId !== $providerPhotoId) {
            throw FaceProviderException::contextMismatch('SightRadar photo deletion response mismatched photo_id.');
        }

        if (! is_bool($data['deleted'] ?? null)
            || (array_key_exists('found', $data) && ! is_bool($data['found']))
            || (array_key_exists('restorable', $data) && ! is_bool($data['restorable']))
            || (! $data['deleted'] && ($data['found'] ?? null) !== false)
            || ($mode === DeletionMode::Compliance && (($data['restorable'] ?? false)
                || ! in_array($data['mode'] ?? 'immediate', ['compliance', 'immediate'], true)))) {
            throw FaceProviderException::malformedResponse('Unconfirmed photo deletion.');
        }

        return new DeletionAck(
            deleted: $data['deleted'],
            providerCollectionId: $returnedCollectionId,
            providerPhotoId: $returnedPhotoId,
            mode: (string) ($data['mode'] ?? ($mode === DeletionMode::Soft ? 'soft' : 'immediate')),
            restorable: $data['restorable'] ?? ($mode === DeletionMode::Soft),
            found: $data['found'] ?? null,
        );
    }

    public function deleteCollection(ProviderCollectionRef $collection, DeletionMode $mode = DeletionMode::Compliance): DeletionWorkflowAck
    {
        $this->authorizeCleanup($collection, $mode);
        $query = $this->deletionQuery($mode);
        $path = sprintf('/v1/collections/%s%s', rawurlencode($collection->externalCollectionId), $query);

        $response = $this->execute(fn (): Response => $this->client()->delete($path));
        $this->throwIfUnsuccessful($response);
        $data = $this->requireJsonArray($response, 'deleteCollection');

        if (isset($data['collection_id']) && $data['collection_id'] !== $collection->externalCollectionId) {
            throw FaceProviderException::contextMismatch('Unexpected deletion collection.');
        }
        if (! isset($data['status'], $data['mode'], $data['restorable'])
            || ! is_string($data['status']) || ! is_string($data['mode']) || ! is_bool($data['restorable'])) {
            throw FaceProviderException::malformedResponse('SightRadar collection deletion response is malformed.');
        }

        return new DeletionWorkflowAck(
            providerCollectionId: $collection->externalCollectionId,
            status: $data['status'],
            mode: $data['mode'],
            restorable: $data['restorable'],
            workflowId: isset($data['workflow_id']) && is_string($data['workflow_id']) ? $data['workflow_id'] : null,
        );
    }

    public function collectionDeletionStatus(ProviderCollectionRef $collection): DeletionStatusResult
    {
        $this->authorizeCleanup($collection);
        $path = sprintf('/v1/collections/%s/deletion', rawurlencode($collection->externalCollectionId));
        $response = $this->execute(fn (): Response => $this->client()->get($path));
        $this->throwIfUnsuccessful($response);
        $data = $this->requireJsonArray($response, 'collectionDeletionStatus');

        $returnedCollectionId = $this->requireString($data, 'collection_id', 'collectionDeletionStatus');
        $this->assertCollectionMatches($collection->externalCollectionId, $returnedCollectionId);

        if (! isset($data['phase'], $data['collection_status'], $data['verified_zero'], $data['attempts'])
            || ! is_string($data['phase']) || ! is_string($data['collection_status'])
            || ! is_bool($data['verified_zero']) || ! is_int($data['attempts']) || $data['attempts'] < 0) {
            throw FaceProviderException::malformedResponse('SightRadar deletion status response is malformed.');
        }

        $phase = DeletionPhase::tryFrom($data['phase']);
        if ($phase === null) {
            throw FaceProviderException::malformedResponse('SightRadar returned an unknown deletion phase.');
        }

        return new DeletionStatusResult(
            providerCollectionId: $returnedCollectionId,
            phase: $phase,
            collectionStatus: $data['collection_status'],
            verifiedZero: $data['verified_zero'],
            attempts: $data['attempts'],
            deletionClass: isset($data['deletion_class']) && is_string($data['deletion_class']) ? $data['deletion_class'] : null,
            workflowId: isset($data['workflow_id']) && is_string($data['workflow_id']) ? $data['workflow_id'] : null,
            workflowStatus: isset($data['workflow_status']) && is_string($data['workflow_status']) ? $data['workflow_status'] : null,
        );
    }

    public function usageAndBalance(): ProviderUsageSnapshot
    {
        $response = $this->execute(fn (): Response => $this->client()->get('/v1/wallet'));
        $this->throwIfUnsuccessful($response);
        $data = $this->requireJsonArray($response, 'usageAndBalance');

        if (! isset($data['balance_credits']) || ! is_int($data['balance_credits']) || $data['balance_credits'] < 0) {
            throw FaceProviderException::malformedResponse('SightRadar wallet response is missing balance_credits.');
        }

        return new ProviderUsageSnapshot(
            provider: $this->providerName(),
            creditsRemaining: $data['balance_credits'],
            currency: 'USD',
        );
    }

    private function bounded(): bool
    {
        return ($this->enforceAuthorization || ! $this->http->preventingStrayRequests()) && app(BoundedSandboxGuard::class)->isSandboxEnforced();
    }

    private function authorizeProcessing(string $agency, string $gallery, ?string $external, ?string $key = null, bool $selfie = false): void
    {
        if (! $this->enforceAuthorization && $this->http->preventingStrayRequests()) {
            $this->http->preventStrayRequests();

            return;
        }
        if ($this->cleanupOnly || $this->accountNamespace !== config('face_recognition.indexing.account_namespace')) {
            throw new BiometricAuthorizationException('Provider processing unavailable.');
        }
        $policy = app(BiometricApprovalPolicy::class);
        $policy->assertBiometricExecutionApproved();
        if ($selfie) {
            $policy->shouldRunSingleFaceDetection();
        }
        app(BoundedSandboxGuard::class)->assertSandboxScope($agency, $gallery, $external, $this->accountNamespace);
        if (app()->environment('testing') && $this->hasFakeStubs() && config('face_recognition.execution.mode') === 'fake-provider'
            && config('face_recognition.execution.test_http_fake_adapter') === true) {
            $this->http->preventStrayRequests();

            return;
        }
        if ($key === null && ! FaceCollection::query()->where('agency_id', $agency)->where('gallery_id', $gallery)
            ->where('provider', $this->providerName())->where('provider_account_namespace', $this->accountNamespace)
            ->where('external_collection_id', $external)->where('status', 'active')->whereNull('provider_verified_at')->exists()) {
            throw new BiometricAuthorizationException('Collection provisioning requires a pending local collection.');
        }
        if ($key === null) {
            return;
        }

        $usage = FaceProviderUsageLog::query()->where('agency_id', $agency)->where('gallery_id', $gallery)
            ->where('provider', $this->providerName())->where('provider_account_namespace', $this->accountNamespace)
            ->where('operation_type', $selfie ? 'search_selfie' : 'index_photo');
        $detecting = $selfie && $external === null;
        if (str_ends_with($key, '-detect') !== $detecting
            || ! (clone $usage)->where('idempotency_key', $key)->where('usage_state', 'reserved')
                ->where('operation_phase', 'provider_dispatched')->exists()) {
            throw new BiometricAuthorizationException('No corresponding reserved provider operation.');
        }
        if ($selfie && ! $detecting && ! $usage->where('idempotency_key', $key.'-detect')->where('usage_state', 'confirmed')->exists()) {
            throw new BiometricAuthorizationException('Collection search requires its own confirmed detection.');
        }
    }

    private function authorizeCleanup(ProviderCollectionRef $ref, ?DeletionMode $mode = null, ?string $photoId = null): void
    {
        if (! $this->enforceAuthorization && $this->http->preventingStrayRequests()) {
            $this->http->preventStrayRequests();

            return;
        }
        $collection = FaceCollection::query()->where('agency_id', $ref->agencyId)->where('gallery_id', $ref->galleryId)
            ->where('provider', $this->providerName())->where('provider_account_namespace', $this->accountNamespace)
            ->where('external_collection_id', $ref->externalCollectionId)->where('index_generation', $ref->indexGeneration)->first();
        if (! $collection || $ref->providerAccountNamespace !== $this->accountNamespace) {
            throw new BiometricAuthorizationException('Unowned provider collection.');
        }
        $guard = app(BoundedSandboxGuard::class);
        $guard->assertDisposableCollectionOwnershipBeforeCleanup($collection);
        if ($photoId !== null) {
            $state = FaceAssetIndexState::query()->where('agency_id', $ref->agencyId)->where('gallery_id', $ref->galleryId)
                ->where('collection_id', $collection->id)->where('index_generation', $ref->indexGeneration)
                ->where('provider', $this->providerName())->where('provider_account_namespace', $this->accountNamespace)
                ->where('provider_photo_id', $photoId)->first();
            if ($state === null || $mode !== DeletionMode::Compliance || $collection->status !== 'active'
                || ! $guard->permitsPhotoRemoval($ref->agencyId, $ref->galleryId, $state->gallery_asset_id, $state->asset_version)) {
                throw new BiometricAuthorizationException('Photo removal requires an obsolete, excluded or unavailable asset.');
            }

            return;
        }

        if ($mode !== null && ($mode !== DeletionMode::Compliance || $collection->status !== 'deleting'
            || ! BiometricDeletionRecord::query()->where('agency_id', $ref->agencyId)->where('gallery_id', $ref->galleryId)
                ->where('collection_id', $collection->id)->where('fenced_index_generation', $ref->indexGeneration)
                ->where('scope', 'collection_erasure')->where('deletion_mode', $mode->value)
                ->where('phase', DeletionPhase::Deleting->value)->where('verified_zero', false)
                ->whereNull('external_workflow_id')->exists())) {
            throw new BiometricAuthorizationException('No pending compliance deletion for this collection.');
        }
    }

    private function validateBaseUrl(string $baseUrl): string
    {
        $trimmed = rtrim(trim($baseUrl), '/');
        $parts = parse_url($trimmed);

        if (! is_array($parts)
            || ($parts['scheme'] ?? '') !== 'https'
            || empty($parts['host'])
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            throw new InvalidArgumentException('SightRadar base URL must be a valid HTTPS origin without credentials.');
        }

        return $trimmed;
    }

    private function deletionQuery(DeletionMode $mode): string
    {
        return match ($mode) {
            DeletionMode::Soft => '',
            DeletionMode::Immediate => '?immediate=true',
            DeletionMode::Compliance => '?compliance=true',
        };
    }

    private function client(): PendingRequest
    {
        $credential = (string) $this->protectedCredential->getValue();
        if (trim($credential) === '') {
            throw FaceProviderException::unauthorized();
        }

        $this->lastHttpTelemetry = [];
        $curlOptions = [
            CURLOPT_FORBID_REUSE => false,
            CURLOPT_FRESH_CONNECT => false,
        ];

        $options = [
            'allow_redirects' => false,
            'verify' => true,
            'curl' => $curlOptions,
            'on_stats' => function (TransferStats $stats): void {
                $this->recordTransferStats($stats);
            },
        ];
        if (defined('CURL_HTTP_VERSION_2TLS')) {
            $options['version'] = '2.0';
        }

        $pending = $this->http
            ->baseUrl($this->validatedBaseUrl)
            ->withToken($credential)
            ->withHeaders(['Connection' => 'keep-alive'])
            ->connectTimeout($this->connectTimeout)
            ->timeout($this->timeout)
            ->acceptJson();

        if (! $this->hasFakeStubs()) {
            $pending->setHandler($this->persistentCurlHandler());
        }

        return $pending->withOptions($options);
    }

    private function hasFakeStubs(): bool
    {
        try {
            $prop = new ReflectionProperty(HttpFactory::class, 'stubCallbacks');
            $stubs = $prop->getValue($this->http);

            return $stubs instanceof Collection && $stubs->isNotEmpty();
        } catch (\Throwable) {
            return false;
        }
    }

    private function persistentCurlHandler(): CurlHandler
    {
        if ($this->persistentHandler === null) {
            $this->persistentHandler = new CurlHandler([
                'max_idle_handles' => 5,
                'transport_sharing' => TransportSharing::HANDLER_PREFER,
            ]);
        }

        return $this->persistentHandler;
    }

    private function recordTransferStats(TransferStats $stats): void
    {
        $handler = $stats->getHandlerStats();
        if ($handler === []) {
            $this->lastHttpTelemetry = [
                'transfer_total_ms' => round($stats->getTransferTime() * 1000, 2),
                'connection_reused' => null,
            ];

            return;
        }

        $dnsS = $this->resolveHandlerSeconds($handler, 'namelookup_time_us', 'namelookup_time', 0.0);
        $connectS = max($dnsS, $this->resolveHandlerSeconds($handler, 'connect_time_us', 'connect_time', $dnsS));
        $appConnectS = max($connectS, $this->resolveHandlerSeconds($handler, 'appconnect_time_us', 'appconnect_time', $connectS));
        $preTransferS = max($appConnectS, $this->resolveHandlerSeconds($handler, 'pretransfer_time_us', 'pretransfer_time', $appConnectS));
        $startTransferS = max($preTransferS, $this->resolveHandlerSeconds($handler, 'starttransfer_time_us', 'starttransfer_time', $preTransferS));
        $totalS = max($startTransferS, $this->resolveHandlerSeconds($handler, 'total_time_us', 'total_time', $stats->getTransferTime()));
        $numConnects = isset($handler['num_connects']) ? (int) $handler['num_connects'] : null;

        $postTransferS = null;
        if (isset($handler['posttransfer_time_us']) && is_numeric($handler['posttransfer_time_us']) && (float) $handler['posttransfer_time_us'] > 0) {
            $postTransferS = max($preTransferS, min($startTransferS, ((float) $handler['posttransfer_time_us']) / 1_000_000));
        } elseif (isset($handler['posttransfer_time']) && is_numeric($handler['posttransfer_time']) && (float) $handler['posttransfer_time'] > 0) {
            $postTransferS = max($preTransferS, min($startTransferS, (float) $handler['posttransfer_time']));
        }

        $connectUs = isset($handler['connect_time_us']) ? (int) $handler['connect_time_us'] : (int) round($connectS * 1_000_000);
        $appConnectUs = isset($handler['appconnect_time_us']) ? (int) $handler['appconnect_time_us'] : (int) round($appConnectS * 1_000_000);
        $totalUs = isset($handler['total_time_us']) ? (int) $handler['total_time_us'] : (int) round($totalS * 1_000_000);
        $connectionReused = $numConnects !== null
            ? ($numConnects === 0)
            : ($totalUs > 0 ? ($connectUs === 0 && $appConnectUs === 0) : null);

        $dnsMs = round($dnsS * 1000, 2);
        $tcpMs = round(max(0.0, $connectS - $dnsS) * 1000, 2);
        $tlsMs = round(max(0.0, $appConnectS - $connectS) * 1000, 2);
        $requestPrepMs = round(max(0.0, $preTransferS - $appConnectS) * 1000, 2);
        $uploadMs = $postTransferS !== null ? round(max(0.0, $postTransferS - $preTransferS) * 1000, 2) : null;
        $postUploadWaitMs = $postTransferS !== null ? round(max(0.0, $startTransferS - $postTransferS) * 1000, 2) : null;
        // Note: ttfb_ms spans pretransfer -> first response byte (includes upload when upload_ms is unseparated, network RTT, server queue & inference).
        $ttfbMs = round(max(0.0, $startTransferS - $preTransferS) * 1000, 2);
        $responseTransferMs = round(max(0.0, $totalS - $startTransferS) * 1000, 2);
        $totalMs = round($totalS * 1000, 2);

        $cumulative = array_filter([
            'namelookup_ms' => $dnsMs,
            'connect_ms' => round($connectS * 1000, 2),
            'appconnect_ms' => round($appConnectS * 1000, 2),
            'pretransfer_ms' => round($preTransferS * 1000, 2),
            'posttransfer_ms' => $postTransferS !== null ? round($postTransferS * 1000, 2) : null,
            'starttransfer_ms' => round($startTransferS * 1000, 2),
            'total_ms' => $totalMs,
        ], static fn (?float $v): bool => $v !== null);

        $phases = array_filter([
            'dns_ms' => $dnsMs,
            'tcp_ms' => $tcpMs,
            'tls_ms' => $tlsMs,
            'request_prep_ms' => $requestPrepMs,
            'upload_ms' => $uploadMs,
            'post_upload_wait_ms' => $postUploadWaitMs,
            'ttfb_after_pretransfer_ms' => $ttfbMs,
            'response_transfer_ms' => $responseTransferMs,
            'transfer_total_ms' => $totalMs,
        ], static fn (?float $v): bool => $v !== null);

        $this->lastHttpTelemetry = array_filter([
            'dns_ms' => $dnsMs,
            'tcp_ms' => $tcpMs,
            'tls_ms' => $tlsMs,
            'request_prep_ms' => $requestPrepMs,
            'upload_ms' => $uploadMs,
            'post_upload_wait_ms' => $postUploadWaitMs,
            'ttfb_ms' => $ttfbMs,
            'response_transfer_ms' => $responseTransferMs,
            'transfer_total_ms' => $totalMs,
            'upload_completion_supported' => $postTransferS !== null,
            'cumulative_ms' => $cumulative,
            'phases_ms' => $phases,
            'request_bytes' => (int) ($handler['size_upload'] ?? 0) + (int) ($handler['request_size'] ?? 0),
            'response_bytes' => (int) ($handler['size_download'] ?? 0) + (int) ($handler['header_size'] ?? 0),
            'http_status' => isset($handler['http_code']) ? (int) $handler['http_code'] : null,
            'connection_reused' => $connectionReused,
            'http_version' => isset($handler['http_version']) ? (string) $handler['http_version'] : null,
        ], static fn (mixed $v): bool => $v !== null);
    }

    /** @param  array<string, mixed>  $handler */
    private function resolveHandlerSeconds(array $handler, string $usKey, string $secKey, float $fallback): float
    {
        if (isset($handler[$usKey]) && is_numeric($handler[$usKey])) {
            return max(0.0, ((float) $handler[$usKey]) / 1_000_000);
        }

        if (isset($handler[$secKey]) && is_numeric($handler[$secKey])) {
            return max(0.0, (float) $handler[$secKey]);
        }

        return max(0.0, $fallback);
    }

    /** @return array<string, mixed> */
    private function finalizeTelemetry(Response $response, float $jsonParseMs): array
    {
        $requestId = trim((string) ($response->header('X-Request-Id')
            ?: $response->header('X-Correlation-Id')
            ?: $response->header('CF-Ray')
            ?: ''));

        $sanitizedRequestId = $requestId !== '' ? substr(preg_replace('/[^A-Za-z0-9._:-]/', '', $requestId) ?? '', 0, 128) : null;

        return array_filter([
            ...$this->lastHttpTelemetry,
            'http_status' => $this->lastHttpTelemetry['http_status'] ?? $response->status(),
            'provider_request_id' => $sanitizedRequestId !== '' ? $sanitizedRequestId : null,
            'json_parse_ms' => $jsonParseMs,
        ], static fn (mixed $v): bool => $v !== null);
    }

    /** @param  array<string, string>  $fields */
    private function sendMultipartWithFile(
        string $path,
        string $filePath,
        string $filename,
        array $fields,
        string $idempotencyKey,
        int $expectedByteSize,
    ): Response {
        if ($filePath === ''
            || str_contains($filePath, "\0")
            || preg_match('/\A[a-zA-Z][a-zA-Z0-9+.-]*:\/\//', $filePath) === 1
            || is_link($filePath)
            || ! is_file($filePath)
            || ! is_readable($filePath)) {
            throw FaceProviderException::invalidInput('Local private image file reference is invalid or unreadable.');
        }

        $actualSize = filesize($filePath);
        if (! is_int($actualSize) || $actualSize <= 0 || $actualSize !== $expectedByteSize) {
            throw FaceProviderException::invalidInput('Local private image size does not match declared input.');
        }
        if ($actualSize > $this->maxImageBytes) {
            throw FaceProviderException::payloadTooLarge();
        }

        $stream = fopen($filePath, 'rb');
        if ($stream === false) {
            throw FaceProviderException::invalidInput('Failed opening local image stream.');
        }

        try {
            return $this->execute(function () use ($path, $stream, $filename, $fields, $idempotencyKey): Response {
                $request = $this->client()
                    ->withHeaders(['Idempotency-Key' => $idempotencyKey])
                    ->attach('file', $stream, $filename);

                return $fields === [] ? $request->post($path) : $request->post($path, $fields);
            });
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    /** @param  callable(): Response  $callback */
    private function execute(callable $callback): Response
    {
        $this->governor?->consumeRequestRateSlot($this->providerName(), $this->accountNamespace);

        try {
            return $callback();
        } catch (ConnectionException) {
            throw FaceProviderException::ambiguousTimeout('SightRadar request timed out or connection dropped; outcome may be ambiguous.');
        }
    }

    /** @return array<string, mixed> */
    private function requireJsonArray(Response $response, string $operation): array
    {
        $data = $response->json();
        if (! is_array($data)) {
            throw FaceProviderException::malformedResponse(sprintf('SightRadar %s returned a malformed response body.', $operation));
        }

        return $data;
    }

    /** @param  array<string, mixed>  $data */
    private function requireString(array $data, string $key, string $operation): string
    {
        if (! isset($data[$key]) || ! is_string($data[$key]) || $data[$key] === '') {
            throw FaceProviderException::malformedResponse(sprintf('SightRadar %s response is missing [%s].', $operation, $key));
        }

        return $data[$key];
    }

    private function requireFiniteUnitScore(mixed $rawScore, string $field): float
    {
        if (! is_numeric($rawScore)) {
            throw FaceProviderException::malformedResponse(sprintf('SightRadar %s must be numeric.', $field));
        }
        $score = (float) $rawScore;
        if (! is_finite($score) || $score < 0.0 || $score > 1.0) {
            throw FaceProviderException::malformedResponse(sprintf('SightRadar %s must be finite and within [0, 1].', $field));
        }

        return $score;
    }

    private function assertCollectionMatches(string $expectedCollectionId, string $returnedCollectionId): void
    {
        if ($expectedCollectionId !== $returnedCollectionId) {
            throw FaceProviderException::contextMismatch('Provider returned a collection identifier outside the expected scope.');
        }
    }

    private function throwIfUnsuccessful(Response $response): void
    {
        if ($response->successful()) {
            return;
        }

        if ($response->status() >= 300 && $response->status() < 400) {
            throw FaceProviderException::upstream('SightRadar returned an unexpected redirect.', $response->status());
        }

        $data = $response->json();
        $errorCode = is_array($data) ? ($data['error_code'] ?? ($data['error_detail']['code'] ?? null)) : null;
        $providerCode = is_string($errorCode) ? $errorCode : null;

        throw match ($response->status()) {
            400 => FaceProviderException::invalidInput('SightRadar rejected the request payload.', $providerCode),
            401 => FaceProviderException::unauthorized($providerCode),
            402 => FaceProviderException::insufficientCredits($providerCode),
            404 => FaceProviderException::notFound('SightRadar resource was not found.'),
            408, 504 => FaceProviderException::ambiguousTimeout('SightRadar gateway timed out; outcome may be ambiguous.'),
            409 => FaceProviderException::conflict('SightRadar reported a conflict.', $providerCode),
            413 => FaceProviderException::payloadTooLarge($providerCode),
            429 => FaceProviderException::rateLimited($providerCode),
            default => FaceProviderException::upstream('SightRadar returned an upstream error.', $response->status()),
        };
    }

    private function extractCreditsRemaining(Response $response): ?int
    {
        $header = $response->header('X-Credits-Remaining');

        return is_numeric($header) ? (int) $header : null;
    }
}
