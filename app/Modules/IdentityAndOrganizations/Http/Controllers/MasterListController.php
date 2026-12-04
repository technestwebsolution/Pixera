<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Controllers;

use App\Modules\IdentityAndOrganizations\Actions\ManageMasterLists;
use App\Modules\IdentityAndOrganizations\Contracts\SettingsDirectory;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Http\Requests\MasterListQueryRequest;
use App\Modules\IdentityAndOrganizations\Http\Requests\MasterListRequest;
use App\Modules\IdentityAndOrganizations\Http\Resources\MasterListResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class MasterListController
{
    public function index(MasterListQueryRequest $request, string $category, SettingsDirectory $directory): AnonymousResourceCollection
    {
        return MasterListResource::collection($directory->masterItems($request->attributes->get(MemberContext::class), $category, $request->validated()));
    }

    public function store(MasterListRequest $request, string $category, ManageMasterLists $action): JsonResponse
    {
        return (new MasterListResource($action->save($request->attributes->get(MemberContext::class), $category, $request->validated())))->response()->setStatusCode(201);
    }

    public function update(MasterListRequest $request, string $category, string $item, ManageMasterLists $action): MasterListResource
    {
        return new MasterListResource($action->save($request->attributes->get(MemberContext::class), $category, $request->validated(), $item));
    }
}
