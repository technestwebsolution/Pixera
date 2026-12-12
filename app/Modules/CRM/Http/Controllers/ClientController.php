<?php

namespace App\Modules\CRM\Http\Controllers;

use App\Modules\CRM\Contracts\ClientReads;
use App\Modules\CRM\Http\Requests\ClientRequest;
use App\Modules\CRM\Http\Resources\ClientResource;
use App\Modules\CRM\Services\ClientWrites;
use App\Modules\CRM\Services\ConvertLeadToClient;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use Illuminate\Http\JsonResponse;

final class ClientController
{
    public function __construct(private ClientReads $records, private ClientWrites $writes) {}

    public function read(ClientRequest $request): JsonResponse
    {
        $actor = $request->attributes->get(MemberContext::class);
        $input = $request->validated();
        $id = $request->route('client');
        $data = match ($request->route('operation')) {
            'summary' => $this->records->summary($actor),
            'duplicates' => array_map(fn ($r) => (new ClientResource($r))->resolve($request), $this->records->matches($actor, $input)),
            'show' => (new ClientResource($this->records->find($actor, $id)))->resolve($request),
            'activity' => $this->activity($actor, $id, $input),
            'leads' => $this->linkedLeads($actor, $id, $input),
            default => $this->page($this->records->listing($actor, $input), $request),
        };

        return response()->json(['data' => $data]);
    }

    private function page(array $data, ClientRequest $request): array
    {
        $data['data'] = array_map(fn ($r) => (new ClientResource($r))->resolve($request), $data['data']);

        return array_intersect_key($data, array_flip(['data', 'total', 'current_page', 'last_page', 'per_page']));
    }

    private function activity(MemberContext $actor, string $id, array $input): array
    {
        $this->writes->authorize($actor, 'clients.activity.view');

        return $this->records->activity($actor, $id, $input['page'] ?? 1);
    }

    private function linkedLeads(MemberContext $actor, string $id, array $input): array
    {
        $this->writes->authorize($actor, 'leads.view');
        abort_unless(config('leads.enabled'), 404);

        return $this->records->leads($actor, $id, $input['page'] ?? 1);
    }

    public function write(ClientRequest $request): JsonResponse
    {
        $actor = $request->attributes->get(MemberContext::class);
        $operation = $request->route('operation');
        $input = $request->validated();
        if ($operation === 'convert') {
            $row = app(ConvertLeadToClient::class)->execute($actor, $request->route('lead'), $input);
        } else {
            $id = $request->route('client');
            if ($operation === 'create') {
                $id = $this->writes->create($actor, $input);
            } else {
                $this->writes->mutate($actor, $id, $operation, $input);
            }$row = $this->records->find($actor, $id);
        }

        return response()->json(['data' => (new ClientResource($row))->resolve($request)], $operation === 'create' ? 201 : 200);
    }
}
