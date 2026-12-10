<?php

namespace App\Modules\Finance\Contracts;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;

interface PaymentAccounts
{
    public function capture(MemberContext $actor, array $event, array $client): void;

    public function event(MemberContext $actor, string $event): array;

    public function client(MemberContext $actor, string $client, int $page = 1): array;

    public function frozen(MemberContext $actor, string $event): bool;
}
