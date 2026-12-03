<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Controllers;

use App\Modules\IdentityAndOrganizations\Contracts\AgencyWorkspace;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Http\Resources\IdentityResource;
use App\Modules\IdentityAndOrganizations\Services\AgencyAdministration;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class DashboardController
{
    public function __invoke(Request $request, AgencyWorkspace $workspace, AgencyAdministration $administration): JsonResponse
    {
        $context = $request->attributes->get(MemberContext::class);
        Gate::authorize('agency.dashboard', $context);

        return response()->json(['data' => ['user' => (new IdentityResource($request->user()))->resolve($request), ...$workspace->dashboard($context), 'capabilities' => config('identity.administration_enabled') === true ? $administration->capabilities($context) : ['dashboard.view']]]);
    }
}
