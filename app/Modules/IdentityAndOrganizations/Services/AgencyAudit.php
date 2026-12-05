<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Services;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Models\IdentityAuditEvent;

final class AgencyAudit
{
    public function record(MemberContext $actor, string $event, string $type, string $reference, array $changes = []): void
    {
        IdentityAuditEvent::create(['agency_id' => $actor->agencyReference, 'actor_user_id' => $actor->principalReference,
            'actor_kind' => 'user', 'event' => $event, 'target_type' => $type, 'target_reference' => $reference, 'changes' => $changes]);
    }

    public function identity(?int $actor, string $event, string $type, ?string $reference, ?string $agency = null, array $changes = []): void
    {
        IdentityAuditEvent::create(['agency_id' => $agency, 'actor_user_id' => $actor, 'actor_kind' => $actor === null ? 'system_request' : 'email_link_holder',
            'event' => $event, 'target_type' => $type, 'target_reference' => $reference, 'changes' => $changes]);
    }
}
