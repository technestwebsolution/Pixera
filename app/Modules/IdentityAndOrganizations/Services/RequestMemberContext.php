<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Services;

use App\Modules\IdentityAndOrganizations\Actions\ResolveTrustedMemberContext;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantContext;
use Illuminate\Http\Request;
use InvalidArgumentException;

final class RequestMemberContext
{
    public function __construct(private readonly ResolveTrustedMemberContext $resolver) {}

    public function current(Request $request): ?MemberContext
    {
        if ($request->session()->has(PlatformSessions::KEY)) {
            $request->session()->forget(MemberSessions::CONTEXT_KEY);

            return null;
        }
        $raw = $request->session()->get(MemberSessions::CONTEXT_KEY);
        if ($raw === null) {
            return null;
        }
        try {
            if (! is_array($raw) || array_keys($raw) !== ['principal', 'agency', 'membership']) {
                throw new InvalidArgumentException;
            }
            $previous = new MemberContext($raw['principal'], $raw['agency'], $raw['membership']);
        } catch (InvalidArgumentException) {
            $request->session()->forget(MemberSessions::CONTEXT_KEY);

            return null;
        }
        $decision = $this->resolver->execute($request->user()?->getAuthIdentifier(), $previous->agencyReference, $previous);
        if ($decision->context === null) {
            $request->session()->forget(MemberSessions::CONTEXT_KEY);
        }

        if ($decision->context !== null) {
            app(TenantContext::class)->select($decision->context);
        }

        return $decision->context;
    }

    public function select(Request $request, string $agency): ?MemberContext
    {
        $request->session()->forget(MemberSessions::CONTEXT_KEY);
        if ($request->session()->has(PlatformSessions::KEY)) {
            return null;
        }
        $decision = $this->resolver->execute($request->user()?->getAuthIdentifier(), $agency);
        if ($decision->context !== null) {
            $context = $decision->context;
            $request->session()->put(MemberSessions::CONTEXT_KEY, ['principal' => $context->principalReference, 'agency' => $context->agencyReference, 'membership' => $context->membershipReference]);
            $request->session()->regenerate();
        }

        if ($decision->context !== null) {
            app(TenantContext::class)->select($decision->context);
        }

        return $decision->context;
    }
}
