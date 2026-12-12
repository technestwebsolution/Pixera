<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Controllers;

use App\Modules\IdentityAndOrganizations\Actions\ManageEmployees;
use App\Modules\IdentityAndOrganizations\Contracts\PlatformDirectory;
use App\Modules\IdentityAndOrganizations\DTOs\PlatformContext;
use App\Modules\IdentityAndOrganizations\Http\Requests\PlatformRequest;
use App\Modules\IdentityAndOrganizations\Http\Resources\EmployeeResource;
use App\Modules\IdentityAndOrganizations\Http\Resources\PlatformAgencyResource;
use App\Modules\IdentityAndOrganizations\Services\PlatformAccess;
use App\Modules\IdentityAndOrganizations\Services\PlatformAdministration;
use App\Modules\IdentityAndOrganizations\Services\PlatformAudit;

final class PlatformAgencyController
{
    public function index(PlatformRequest $r, PlatformDirectory $repo): mixed
    {
        return PlatformAgencyResource::collection($repo->agencies($r->attributes->get(PlatformContext::class), $r->validated()));
    }

    public function show(PlatformRequest $r, string $agency, PlatformDirectory $repo): mixed
    {
        return new PlatformAgencyResource($repo->agency($r->attributes->get(PlatformContext::class), $agency));
    }

    public function update(PlatformRequest $r, string $agency, PlatformAdministration $service): mixed
    {
        return new PlatformAgencyResource($service->profile($r->attributes->get(PlatformContext::class), $agency, $r->validated()));
    }

    public function suspend(PlatformRequest $r, string $agency, PlatformAdministration $s): mixed
    {
        return new PlatformAgencyResource($s->status($r->attributes->get(PlatformContext::class), $agency, false, $r->validated('reason')));
    }

    public function reactivate(PlatformRequest $r, string $agency, PlatformAdministration $s): mixed
    {
        return new PlatformAgencyResource($s->status($r->attributes->get(PlatformContext::class), $agency, true, $r->validated('reason')));
    }

    public function memberships(PlatformRequest $r, string $agency, PlatformDirectory $repo): mixed
    {
        return EmployeeResource::collection($repo->memberships($r->attributes->get(PlatformContext::class), $agency, $r->validated()));
    }

    public function membership(PlatformRequest $r, string $agency, string $membership, PlatformDirectory $repo): mixed
    {
        return new EmployeeResource($repo->membership($r->attributes->get(PlatformContext::class), $agency, $membership));
    }

    public function updateMembership(PlatformRequest $r, string $agency, string $membership, ManageEmployees $s, PlatformAccess $access, PlatformAudit $audit): mixed
    {
        return new EmployeeResource($s->platform($r->attributes->get(PlatformContext::class), $agency, $membership, $r->validated(), null, $access, $audit));
    }

    public function activate(PlatformRequest $r, string $agency, string $membership, ManageEmployees $s, PlatformAccess $access, PlatformAudit $audit): mixed
    {
        return new EmployeeResource($s->platform($r->attributes->get(PlatformContext::class), $agency, $membership, $r->validated(), true, $access, $audit));
    }

    public function deactivate(PlatformRequest $r, string $agency, string $membership, ManageEmployees $s, PlatformAccess $access, PlatformAudit $audit): mixed
    {
        return new EmployeeResource($s->platform($r->attributes->get(PlatformContext::class), $agency, $membership, $r->validated(), false, $access, $audit));
    }
}
