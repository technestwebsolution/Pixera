<?php

namespace App\Modules\CRM\Http;

use App\Modules\IdentityAndOrganizations\Contracts\AgencyWorkspace;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ClientAccess
{
    public function __construct(private AgencyWorkspace $workspace) {}

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(config('clients.enabled') && config('identity.runtime_enabled') && config('identity.administration_enabled'), 404);
        $actor = $request->attributes->get(MemberContext::class);
        abort_unless($actor instanceof MemberContext && $this->workspace->allows($actor, 'clients.view'), 403);
        if ($request->is('api/*')) {
            abort_unless($request->header('X-Pixera-Agency') === $actor->agencyReference, 409);
        }

        return $next($request)->header('Cache-Control', 'private, no-store');
    }
}
