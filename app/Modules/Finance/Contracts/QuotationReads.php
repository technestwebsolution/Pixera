<?php

namespace App\Modules\Finance\Contracts;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;

interface QuotationReads
{
    public function find(MemberContext $actor, string $id): object;

    public function listing(MemberContext $actor, array $filters): array;

    public function summary(MemberContext $actor): array;

    public function detail(MemberContext $actor, string $id): array;
}
