<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Http\Controllers;

use App\Modules\MediaAndGalleries\Enums\GalleryAccessMode;
use App\Modules\MediaAndGalleries\Exceptions\MediaAccessException;
use App\Modules\MediaAndGalleries\Exceptions\MediaStorageAuthorizationException;
use App\Modules\MediaAndGalleries\Repositories\EloquentGalleryAccess;
use App\Modules\MediaAndGalleries\Services\GalleryBrowseService;
use App\Modules\MediaAndGalleries\Services\PrivateMediaDeliveryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class PrivateMediaDeliveryController
{
    public function showFullGallery(
        Request $request,
        string $gallery,
        EloquentGalleryAccess $galleryAccess,
        GalleryBrowseService $browse,
    ): JsonResponse {
        if (config('media.google_drive.enabled') !== true && config('face_recognition.enabled') !== true) {
            return response()->json(['message' => 'Media integration is currently disabled.'], 503);
        }

        $validated = $request->validate([
            'agency_id' => ['required', 'uuid'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $rawCapability = trim((string) $request->header('X-Pixera-Gallery-Token', ''));
        if ($rawCapability === '') {
            return response()->json(['message' => 'Gallery access capability credential is required.'], 401);
        }

        try {
            $context = $galleryAccess->authorizeByCapabilityToken(
                agencyId: (string) $validated['agency_id'],
                galleryId: $gallery,
                rawCapability: $rawCapability,
                requestedMode: GalleryAccessMode::Full,
            );

            $page = $browse->browseFullGallery(
                context: $context,
                page: (int) ($validated['page'] ?? 1),
                perPage: (int) ($validated['per_page'] ?? 20),
            );

            return response()->json([
                'data' => array_map(static fn ($asset): array => [
                    'asset_id' => $asset->assetId,
                    'asset_version' => $asset->assetVersion,
                    'mime_type' => $asset->mimeType,
                    'width' => $asset->width,
                    'height' => $asset->height,
                    'download_allowed' => $asset->downloadAllowed,
                    'watermark_required' => $asset->watermarkRequired,
                ], $page->items),
                'meta' => [
                    'page' => $page->page,
                    'per_page' => $page->perPage,
                    'total' => $page->total,
                    'has_more' => $page->hasMore,
                ],
            ]);
        } catch (MediaAccessException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        }
    }

    public function streamAsset(
        Request $request,
        string $gallery,
        string $asset,
        EloquentGalleryAccess $galleryAccess,
        PrivateMediaDeliveryService $delivery,
    ): JsonResponse|BinaryFileResponse {
        if (config('media.google_drive.enabled') !== true && config('face_recognition.enabled') !== true) {
            return response()->json(['message' => 'Media integration is currently disabled.'], 503);
        }

        $validated = $request->validate([
            'agency_id' => ['required', 'uuid'],
            'version' => ['required', 'integer', 'min:1'],
            'mode' => ['nullable', 'string', 'in:full,personalized_selfie'],
            'search_session_id' => ['required_if:mode,personalized_selfie', 'nullable', 'uuid'],
        ]);

        $rawCapability = trim((string) $request->header('X-Pixera-Gallery-Token', ''));
        if ($rawCapability === '') {
            return response()->json(['message' => 'Gallery access capability credential is required.'], 401);
        }

        try {
            $requestedMode = ($validated['mode'] ?? 'full') === 'personalized_selfie'
                ? GalleryAccessMode::Personalized
                : GalleryAccessMode::Full;

            $context = $galleryAccess->authorizeByCapabilityToken(
                agencyId: (string) $validated['agency_id'],
                galleryId: $gallery,
                rawCapability: $rawCapability,
                requestedMode: $requestedMode,
            );

            $handle = $delivery->openAuthorizedDelivery(
                context: $context,
                assetId: $asset,
                expectedVersion: (int) $validated['version'],
                searchSessionId: isset($validated['search_session_id']) ? (string) $validated['search_session_id'] : null,
            );

            app()->terminating(static function () use ($handle): void {
                $handle->close();
            });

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

    public function streamThumbnail(
        Request $request,
        string $gallery,
        string $asset,
        EloquentGalleryAccess $galleryAccess,
        PrivateMediaDeliveryService $delivery,
    ): JsonResponse|BinaryFileResponse {
        if (config('media.google_drive.enabled') !== true && config('face_recognition.enabled') !== true) {
            return response()->json(['message' => 'Media integration is currently disabled.'], 503);
        }

        $validated = $request->validate([
            'agency_id' => ['required', 'uuid'],
            'version' => ['required', 'integer', 'min:1'],
            'variant' => ['nullable', 'string', 'in:thumb_sm,thumb_md,preview'],
            'mode' => ['nullable', 'string', 'in:full,personalized_selfie'],
            'search_session_id' => ['required_if:mode,personalized_selfie', 'nullable', 'uuid'],
        ]);

        $rawCapability = trim((string) $request->header('X-Pixera-Gallery-Token', ''));
        if ($rawCapability === '') {
            return response()->json(['message' => 'Gallery access capability credential is required.'], 401);
        }

        try {
            $requestedMode = ($validated['mode'] ?? 'full') === 'personalized_selfie'
                ? GalleryAccessMode::Personalized
                : GalleryAccessMode::Full;

            $context = $galleryAccess->authorizeByCapabilityToken(
                agencyId: (string) $validated['agency_id'],
                galleryId: $gallery,
                rawCapability: $rawCapability,
                requestedMode: $requestedMode,
            );

            $handle = $delivery->openAuthorizedThumbnail(
                context: $context,
                assetId: $asset,
                expectedVersion: (int) $validated['version'],
                variantName: (string) ($validated['variant'] ?? 'thumb_sm'),
                searchSessionId: isset($validated['search_session_id']) ? (string) $validated['search_session_id'] : null,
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
}
