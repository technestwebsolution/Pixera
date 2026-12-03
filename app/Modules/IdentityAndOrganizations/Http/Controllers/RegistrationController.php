<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Controllers;

use App\Modules\IdentityAndOrganizations\Actions\RegisterAgency;
use App\Modules\IdentityAndOrganizations\Http\Requests\RegisterAgencyRequest;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;

final class RegistrationController
{
    public function __invoke(RegisterAgencyRequest $request, RegisterAgency $register): JsonResponse
    {
        try {
            $register->execute($request->safe()->only(['full_name', 'agency_name', 'email', 'phone', 'password']));
        } catch (UniqueConstraintViolationException) {
            return response()->json(['message' => 'Registration could not be completed with these details.'], 422);
        }

        return response()->json(['message' => 'Your studio account was created. Sign in to continue.'], 201);
    }
}
