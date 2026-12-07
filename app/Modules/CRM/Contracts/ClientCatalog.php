<?php

namespace App\Modules\CRM\Contracts;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;

/** Canonical boundary for future project selectors and shared import adapters; never creates login identities. */
interface ClientCatalog
{
    public function lookup(MemberContext $actor, string $search, int $page = 1): array;

    public function create(MemberContext $actor, array $validatedInput): string;

    public function resolve(MemberContext $actor, string $id, bool $allowArchived = false): array;
}
