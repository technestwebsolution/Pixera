<?php

namespace App\Modules\Finance\Services;

use App\Modules\IdentityAndOrganizations\Contracts\AgencyWorkspace;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\AgencyAudit;
use App\Modules\IdentityAndOrganizations\Services\LeadDirectory;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase as DB;
use Illuminate\Support\Str;

final class QuotationAccess
{
    public function __construct(private AgencyWorkspace $workspace, private LeadDirectory $agency, private AgencyAudit $audit) {}

    public function authorize(MemberContext $actor, string $permission): void
    {
        abort_unless(config('quotations.enabled') && config('identity.runtime_enabled') && config('identity.administration_enabled'), 404);
        abort_unless($this->workspace->allows($actor, 'quotations.view') && $this->workspace->allows($actor, $permission), 403);
    }

    public function run(MemberContext $actor, string $permission, \Closure $operation): mixed
    {
        return DB::transaction(function () use ($actor, $permission, $operation) {
            $this->agency->profile($actor, true);
            $this->authorize($actor, $permission);

            return $operation();
        });
    }

    public function audit(MemberContext $actor, string $event, string $id, array $changes = []): void
    {
        DB::table('finance_quote_events')->insert(['id' => (string) Str::uuid(), 'agency_id' => $actor->agencyReference, 'target_id' => $id, 'actor_id' => $actor->principalReference, 'actor_name' => $this->agency->actorName($actor), 'event' => $event, 'changes' => json_encode($changes), 'created_at' => now('UTC')]);
        $this->audit->record($actor, 'quotation.'.$event, 'quotation', $id, $changes);
    }
}
