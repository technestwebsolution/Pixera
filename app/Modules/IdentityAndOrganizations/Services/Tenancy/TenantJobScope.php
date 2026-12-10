<?php

namespace App\Modules\IdentityAndOrganizations\Services\Tenancy;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use Closure;

final class TenantJobScope
{
    public function __construct(private MemberContext $actor, private int $generation) {}

    public function handle(object $job, Closure $next): mixed
    {
        $context = app(TenantContext::class);
        $context->clear();
        try {
            $context->select($this->actor);
            $context->connection();
            abort_unless($context->generation() === $this->generation, 409, 'This job belongs to an earlier studio recovery generation.');

            return $next($job);
        } finally {
            $context->clear();
        }
    }
}
