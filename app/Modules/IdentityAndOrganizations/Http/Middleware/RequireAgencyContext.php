<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Middleware;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\RequestMemberContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequireAgencyContext
{
    public function __construct(private readonly RequestMemberContext $contexts) {}

    public function handle(Request $request, Closure $next): Response
    {
        $context = $this->contexts->current($request);
        if ($context === null) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return redirect('/agencies');
            }

            return response()->json(['message' => 'Select an eligible agency to continue.'], 403);
        }
        $request->attributes->set(MemberContext::class, $context);

        return $next($request);
    }
}
