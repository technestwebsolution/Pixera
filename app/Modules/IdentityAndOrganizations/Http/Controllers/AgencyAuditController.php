<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Controllers;

use App\Models\User;
use App\Modules\IdentityAndOrganizations\Contracts\AgencyDirectory;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Http\Requests\AgencyAuditRequest;
use App\Modules\IdentityAndOrganizations\Http\Resources\AgencyActivityResource;
use App\Modules\IdentityAndOrganizations\Models\Agency;

final class AgencyAuditController
{
    public function __invoke(AgencyAuditRequest $request, AgencyDirectory $directory): array
    {
        $context = $request->attributes->get(MemberContext::class);
        $events = $directory->audit($context, $request->validated());
        $ids = collect($events->items())->pluck('actor_user_id')->filter()->unique()->all();
        $names = $ids === [] ? collect() : User::whereIn('id', $ids)->pluck('name', 'id');
        foreach ($events->items() as $event) {
            $event->setAttribute('current_actor_name', $names->get($event->actor_user_id));
        }

        return ['data' => AgencyActivityResource::collection(collect($events->items()))->resolve($request),
            'meta' => ['current_page' => $events->currentPage(), 'last_page' => $events->lastPage(), 'total' => $events->total(),
                'timezone' => Agency::whereKey($context->agencyReference)->value('timezone')]];
    }
}
