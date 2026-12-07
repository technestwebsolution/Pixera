<?php

declare(strict_types=1);

namespace App\Modules\CRM\Http;

use App\Modules\IdentityAndOrganizations\Contracts\AgencyWorkspace;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class LeadAccess
{
    public function __construct(private readonly AgencyWorkspace $workspace) {}

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(config('leads.enabled'), 404);
        $actor = $request->attributes->get(MemberContext::class);
        abort_unless($actor instanceof MemberContext && $this->workspace->allows($actor, 'leads.view'), 403);
        abort_unless($request->header('X-Pixera-Agency') === $actor->agencyReference, 409);

        return $next($request);
    }
}
