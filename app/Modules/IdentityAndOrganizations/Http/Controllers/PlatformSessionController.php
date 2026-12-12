<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Controllers;

use App\Modules\IdentityAndOrganizations\DTOs\PlatformContext;
use App\Modules\IdentityAndOrganizations\DTOs\SignInInput;
use App\Modules\IdentityAndOrganizations\Http\Requests\SignInRequest;
use App\Modules\IdentityAndOrganizations\Services\PlatformAccess;
use App\Modules\IdentityAndOrganizations\Services\PlatformSessions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PlatformSessionController
{
    public function store(SignInRequest $request, PlatformSessions $sessions): JsonResponse
    {
        return response()->json(['data' => $sessions->login(new SignInInput($request->validated('email'), $request->validated('password')), $request->session())]);
    }

    public function show(Request $request, PlatformAccess $access): JsonResponse
    {
        $c = $request->attributes->get(PlatformContext::class);

        return response()->json(['data' => ['user' => ['id' => $c->principal, 'name' => $request->user()->name], 'capabilities' => $access->capabilities($c)]]);
    }

    public function destroy(Request $request, PlatformSessions $sessions): JsonResponse
    {
        $sessions->logout($request);

        return response()->json(['message' => 'Signed out.']);
    }
}
