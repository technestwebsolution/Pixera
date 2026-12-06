<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Controllers;

use App\Modules\IdentityAndOrganizations\Actions\ManageEmployees;
use App\Modules\IdentityAndOrganizations\Actions\ManageInvitations;
use App\Modules\IdentityAndOrganizations\Contracts\AgencyDirectory;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Http\Requests\AdministrationListRequest;
use App\Modules\IdentityAndOrganizations\Http\Requests\EmployeeCreateRequest;
use App\Modules\IdentityAndOrganizations\Http\Requests\EmployeeUpdateRequest;
use App\Modules\IdentityAndOrganizations\Http\Resources\EmployeeResource;
use App\Modules\IdentityAndOrganizations\Http\Resources\InvitationResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class EmployeeController
{
    public function index(AdministrationListRequest $request, AgencyDirectory $directory): AnonymousResourceCollection
    {
        $context = $request->attributes->get(MemberContext::class);

        return EmployeeResource::collection($directory->employees($context, $request->validated()))->additional([
            'summary' => $directory->peopleSummary($context),
            'availability' => ['team_assignments' => false, 'day_rates' => false],
        ]);
    }

    public function show(Request $request, string $membership, AgencyDirectory $directory): EmployeeResource
    {
        return new EmployeeResource($directory->employee($request->attributes->get(MemberContext::class), $membership));
    }

    public function store(EmployeeCreateRequest $request, ManageInvitations $action): JsonResponse
    {
        return (new InvitationResource($action->create($request->attributes->get(MemberContext::class), $request->validated(), true)))->response()->setStatusCode(201);
    }

    public function update(EmployeeUpdateRequest $request, string $membership, ManageEmployees $action): EmployeeResource
    {
        return new EmployeeResource($action->update($request->attributes->get(MemberContext::class), $membership, $request->validated()));
    }

    public function activate(Request $request, string $membership, ManageEmployees $action): EmployeeResource
    {
        return new EmployeeResource($action->status($request->attributes->get(MemberContext::class), $membership, true));
    }

    public function deactivate(Request $request, string $membership, ManageEmployees $action): EmployeeResource
    {
        return new EmployeeResource($action->status($request->attributes->get(MemberContext::class), $membership, false));
    }
}
