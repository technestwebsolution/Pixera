<?php

namespace App\Http\Middleware;

use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class TenantRequestLifecycle
{
    public function __construct(private TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('tenancy.enabled')) {
            return $next($request);
        }
        $this->context->clear();
        try {
            return $next($request);
        } finally {
            $this->context->clear();
        }
    }
}
