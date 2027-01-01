<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Http\Controllers;

use App\Modules\IdentityAndOrganizations\Contracts\AgencyWorkspace;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\RequestMemberContext;
use App\Modules\MediaAndGalleries\DTOs\StorageItemDescriptor;
use App\Modules\MediaAndGalleries\Exceptions\MediaAccessException;
use App\Modules\MediaAndGalleries\Exceptions\MediaStorageAuthorizationException;
use App\Modules\MediaAndGalleries\Exceptions\MediaStorageProviderException;
use App\Modules\MediaAndGalleries\Models\Gallery;
use App\Modules\MediaAndGalleries\Services\DirectUploadService;
use App\Modules\MediaAndGalleries\Services\GoogleDriveGalleryImportService;
use App\Modules\MediaAndGalleries\Support\MediaDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class GoogleDriveGalleryController
{
    public function folders(
        Request $request,
        RequestMemberContext $contexts,
        GoogleDriveGalleryImportService $importer,
    ): JsonResponse {
        if (config('media.google_drive.enabled') !== true) {
            return response()->json(['message' => 'Google Drive integration is currently disabled.'], 503);
        }

        $actor = $contexts->current($request);
        if ($actor === null) {
            return response()->json(['message' => 'Agency context is required.'], 409);
        }

        $validated = $request->validate([
            'parent_id' => ['nullable', 'string', 'max:191'],
            'cursor' => ['nullable', 'string', 'max:512'],
            'page_size' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        try {
            $listing = $importer->browseAuthorizedFolders(
                agencyId: $actor->agencyReference,
                parentFolderId: (string) ($validated['parent_id'] ?? 'root'),
                cursor: isset($validated['cursor']) ? (string) $validated['cursor'] : null,
                pageSize: (int) ($validated['page_size'] ?? 50),
            );

            return response()->json([
                'data' => array_map(static fn (StorageItemDescriptor $folder): array => [
                    'external_folder_id' => $folder->externalFileId,
                    'name' => $folder->name,
                    'parent_folder_id' => $folder->parentFolderId,
                    'modified_at' => $folder->modifiedAt?->format(DATE_ATOM),
                    'writable' => $folder->canAddChildren,
                ], $listing['items']),
                'meta' => [
                    'next_cursor' => $listing['nextCursor'],
                ],
            ]);
        } catch (MediaStorageAuthorizationException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->errorCode], 403);
        } catch (MediaStorageProviderException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->errorCode], $e->httpStatus === 429 ? 429 : 502);
        }
    }

    public function linkFolder(
        Request $request,
        string $gallery,
        RequestMemberContext $contexts,
        GoogleDriveGalleryImportService $importer,
    ): JsonResponse {
        if (config('media.google_drive.enabled') !== true) {
            return response()->json(['message' => 'Google Drive integration is currently disabled.'], 503);
        }

        $actor = $contexts->current($request);
        if ($actor === null) {
            return response()->json(['message' => 'Agency context is required.'], 409);
        }
        if ($denied = $this->denyIfGalleryLocked($actor, $gallery)) {
            return $denied;
        }

        $validated = $request->validate([
            'external_folder_id' => ['required', 'string', 'max:191'],
            'folder_name' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $linked = $importer->linkFolderToGallery(
                agencyId: $actor->agencyReference,
                galleryId: $gallery,
                externalFolderId: (string) $validated['external_folder_id'],
                expectedFolderName: isset($validated['folder_name']) ? (string) $validated['folder_name'] : null,
            );

            return response()->json([
                'data' => [
                    'linked_folder_id' => $linked->id,
                    'external_folder_id' => $linked->external_folder_id,
                    'folder_name' => $linked->folder_name,
                    'sync_status' => $linked->sync_status,
                ],
            ]);
        } catch (MediaStorageAuthorizationException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->errorCode], 403);
        } catch (MediaAccessException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (MediaStorageProviderException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->errorCode], $e->httpStatus === 429 ? 429 : 502);
        }
    }

    public function importFolder(
        Request $request,
        string $gallery,
        RequestMemberContext $contexts,
        GoogleDriveGalleryImportService $importer,
    ): JsonResponse {
        if (config('media.google_drive.enabled') !== true) {
            return response()->json(['message' => 'Google Drive integration is currently disabled.'], 503);
        }

        $actor = $contexts->current($request);
        if ($actor === null) {
            return response()->json(['message' => 'Agency context is required.'], 409);
        }
        if ($denied = $this->denyIfGalleryLocked($actor, $gallery)) {
            return $denied;
        }

        $validated = $request->validate([
            'linked_folder_id' => ['required', 'uuid'],
            'cursor' => ['nullable', 'string', 'max:512'],
            'page_size' => ['nullable', 'integer', 'min:1', 'max:100'],
            'connection_generation' => ['nullable', 'integer', 'min:1'],
            'gallery_generation' => ['nullable', 'integer', 'min:1'],
            'resume' => ['sometimes', 'boolean'],
        ]);

        try {
            $summary = $importer->importFolderPage(
                agencyId: $actor->agencyReference,
                galleryId: $gallery,
                linkedFolderId: (string) $validated['linked_folder_id'],
                cursor: isset($validated['cursor']) ? (string) $validated['cursor'] : null,
                pageSize: (int) ($validated['page_size'] ?? 100),
                connectionGeneration: isset($validated['connection_generation']) ? (int) $validated['connection_generation'] : null,
                galleryGeneration: isset($validated['gallery_generation']) ? (int) $validated['gallery_generation'] : null,
                resume: $request->boolean('resume'),
            );

            return response()->json(['data' => $summary]);
        } catch (MediaStorageAuthorizationException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->errorCode], 403);
        } catch (MediaAccessException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (MediaStorageProviderException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->errorCode], $e->httpStatus === 429 ? 429 : 502);
        }
    }

    public function createFolder(
        Request $request,
        string $gallery,
        RequestMemberContext $contexts,
        GoogleDriveGalleryImportService $importer,
    ): JsonResponse {
        if (config('media.google_drive.enabled') !== true) {
            return response()->json(['message' => 'Google Drive integration is currently disabled.'], 503);
        }

        $actor = $contexts->current($request);
        if ($actor === null) {
            return response()->json(['message' => 'Agency context is required.'], 409);
        }
        if ($denied = $this->denyIfGalleryLocked($actor, $gallery)) {
            return $denied;
        }

        $validated = $request->validate(['folder_name' => ['required', 'string', 'max:255']]);

        try {
            $linked = $importer->createAndLinkFolder(
                agencyId: $actor->agencyReference,
                galleryId: $gallery,
                folderName: trim((string) $validated['folder_name']),
            );

            return response()->json(['data' => [
                'linked_folder_id' => $linked->id,
                'external_folder_id' => $linked->external_folder_id,
                'folder_name' => $linked->folder_name,
                'sync_status' => $linked->sync_status,
            ]], 201);
        } catch (MediaStorageAuthorizationException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->errorCode], 403);
        } catch (MediaAccessException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (MediaStorageProviderException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->errorCode], $e->httpStatus === 429 ? 429 : 502);
        }
    }

    public function createUploadIntent(
        Request $request,
        string $gallery,
        RequestMemberContext $contexts,
        DirectUploadService $uploads,
    ): JsonResponse {
        if (config('media.google_drive.enabled') !== true) {
            return response()->json(['message' => 'Google Drive integration is currently disabled.'], 503);
        }

        $actor = $contexts->current($request);
        if ($actor === null) {
            return response()->json(['message' => 'Agency context is required.'], 409);
        }
        if ($denied = $this->denyIfGalleryLocked($actor, $gallery)) {
            return $denied;
        }

        $validated = $request->validate([
            'idempotency_key' => ['required', 'string', 'max:128'],
            'original_filename' => ['required', 'string', 'max:255'],
            'mime_type' => ['required', 'string', 'max:127'],
            'expected_byte_size' => ['required', 'integer', 'min:1'],
            'expected_checksum' => ['required', 'string', 'max:128'],
            'linked_folder_id' => ['nullable', 'uuid'],
            'connection_generation' => ['nullable', 'integer', 'min:1'],
            'gallery_generation' => ['nullable', 'integer', 'min:1'],
        ]);

        try {
            $intent = $uploads->createDriveUploadIntent(
                agencyId: $actor->agencyReference,
                galleryId: $gallery,
                idempotencyKey: (string) $validated['idempotency_key'],
                originalFilename: (string) $validated['original_filename'],
                mimeType: (string) $validated['mime_type'],
                expectedByteSize: (int) $validated['expected_byte_size'],
                expectedChecksum: (string) $validated['expected_checksum'],
                initiatedByUserId: $actor->principalReference,
                expectedFolderId: $validated['linked_folder_id'] ?? null,
                expectedConnectionGeneration: isset($validated['connection_generation']) ? (int) $validated['connection_generation'] : null,
                expectedGalleryGeneration: isset($validated['gallery_generation']) ? (int) $validated['gallery_generation'] : null,
            );

            return response()->json([
                'data' => [
                    'upload_intent_id' => $intent->id,
                    'status' => $intent->status,
                    'uploaded_bytes' => $intent->uploaded_bytes,
                    'expected_byte_size' => $intent->expected_byte_size,
                    'asset_id' => $intent->gallery_asset_id,
                ],
            ], 201);
        } catch (MediaStorageAuthorizationException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->errorCode], 403);
        } catch (MediaAccessException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (MediaStorageProviderException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->errorCode], $e->httpStatus === 429 ? 429 : 502);
        }
    }

    public function uploadFile(
        Request $request,
        string $gallery,
        string $intent,
        RequestMemberContext $contexts,
        DirectUploadService $uploads,
    ): JsonResponse {
        if (config('media.google_drive.enabled') !== true) {
            return response()->json(['message' => 'Google Drive integration is currently disabled.'], 503);
        }

        $actor = $contexts->current($request);
        if ($actor === null) {
            return response()->json(['message' => 'Agency context is required.'], 409);
        }
        if ($denied = $this->denyIfGalleryLocked($actor, $gallery)) {
            return $denied;
        }

        $maxKb = (int) ceil(((int) config('media.storage.max_upload_bytes', 26214400)) / 1024);
        $validated = $request->validate([
            'file' => ['required', 'file', 'max:'.$maxKb],
            'gallery_generation' => ['nullable', 'integer', 'min:1'],
        ]);

        $uploadedFile = $request->file('file');
        if (! $uploadedFile instanceof UploadedFile) {
            return response()->json(['message' => 'Uploaded media file is missing.'], 422);
        }

        $disk = (string) config('media.storage.private_disk', 'local');
        $tempDir = MediaDatabase::tempDirectory();
        $relPath = $tempDir.'/upload-'.Str::uuid().'.bin';
        Storage::disk($disk)->putFileAs($tempDir, $uploadedFile, basename($relPath));

        try {
            $asset = $uploads->uploadStagedFileToDrive(
                agencyId: $actor->agencyReference,
                galleryId: $gallery,
                uploadIntentId: $intent,
                disk: $disk,
                relativePath: $relPath,
                expectedGalleryGeneration: isset($validated['gallery_generation']) ? (int) $validated['gallery_generation'] : null,
            );

            return response()->json([
                'data' => [
                    'asset_id' => $asset->id,
                    'current_version' => $asset->current_version,
                    'publication_status' => $asset->publication_status,
                ],
            ]);
        } catch (MediaStorageAuthorizationException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->errorCode], 403);
        } catch (MediaAccessException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (MediaStorageProviderException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->errorCode], $e->httpStatus === 429 ? 429 : 502);
        } finally {
            if (Storage::disk($disk)->exists($relPath)) {
                Storage::disk($disk)->delete($relPath);
            }
        }
    }

    private function denyIfGalleryLocked(MemberContext $actor, string $galleryId): ?JsonResponse
    {
        $gallery = Gallery::query()->where('agency_id', $actor->agencyReference)->where('id', $galleryId)->first();
        if ($gallery !== null && (bool) ($gallery->is_locked ?? false) && ! app(AgencyWorkspace::class)->isAdministrator($actor)) {
            return response()->json(['message' => 'This gallery is locked. Only an agency administrator can access it.'], 403);
        }

        return null;
    }
}
