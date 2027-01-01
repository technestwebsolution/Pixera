<?php

namespace App\Modules\CRM\Services;

use App\Modules\CRM\Repositories\ClientRepository;
use App\Modules\CRM\Repositories\LeadRepository;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\AgencyAudit;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase as DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ConvertLeadToClient
{
    public function __construct(private ClientWrites $clients, private ClientRepository $records, private LeadRepository $leads, private LeadWrites $writes, private AgencyAudit $audit) {}

    public function create(MemberContext $actor, array $input): object
    {
        Validator::make($input, [
            'lead_id' => ['required', 'uuid'],
            'expected_revision' => ['required', 'integer', 'min:1'],
            'request_key' => ['required', 'uuid'],
        ])->validate();

        return $this->convert($actor, $input['lead_id'], ['expected_revision' => $input['expected_revision']], $input);
    }

    public function execute(MemberContext $actor, string $id, array $input): object
    {
        return $this->convert($actor, $id, $input, null);
    }

    private function convert(MemberContext $actor, string $id, array $input, ?array $newClient): object
    {
        abort_unless(config('leads.enabled'), 404);

        $permission = $newClient === null ? 'clients.view' : 'clients.create';

        return $this->clients->run($actor, $permission, function () use ($actor, $id, $input, $newClient) {
            $this->clients->authorize($actor, 'leads.view');
            $this->clients->authorize($actor, 'leads.change-stage');
            $lead = $this->leads->query($actor)->where('id', $id)->lockForUpdate()->firstOrFail();
            abort_if($lead->archived_at !== null, 409, 'This lead has been archived. Choose another lead.');
            if ($lead->client_id) {
                if ($newClient !== null) {
                    $client = $this->records->find($actor, $lead->client_id);
                    abort_unless($client->request_key === $newClient['request_key']
                        && hash_equals($client->request_hash, $this->clients->requestHash($newClient)),
                        409, 'This lead already has a client. Choose another lead.');

                    return $client;
                }
                abort_if(! empty($input['client_id']) && $input['client_id'] !== $lead->client_id, 409);

                if ($lead->stage !== 'won') {
                    $this->writes->mutate($actor, $id, 'stage', ['stage' => 'won', 'expected_revision' => $input['expected_revision'], 'reason' => $input['reason'] ?? null]);
                }

                return $this->records->find($actor, $lead->client_id);
            }
            abort_unless((int) $lead->revision === (int) $input['expected_revision'], 409, 'This lead changed. Select it again before saving.');
            if ($newClient !== null) {
                $clientId = $this->clients->create($actor, $newClient);
            } elseif (! empty($input['client_id'])) {
                $client = $this->records->find($actor, $input['client_id']);
                if ($client->archived_at !== null) {
                    throw ValidationException::withMessages(['client_id' => 'This client is archived. Select an active client.']);
                }
                $clientId = $client->id;
            } else {
                if (empty($input['create_new'])) {
                    throw ValidationException::withMessages(['client_id' => 'Select an existing client or choose to create one before marking this lead Won.']);
                }
                if (mb_strlen($lead->name) > 150 || mb_strlen($lead->notes ?? '') > 5000) {
                    throw ValidationException::withMessages(['create_new' => 'Edit the lead first. Client names can have up to 150 characters and notes up to 5,000.']);
                }
                $clientId = $this->clients->create($actor, ['name' => $lead->name, 'phone' => $lead->phone, 'email' => $lead->email, 'notes' => $lead->notes, 'request_key' => (string) Str::uuid(), 'duplicate_reviewed' => $input['duplicate_reviewed'] ?? false]);
            }
            $this->leads->query($actor)->where('id', $id)->update(['client_id' => $clientId]);
            if ($lead->stage !== 'won') {
                $this->writes->mutate($actor, $id, 'stage', ['stage' => 'won', 'expected_revision' => $lead->revision, 'reason' => $input['reason'] ?? null]);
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
