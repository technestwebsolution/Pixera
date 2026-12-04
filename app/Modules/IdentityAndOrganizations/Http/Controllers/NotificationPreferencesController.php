<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Controllers;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Actions\SaveNotificationPreferences;
use App\Modules\IdentityAndOrganizations\Contracts\SettingsDirectory;
use App\Modules\IdentityAndOrganizations\Models\PersonalNotificationPreference;
use App\Modules\IdentityAndOrganizations\Http\Requests\NotificationPreferencesRequest;
use App\Modules\IdentityAndOrganizations\Http\Resources\NotificationPreferencesResource;
use Illuminate\Http\Request;

final class NotificationPreferencesController
{
    public function show(Request $request, SettingsDirectory $directory): NotificationPreferencesResource
    {
        $context = $request->attributes->get(MemberContext::class);

        return new NotificationPreferencesResource($directory->notifications($context) ?? new PersonalNotificationPreference());
    }

    public function update(NotificationPreferencesRequest $request, SaveNotificationPreferences $action): NotificationPreferencesResource
    {
        return new NotificationPreferencesResource($action->execute($request->attributes->get(MemberContext::class), $request->validated()));
    }
}
