<?php

namespace App\Modules\MediaAndGalleries\Http\Middleware;

use App\Modules\IdentityAndOrganizations\Services\LeadDirectory;
use App\Modules\IdentityAndOrganizations\Services\RequestMemberContext;
use App\Modules\MediaAndGalleries\Support\MediaDatabase;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ProtectGalleryWrites
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! MediaDatabase::tenantEnabled() || $request->isMethodSafe()) {
            return $next($request);
        }

        return MediaDatabase::transaction(function () use ($request, $next): Response {
            $actor = app(RequestMemberContext::class)->current($request);
            abort_unless($actor !== null, 409);
            app(LeadDirectory::class)->profile($actor, true);

            return $next($request);
        });
    }
}
