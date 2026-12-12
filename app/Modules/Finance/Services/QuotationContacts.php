<?php

namespace App\Modules\Finance\Services;

use App\Modules\CRM\Contracts\ClientCatalog;
use App\Modules\CRM\Contracts\LeadReads;
use App\Modules\CRM\Services\LeadWrites;
use App\Modules\IdentityAndOrganizations\Contracts\AgencyWorkspace;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;

final class QuotationContacts
{
    public function __construct(private ClientCatalog $clients, private LeadReads $leads, private LeadWrites $writes, private AgencyWorkspace $workspace) {}

    public function snapshots(MemberContext $actor, ?string $client, ?string $lead, bool $historical = false): array
    {
        $c = $client ? $this->clients->resolve($actor, $client, $historical) : null;
        $l = null;
        if ($lead) {
            abort_unless(config('leads.enabled') && $this->workspace->allows($actor, 'leads.view'), 403);
            $l = (array) $this->leads->details($actor, $lead)['lead'];
            abort_if(! $historical && $l['archived_at'] !== null, 422, 'Select an active lead.');
            $l = array_intersect_key($l, array_flip(['id', 'name', 'phone', 'email', 'event_name', 'event_date', 'value_minor', 'currency', 'client_id', 'revision', 'stage']));
            if ($c && ! empty($l['client_id'])) {
                abort_unless($l['client_id'] === $c['id'], 422, 'The lead is linked to a different client.');
            }
        }

        if (! $c && ! empty($l['client_id'])) {
            $c = $this->clients->resolve($actor, $l['client_id'], $historical);
        }

        return ['client' => $c, 'lead' => $l];
    }

    public function quoted(MemberContext $actor, string $lead): void
    {
        $row = (array) $this->leads->details($actor, $lead)['lead'];
        if ($row['stage'] === 'quoted') {
            return;
        }abort_if(in_array($row['stage'], ['won', 'lost'], true), 409, 'A closed lead must be explicitly reopened before moving to Quoted.');
        $this->writes->mutate($actor, $lead, 'stage', ['stage' => 'quoted', 'expected_revision' => $row['revision']]);
    }
}
