<?php

namespace App\Modules\MediaAndGalleries\Http\Controllers;

use App\Modules\IdentityAndOrganizations\Services\RequestMemberContext;
use App\Modules\MediaAndGalleries\Services\GalleryLifecycle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class GalleryLifecycleController
{
    public function change(Request $request, string $gallery, RequestMemberContext $contexts, GalleryLifecycle $lifecycle): JsonResponse
    {
        $actor = $contexts->current($request);
        abort_unless($actor !== null, 409);
        $data = $request->validate(['action' => ['required', 'in:archive,restore'], 'expected_generation' => ['required', 'integer', 'min:1']]);
        $row = $lifecycle->change($actor, $gallery, (int) $data['expected_generation'], $data['action'] === 'restore');

        return response()->json(['data' => ['id' => $row->id, 'status' => $row->status, 'lifecycle_generation' => $row->lifecycle_generation]]);
    }
}
