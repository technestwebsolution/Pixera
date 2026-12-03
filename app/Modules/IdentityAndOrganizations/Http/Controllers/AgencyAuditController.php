<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Controllers;

use App\Modules\IdentityAndOrganizations\Contracts\AgencyDirectory;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Http\Requests\AdministrationListRequest;

final class AgencyAuditController
{
    public function __invoke(AdministrationListRequest $request, AgencyDirectory $directory): array
    {
        $events = $directory->audit($request->attributes->get(MemberContext::class), $request->validated());

        return ['data' => collect($events->items())->map(fn ($event) => $event->only(['id', 'event', 'actor_user_id', 'actor_kind', 'target_type', 'target_reference', 'changes', 'created_at']))->all(), 'meta' => ['current_page' => $events->currentPage(), 'last_page' => $events->lastPage(), 'total' => $events->total()]];
    }
}
