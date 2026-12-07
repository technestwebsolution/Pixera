<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Middleware;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequireSettingsScope
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(config('identity.settings_configuration_enabled') === true, 404);
        $context = $request->attributes->get(MemberContext::class);
        abort_unless($context instanceof MemberContext, 403);
        abort_unless($request->header('X-Pixera-Agency') === $context->agencyReference, 409);

        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
