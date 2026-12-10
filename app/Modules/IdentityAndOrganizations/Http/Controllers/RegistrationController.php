<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Controllers;

use App\Modules\IdentityAndOrganizations\Actions\RegisterAgency;
use App\Modules\IdentityAndOrganizations\Actions\VerifyIdentityEmail;
use App\Modules\IdentityAndOrganizations\Http\Requests\RegisterAgencyRequest;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

final class RegistrationController
{
    public function __invoke(RegisterAgencyRequest $request, RegisterAgency $register, VerifyIdentityEmail $verification): JsonResponse
    {
        try {
            $register->execute($request->safe()->only(['full_name', 'agency_name', 'email', 'phone', 'password']));
        } catch (UniqueConstraintViolationException) {
            return response()->json(['message' => 'Registration could not be completed with these details.'], 422);
        }

        if (config('identity.lifecycle_enabled') === true) {
            try {
                $verification->request($request->validated('email'));
            } catch (\Throwable $failure) {
                Log::warning('Identity verification request processing failed after registration.', ['type' => $failure::class]);
            }
        }

        return response()->json(['message' => config('tenancy.enabled')
            ? 'Your studio account was created and its database is being prepared. Verify your email before signing in.'
            : 'Your studio account was created. Verify your email before signing in.'], 201);
    }
}
