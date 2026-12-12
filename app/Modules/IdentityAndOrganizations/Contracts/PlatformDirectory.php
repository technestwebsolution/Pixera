<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Contracts;

use App\Modules\IdentityAndOrganizations\DTOs\PlatformContext;
use App\Modules\IdentityAndOrganizations\Models\Agency;
use App\Modules\IdentityAndOrganizations\Models\AgencyMembership;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface PlatformDirectory
{
    public function dashboard(PlatformContext $actor): array;

    public function agencies(PlatformContext $actor, array $filters): LengthAwarePaginator;

    public function agency(PlatformContext $actor, string $id): Agency;

    public function memberships(PlatformContext $actor, string $agency, array $filters): LengthAwarePaginator;

    public function membership(PlatformContext $actor, string $agency, string $id): AgencyMembership;

    public function audit(PlatformContext $actor, array $filters): LengthAwarePaginator;
}
