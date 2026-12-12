<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Middleware;

use App\Modules\IdentityAndOrganizations\Contracts\AgencyWorkspace;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequireAgencyPermission
{
    public function __construct(private readonly AgencyWorkspace $workspace) {}

    public function handle(Request $request, Closure $next, string $permission): Response
    {
        abort_unless(config('identity.administration_enabled') === true, 404);
        $context = $request->attributes->get(MemberContext::class);
        abort_unless($context instanceof MemberContext && $this->workspace->allows($context, $permission), 403);
        if ($request->is('api/*') && (! $request->isMethodSafe() || $request->hasHeader('X-Pixera-Agency'))) {
            abort_unless($request->header('X-Pixera-Agency') === $context->agencyReference, 409, 'The selected agency changed. Reload before saving.');
        }

        return $next($request);
    }
}
