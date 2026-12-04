<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Controllers;

use App\Modules\IdentityAndOrganizations\Actions\UpdateAgencySettings;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Http\Requests\AgencyLogoRequest;
use App\Modules\IdentityAndOrganizations\Http\Requests\AgencySettingsRequest;
use App\Modules\IdentityAndOrganizations\Http\Resources\AgencySettingsResource;
use App\Modules\IdentityAndOrganizations\Models\Agency;
use App\Modules\IdentityAndOrganizations\Services\AgencyLogos;
use App\Modules\IdentityAndOrganizations\Services\AgencyPreferences;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class AgencySettingsController
{
    public function show(Request $request): array
    {
        return ['data' => (new AgencySettingsResource(Agency::findOrFail($request->attributes->get(MemberContext::class)->agencyReference)))->resolve($request), 'options' => ['timezones' => \DateTimeZone::listIdentifiers(\DateTimeZone::ALL), 'currencies' => AgencyPreferences::CURRENCIES]];
    }

    public function update(AgencySettingsRequest $request, UpdateAgencySettings $action): AgencySettingsResource
    {
        return new AgencySettingsResource($action->execute($request->attributes->get(MemberContext::class), $request->validated()));
    }

    public function upload(AgencyLogoRequest $request, AgencyLogos $logos): Response
    {
        $logos->change($request->attributes->get(MemberContext::class), $request->file('logo'));

        return response()->noContent();
    }

    public function remove(Request $request, AgencyLogos $logos): Response
    {
        $logos->change($request->attributes->get(MemberContext::class), null);

        return response()->noContent();
    }

    public function logo(Request $request, AgencyLogos $logos): StreamedResponse
    {
        $agency = Agency::findOrFail($request->attributes->get(MemberContext::class)->agencyReference);
        abort_if($request->query->has('agency') && $request->query('agency') !== $agency->id, 404);
        abort_unless($logos->safePath($agency->id, $agency->logo_path), 404);
        $disk = Storage::disk(config('identity.logo_disk', 'local'));
        abort_unless($disk->exists($agency->logo_path), 404);

        return $disk->response($agency->logo_path, null, ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }
}
