<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Http\Controllers;

use App\Modules\Bookings\Contracts\EventLinks;
use App\Modules\FaceRecognition\Contracts\FaceCollectionRepository;
use App\Modules\FaceRecognition\Contracts\FaceIndexingRepository;
use App\Modules\FaceRecognition\Models\FaceAssetIndexState;
use App\Modules\IdentityAndOrganizations\Contracts\AgencyWorkspace;
use App\Modules\IdentityAndOrganizations\Services\AgencyAudit;
use App\Modules\IdentityAndOrganizations\Services\RequestMemberContext;
use App\Modules\MediaAndGalleries\Exceptions\MediaAccessException;
use App\Modules\MediaAndGalleries\Exceptions\MediaStorageAuthorizationException;
use App\Modules\MediaAndGalleries\Models\AgencyStorageConnection;
use App\Modules\MediaAndGalleries\Models\Gallery;
use App\Modules\MediaAndGalleries\Models\GalleryAsset;
use App\Modules\MediaAndGalleries\Models\GalleryGrant;
use App\Modules\MediaAndGalleries\Models\GallerySubject;
use App\Modules\MediaAndGalleries\Models\StorageObject;
use App\Modules\MediaAndGalleries\Repositories\EloquentGalleryAccess;
use App\Modules\MediaAndGalleries\Services\GalleryTheme;
use App\Modules\MediaAndGalleries\Services\PrivateMediaDeliveryService;
use App\Modules\MediaAndGalleries\Support\MediaDatabase;
use App\Modules\MediaAndGalleries\Support\MediaDatabase as DB;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Provides tenant-scoped photographer gallery management APIs backed directly by M06 and M07 models,
 * contracts, and private thumbnail delivery without trusting client-supplied agency identifiers.
 */
