<?php

namespace App\Modules\Finance\Http;

use App\Modules\Finance\Services\QuotationAccess;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class QuotationScope
{
    public function __construct(private QuotationAccess $access) {}

    public function handle(Request $request, Closure $next, string $permission = 'quotations.view'): Response
    {
        $actor = $request->attributes->get(MemberContext::class);
        abort_unless($actor instanceof MemberContext, 403);
        $this->access->authorize($actor, $permission);
        if ($request->is('api/*')) {
            abort_unless($request->header('X-Pixera-Agency') === $actor->agencyReference, 409);
        }

        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
