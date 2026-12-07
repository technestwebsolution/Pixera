<?php

namespace App\Modules\CRM\Services;

use App\Modules\CRM\Repositories\ClientRepository;
use App\Modules\CRM\Repositories\LeadRepository;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\AgencyAudit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ConvertLeadToClient
{
    public function __construct(private ClientWrites $clients, private ClientRepository $records, private LeadRepository $leads, private LeadWrites $writes, private AgencyAudit $audit) {}

    public function execute(MemberContext $actor, string $id, array $input): object
    {
        abort_unless(config('leads.enabled'), 404);

        return $this->clients->run($actor, 'clients.view', function () use ($actor, $id, $input) {
            $this->clients->authorize($actor, 'leads.view');
            $this->clients->authorize($actor, 'leads.change-stage');
            $lead = $this->leads->query($actor)->where('id', $id)->firstOrFail();
            abort_if($lead->archived_at !== null, 409);
            if ($lead->client_id) {
                abort_if(! empty($input['client_id']) && $input['client_id'] !== $lead->client_id, 409);

                if ($lead->stage !== 'won') {
                    $this->writes->mutate($actor, $id, 'stage', ['stage' => 'won', 'expected_revision' => $input['expected_revision'], 'reason' => 'Explicit client conversion']);
                }

                return $this->records->find($actor, $lead->client_id);
            }
            abort_if($lead->archived_at !== null, 409);
            abort_unless((int) $lead->revision === (int) $input['expected_revision'], 409);
            if (! empty($input['client_id'])) {
                $client = $this->records->find($actor, $input['client_id']);
                abort_if($client->archived_at !== null, 422, 'Select an active client.');
                $clientId = $client->id;
            } else {
                abort_unless(! empty($input['create_new']), 422, 'Select an existing client or explicitly create one.');
                abort_unless(mb_strlen($lead->name) <= 150 && mb_strlen($lead->notes ?? '') <= 5000, 422, 'Create or select a client first: this lead exceeds client name or notes limits.');
                $clientId = $this->clients->create($actor, ['name' => $lead->name, 'phone' => $lead->phone, 'email' => $lead->email, 'notes' => $lead->notes, 'request_key' => (string) Str::uuid(), 'duplicate_reviewed' => $input['duplicate_reviewed'] ?? false]);
            }
            $this->leads->query($actor)->where('id', $id)->update(['client_id' => $clientId]);
            if ($lead->stage !== 'won') {
                $this->writes->mutate($actor, $id, 'stage', ['stage' => 'won', 'expected_revision' => $lead->revision, 'reason' => 'Explicit client conversion']);
            } else {
                $this->leads->query($actor)->where('id', $id)->update(['revision' => $lead->revision + 1, 'updated_at' => now('UTC'), 'updated_by' => $actor->principalReference]);
            }
            DB::table('crm_lead_activities')->insert(['id' => (string) Str::uuid(), 'agency_id' => $actor->agencyReference, 'lead_id' => $id, 'actor_id' => $actor->principalReference, 'actor_name' => DB::table('users')->where('id', $actor->principalReference)->value('name'), 'event' => 'converted', 'created_at' => now('UTC')]);
            $this->clients->activity($actor, $clientId, 'lead_converted');
            $this->audit->record($actor, 'lead.converted', 'lead', $id);

            return $this->records->find($actor, $clientId);
        });
    }
}
