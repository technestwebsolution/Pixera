<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Controllers;

use App\Modules\IdentityAndOrganizations\Http\Requests\SelectAgencyRequest;
use App\Modules\IdentityAndOrganizations\Services\RequestMemberContext;
use Illuminate\Http\JsonResponse;

final class AgencyContextController
{
    public function __invoke(SelectAgencyRequest $request, RequestMemberContext $contexts): JsonResponse
    {
        $context = $contexts->select($request, $request->validated('agency_id'));
        abort_if($context === null, 403, 'The selected agency is unavailable.');

        return response()->json(['data' => ['agency_id' => $context->agencyReference]]);
    }
}
