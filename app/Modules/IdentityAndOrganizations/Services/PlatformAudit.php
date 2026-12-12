<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Services;

use App\Modules\IdentityAndOrganizations\DTOs\PlatformContext;
use Illuminate\Support\Facades\DB;

final class PlatformAudit
{
    public function record(PlatformContext $actor, string $event, string $type, string $target, ?string $agency = null, array $changes = [], string $authority = 'platform'): void
    {
        DB::table('platform_audit_events')->insert(['actor_user_id' => $actor->principal, 'administrator_id' => $actor->administrator,
            'actor_context' => $authority, 'event' => $event, 'target_type' => $type, 'target_reference' => $target,
            'agency_id' => $agency, 'changes' => json_encode($changes, JSON_THROW_ON_ERROR), 'created_at' => now()]);
    }
}
