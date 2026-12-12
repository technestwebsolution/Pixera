<?php

namespace App\Modules\CRM\Contracts;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;

interface ClientReads
{
    public function find(MemberContext $actor, string $id): object;

    public function matches(MemberContext $actor, array $input, ?string $except = null): array;

    public function listing(MemberContext $actor, array $input): array;

    public function summary(MemberContext $actor): array;

    public function activity(MemberContext $actor, string $id, int $page): array;

    public function leads(MemberContext $actor, string $id, int $page): array;
}
