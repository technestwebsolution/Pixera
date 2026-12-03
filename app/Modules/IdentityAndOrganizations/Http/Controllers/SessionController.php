<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Controllers;

use App\Modules\IdentityAndOrganizations\DTOs\SignInInput;
use App\Modules\IdentityAndOrganizations\Http\Requests\SignInRequest;
use App\Modules\IdentityAndOrganizations\Http\Resources\IdentityResource;
use App\Modules\IdentityAndOrganizations\Services\MemberSessions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class SessionController
{
    public function store(SignInRequest $request, MemberSessions $sessions): JsonResponse
    {
        $user = $sessions->login(new SignInInput($request->validated('email'), $request->validated('password')), $request->session());

        return response()->json(['data' => ['user' => (new IdentityResource($user))->resolve($request), 'context' => null]]);
    }

    public function destroy(Request $request, MemberSessions $sessions): JsonResponse
    {
        $sessions->logout($request->session());

        return response()->json(['message' => 'Signed out.']);
    }
}
