<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Controllers;

use App\Modules\IdentityAndOrganizations\Actions\ManageInvitations;
use App\Modules\IdentityAndOrganizations\Contracts\AgencyDirectory;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Http\Requests\AdministrationListRequest;
use App\Modules\IdentityAndOrganizations\Http\Requests\EmployeeCreateRequest;
use App\Modules\IdentityAndOrganizations\Http\Resources\InvitationResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class InvitationController
{
    public function index(AdministrationListRequest $request, AgencyDirectory $directory): AnonymousResourceCollection
    {
        return InvitationResource::collection($directory->invitations($request->attributes->get(MemberContext::class), $request->validated()));
    }

    public function store(EmployeeCreateRequest $request, ManageInvitations $action): JsonResponse
    {
        return (new InvitationResource($action->create($request->attributes->get(MemberContext::class), $request->validated())))->response()->setStatusCode(201);
    }

    public function resend(Request $request, string $invitation, ManageInvitations $action): InvitationResource
    {
        return new InvitationResource($action->transition($request->attributes->get(MemberContext::class), $invitation, false));
    }

    public function revoke(Request $request, string $invitation, ManageInvitations $action): InvitationResource
    {
        return new InvitationResource($action->transition($request->attributes->get(MemberContext::class), $invitation, true));
    }
}
