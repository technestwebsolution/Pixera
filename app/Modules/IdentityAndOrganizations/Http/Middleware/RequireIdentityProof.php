<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Middleware;

use App\Modules\IdentityAndOrganizations\Services\IdentityLifecycleGate;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequireIdentityProof
{
    public function handle(Request $request, Closure $next): Response
    {
        app(IdentityLifecycleGate::class)->requireProof();

        return $next($request);
    }
}
