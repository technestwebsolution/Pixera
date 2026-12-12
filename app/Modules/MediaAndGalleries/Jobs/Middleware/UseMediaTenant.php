<?php

namespace App\Modules\MediaAndGalleries\Jobs\Middleware;

use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantContext;
use App\Modules\MediaAndGalleries\Support\MediaDatabase;
use Closure;

final class UseMediaTenant
{
    public function __construct(private string $agency, private int $generation) {}

    public function handle(object $job, Closure $next): mixed
    {
        if (! MediaDatabase::tenantEnabled()) {
            return $next($job);
        }
        $context = app(TenantContext::class);
        try {
            $context->selectWorker($this->agency, $this->generation);

            return $next($job);
        } finally {
            $context->clear();
        }
    }
}
