<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Controllers;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Actions\SaveBrandPreferences;
use App\Modules\IdentityAndOrganizations\Contracts\SettingsDirectory;
use App\Modules\IdentityAndOrganizations\Models\AgencySettings;
use App\Modules\IdentityAndOrganizations\Http\Requests\BrandPreferencesRequest;
use App\Modules\IdentityAndOrganizations\Http\Resources\BrandPreferencesResource;
use Illuminate\Http\Request;

final class BrandPreferencesController
{
    public function show(Request $request, SettingsDirectory $directory): BrandPreferencesResource
    {
        $context = $request->attributes->get(MemberContext::class);

        return new BrandPreferencesResource($directory->brand($context) ?? (new AgencySettings)->forceFill(['agency_id' => $context->agencyReference]));
    }

    public function update(BrandPreferencesRequest $request, SaveBrandPreferences $action): BrandPreferencesResource
    {
        return new BrandPreferencesResource($action->execute($request->attributes->get(MemberContext::class), $request->validated()));
    }
}
