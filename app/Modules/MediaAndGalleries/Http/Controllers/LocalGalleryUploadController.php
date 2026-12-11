<?php

namespace App\Modules\MediaAndGalleries\Http\Controllers;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\MediaAndGalleries\Exceptions\MediaAccessException;
use App\Modules\MediaAndGalleries\Http\Requests\LocalGalleryUploadRequest;
use App\Modules\MediaAndGalleries\Services\LocalGalleryUploads;
use Illuminate\Http\JsonResponse;

final class LocalGalleryUploadController
{
    public function store(LocalGalleryUploadRequest $request, string $gallery, LocalGalleryUploads $uploads): JsonResponse
    {
        try {
            $asset = $uploads->upload($request->attributes->get(MemberContext::class), $gallery, $request->file('file'), $request->validated('request_key'));
        } catch (MediaAccessException $error) {
            return response()->json(['message' => $error->getMessage()], 422);
        }

        return response()->json(['data' => ['id' => $asset->id, 'gallery_id' => $asset->gallery_id, 'version' => $asset->current_version]], 201);
    }
}
