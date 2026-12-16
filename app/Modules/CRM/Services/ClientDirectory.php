<?php

namespace App\Modules\CRM\Services;

use App\Modules\CRM\Contracts\ClientCatalog;
use App\Modules\CRM\Repositories\ClientRepository;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;

final class ClientDirectory implements ClientCatalog
{
    public function __construct(private ClientRepository $records, private ClientWrites $writes, private ConvertLeadToClient $conversion) {}

    public function snapshots(MemberContext $actor, array $ids): array
    {
        abort_unless(config('clients.enabled'), 404);
        $this->writes->authorize($actor, 'clients.view');

        return $this->records->query($actor)->whereIn('id', array_slice(array_values(array_unique($ids)), 0, 100))->get(['id', 'name', 'phone', 'email', 'city', 'archived_at', 'revision'])->mapWithKeys(fn ($row) => [$row->id => (array) $row])->all();
    }

    public function names(MemberContext $actor, array $ids): array
    {
        $this->writes->authorize($actor, 'clients.view');

        return $this->records->query($actor)->whereIn('id', array_slice($ids, 0, 100))->pluck('name', 'id')->all();
    }

    public function lookup(MemberContext $actor, string $search, int $page = 1): array
    {
        abort_unless(config('clients.enabled'), 404);
        $this->writes->authorize($actor, 'clients.view');
        abort_if(mb_strlen($search) > 160 || $page < 1 || $page > 10000, 422);

        return $this->records->listing($actor, ['search' => $search, 'status' => 'active', 'sort' => 'name', 'page' => $page]);
    }

    public function create(MemberContext $actor, array $validatedInput): string
    {
        return $this->conversion->create($actor, $validatedInput)->id;
    }

    public function resolve(MemberContext $actor, string $id, bool $allowArchived = false): array
    {
        abort_unless(config('clients.enabled'), 404);
        $this->writes->authorize($actor, 'clients.view');
        $row = $this->records->find($actor, $id);
        abort_if(! $allowArchived && $row->archived_at !== null, 422, 'Select an active client.');

        return array_intersect_key((array) $row, array_flip(['id', 'name', 'phone', 'email', 'city', 'archived_at', 'revision']));
    }
}
