<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Controllers;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Actions\SaveWatermarkPreferences;
use App\Modules\IdentityAndOrganizations\Contracts\SettingsDirectory;
use App\Modules\IdentityAndOrganizations\Models\AgencyWatermarkSettings;
use App\Modules\IdentityAndOrganizations\Http\Requests\WatermarkPreferencesRequest;
use App\Modules\IdentityAndOrganizations\Http\Resources\WatermarkPreferencesResource;
use Illuminate\Http\Request;

final class WatermarkPreferencesController
{
    public function show(Request $request, SettingsDirectory $directory): WatermarkPreferencesResource
    {
        $context = $request->attributes->get(MemberContext::class);

        return new WatermarkPreferencesResource($directory->watermark($context) ?? new AgencyWatermarkSettings());
    }

    public function update(WatermarkPreferencesRequest $request, SaveWatermarkPreferences $action): WatermarkPreferencesResource
    {
        return new WatermarkPreferencesResource($action->execute($request->attributes->get(MemberContext::class), $request->validated()));
    }
}
