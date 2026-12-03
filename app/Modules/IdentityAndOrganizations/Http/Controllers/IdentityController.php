<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Controllers;

use App\Modules\IdentityAndOrganizations\Contracts\AgencyWorkspace;
use App\Modules\IdentityAndOrganizations\Http\Resources\IdentityResource;
use App\Modules\IdentityAndOrganizations\Services\AgencyAdministration;
use App\Modules\IdentityAndOrganizations\Services\PlatformSessions;
use App\Modules\IdentityAndOrganizations\Services\RequestMemberContext;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class IdentityController
{
    public function show(Request $request, RequestMemberContext $contexts, AgencyWorkspace $workspace, AgencyAdministration $administration): JsonResponse
    {
        if ($request->session()->has(PlatformSessions::KEY)) {
            throw new AuthenticationException;
        }
        $context = $contexts->current($request);

        return response()->json(['data' => ['user' => (new IdentityResource($request->user()))->resolve($request),
            'workspace' => $context === null ? null : [...$workspace->dashboard($context), 'capabilities' => config('identity.administration_enabled') === true ? $administration->capabilities($context) : ['dashboard.view']],
            'context' => $context === null ? null : ['agency_id' => $context->agencyReference]]]);
    }

    public function agencies(Request $request, AgencyWorkspace $workspace): JsonResponse
    {
        if ($request->session()->has(PlatformSessions::KEY)) {
            throw new AuthenticationException;
        }

        return response()->json(['data' => $workspace->eligibleAgencies($request->user()->getAuthIdentifier())]);
    }
}
