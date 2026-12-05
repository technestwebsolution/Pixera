<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Middleware;

use App\Modules\IdentityAndOrganizations\DTOs\PlatformContext;
use App\Modules\IdentityAndOrganizations\Services\PlatformAccess;
use App\Modules\IdentityAndOrganizations\Services\PlatformSessions;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequirePlatformContext
{
    public function __construct(private readonly PlatformSessions $sessions, private readonly PlatformAccess $access) {}

    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $context = $this->sessions->current($request);
        if ($context === null && ! $request->is('api/*')) {
            return redirect('/platform/login');
        }
        abort_unless($context !== null, 403);
        if ($permission !== 'platform.session') {
            $this->access->authorize($context, $permission);
        }
        if (! $request->isMethod('GET') && $request->route('agency') !== null) {
            abort_unless($request->header('X-Pixera-Platform-Agency') === $request->route('agency'), 409);
        } $request->attributes->set(PlatformContext::class, $context);

        return $next($request);
    }
}
