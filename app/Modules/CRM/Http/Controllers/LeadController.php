<?php

declare(strict_types=1);

namespace App\Modules\CRM\Http\Controllers;

use App\Modules\CRM\Contracts\LeadReads;
use App\Modules\CRM\Http\Requests\LeadRequest;
use App\Modules\CRM\Http\Resources\LeadResource;
use App\Modules\CRM\Services\LeadWrites;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\LeadDirectory;
use Illuminate\Http\JsonResponse;

final class LeadController
{
    public function __construct(private readonly LeadReads $records, private readonly LeadWrites $writes) {}

    public function read(LeadRequest $request): JsonResponse
    {
        $actor = $request->attributes->get(MemberContext::class);
        $input = $request->validated();
        $data = match ($request->route('operation')) {
            'duplicates' => $this->records->duplicates($actor, $input),
            'summary' => $this->records->summary($actor),
            'show', 'activities' => $this->detail($actor, $request->route('lead'), $request),
            'options' => app(LeadDirectory::class)->options($actor, (int) ($input['lookup_page'] ?? 1))
                + ['follow_up_time_enabled' => $this->records->supportsFollowUpTime()],
            'followUps' => $this->records->followUps($actor, $input),
            'board' => $this->board($actor, $input, $request),
            default => $this->page($this->records->rows($actor, $input), $request),
        };

        return response()->json(['data' => $data])->header('Cache-Control', 'private, no-store');
    }

    private function detail(MemberContext $actor, string $id, LeadRequest $request): array
    {
        $data = $this->records->details($actor, $id);
        $data['lead'] = (new LeadResource($data['lead']))->resolve($request);
        $data['today'] = $this->records->today($actor);

        return $data;
    }

    private function page(array $page, LeadRequest $request): array
    {
        $page['data'] = collect($page['data'])->map(fn ($row) => (new LeadResource($row))->resolve($request))->all();

        return array_intersect_key($page, array_flip(['data', 'total', 'current_page', 'last_page', 'per_page']));
    }

    private function board(MemberContext $actor, array $input, LeadRequest $request): array
    {
        $columns = $this->records->board($actor, $input);
        foreach ($columns as $stage => $page) {
            $columns[$stage] = $this->page($page, $request);
        }

        return ['columns' => $columns];
    }

    public function write(LeadRequest $request): JsonResponse
    {
        $actor = $request->attributes->get(MemberContext::class);
        $operation = $request->route('operation');
        if ($operation === 'create') {
            $id = $this->writes->create($actor, $request->validated());
        } else {
            $id = $request->route('lead');
            $this->writes->mutate($actor, $id, $operation, $request->validated(), $request->route('followUp'));
        }

        return response()->json(['data' => $this->detail($actor, $id, $request)], $operation === 'create' ? 201 : 200);
    }
}
