<?php

declare(strict_types=1);

namespace App\Modules\CRM\Contracts;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;

interface LeadReads
{
    public function today(MemberContext $actor): string;

    public function supportsFollowUpTime(): bool;

    public function rows(MemberContext $actor, array $filters): array;

    public function clientOptions(MemberContext $actor, array $filters): array;

    public function board(MemberContext $actor, array $filters): array;

    public function summary(MemberContext $actor): array;

    public function details(MemberContext $actor, string $id): array;

    public function followUps(MemberContext $actor, array $filters): array;

    public function duplicates(MemberContext $actor, array $filters): array;
}
