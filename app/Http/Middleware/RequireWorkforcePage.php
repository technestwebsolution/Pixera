<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Modules\IdentityAndOrganizations\Contracts\AgencyWorkspace;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequireWorkforcePage
{
    public function __construct(private readonly AgencyWorkspace $workspace) {}

    public function handle(Request $request, Closure $next, string $permission): Response
    {
        abort_unless(config('identity.runtime_enabled') && config('identity.administration_enabled'), 404);
        $context = $request->attributes->get(MemberContext::class);
        abort_unless($context instanceof MemberContext, 403);
        if (config('workforce.enabled')) {
            abort_unless($this->workspace->allows($context, $permission), 403);
        }

        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
