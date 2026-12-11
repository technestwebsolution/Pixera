<?php

namespace App\Modules\MediaAndGalleries\Http\Middleware;

use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantContext;
use App\Modules\MediaAndGalleries\Support\MediaDatabase;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Placement resolution does not authorize the resource or consume its credential. */
final class ResolveMediaTenant
{
    public function handle(Request $request, Closure $next, string $kind): Response
    {
        if (! MediaDatabase::tenantEnabled()) {
            return $next($request);
        }
        $key = match ($kind) {
            'gallery_share' => (string) $request->route('shareReference'),
            'gallery' => (string) $request->route('gallery'),
            'drive_oauth' => hash('sha256', (string) $request->query('state', '')),
            'drive_channel' => (string) $request->header('X-Goog-Channel-ID', ''),
            default => abort(404),
        };
        $context = app(TenantContext::class);
        $context->selectResource($kind, $key);
        try {
            return $next($request);
        } finally {
            $context->clear();
        }
    }
}
