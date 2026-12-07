<?php

namespace App\Modules\Finance\Contracts;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;

/** Immutable commercial proposal boundary. This contract creates no project, invoice, receipt or payment. */
interface AcceptedQuotation
{
    public function snapshot(MemberContext $actor, string $id, int $version): array;
}
