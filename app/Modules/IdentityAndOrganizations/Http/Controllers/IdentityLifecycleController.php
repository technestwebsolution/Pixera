<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Controllers;

use App\Modules\IdentityAndOrganizations\Actions\AcceptAgencyInvitation;
use App\Modules\IdentityAndOrganizations\Actions\RecoverIdentityPassword;
use App\Modules\IdentityAndOrganizations\Actions\VerifyIdentityEmail;
use App\Modules\IdentityAndOrganizations\Http\Requests\AcceptInvitationRequest;
use App\Modules\IdentityAndOrganizations\Http\Requests\ActivateEmployeeRequest;
use App\Modules\IdentityAndOrganizations\Http\Requests\IdentityEmailRequest;
use App\Modules\IdentityAndOrganizations\Http\Requests\ResetIdentityPasswordRequest;
use App\Modules\IdentityAndOrganizations\Http\Requests\VerifyIdentityEmailRequest;
use App\Modules\IdentityAndOrganizations\Services\MemberSessions;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

final class IdentityLifecycleController
{
    public function activate(ActivateEmployeeRequest $request, AcceptAgencyInvitation $action, MemberSessions $sessions): JsonResponse
    {
        $input = $request->validated();
        $action->execute($input['invitation_id'], 'activation', $input['token'], password: $input['password']);
        $sessions->logout($request->session());

        return response()->json(['message' => 'Your account was activated. Sign in and explicitly select your agency.']);
    }

    public function accept(AcceptInvitationRequest $request, string $invitation, AcceptAgencyInvitation $action): JsonResponse
    {
        $action->execute($invitation, 'invitation', $request->validated('token'), $request->user()->getAuthIdentifier());
        $request->session()->forget(MemberSessions::CONTEXT_KEY);
        $request->session()->regenerate();

        return response()->json(['message' => 'Invitation accepted. Explicitly select an eligible agency.']);
    }

    public function forgot(IdentityEmailRequest $request, RecoverIdentityPassword $action): JsonResponse
    {
        try {
            $action->request($request->validated('email'));
        } catch (\Throwable $failure) {
            Log::warning('Identity recovery request processing failed.', ['type' => $failure::class]);
        }

        return $this->requested();
    }

    public function reset(ResetIdentityPasswordRequest $request, RecoverIdentityPassword $action, MemberSessions $sessions): JsonResponse
    {
        $action->reset($request->validated());
        $sessions->logout($request->session());

        return response()->json(['message' => 'Your password was reset. Sign in again.']);
    }

    public function requestVerification(IdentityEmailRequest $request, VerifyIdentityEmail $action): JsonResponse
    {
        try {
            $action->request($request->validated('email'));
        } catch (\Throwable $failure) {
            Log::warning('Identity verification request processing failed.', ['type' => $failure::class]);
        }

        return $this->requested();
    }

    public function verify(VerifyIdentityEmailRequest $request, VerifyIdentityEmail $action): JsonResponse
    {
        $action->verify($request->validated('verification_url'));

        return response()->json(['message' => 'Your email was verified. Sign in to continue.']);
    }

    private function requested(): JsonResponse
    {
        return response()->json(['message' => 'If the account is eligible, the request has been processed. Delivery is not confirmed.'], 202);
    }
}
