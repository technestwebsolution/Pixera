<?php

namespace App\Modules\Finance\Http;

use App\Modules\Finance\Services\QuotationAccess;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequireQuotationPage
{
    public function __construct(private QuotationAccess $access) {}

    public function handle(Request $request, Closure $next, string $permission = 'quotations.view'): Response
    {
        abort_unless(config('identity.runtime_enabled') && config('identity.administration_enabled'), 404);
        $actor = $request->attributes->get(MemberContext::class);
        abort_unless($actor instanceof MemberContext, 403);
        if (config('quotations.enabled')) {
            $this->access->authorize($actor, $permission);
        }$response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
