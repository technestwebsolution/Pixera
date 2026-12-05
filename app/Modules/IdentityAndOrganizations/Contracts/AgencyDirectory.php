<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Contracts;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Models\AgencyMembership;
use App\Modules\IdentityAndOrganizations\Models\AgencyRole;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface AgencyDirectory
{
    public function employees(MemberContext $context, array $filters): LengthAwarePaginator;

    public function employee(MemberContext $context, string $id): AgencyMembership;

    public function roles(MemberContext $context, array $filters): LengthAwarePaginator;

    public function role(MemberContext $context, string $id): AgencyRole;

    public function invitations(MemberContext $context, array $filters): LengthAwarePaginator;

    public function audit(MemberContext $context, array $filters): LengthAwarePaginator;

    /** @return array{total: int, applicable: int, joined: int} */
    public function peopleSummary(MemberContext $context): array;
}
