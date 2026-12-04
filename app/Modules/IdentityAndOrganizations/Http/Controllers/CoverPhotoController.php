<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Controllers;

use App\Modules\IdentityAndOrganizations\Contracts\SettingsDirectory;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Http\Requests\CoverPhotoRequest;
use App\Modules\IdentityAndOrganizations\Http\Resources\BrandPreferencesResource;
use App\Modules\IdentityAndOrganizations\Services\AgencyCovers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class CoverPhotoController
{
    public function show(Request $request, SettingsDirectory $directory): StreamedResponse
    {
        $context = $request->attributes->get(MemberContext::class);
        abort_if($request->query->has('agency') && $request->query('agency') !== $context->agencyReference, 404);
        $settings = $directory->brand($context);
        abort_unless($settings && AgencyCovers::safePath($context->agencyReference, $settings->cover_path), 404);
        $disk = Storage::disk(config('identity.logo_disk'));
        abort_unless($disk->exists($settings->cover_path), 404);

        return $disk->response($settings->cover_path, null, ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    public function store(CoverPhotoRequest $request, AgencyCovers $covers): BrandPreferencesResource
    {
        return new BrandPreferencesResource($covers->change($request->attributes->get(MemberContext::class), (int) $request->validated('expected_revision'), $request->file('cover')));
    }

    public function destroy(CoverPhotoRequest $request, AgencyCovers $covers): BrandPreferencesResource
    {
        return new BrandPreferencesResource($covers->change($request->attributes->get(MemberContext::class), (int) $request->validated('expected_revision'), null));
    }
}
