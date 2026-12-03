<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Controllers;

use App\Modules\IdentityAndOrganizations\Actions\ManageAgencyRoles;
use App\Modules\IdentityAndOrganizations\Contracts\AgencyDirectory;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Http\Requests\AdministrationListRequest;
use App\Modules\IdentityAndOrganizations\Http\Requests\AgencyRoleRequest;
use App\Modules\IdentityAndOrganizations\Http\Resources\AgencyRoleResource;
use App\Modules\IdentityAndOrganizations\Services\PermissionCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

final class AgencyRoleController
{
    public function index(AdministrationListRequest $request, AgencyDirectory $directory): AnonymousResourceCollection
    {
        return AgencyRoleResource::collection($directory->roles($request->attributes->get(MemberContext::class), $request->validated()));
    }

    public function show(Request $request, string $role, AgencyDirectory $directory): AgencyRoleResource
    {
        return new AgencyRoleResource($directory->role($request->attributes->get(MemberContext::class), $role));
    }

    public function store(AgencyRoleRequest $request, ManageAgencyRoles $action): JsonResponse
    {
        return (new AgencyRoleResource($action->save($request->attributes->get(MemberContext::class), $request->validated())))->response()->setStatusCode(201);
    }

    public function update(AgencyRoleRequest $request, string $role, ManageAgencyRoles $action): AgencyRoleResource
    {
        return new AgencyRoleResource($action->save($request->attributes->get(MemberContext::class), $request->validated(), $role));
    }

    public function destroy(Request $request, string $role, ManageAgencyRoles $action): Response
    {
        $action->delete($request->attributes->get(MemberContext::class), $role);

        return response()->noContent();
    }

    public function permissions(): array
    {
        return ['data' => collect(PermissionCatalog::all())->map(fn ($label, $key) => ['key' => $key, 'label' => $label, 'group' => explode('.', $key)[0]])->values()->all()];
    }
}