final class GalleryManagementController
{
    public function index(
        Request $request,
        RequestMemberContext $contexts,
        FaceIndexingRepository $indexing,
        FaceCollectionRepository $collections,
    ): JsonResponse {
        $actor = $contexts->current($request);
        if ($actor === null) {
            return response()->json(['message' => 'Agency context is required.'], 409);
        }

        $validated = $request->validate([
            'status' => ['nullable', 'string', 'in:draft,published,archived'],
            'search' => ['nullable', 'string', 'max:120'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $agencyId = $actor->agencyReference;
        $isAdmin = app(AgencyWorkspace::class)->isAdministrator($actor);
        $perPage = (int) ($validated['per_page'] ?? 20);
        $query = Gallery::query()
            ->where('agency_id', $agencyId)
            ->when(Gallery::supportsLockAndTheme() && ! $isAdmin, static fn ($q) => $q->where('is_locked', false))
            ->withCount(['assets as photo_count' => static fn ($q) => $q->where('publication_status', '!=', 'deleted')])
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if (isset($validated['status'])) {
            $query->where('status', (string) $validated['status']);
        }
        $searchTerm = trim((string) ($validated['search'] ?? ''));
        if ($searchTerm !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $searchTerm);
            $operator = DB::connection()->getDriverName() === 'pgsql' ? 'ILIKE' : 'LIKE';
            $query->where('title', $operator, '%'.$escaped.'%');
        }

        $paginator = $query->paginate($perPage, ['*'], 'page', (int) ($validated['page'] ?? 1));
        $galleryModels = $paginator->getCollection();
        $galleryIds = $galleryModels->pluck('id')->map(static fn ($id): string => (string) $id)->all();

        $coversByGallery = [];
        $activeGrantsByGallery = [];
        if ($galleryIds !== []) {
            $coverRows = GalleryAsset::query()
                ->where('agency_id', $agencyId)
                ->whereIn('gallery_id', $galleryIds)
                ->where('publication_status', '!=', 'deleted')
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get(['id', 'gallery_id', 'current_version']);

            foreach ($coverRows as $assetRow) {
                $gId = (string) $assetRow->gallery_id;
                if (! isset($coversByGallery[$gId])) {
                    $coversByGallery[$gId] = $assetRow;
                }
            }

            $grantRows = GalleryGrant::query()
                ->where('agency_id', $agencyId)
                ->whereIn('gallery_id', $galleryIds)
                ->where('authorization_kind', 'guest')
                ->whereNull('revoked_at')
                ->where(static function ($q): void {
                    $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
                })
                ->orderByDesc('created_at')
                ->get(['id', 'gallery_id', 'allowed_mode', 'download_allowed', 'share_reference', 'expires_at']);

            foreach ($grantRows as $grantRow) {
                $gId = (string) $grantRow->gallery_id;
                $activeGrantsByGallery[$gId][] = $grantRow;
            }
        }

        $providerName = (string) config('face_recognition.provider', 'sightradar');
        $namespace = $this->defaultCollectionNamespace($providerName);
        $recognitionEnabled = config('face_recognition.enabled') === true;

        $items = [];
        foreach ($galleryModels as $gallery) {
            /** @var Gallery $gallery */
            $galleryId = (string) $gallery->id;
            $activeCollection = $recognitionEnabled ? $collections->findActiveCollection($agencyId, $galleryId, $providerName, $namespace) : null;
            $generation = $activeCollection !== null ? (int) $activeCollection->index_generation : 1;
            $counts = $recognitionEnabled ? $indexing->galleryStateCounts($agencyId, $galleryId, $generation) : $this->emptyIndexingCounts();
            $cover = $coversByGallery[$galleryId] ?? null;

            $items[] = $this->formatGallerySummary(
                gallery: $gallery,
                photoCount: (int) ($gallery->getAttribute('photo_count') ?? 0),
                coverAsset: $cover,
                counts: $counts,
                indexingStatus: $this->deriveIndexingStatus($recognitionEnabled, $gallery, $counts),
                activeGrants: $activeGrantsByGallery[$galleryId] ?? [],
                canLock: $isAdmin,
            );
        }

        return response()->json([
            'data' => $items,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function store(Request $request, RequestMemberContext $contexts): JsonResponse
    {
        $actor = $contexts->current($request);
        if ($actor === null) {
            return response()->json(['message' => 'Agency context is required.'], 409);
        }

        $validated = $request->validate([
            'title' => ['required', 'string', 'min:2', 'max:200'],
            'event_date' => ['nullable', 'date'],
            'event_id' => ['nullable', 'uuid'],
            'full_gallery_enabled' => ['nullable', 'boolean'],
            'face_recognition_enabled' => ['nullable', 'boolean'],
            'biometric_indexing_authorized' => ['nullable', 'boolean'],
            'download_allowed_default' => ['nullable', 'boolean'],
            ...GalleryTheme::rules('theme'),
        ]);

        if (! empty($validated['event_id'])) {
            app(EventLinks::class)->assertAccessible($actor, $validated['event_id']);
        }
        $agencyId = $actor->agencyReference;
        $isAdmin = app(AgencyWorkspace::class)->isAdministrator($actor);
        $title = trim((string) $validated['title']);
        $slug = $this->uniqueSlugForAgency($agencyId, $title);

        $attributes = [
            'agency_id' => $agencyId,
            'event_id' => $validated['event_id'] ?? null,
            'title' => $title,
            'event_date' => isset($validated['event_date']) ? CarbonImmutable::parse((string) $validated['event_date'])->startOfDay() : null,
            'slug' => $slug,
            'status' => 'draft',
            'access_policy' => 'link_only',
            'full_gallery_enabled' => (bool) ($validated['full_gallery_enabled'] ?? true),
            'face_recognition_enabled' => (bool) ($validated['face_recognition_enabled'] ?? false),
            'biometric_indexing_authorized' => (bool) ($validated['biometric_indexing_authorized'] ?? ($validated['face_recognition_enabled'] ?? false)),
            'download_allowed_default' => (bool) ($validated['download_allowed_default'] ?? true),
            'watermark_required_default' => false,
            'lifecycle_generation' => 1,
        ];
        if (Gallery::supportsLockAndTheme()) {
            $attributes['is_locked'] = false;
            if (isset($validated['theme'])) {
                $attributes['theme'] = GalleryTheme::normalize($validated['theme']);
            }
        }

        $gallery = Gallery::query()->create($attributes);

        $emptyCounts = ['pending' => 0, 'processing' => 0, 'indexed' => 0, 'no_faces' => 0, 'rejected_quality' => 0, 'failed' => 0, 'reconciliation_required' => 0];

        return response()->json([
            'data' => $this->formatGallerySummary(
                gallery: $gallery,
                photoCount: 0,
                coverAsset: null,
                counts: $emptyCounts,
                indexingStatus: $this->deriveIndexingStatus(config('face_recognition.enabled') === true, $gallery, $emptyCounts),
                activeGrants: [],
                canLock: $isAdmin,
            ),
        ], 201);
    }

    public function show(
        Request $request,
        string $gallery,
        RequestMemberContext $contexts,
        FaceIndexingRepository $indexing,
        FaceCollectionRepository $collections,
    ): JsonResponse {
        $actor = $contexts->current($request);
        if ($actor === null) {
            return response()->json(['message' => 'Agency context is required.'], 409);
        }

        $agencyId = $actor->agencyReference;
        $galleryModel = $this->findAgencyGallery($agencyId, $gallery);
        if ($galleryModel === null) {
            return response()->json(['message' => 'Gallery was not found.'], 404);
        }
        $isAdmin = app(AgencyWorkspace::class)->isAdministrator($actor);
        if ($this->isLockedForActor($galleryModel, $isAdmin)) {
            return $this->lockedResponse();
        }

        $photoCount = GalleryAsset::query()
            ->where('agency_id', $agencyId)
            ->where('gallery_id', $galleryModel->id)
            ->where('publication_status', '!=', 'deleted')
            ->count();

        $coverAsset = GalleryAsset::query()
            ->where('agency_id', $agencyId)
            ->where('gallery_id', $galleryModel->id)
            ->whereIn('publication_status', ['draft', 'published', 'hidden'])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->first(['id', 'gallery_id', 'current_version']);

        $providerName = (string) config('face_recognition.provider', 'sightradar');
        $namespace = $this->defaultCollectionNamespace($providerName);
        $recognitionEnabled = config('face_recognition.enabled') === true;
        $activeCollection = $recognitionEnabled ? $collections->findActiveCollection($agencyId, (string) $galleryModel->id, $providerName, $namespace) : null;
        $generation = $activeCollection !== null ? (int) $activeCollection->index_generation : 1;
        $counts = $recognitionEnabled ? $indexing->galleryStateCounts($agencyId, (string) $galleryModel->id, $generation) : $this->emptyIndexingCounts();

        $grantModels = GalleryGrant::query()
            ->where('agency_id', $agencyId)
            ->where('gallery_id', $galleryModel->id)
            ->with('subject')
            ->orderByDesc('created_at')
            ->limit(25)
            ->get();

        $activeGrants = $grantModels
            ->filter(static fn (GalleryGrant $g): bool => $g->revoked_at === null && ($g->expires_at === null || $g->expires_at->isFuture()))
            ->values()
            ->all();

        $grants = $grantModels
            ->map(fn (GalleryGrant $grant): array => $this->formatGrantSummary($grant))
            ->all();

        $driveConnected = config('media.google_drive.enabled') === true
            && AgencyStorageConnection::query()
                ->where('agency_id', $agencyId)
                ->where('provider', 'google_drive')
                ->where('status', 'active')
                ->exists();

        return response()->json([
            'data' => [
                ...$this->formatGallerySummary(
                    gallery: $galleryModel,
                    photoCount: $photoCount,
                    coverAsset: $coverAsset,
                    counts: $counts,
                    indexingStatus: $this->deriveIndexingStatus($recognitionEnabled, $galleryModel, $counts),
                    activeGrants: $activeGrants,
                    canLock: $isAdmin,
                ),
                'local_uploads_enabled' => config('media.local_uploads.enabled') === true && (! config('tenancy.enabled') || MediaDatabase::tenantEnabled()),
                'google_drive_enabled' => config('media.google_drive.enabled') === true,
                'google_drive_connected' => $driveConnected,
                'drive_originals_required' => config('media.provider') === 'google_drive',
                'face_recognition_module_enabled' => $recognitionEnabled,
                'active_collection' => $activeCollection !== null ? [
                    'id' => (string) $activeCollection->id,
                    'provider' => (string) $activeCollection->provider,
                    'index_generation' => (int) $activeCollection->index_generation,
                    'status' => (string) $activeCollection->status,
                    'indexed_photo_count' => (int) $activeCollection->indexed_photo_count,
                ] : null,
                'grants' => $grants,
            ],
        ]);
    }

    public function update(Request $request, string $gallery, RequestMemberContext $contexts): JsonResponse
    {
        $actor = $contexts->current($request);
        if ($actor === null) {
            return response()->json(['message' => 'Agency context is required.'], 409);
        }

        $galleryModel = $this->findAgencyGallery($actor->agencyReference, $gallery);
        if ($galleryModel === null) {
            return response()->json(['message' => 'Gallery was not found.'], 404);
        }
        $isAdmin = app(AgencyWorkspace::class)->isAdministrator($actor);
        if ($this->isLockedForActor($galleryModel, $isAdmin)) {
            return $this->lockedResponse();
        }
        if ($request->has('is_locked') && ! $isAdmin) {
            return response()->json(['message' => 'Only an agency administrator can lock or unlock a gallery.'], 403);
        }

        $validated = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'min:2', 'max:200'],
            'event_date' => ['sometimes', 'nullable', 'date'],
            'event_id' => ['sometimes', 'nullable', 'uuid'],
            'full_gallery_enabled' => ['sometimes', 'boolean'],
            'face_recognition_enabled' => ['sometimes', 'boolean'],
            'biometric_indexing_authorized' => ['sometimes', 'boolean'],
            'download_allowed_default' => ['sometimes', 'boolean'],
            'is_locked' => ['sometimes', 'boolean'],
            ...GalleryTheme::rules('theme'),
        ]);

        abort_if(in_array($galleryModel->status, ['archived', 'deleted'], true), 409, 'Restore this gallery before changing its settings.');
        if (array_key_exists('event_id', $validated) && $validated['event_id'] !== $galleryModel->event_id) {
            if ($validated['event_id'] !== null) {
                app(EventLinks::class)->assertAccessible($actor, $validated['event_id']);
            }
            $galleryModel->event_id = $validated['event_id'];
        }
        if (isset($validated['title'])) {
            $galleryModel->title = trim((string) $validated['title']);
        }
        if (array_key_exists('event_date', $validated)) {
            $galleryModel->event_date = $validated['event_date'] !== null
                ? CarbonImmutable::parse((string) $validated['event_date'])->startOfDay()
                : null;
        }
        foreach (['full_gallery_enabled', 'face_recognition_enabled', 'biometric_indexing_authorized', 'download_allowed_default'] as $boolField) {
            if (array_key_exists($boolField, $validated)) {
                $galleryModel->{$boolField} = (bool) $validated[$boolField];
            }
        }
        $lockChanged = false;
        if (Gallery::supportsLockAndTheme()) {
            if (array_key_exists('is_locked', $validated)) {
                $nextLocked = (bool) $validated['is_locked'];
                $lockChanged = (bool) $galleryModel->is_locked !== $nextLocked;
                $galleryModel->is_locked = $nextLocked;
            }
            if (array_key_exists('theme', $validated)) {
                $currentTheme = is_array($galleryModel->theme) ? $galleryModel->theme : [];
                $galleryModel->theme = GalleryTheme::normalize([...$currentTheme, ...$validated['theme']]);
            }
        }
        $galleryModel->save();

        if ($lockChanged) {
            app(AgencyAudit::class)->record(
                $actor,
                $galleryModel->is_locked ? 'gallery.locked' : 'gallery.unlocked',
                'gallery',
                (string) $galleryModel->id,
            );
        }

        return response()->json([
            'data' => [
                'id' => (string) $galleryModel->id,
                'title' => (string) $galleryModel->title,
                'event_date' => $galleryModel->event_date?->toDateString(),
                'status' => (string) $galleryModel->status,
                'is_locked' => (bool) ($galleryModel->is_locked ?? false),
                'can_lock' => $isAdmin,
                'theme' => GalleryTheme::normalize($galleryModel->theme ?? null),
                'full_gallery_enabled' => (bool) $galleryModel->full_gallery_enabled,
                'face_recognition_enabled' => (bool) $galleryModel->face_recognition_enabled,
                'biometric_indexing_authorized' => (bool) $galleryModel->biometric_indexing_authorized,
                'download_allowed_default' => (bool) $galleryModel->download_allowed_default,
                'watermark_required_default' => (bool) $galleryModel->watermark_required_default,
            ],
        ]);
    }

    public function lock(Request $request, string $gallery, RequestMemberContext $contexts): JsonResponse
    {
        return $this->transitionLock($request, $gallery, $contexts, true);
    }

    public function unlock(Request $request, string $gallery, RequestMemberContext $contexts): JsonResponse
    {
        return $this->transitionLock($request, $gallery, $contexts, false);
    }

    private function transitionLock(
        Request $request,
        string $gallery,
        RequestMemberContext $contexts,
        bool $locked,
    ): JsonResponse {
        $actor = $contexts->current($request);
        if ($actor === null) {
            return response()->json(['message' => 'Agency context is required.'], 409);
        }

        if (! app(AgencyWorkspace::class)->isAdministrator($actor)) {
            return response()->json(['message' => 'Only an agency administrator can lock or unlock a gallery.'], 403);
        }

        $galleryModel = $this->findAgencyGallery($actor->agencyReference, $gallery);
        if ($galleryModel === null) {
            return response()->json(['message' => 'Gallery was not found.'], 404);
        }

        abort_if(in_array($galleryModel->status, ['archived', 'deleted'], true), 409, 'Restore this gallery before changing its lock state.');

        if (Gallery::supportsLockAndTheme() && (bool) $galleryModel->is_locked !== $locked) {
            $galleryModel->is_locked = $locked;
            $galleryModel->save();

            app(AgencyAudit::class)->record(
                $actor,
                $locked ? 'gallery.locked' : 'gallery.unlocked',
                'gallery',
                (string) $galleryModel->id,
            );
        }

        return response()->json([
            'data' => [
                'id' => (string) $galleryModel->id,
                'is_locked' => (bool) ($galleryModel->is_locked ?? false),
                'can_lock' => true,
            ],
        ]);
    }

    public function publish(Request $request, string $gallery, RequestMemberContext $contexts): JsonResponse
    {
        return $this->transitionPublication($request, $gallery, $contexts, 'published');
    }

    public function unpublish(Request $request, string $gallery, RequestMemberContext $contexts): JsonResponse
    {
        return $this->transitionPublication($request, $gallery, $contexts, 'draft');
    }

    public function assets(
        Request $request,
        string $gallery,
        RequestMemberContext $contexts,
        FaceCollectionRepository $collections,
    ): JsonResponse {
        $actor = $contexts->current($request);
        if ($actor === null) {
            return response()->json(['message' => 'Agency context is required.'], 409);
        }

        $agencyId = $actor->agencyReference;
        $galleryModel = $this->findAgencyGallery($agencyId, $gallery);
        if ($galleryModel === null) {
            return response()->json(['message' => 'Gallery was not found.'], 404);
        }
        if ($this->isLockedForActor($galleryModel, app(AgencyWorkspace::class)->isAdministrator($actor))) {
            return $this->lockedResponse();
        }

        $validated = $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $paginator = GalleryAsset::query()
            ->where('agency_id', $agencyId)
            ->where('gallery_id', $galleryModel->id)
            ->where('publication_status', '!=', 'deleted')
            ->with('storageObject')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->paginate((int) ($validated['per_page'] ?? 24), ['*'], 'page', (int) ($validated['page'] ?? 1));

        $assets = $paginator->getCollection();
        $assetIds = $assets->pluck('id')->map(static fn ($id): string => (string) $id)->all();

        $providerName = (string) config('face_recognition.provider', 'sightradar');
        $namespace = $this->defaultCollectionNamespace($providerName);
        $activeCollection = config('face_recognition.enabled') === true ? $collections->findActiveCollection($agencyId, (string) $galleryModel->id, $providerName, $namespace) : null;

        $statesByAssetVersion = [];
        if ($activeCollection !== null && $assetIds !== []) {
            $states = FaceAssetIndexState::query()
                ->where('agency_id', $agencyId)
                ->where('gallery_id', $galleryModel->id)
                ->where('collection_id', $activeCollection->id)
                ->where('index_generation', $activeCollection->index_generation)
                ->whereIn('gallery_asset_id', $assetIds)
                ->get();

            foreach ($states as $state) {
                $statesByAssetVersion["{$state->gallery_asset_id}:{$state->asset_version}"] = $state;
            }
        }

        $items = [];
        foreach ($assets as $asset) {
            $object = $asset->storageObject;
            $version = (int) $asset->current_version;
            $indexState = $statesByAssetVersion["{$asset->id}:{$version}"] ?? null;

            $items[] = [
                'asset_id' => (string) $asset->id,
                'asset_version' => $version,
                'original_filename' => $object instanceof StorageObject ? (string) $object->original_filename : 'photo.jpg',
                'mime_type' => $object instanceof StorageObject ? (string) $object->mime_type : 'image/jpeg',
                'width' => $object instanceof StorageObject ? $object->width : null,
                'height' => $object instanceof StorageObject ? $object->height : null,
                'publication_status' => (string) $asset->publication_status,
                'biometric_excluded' => (bool) $asset->biometric_excluded,
                'index_status' => $asset->biometric_excluded ? 'excluded' : ($indexState !== null ? (string) $indexState->status : 'not_queued'),
                'faces_detected_count' => $indexState !== null ? (int) $indexState->faces_detected_count : 0,
                'indexed_face_count' => $indexState !== null ? (int) $indexState->indexed_face_count : 0,
                'thumbnail_url' => sprintf('/api/v1/galleries/%s/assets/%s/thumbnail?version=%d&variant=thumb_md', $galleryModel->id, $asset->id, $version),
            ];
        }

        return response()->json([
            'data' => $items,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function assetThumbnail(
        Request $request,
        string $gallery,
        string $asset,
        RequestMemberContext $contexts,
        PrivateMediaDeliveryService $delivery,
    ): JsonResponse|BinaryFileResponse {
        $actor = $contexts->current($request);
        if ($actor === null) {
            return response()->json(['message' => 'Agency context is required.'], 409);
        }

        $validated = $request->validate([
            'version' => ['required', 'integer', 'min:1'],
            'variant' => ['nullable', 'string', 'in:thumb_sm,thumb_md,preview'],
        ]);

        $galleryModel = $this->findAgencyGallery($actor->agencyReference, $gallery);
        if ($galleryModel !== null && $this->isLockedForActor($galleryModel, app(AgencyWorkspace::class)->isAdministrator($actor))) {
            return $this->lockedResponse();
        }

        try {
            $handle = $delivery->openStudioAuthorizedThumbnail(
                agencyId: $actor->agencyReference,
                galleryId: $gallery,
                assetId: $asset,
                expectedVersion: (int) $validated['version'],
                variantName: (string) ($validated['variant'] ?? 'thumb_sm'),
            );

            $response = response()->file($handle->localPath, [
                'Content-Type' => $handle->mimeType,
                'X-Content-Type-Options' => 'nosniff',
            ]);
            $response->setPrivate();
            $response->headers->set('Cache-Control', 'private, no-store, max-age=0');

            return $response;
        } catch (MediaAccessException|MediaStorageAuthorizationException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        }
    }

    public function issueGrant(
        Request $request,
        string $gallery,
        RequestMemberContext $contexts,
        EloquentGalleryAccess $galleryAccess,
    ): JsonResponse {
        $actor = $contexts->current($request);
        if ($actor === null) {
            return response()->json(['message' => 'Agency context is required.'], 409);
        }

        $agencyId = $actor->agencyReference;
        $galleryModel = $this->findAgencyGallery($agencyId, $gallery);
        if ($galleryModel === null) {
            return response()->json(['message' => 'Gallery was not found.'], 404);
        }
        if ($this->isLockedForActor($galleryModel, app(AgencyWorkspace::class)->isAdministrator($actor))) {
            return $this->lockedResponse();
        }

        $validated = $request->validate([
            'subject_label' => ['nullable', 'string', 'max:120'],
            'allowed_mode' => ['nullable', 'string', 'in:full,personalized,personalized_only,both'],
            'download_allowed' => ['nullable', 'boolean'],
            'watermark_required' => ['nullable', 'boolean'],
            'expires_in_hours' => ['nullable', 'integer', 'min:1', 'max:720'],
            'share_link_only' => ['sometimes', 'boolean'],
        ]);

        if ((bool) ($validated['watermark_required'] ?? false)) {
            return response()->json([
                'message' => 'Watermarked media rendering is not yet enabled; issue grants with watermark_required disabled.',
            ], 422);
        }

        $requestedMode = (string) ($validated['allowed_mode'] ?? 'both');
        $normalizedMode = $requestedMode === 'personalized_only' ? 'personalized' : $requestedMode;

        $expiresAt = $this->resolveGrantExpiresAt(
            isset($validated['expires_in_hours']) ? (int) $validated['expires_in_hours'] : null,
        );

        $subject = GallerySubject::query()->create([
            'agency_id' => $agencyId,
            'gallery_id' => $galleryModel->id,
            'subject_type' => 'guest',
            'display_label' => isset($validated['subject_label']) && trim((string) $validated['subject_label']) !== ''
                ? trim((string) $validated['subject_label'])
                : 'Gallery link',
            'lifecycle_generation' => (int) $galleryModel->lifecycle_generation,
            'status' => 'active',
        ]);

        $rawCapability = 'px_g_'.bin2hex(random_bytes(20));

        $grant = $galleryAccess->issueGuestGrant(
            agencyId: $agencyId,
            galleryId: (string) $galleryModel->id,
            subjectId: (string) $subject->id,
            rawCapability: $rawCapability,
            allowedMode: $normalizedMode,
            downloadAllowed: (bool) ($validated['download_allowed'] ?? $galleryModel->download_allowed_default),
            watermarkRequired: false,
            expiresAt: $expiresAt,
        );
        $grant->setRelation('subject', $subject);

        return response()->json([
            'data' => $this->formatIssuedShareResponse($galleryModel, $grant, $agencyId, $rawCapability, $request->boolean('share_link_only')),
        ], 201)->header('Cache-Control', 'private, no-store');
    }

    public function rotateShareLink(
        Request $request,
        string $gallery,
        RequestMemberContext $contexts,
        EloquentGalleryAccess $galleryAccess,
    ): JsonResponse {
        $actor = $contexts->current($request);
        if ($actor === null) {
            return response()->json(['message' => 'Agency context is required.'], 409);
        }

        $agencyId = $actor->agencyReference;
        $galleryModel = $this->findAgencyGallery($agencyId, $gallery);
        if ($galleryModel === null) {
            return response()->json(['message' => 'Gallery was not found.'], 404);
        }
        if ($this->isLockedForActor($galleryModel, app(AgencyWorkspace::class)->isAdministrator($actor))) {
            return $this->lockedResponse();
        }

        $validated = $request->validate([
            'subject_label' => ['nullable', 'string', 'max:120'],
            'allowed_mode' => ['nullable', 'string', 'in:full,personalized,personalized_only,both'],
            'download_allowed' => ['nullable', 'boolean'],
            'expires_in_hours' => ['nullable', 'integer', 'min:1', 'max:720'],
            'share_link_only' => ['sometimes', 'boolean'],
        ]);

        $requestedMode = (string) ($validated['allowed_mode'] ?? 'both');
        $normalizedMode = $requestedMode === 'personalized_only' ? 'personalized' : $requestedMode;
        $expiresAt = $this->resolveGrantExpiresAt(
            isset($validated['expires_in_hours']) ? (int) $validated['expires_in_hours'] : null,
        );

        $rawCapability = 'px_g_'.bin2hex(random_bytes(20));

        /** @var GalleryGrant $grant */
        $grant = DB::transaction(function () use (
            $agencyId,
            $galleryModel,
            $validated,
            $normalizedMode,
            $expiresAt,
            $rawCapability,
            $galleryAccess,
        ): GalleryGrant {
            GalleryGrant::query()
                ->where('agency_id', $agencyId)
                ->where('gallery_id', $galleryModel->id)
                ->where('authorization_kind', 'guest')
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);

            $subject = GallerySubject::query()->create([
                'agency_id' => $agencyId,
                'gallery_id' => $galleryModel->id,
                'subject_type' => 'guest',
                'display_label' => isset($validated['subject_label']) && trim((string) $validated['subject_label']) !== ''
                    ? trim((string) $validated['subject_label'])
                    : 'Gallery share link',
                'lifecycle_generation' => (int) $galleryModel->lifecycle_generation,
                'status' => 'active',
            ]);

            $issued = $galleryAccess->issueGuestGrant(
                agencyId: $agencyId,
                galleryId: (string) $galleryModel->id,
                subjectId: (string) $subject->id,
                rawCapability: $rawCapability,
                allowedMode: $normalizedMode,
                downloadAllowed: (bool) ($validated['download_allowed'] ?? $galleryModel->download_allowed_default),
                watermarkRequired: false,
                expiresAt: $expiresAt,
            );
            $issued->setRelation('subject', $subject);

            return $issued;
        });

        return response()->json([
            'data' => $this->formatIssuedShareResponse($galleryModel, $grant, $agencyId, $rawCapability, $request->boolean('share_link_only')),
        ], 201)->header('Cache-Control', 'private, no-store');
    }

    public function revokeGrant(Request $request, string $gallery, string $grant, RequestMemberContext $contexts): JsonResponse
    {
        $actor = $contexts->current($request);
        if ($actor === null) {
            return response()->json(['message' => 'Agency context is required.'], 409);
        }

        $grantModel = GalleryGrant::query()
            ->where('agency_id', $actor->agencyReference)
            ->where('gallery_id', $gallery)
            ->where('id', $grant)
            ->first();

        if ($grantModel === null) {
            return response()->json(['message' => 'Gallery grant was not found.'], 404);
        }

        $galleryModel = $this->findAgencyGallery($actor->agencyReference, $gallery);
        if ($galleryModel !== null && $this->isLockedForActor($galleryModel, app(AgencyWorkspace::class)->isAdministrator($actor))) {
            return $this->lockedResponse();
        }

        if ($grantModel->revoked_at === null) {
            $grantModel->forceFill(['revoked_at' => now()])->save();
        }

        return response()->json([
            'data' => $this->formatGrantSummary($grantModel->fresh(['subject']) ?? $grantModel),
        ]);
    }

    private function transitionPublication(
        Request $request,
        string $gallery,
        RequestMemberContext $contexts,
        string $targetStatus,
    ): JsonResponse {
        $actor = $contexts->current($request);
        if ($actor === null) {
            return response()->json(['message' => 'Agency context is required.'], 409);
        }

        $galleryModel = $this->findAgencyGallery($actor->agencyReference, $gallery);
        if ($galleryModel === null) {
            return response()->json(['message' => 'Gallery was not found.'], 404);
        }
        if ($this->isLockedForActor($galleryModel, app(AgencyWorkspace::class)->isAdministrator($actor))) {
            return $this->lockedResponse();
        }

        abort_if(in_array($galleryModel->status, ['archived', 'deleted'], true), 409, 'Restore this gallery before publishing.');

        $galleryModel->status = $targetStatus;
        if ($targetStatus === 'published' && $galleryModel->published_at === null) {
            $galleryModel->published_at = CarbonImmutable::now();
        }
        $galleryModel->save();

        return response()->json([
            'data' => [
                'id' => (string) $galleryModel->id,
                'status' => (string) $galleryModel->status,
                'published_at' => $galleryModel->published_at?->toIso8601String(),
            ],
        ]);
    }

    private function findAgencyGallery(string $agencyId, string $galleryId): ?Gallery
    {
        return Gallery::query()
            ->where('agency_id', $agencyId)
            ->where('id', $galleryId)
            ->first();
    }

    private function defaultCollectionNamespace(string $providerName): string
    {
        if ($providerName === 'fake') {
            return 'fake-default';
        }

        return trim((string) config('face_recognition.indexing.account_namespace', 'sightradar-default')) ?: 'sightradar-default';
    }

    private function uniqueSlugForAgency(string $agencyId, string $title): string
    {
        $base = Str::slug($title);
        if ($base === '') {
            $base = 'gallery';
        }
        $base = substr($base, 0, 140);

        $candidate = $base;
        $counter = 1;
        while (Gallery::query()->where('agency_id', $agencyId)->where('slug', $candidate)->exists()) {
            $counter++;
            $candidate = substr($base, 0, 140 - strlen((string) $counter) - 1).'-'.$counter;
        }

        return $candidate;
    }

    /**
     * @param  array{pending: int, processing: int, indexed: int, no_faces: int, rejected_quality: int, failed: int, reconciliation_required: int}  $counts
     */
    private function deriveIndexingStatus(bool $moduleEnabled, Gallery $gallery, array $counts): string
    {
        if (! $moduleEnabled || ! $gallery->face_recognition_enabled) {
            return 'disabled';
        }
        if (! $gallery->biometric_indexing_authorized) {
            return 'authorization_required';
        }
        if ($gallery->face_indexing_paused) {
            return 'paused';
        }
        if ($counts['pending'] > 0 || $counts['processing'] > 0) {
            return 'indexing';
        }
        if ($counts['reconciliation_required'] > 0 || $counts['failed'] > 0) {
            return 'attention_required';
        }
        if ($counts['indexed'] > 0) {
            return 'ready';
        }

        return 'idle';
    }

    /**
     * @param  array{pending: int, processing: int, indexed: int, no_faces: int, rejected_quality: int, failed: int, reconciliation_required: int}  $counts
     * @param  list<GalleryGrant>  $activeGrants
     * @return array<string, mixed>
     */
    private function formatGallerySummary(
        Gallery $gallery,
        int $photoCount,
        ?GalleryAsset $coverAsset,
        array $counts,
        string $indexingStatus,
        array $activeGrants = [],
        bool $canLock = false,
    ): array {
        $cover = null;
        if ($coverAsset !== null) {
            $ver = (int) $coverAsset->current_version;
            $cover = [
                'asset_id' => (string) $coverAsset->id,
                'asset_version' => $ver,
                'thumbnail_url' => sprintf('/api/v1/galleries/%s/assets/%s/thumbnail?version=%d&variant=thumb_sm', $gallery->id, $coverAsset->id, $ver),
            ];
        }

        $eligiblePhotos = $counts['indexed'] + $counts['no_faces'] + $counts['pending'] + $counts['processing'] + $counts['rejected_quality'] + $counts['failed'] + $counts['reconciliation_required'];
        $processedPhotos = $counts['indexed'] + $counts['no_faces'] + $counts['rejected_quality'];
        $remainingPhotos = $counts['pending'] + $counts['processing'];
        $primaryGrant = $activeGrants[0] ?? null;

        return [
            'id' => (string) $gallery->id,
            'title' => (string) $gallery->title,
            'event_date' => $gallery->event_date?->toDateString(),
            'event_id' => $gallery->event_id,
            'lifecycle_generation' => (int) $gallery->lifecycle_generation,
            'slug' => (string) $gallery->slug,
            'status' => (string) $gallery->status,
            'is_locked' => (bool) ($gallery->is_locked ?? false),
            'can_lock' => $canLock,
            'theme' => GalleryTheme::normalize($gallery->theme ?? null),
            'access_policy' => (string) $gallery->access_policy,
            'full_gallery_enabled' => (bool) $gallery->full_gallery_enabled,
            'face_recognition_enabled' => (bool) $gallery->face_recognition_enabled,
            'biometric_indexing_authorized' => (bool) $gallery->biometric_indexing_authorized,
            'face_indexing_paused' => (bool) $gallery->face_indexing_paused,
            'download_allowed_default' => (bool) $gallery->download_allowed_default,
            'watermark_required_default' => (bool) $gallery->watermark_required_default,
            'photo_count' => $photoCount,
            'cover' => $cover,
            'share_summary' => [
                'has_active_link' => $primaryGrant instanceof GalleryGrant,
                'active_links_count' => count($activeGrants),
                'allowed_mode' => $primaryGrant instanceof GalleryGrant ? (string) $primaryGrant->allowed_mode : null,
                'download_allowed' => $primaryGrant instanceof GalleryGrant ? (bool) $primaryGrant->download_allowed : (bool) $gallery->download_allowed_default,
                'expires_at' => $primaryGrant instanceof GalleryGrant ? $primaryGrant->expires_at?->toIso8601String() : null,
            ],
            'face_indexing' => [
                'status' => $indexingStatus,
                'human_status' => $this->humanIndexingStatus($indexingStatus),
                'eligible_photos' => $eligiblePhotos,
                'processed_photos' => $processedPhotos,
                'indexed_photos' => $counts['indexed'],
                'remaining_photos' => $remainingPhotos,
                'counts' => $counts,
            ],
            'published_at' => $gallery->published_at?->toIso8601String(),
            'created_at' => $gallery->created_at?->toIso8601String(),
        ];
    }

    private function isLockedForActor(Gallery $gallery, bool $isAdmin): bool
    {
        return (bool) ($gallery->is_locked ?? false) && ! $isAdmin;
    }

    private function lockedResponse(): JsonResponse
    {
        return response()->json(['message' => 'This gallery is locked. Only an agency administrator can access it.'], 403);
    }

    /** @return array<string,int> */
    private function emptyIndexingCounts(): array
    {
        return ['pending' => 0, 'processing' => 0, 'indexed' => 0, 'no_faces' => 0, 'rejected_quality' => 0, 'failed' => 0, 'reconciliation_required' => 0];
    }

    private function humanIndexingStatus(string $indexingStatus): string
    {
        return match ($indexingStatus) {
            'ready' => 'Ready for Search',
            'indexing' => 'Processing Photos',
            'paused' => 'Paused',
            'attention_required' => 'Needs Attention',
            'disabled' => 'Face Search Off',
            'authorization_required' => 'Authorization Required',
            default => 'Waiting for Indexing',
        };
    }

    private function resolveGrantExpiresAt(?int $expiresInHours): ?\DateTimeImmutable
    {
        if ($expiresInHours === null) {
            return null;
        }

        return CarbonImmutable::now()->addHours($expiresInHours)->toDateTimeImmutable();
    }

    /** @return array<string, mixed> */
    private function formatIssuedShareResponse(
        Gallery $gallery,
        GalleryGrant $grant,
        string $agencyId,
        string $rawCapability,
        bool $shareLinkOnly,
    ): array {
        $shareReference = (string) ($grant->share_reference ?? '');
        $sharePath = '/g/'.$shareReference;

        return [
            'grant' => $this->formatGrantSummary($grant),
            'share_reference' => $shareReference,
            'share_path' => $sharePath,
            'share_url' => url($sharePath).'#c='.$rawCapability,
            ...($shareLinkOnly ? [] : [
                'guest_url' => url('/gallery/'.$gallery->id),
                'agency_reference' => $agencyId,
                'access_credential' => $rawCapability,
            ]),
        ];
    }

    /** @return array<string, mixed> */
    private function formatGrantSummary(GalleryGrant $grant): array
    {
        $isExpired = $grant->expires_at !== null && $grant->expires_at->isPast();
        $isRevoked = $grant->revoked_at !== null;
        $status = $isRevoked ? 'revoked' : ($isExpired ? 'expired' : 'active');

        $subject = $grant->subject;

        return [
            'id' => (string) $grant->id,
            'share_reference' => $grant->share_reference,
            'subject_label' => $subject instanceof GallerySubject ? (string) $subject->display_label : 'Gallery share link',
            'allowed_mode' => (string) $grant->allowed_mode,
            'download_allowed' => (bool) $grant->download_allowed,
            'watermark_required' => (bool) $grant->watermark_required,
            'status' => $status,
            'expires_at' => $grant->expires_at?->toIso8601String(),
            'revoked_at' => $grant->revoked_at?->toIso8601String(),
            'last_used_at' => $grant->last_used_at?->toIso8601String(),
            'created_at' => $grant->created_at?->toIso8601String(),
        ];
    }
}
